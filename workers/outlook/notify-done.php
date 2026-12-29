<?php
declare(strict_types=1);
// Lanciato a fine installazione: ti scrive su Telegram e WhatsApp (solo a te) com'è andata.

$lib = is_file(__DIR__ . '/../../lib/db.php') ? __DIR__ . '/../../lib' : '/var/www/home/lib';
require $lib . '/db.php';

$st = json_decode(state_get('cal_sync_status', ''), true);
$text = !empty($st['ok'])
    ? '✅ Tutto fatto: calendario Outlook attivo (' . (int)$st['events'] . ' eventi), si aggiorna ogni 30 minuti. Lo trovi nella sezione Calendario.'
    : '⚠️ Calendario installato, ma la prima lettura di Outlook non è riuscita: ' . ($st['msg'] ?? 'nessun esito');

$to = [];
$owner = trim((string)env_get('TELEGRAM_OWNER_CHAT_ID', ''));
if ($owner !== '') {
    $to['telegram'] = $owner;
}
// Il tuo numero WhatsApp è quello collegato al server: ne leggo solo l'identificativo.
$creds = json_decode((string)@file_get_contents(env_get('WA_AUTH_DIR', '/var/lib/home/wa-auth') . '/creds.json'), true);
if (preg_match('/^(\d+)[:@]/', (string)($creds['me']['id'] ?? ''), $m)) {
    $to['whatsapp'] = $m[1] . '@s.whatsapp.net';
}
$ins = db()->prepare('INSERT INTO outbox (channel, chat_id, text, send_at, created_at) VALUES (?, ?, ?, ?, ?)');
foreach ($to as $channel => $chat) {
    $ins->execute([$channel, $chat, $text, time(), time()]);
}
echo $to ? 'Avviso messo in coda su: ' . implode(', ', array_keys($to)) . "\n" : "Nessun canale configurato per l'avviso\n";
