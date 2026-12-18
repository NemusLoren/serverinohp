<?php
declare(strict_types=1);

// Coda dei comandi posta. Il web inserisce un job, il worker (utente leandro) lo esegue su Thunderbird.
// Solo lettura per ora: i comandi che modificano la posta non sono in whitelist.

require_once __DIR__ . '/db.php';

// thunderbird_open non è un tool MCP: il worker apre Thunderbird nella sessione grafica di leandro.
// mail_trash sposta nel Cestino (non cancella per sempre) e richiede conferma esplicita dalla pagina.
const MAIL_TOOLS = ['mail_accounts', 'mail_folders', 'mail_search', 'mail_read', 'thunderbird_open', 'mail_trash', 'reply_queue', 'reply_draft', 'reply_open'];
const MAIL_WORKER_STALE = 30; // secondi senza heartbeat = worker non attivo

function mail_schema(): void
{
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS mail_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        created_at INTEGER NOT NULL,
        started_at INTEGER,
        finished_at INTEGER,
        source TEXT NOT NULL DEFAULT \'web\',
        tool TEXT NOT NULL,
        arguments TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT \'pending\',
        result TEXT,
        error TEXT
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_mail_jobs_status ON mail_jobs(status, id)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS worker_heartbeat (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        at INTEGER NOT NULL,
        thunderbird_online INTEGER NOT NULL
    )');
}

// Controlla tool e argomenti: il web non può chiamare nulla che non sia in whitelist.
function mail_validate(string $tool, array $a): array
{
    if (!in_array($tool, MAIL_TOOLS, true)) {
        throw new InvalidArgumentException('Comando non consentito.');
    }
    $account = (string)($a['account'] ?? 'account1');
    if (!preg_match('/^account[0-9]{1,3}$/', $account)) {
        throw new InvalidArgumentException('Account non valido.');
    }
    $out = ['account' => $account];
    switch ($tool) {
        case 'mail_search':
            $folder = (string)($a['folder'] ?? '/INBOX');
            if (!preg_match('#^/[A-Za-z0-9 ._/-]{0,200}$#', $folder)) {
                throw new InvalidArgumentException('Cartella non valida.');
            }
            $out['folder'] = $folder;
            $out['limit'] = max(1, min(50, (int)($a['limit'] ?? 30)));
            $text = trim((string)($a['text'] ?? ''));
            if ($text !== '') {
                $out['text'] = mb_substr($text, 0, 200);
            }
            break;
        case 'mail_trash':
            $ids = $a['ids'] ?? [];
            if (!is_array($ids) || count($ids) < 1 || count($ids) > 1) {
                throw new InvalidArgumentException('Si può spostare una mail alla volta.');
            }
            if (($a['confirmed'] ?? false) !== true) {
                throw new InvalidArgumentException('Serve la conferma per spostare nel Cestino.');
            }
            $id = (string)$ids[0];
            if ($id === '' || strlen($id) > 200) {
                throw new InvalidArgumentException('Messaggio non valido.');
            }
            $out['ids'] = [$id];
            // La conferma resta nella coda, così il worker la ricontrolla; non va passata a Thunderbird.
            $out['confirmed'] = true;
            break;
        case 'reply_queue':
            $out['days'] = max(3, min(30, (int)($a['days'] ?? 14)));
            break;
        case 'reply_draft':
        case 'reply_open':
            $id = (string)($a['id'] ?? '');
            if ($id === '' || strlen($id) > 200) {
                throw new InvalidArgumentException('Messaggio non valido.');
            }
            $out['id'] = $id;
            if ($tool === 'reply_open') {
                $body = trim((string)($a['body'] ?? ''));
                if ($body === '' || mb_strlen($body) > 4000) {
                    throw new InvalidArgumentException('Testo della risposta non valido.');
                }
                $out['body'] = $body;
            }
            break;
        case 'mail_read':
            $id = (string)($a['id'] ?? '');
            if ($id === '' || strlen($id) > 200) {
                throw new InvalidArgumentException('Messaggio non valido.');
            }
            $out['id'] = $id;
            $out['max_chars'] = max(500, min(60000, (int)($a['max_chars'] ?? 20000)));
            break;
    }
    return $out;
}

function mail_enqueue(string $tool, array $args, string $source = 'web'): int
{
    mail_schema();
    $clean = mail_validate($tool, $args);
    $st = db()->prepare('INSERT INTO mail_jobs (created_at, source, tool, arguments, status) VALUES (?, ?, ?, ?, ?)');
    $st->execute([time(), $source, $tool, json_encode($clean, JSON_UNESCAPED_UNICODE), 'pending']);
    return (int)db()->lastInsertId();
}

function mail_job(int $id): ?array
{
    mail_schema();
    $st = db()->prepare('SELECT id, tool, status, result, error, created_at, finished_at FROM mail_jobs WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $row['result'] = $row['result'] !== null ? json_decode((string)$row['result'], true) : null;
    return $row;
}

function mail_health(): array
{
    mail_schema();
    $row = db()->query('SELECT at, thunderbird_online FROM worker_heartbeat WHERE id = 1')->fetch();
    if (!$row) {
        return ['worker' => false, 'thunderbird' => false, 'at' => null];
    }
    return [
        'worker' => (time() - (int)$row['at']) < MAIL_WORKER_STALE,
        'thunderbird' => (bool)$row['thunderbird_online'] && (time() - (int)$row['at']) < MAIL_WORKER_STALE,
        'at' => (int)$row['at'],
    ];
}

// Priorità AI salvate per messaggio: calcolate una volta, riusate ad ogni apertura.
// Contiene solo id, priorità, motivo breve e scadenza: nessun corpo della mail.
function mail_prio_schema(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS mail_prio (
        mail_id TEXT PRIMARY KEY,
        priority TEXT NOT NULL,
        reason TEXT NOT NULL DEFAULT \'\',
        due TEXT NOT NULL DEFAULT \'\',
        updated_at INTEGER NOT NULL
    )');
}

function mail_prio_list(): array
{
    mail_prio_schema();
    $rows = db()->query('SELECT mail_id, priority, reason, due FROM mail_prio')->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $r) {
        $out[$r['mail_id']] = ['priority' => $r['priority'], 'reason' => $r['reason'], 'due' => $r['due']];
    }
    return $out;
}

// Salva un lotto di priorità (max 100). Ritorna quante righe sono state scritte.
function mail_prio_save(array $items): int
{
    mail_prio_schema();
    $pdo = db();
    $st = $pdo->prepare('INSERT INTO mail_prio (mail_id, priority, reason, due, updated_at) VALUES (?, ?, ?, ?, ?)
        ON CONFLICT(mail_id) DO UPDATE SET priority = excluded.priority, reason = excluded.reason, due = excluded.due, updated_at = excluded.updated_at');
    $n = 0;
    $pdo->beginTransaction();
    foreach (array_slice($items, 0, 100) as $it) {
        if (!is_array($it)) continue;
        $id = mb_substr(trim((string)($it['id'] ?? '')), 0, 200);
        $prio = (string)($it['priority'] ?? '');
        if ($id === '' || !in_array($prio, ['high', 'medium', 'low'], true)) continue;
        $reason = mb_substr(trim((string)($it['reason'] ?? '')), 0, 200);
        $due = (string)($it['due'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) $due = '';
        $st->execute([$id, $prio, $reason, $due, time()]);
        $n++;
    }
    $pdo->commit();
    return $n;
}
