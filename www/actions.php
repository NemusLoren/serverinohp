<?php
declare(strict_types=1);

// Azioni POST della dashboard: coda messaggi, annullamento, logout.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';

bootstrap_session();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('index.php');
}
require_login();
check_csrf();

$pdo = db();
$action = (string)($_POST['action'] ?? '');

if ($action === 'logout') {
    session_destroy();
    go('login.php');
}

if ($action === 'queue') {
    $channel = ($_POST['channel'] ?? '') === 'whatsapp' ? 'whatsapp' : 'telegram';
    $chat = trim((string)($_POST['chat_id'] ?? ''));
    $text = trim((string)($_POST['text'] ?? ''));
    $when = trim((string)($_POST['send_at'] ?? ''));

    // WhatsApp: accetto anche solo il numero e lo trasformo in JID.
    if ($channel === 'whatsapp' && $chat !== '' && !str_contains($chat, '@')) {
        $chat = preg_replace('/\D+/', '', $chat) . '@s.whatsapp.net';
    }

    $ok = $chat !== '' && $text !== '' && mb_strlen($text) <= 4000;
    $sendAt = time();
    if ($ok && $when !== '') {
        try {
            $sendAt = (new DateTimeImmutable($when, new DateTimeZone('Europe/Rome')))->getTimestamp();
        } catch (Exception) {
            $ok = false;
        }
    }

    if ($ok) {
        $st = $pdo->prepare('INSERT INTO outbox (channel, chat_id, text, send_at, created_at) VALUES (?, ?, ?, ?, ?)');
        $st->execute([$channel, $chat, $text, $sendAt, time()]);
        go('scheduled.php?ok=1');
    }
    go('compose.php?err=1');
}

if ($action === 'cancel') {
    $st = $pdo->prepare("UPDATE outbox SET status = 'cancelled' WHERE id = ? AND status = 'pending'");
    $st->execute([(int)($_POST['id'] ?? 0)]);
    go('scheduled.php');
}

go('index.php');
