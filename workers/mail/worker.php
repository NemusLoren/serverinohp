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
        $result = mcp_call((string)$job['tool'], $args);
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        db()->prepare("UPDATE mail_jobs SET status = 'done', result = ?, finished_at = ? WHERE id = ?")
            ->execute([$json, time(), $job['id']]);
        $thunderbirdOnline = true;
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
