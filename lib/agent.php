<?php
declare(strict_types=1);

// Nucleo dell'agente: registro delle azioni, memoria, regole attive e notifiche verso la tua chat Telegram.
//
// Livelli di autonomia (stesso schema in tutto il codice):
//   free    = leggere, cercare, riassumere: libero
//   notify  = azioni reversibili e solo sul server (riavviare un servizio tuo, ricordare un fatto): le fa e ti avvisa
//   ask     = tutto ciò che esce dal server o non si annulla (inviare messaggi, cancellare, aggiungere task/eventi su tua richiesta): chiede sempre conferma
// Ogni azione dell'agente finisce nel registro (agent_log), visibile in pagina Agente. Il corpo di mail e messaggi non viene mai scritto nel registro.

require_once __DIR__ . '/db.php';

const AGENT_POLICY = [
    'free' => ['Libero', 'Leggere, cercare, riassumere. Nessuna modifica.'],
    'notify' => ['Da solo, ti avvisa', 'Azioni sul server che si annullano: riavviare un servizio tuo, ricordare un fatto, avvisarti.'],
    'ask' => ['Chiede sempre', 'Inviare messaggi, aggiungere task o eventi, cancellare, qualsiasi cosa che esce dal server.'],
];

// Regole di iniziativa: nome => [etichetta, attiva di default, descrizione]
const AGENT_RULES = [
    'event_reminder' => ['Promemoria eventi', true, 'Ti avvisa su Telegram poco prima di un evento.'],
    'fav_message' => ['Messaggi dai preferiti', true, 'Ti avvisa quando scrive un contatto preferito o importante (senza il testo del messaggio).'],
    'mail_high' => ['Mail urgenti', true, 'Ti avvisa quando compare una mail classificata ad alta priorità.'],
    'self_heal' => ['Auto-riparazione', true, 'Se un servizio si ferma, lo riavvia (dove può) e ti dice cosa è successo.'],
    'msg_text' => ['Includi il testo nei messaggi', false, 'Nell\'avviso dei messaggi aggiunge le prime parole. Il testo passa da Telegram: di norma spento.'],
];

const AGENT_RATE_PER_HOUR = 8;

function agent_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS agent_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ts INTEGER NOT NULL,
        actor TEXT NOT NULL DEFAULT \'agente\',
        tool TEXT NOT NULL,
        level TEXT NOT NULL,
        status TEXT NOT NULL,
        summary TEXT NOT NULL,
        detail TEXT NOT NULL DEFAULT \'\'
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_agent_log_ts ON agent_log(ts)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS agent_memory (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        kind TEXT NOT NULL,
        text TEXT NOT NULL,
        created_at INTEGER NOT NULL
    )');
    $done = true;
}

// Toglie dai testi ciò che somiglia a un segreto (token del bot, stringhe lunghe casuali, password=…).
function agent_redact(string $s): string
{
    $s = (string)preg_replace('/bot\d{6,}:[A-Za-z0-9_-]{20,}/', 'bot…', $s);
    $s = (string)preg_replace('/(password|token|key|secret)\s*[=:]\s*\S+/i', '$1=…', $s);
    $s = (string)preg_replace('/[A-Za-z0-9_\-+\/]{32,}/', '…', $s);
    return $s;
}

// Scrive nel registro. $status: fatto | chiesto | rifiutato | errore | verificato
function agent_log(string $tool, string $level, string $status, string $summary, string $actor = 'agente', string $detail = ''): void
{
    agent_schema();
    $pdo = db();
    $pdo->prepare('INSERT INTO agent_log (ts, actor, tool, level, status, summary, detail) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([time(), $actor, $tool, $level, $status, mb_substr(agent_redact($summary), 0, 300), mb_substr(agent_redact($detail), 0, 600)]);
    $pdo->exec('DELETE FROM agent_log WHERE id <= (SELECT MAX(id) FROM agent_log) - 500');
}

function agent_log_recent(int $n = 100): array
{
    agent_schema();
    return db()->query('SELECT ts, actor, tool, level, status, summary, detail FROM agent_log ORDER BY id DESC LIMIT ' . max(1, min(500, $n)))->fetchAll();
}

function agent_rule_on(string $name): bool
{
    $def = AGENT_RULES[$name][1] ?? false;
    $v = state_get('agent_rule_' . $name, '');
    return $v === '' ? $def : $v === '1';
}

function agent_rule_set(string $name, bool $on): void
{
    if (isset(AGENT_RULES[$name])) {
        state_set('agent_rule_' . $name, $on ? '1' : '0');
    }
}

// Ore di silenzio («HH:MM-HH:MM», anche a cavallo della mezzanotte). Vuoto = mai silenzio.
function agent_quiet_setting(): string
{
    $v = state_get('agent_quiet', '23:30-07:00');
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '';
}

function agent_is_quiet(): bool
{
    $q = agent_quiet_setting();
    if ($q === '') {
        return false;
    }
    [$from, $to] = explode('-', $q);
    $now = date('H:i');
    return $from <= $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to);
}

function agent_owner(): string
{
    return trim((string)(env_get('TELEGRAM_OWNER_CHAT_ID', '') ?? ''));
}

// Avvisa la tua chat. Gli avvisi non urgenti rispettano ore di silenzio e limite orario;
// quelli urgenti (un servizio caduto) passano sempre. Ritorna false se non è stato inviato.
function agent_notify(string $text, bool $critical = false): bool
{
    $owner = agent_owner();
    if ($owner === '') {
        return false;
    }
    if (!$critical) {
        if (agent_is_quiet()) {
            return false;
        }
        $hist = json_decode(state_get('agent_notify_ts', '[]'), true);
        $hist = array_values(array_filter(is_array($hist) ? $hist : [], fn($t) => (int)$t > time() - 3600));
        if (count($hist) >= AGENT_RATE_PER_HOUR) {
            return false;
        }
        $hist[] = time();
        state_set('agent_notify_ts', json_encode($hist));
    }
    db()->prepare("INSERT INTO outbox (channel, chat_id, text, send_at, created_at) VALUES ('telegram', ?, ?, ?, ?)")
        ->execute([$owner, $text, time(), time()]);
    return true;
}

// ---------- Memoria ----------

// kind: fact (frase libera) | vip (nome di un contatto importante). Ritorna l'id (esistente se già presente).
function agent_remember(string $kind, string $text): int
{
    agent_schema();
    if (!in_array($kind, ['fact', 'vip'], true)) {
        throw new InvalidArgumentException('Tipo di memoria non valido.');
    }
    $text = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $text)), 0, 300);
    if ($text === '') {
        throw new InvalidArgumentException('Niente da ricordare.');
    }
    $st = db()->prepare('SELECT id FROM agent_memory WHERE kind = ? AND LOWER(text) = LOWER(?)');
    $st->execute([$kind, $text]);
    $id = $st->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }
    db()->prepare('INSERT INTO agent_memory (kind, text, created_at) VALUES (?, ?, ?)')->execute([$kind, $text, time()]);
    return (int)db()->lastInsertId();
}

function agent_forget(int $id): bool
{
    agent_schema();
    $st = db()->prepare('DELETE FROM agent_memory WHERE id = ?');
    $st->execute([$id]);
    return $st->rowCount() > 0;
}

function agent_forget_vip(string $name): bool
{
    agent_schema();
    $st = db()->prepare("DELETE FROM agent_memory WHERE kind = 'vip' AND LOWER(text) = LOWER(?)");
    $st->execute([trim($name)]);
    return $st->rowCount() > 0;
}

function agent_memories(?string $kind = null): array
{
    agent_schema();
    if ($kind === null) {
        return db()->query('SELECT id, kind, text, created_at FROM agent_memory ORDER BY id')->fetchAll();
    }
    $st = db()->prepare('SELECT id, kind, text, created_at FROM agent_memory WHERE kind = ? ORDER BY id');
    $st->execute([$kind]);
    return $st->fetchAll();
}

function agent_vips(): array
{
    return array_map(fn($m) => mb_strtolower($m['text']), agent_memories('vip'));
}

// Testo con ciò che l'agente sa di te, da dare al modello nelle conversazioni (Chat AI).
function agent_memory_context(): string
{
    $parts = [];
    foreach (agent_memories('fact') as $m) {
        $parts[] = '- ' . $m['text'];
    }
    $vips = agent_vips();
    if ($vips) {
        $parts[] = '- Persone importanti per Leandro: ' . implode(', ', $vips);
    }
    return mb_substr(implode("\n", $parts), 0, 1500);
}
