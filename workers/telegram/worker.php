<?php
declare(strict_types=1);

// Worker Telegram: long polling (getUpdates), salva i messaggi ricevuti in SQLite
// e invia i messaggi in coda (outbox) quando è il loro momento. Nessun IP pubblico richiesto.

require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/recurring.php';
require_once __DIR__ . '/../../lib/schedule_nl.php';
require_once __DIR__ . '/../../lib/favorites.php';
require_once __DIR__ . '/../../lib/assistant.php';

// Solo la tua chat può programmare messaggi dal bot (TELEGRAM_OWNER_CHAT_ID in /etc/home-dashboard/env).
$ownerChat = (string)(env_get('TELEGRAM_OWNER_CHAT_ID', '') ?? '');

$token = env_get('TELEGRAM_BOT_TOKEN', '') ?? '';
if ($token === '') {
    fwrite(STDERR, "TELEGRAM_BOT_TOKEN mancante in /etc/home-dashboard/env\n");
    exit(1);
}
$api = 'https://api.telegram.org/bot' . $token . '/';

function tg(string $api, string $method, array $params = []): mixed
{
    $ch = curl_init($api . $method);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($params),
        CURLOPT_TIMEOUT => 70,
    ]);
    $body = curl_exec($ch);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('curl: ' . $err);
    }
    curl_close($ch);
    $data = json_decode((string)$body, true);
    if (!is_array($data) || empty($data['ok'])) {
        throw new RuntimeException('Telegram: ' . ($data['description'] ?? 'risposta non valida'));
    }
    return $data['result'];
}

function log_line(string $msg): void
{
    fwrite(STDOUT, date('c') . ' ' . $msg . "\n");
}

$pdo = db();
$insMsg = $pdo->prepare('INSERT INTO messages (channel, direction, chat_id, sender, text, ts) VALUES (?, ?, ?, ?, ?, ?)');
// Rubrica automatica: ogni chat che scrive viene salvata come contatto (se non c'è già).
$insContact = $pdo->prepare('INSERT OR IGNORE INTO contacts (name, channel, address) VALUES (?, ?, ?)');

// Se era attivo un webhook, getUpdates non funziona: lo rimuovo.
try {
    tg($api, 'deleteWebhook', ['drop_pending_updates' => 'false']);
} catch (Throwable $e) {
    log_line('deleteWebhook: ' . $e->getMessage());
}

log_line('worker Telegram avviato');
$lastRecurring = 0;

while (true) {
    try {
        $offset = (int)state_get('tg_offset', '0');
        $updates = tg($api, 'getUpdates', [
            'offset' => $offset,
            'timeout' => 50,
            'allowed_updates' => json_encode(['message']),
        ]);

        foreach ($updates as $u) {
            $m = $u['message'] ?? null;
            if ($m !== null && isset($m['text'])) {
                $sender = $m['from']['username'] ?? ($m['from']['first_name'] ?? null);
                $chatId = (string)$m['chat']['id'];
                $insMsg->execute(['telegram', 'in', $chatId, $sender, $m['text'], (int)$m['date']]);
                $insContact->execute([$sender ?? $chatId, 'telegram', $chatId]);

                // Comandi in linguaggio naturale: solo dalla tua chat.
                if ($ownerChat !== '' && $chatId === $ownerChat) {
                    $said = trim((string)$m['text']);
                    $norm = mb_strtolower($said);
                    try {
                        // Prima i comandi dei preferiti, poi conferma, poi linguaggio naturale.
                        $reply = fav_handle_command($said);
                        if ($reply === null && in_array($norm, ['sì', 'si', 'sí', 'ok', 'conferma', 'va bene', 'yes', 'no', 'annulla', 'annullo', 'stop'], true)) {
                            // La conferma vale per la prima azione in attesa: assistente (task, eventi), poi invio messaggi.
                            $reply = assistant_confirm($norm);
                            if ($reply === null) {
                                $reply = nl_confirm($norm);
                                if ($reply !== null && in_array($norm, ['sì', 'si', 'sí', 'ok', 'conferma', 'va bene', 'yes'], true)) {
                                    agent_log('invio_messaggio', 'ask', 'fatto', mb_substr($reply, 0, 200), 'tu (conferma)');
                                }
                            }
                        }
                        $reply ??= assistant_handle($said);
                        $reply ??= nl_handle($said);
                    } catch (Throwable $e) {
                        $reply = 'Errore: ' . $e->getMessage();
                    }
                    if ($reply !== null) {
                        tg($api, 'sendMessage', ['chat_id' => $chatId, 'text' => $reply]);
                    }
                }
            }
            state_set('tg_offset', (string)($u['update_id'] + 1));
        }

        // Messaggi ricorrenti: controllo ogni 30 secondi.
        if (time() - $lastRecurring >= 30) {
            try {
                recurring_tick();
            } catch (Throwable $e) {
                log_line('ricorrenze: ' . $e->getMessage());
            }
            $lastRecurring = time();
        }

        // Invio messaggi programmati e dovuti.
        $due = $pdo->query("SELECT id, chat_id, text FROM outbox WHERE channel = 'telegram' AND status = 'pending' AND send_at <= " . time() . ' ORDER BY send_at LIMIT 20')->fetchAll();
        foreach ($due as $row) {
            try {
                tg($api, 'sendMessage', ['chat_id' => $row['chat_id'], 'text' => $row['text']]);
                $pdo->prepare("UPDATE outbox SET status = 'sent', error = NULL WHERE id = ?")->execute([$row['id']]);
                $insMsg->execute(['telegram', 'out', $row['chat_id'], null, $row['text'], time()]);
            } catch (Throwable $e) {
                $pdo->prepare("UPDATE outbox SET status = 'error', error = ? WHERE id = ?")->execute([$e->getMessage(), $row['id']]);
                log_line('invio fallito #' . $row['id'] . ': ' . $e->getMessage());
            }
        }
    } catch (Throwable $e) {
        log_line('errore: ' . $e->getMessage());
        sleep(5);
    }
}
