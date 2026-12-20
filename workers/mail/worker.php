<?php
declare(strict_types=1);

// Worker posta: gira come utente leandro (servizio systemd utente), perché il token di
// mcp-for-thunderbird sta nel suo profilo. Prende i job dalla coda SQLite ed esegue il comando su Thunderbird.
// Non scrive nei log il contenuto delle mail.

require_once __DIR__ . '/../../lib/mail.php';
require_once __DIR__ . '/../../lib/mcp.php';
require_once __DIR__ . '/../../lib/followup.php';
require_once __DIR__ . '/../../lib/todo_sync.php';
require_once __DIR__ . '/../../lib/reply_assist.php';
require_once __DIR__ . '/../../lib/backup.php';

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
    // Thunderbird è già aperto se la sua unità systemd è attiva, oppure se il processo esiste.
    // Il binario reale si chiama thunderbird-bin: un controllo solo su "thunderbird" lo perde.
    exec('systemctl --user is-active --quiet serverino-thunderbird 2>/dev/null', $u, $unitCode);
    exec('pgrep -x thunderbird-bin 2>/dev/null', $pids, $pCode);
    $running = $unitCode === 0 || $pCode === 0;
    $started = false;
    if (!$running) {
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

function heartbeat(bool $online): void
{
    db()->prepare('INSERT INTO worker_heartbeat (id, at, thunderbird_online) VALUES (1, ?, ?)
        ON CONFLICT(id) DO UPDATE SET at = excluded.at, thunderbird_online = excluded.thunderbird_online')
        ->execute([time(), $online ? 1 : 0]);
}

$lastBeat = 0;
$lastCleanup = 0;
$lastTodoExport = 0;
$thunderbirdOnline = false;

while (true) {
    if (time() - $lastBeat >= 10) {
        heartbeat($thunderbirdOnline);
        $lastBeat = time();
    }
    // Backup del database una volta al giorno, dopo le 3 di notte. Se fallisce, avviso.
    if ((int)date('G') >= 3 && state_get('backup_day', '') !== date('Y-m-d')) {
        state_set('backup_day', date('Y-m-d'));
        try {
            backup_run();
        } catch (Throwable $e) {
            state_set('backup_last', date('d/m H:i') . ' · ERRORE');
            status_alert('Backup fallito: ' . mb_substr($e->getMessage(), 0, 160));
        }
    }
    if (time() - $lastCleanup >= 86400) {
        // Pulizia: job finiti da più di 30 giorni.
        db()->prepare("DELETE FROM mail_jobs WHERE status IN ('done', 'error') AND finished_at < ?")
            ->execute([time() - 30 * 86400]);
        $lastCleanup = time();
    }

    // Todo: esporta la copia sul repo GitHub ogni 5 minuti (solo se è cambiata).
    if (time() - $lastTodoExport >= 300) {
        try {
            $r = todo_export();
        } catch (Throwable $e) {
            $r = 'errore: ' . mb_substr($e->getMessage(), 0, 200);
        }
        state_set('todo_export_last', date('d/m H:i') . ' · ' . $r);
        $lastTodoExport = time();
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
        } elseif ((string)$job['tool'] === 'reply_queue') {
            $result = reply_queue_run((int)$args['days']);
            $thunderbirdOnline = true;
        } elseif ((string)$job['tool'] === 'reply_draft') {
            $result = reply_draft_run((string)$args['id']);
            $thunderbirdOnline = true;
        } elseif ((string)$job['tool'] === 'reply_open') {
            $result = reply_open_run((string)$args['id'], (string)$args['body']);
            $thunderbirdOnline = true;
        } else {
            unset($args['confirmed']); // campo interno: Thunderbird non lo conosce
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
