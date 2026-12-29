<?php
declare(strict_types=1);
// Riceve da sync.mjs gli eventi letti (JSON su stdin), oppure «--error motivo» se la lettura è fallita.

$lib = is_file(__DIR__ . '/../../lib/calendar.php') ? __DIR__ . '/../../lib' : '/var/www/home/lib';
require $lib . '/calendar.php';
require $lib . '/agent.php';

try {
    if (($argv[1] ?? '') === '--error') {
        $reason = mb_substr((string)($argv[2] ?? 'errore'), 0, 200);
        state_set('cal_sync_status', json_encode(['at' => time(), 'ok' => false, 'msg' => $reason], JSON_UNESCAPED_UNICODE));
        // Un solo avviso al giorno.
        if (state_get('cal_sync_alerted', '') !== date('Y-m-d') && agent_notify('📅 Calendario Outlook non aggiornato: ' . $reason)) {
            state_set('cal_sync_alerted', date('Y-m-d'));
        }
        exit(0);
    }
    $data = json_decode((string)stream_get_contents(STDIN), true);
    $n = cal_import(is_array($data['events'] ?? null) ? $data['events'] : []);
    state_set('cal_sync_status', json_encode(['at' => time(), 'ok' => true, 'events' => $n]));
    echo "Importati nella dashboard: $n eventi\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Importazione non riuscita: ' . $e->getMessage() . "\n");
    exit(1);
}
