<?php
declare(strict_types=1);

// Worker posta: gira come utente leandro (servizio systemd utente), perché il token di
// mcp-for-thunderbird sta nel suo profilo. Prende i job dalla coda SQLite ed esegue il comando su Thunderbird.
// Non scrive nei log il contenuto delle mail.

require_once __DIR__ . '/../../lib/mail.php';
require_once __DIR__ . '/../../lib/mcp.php';

// Una sola istanza alla volta.
$lockDir = getenv('XDG_RUNTIME_DIR') ?: sys_get_temp_dir();
$lock = fopen($lockDir . '/serverino-mail-worker.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

mail_schema();
// Job rimasti "running" da un riavvio precedente: li chiudo con errore, senza rieseguirli.
db()->prepare("UPDATE mail_jobs SET status = 'error', error = 'worker_riavviato', finished_at = ? WHERE status = 'running'")
    ->execute([time()]);

// Apre Thunderbird se è chiuso. Lo lancia come unità systemd separata, così un riavvio del worker non lo chiude.
function thunderbird_open(): array
{
    exec('pgrep -x thunderbird', $pids, $code);
    $started = false;
    if ($code !== 0) {
        exec('systemd-run --user --collect --unit=serverino-thunderbird /usr/bin/thunderbird 2>&1', $out, $rc);
        if ($rc !== 0) {
            throw new RuntimeException('Impossibile avviare Thunderbird: ' . mb_substr(implode(' ', $out), 0, 200));
        }
        $started = true;
    }
    // Aspetto che MCP risponda (fino a 75 s: il primo avvio di Thunderbird è lento).
    $end = time() + 75;
    while (time() < $end) {
        try {
            mcp_call('mail_accounts', [], 10);
            return ['started' => $started, 'online' => true];
        } catch (Throwable $e) {
            sleep(3);
        }
    }
    return ['started' => $started, 'online' => false];
}

// Mail inviate senza risposta: le cerca tra quelle inviate al dominio indicato, controlla la
// conversazione e, in modalità "apply", le sposta nella cartella "Non risposte".
// Modalità "dry" (default): elenca soltanto, senza spostare nulla.
function followup_run(bool $apply): array
{
    $domain = strtolower(state_get('followup_domain', '@pesi.it'));
    $folder = state_get('followup_folder', '/Non risposte');
    $minAge = max(1, (int)state_get('followup_min_age_h', '48')) * 3600;
    $sentFolder = state_get('followup_sent_folder', '');

    // Il mio indirizzo, letto dall'account invece di scriverlo nel codice.
    $accounts = mcp_call('mail_accounts', []);
    $me = '';
    foreach ($accounts['accounts'] ?? [] as $a) {
        if (($a['id'] ?? '') === 'account1') {
            $me = strtolower((string)($a['address'] ?? ''));
        }
    }
    if ($me === '') {
        throw new RuntimeException('Account posta non trovato.');
    }

    $args = ['account' => 'account1', 'from_me' => true, 'to' => $domain, 'limit' => 50];
    if ($sentFolder !== '') {
        $args['folder'] = $sentFolder;
    }
    $sent = mcp_call('mail_search', $args)['messages'] ?? [];

    $candidates = [];
    foreach ($sent as $m) {
        $sentAt = strtotime((string)($m['date'] ?? ''));
        if ($sentAt === false || $sentAt > time() - $minAge) {
            continue; // troppo recente: aspetto le 48 ore
        }
        $thread = mcp_call('mail_thread', ['account' => 'account1', 'id' => $m['id']])['messages'] ?? [];
        $replied = false;
        foreach ($thread as $t) {
            $from = strtolower((string)($t['from']['address'] ?? ''));
            $when = strtotime((string)($t['date'] ?? ''));
            if ($from !== '' && $from !== $me && $when !== false && $when > $sentAt) {
                $replied = true;
                break;
            }
        }
        if (!$replied) {
            $candidates[] = ['id' => $m['id'], 'subject' => mb_substr((string)($m['subject'] ?? ''), 0, 120), 'date' => $m['date'] ?? ''];
        }
    }

    $moved = 0;
    if ($apply && $candidates) {
        $ids = array_slice(array_column($candidates, 'id'), 0, 20);
        mcp_call('mail_move', ['account' => 'account1', 'ids' => $ids, 'folder' => $folder]);
        $moved = count($ids);
    }

    return [
        'mode' => $apply ? 'apply' : 'dry',
        'at' => time(),
        'checked' => count($sent),
        'candidates' => $candidates,
        'moved' => $moved,
        'folder' => $folder,
    ];
}

function heartbeat(bool $online): void
{
    db()->prepare('INSERT INTO worker_heartbeat (id, at, thunderbird_online) VALUES (1, ?, ?)
        ON CONFLICT(id) DO UPDATE SET at = excluded.at, thunderbird_online = excluded.thunderbird_online')
        ->execute([time(), $online ? 1 : 0]);
}

$lastBeat = 0;
$lastCleanup = 0;
$thunderbirdOnline = false;

while (true) {
    if (time() - $lastBeat >= 10) {
        heartbeat($thunderbirdOnline);
        $lastBeat = time();
    }
    if (time() - $lastCleanup >= 86400) {
        // Pulizia: job finiti da più di 30 giorni.
        db()->prepare("DELETE FROM mail_jobs WHERE status IN ('done', 'error') AND finished_at < ?")
            ->execute([time() - 30 * 86400]);
        $lastCleanup = time();
    }

    // Controllo mail senza risposta: ogni 48 ore, solo se attivato in Impostazioni (state followup_enabled = 1).
    if (state_get('followup_enabled', '0') === '1' && time() - (int)state_get('followup_last_run', '0') >= 48 * 3600) {
        try {
            $report = followup_run(state_get('followup_mode', 'dry') === 'apply');
            state_set('followup_report', json_encode($report, JSON_UNESCAPED_UNICODE));
            state_set('followup_last_run', (string)time());
        } catch (Throwable $e) {
            // Thunderbird chiuso o errore: riprovo tra circa un'ora, non tra 48 ore.
            state_set('followup_report', json_encode(['error' => mb_substr($e->getMessage(), 0, 200), 'at' => time()], JSON_UNESCAPED_UNICODE));
            state_set('followup_last_run', (string)(time() - 47 * 3600));
        }
    }

    $job = db()->query("SELECT id, tool, arguments FROM mail_jobs WHERE status = 'pending' ORDER BY id LIMIT 1")->fetch();
    if (!$job) {
        sleep(1);
        continue;
    }

    // Prendo il job solo se è ancora pending (niente doppie esecuzioni).
    $claim = db()->prepare("UPDATE mail_jobs SET status = 'running', started_at = ? WHERE id = ? AND status = 'pending'");
    $claim->execute([time(), $job['id']]);
    if ($claim->rowCount() === 0) {
        continue;
    }

    try {
        $args = json_decode((string)$job['arguments'], true) ?: [];
        // Ricontrollo la whitelist anche qui: il worker non si fida della coda.
        $args = mail_validate((string)$job['tool'], $args);
        if ((string)$job['tool'] === 'thunderbird_open') {
            $result = thunderbird_open();
            $thunderbirdOnline = (bool)$result['online'];
        } else {
            $result = mcp_call((string)$job['tool'], $args);
            $thunderbirdOnline = true;
        }
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        db()->prepare("UPDATE mail_jobs SET status = 'done', result = ?, finished_at = ? WHERE id = ?")
            ->execute([$json, time(), $job['id']]);
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        $offline = str_starts_with($msg, 'thunderbird_offline');
        $thunderbirdOnline = !$offline;
        db()->prepare("UPDATE mail_jobs SET status = 'error', error = ?, finished_at = ? WHERE id = ?")
            ->execute([$offline ? 'thunderbird_offline' : mb_substr($msg, 0, 300), time(), $job['id']]);
    }
    heartbeat($thunderbirdOnline);
    $lastBeat = time();
}
