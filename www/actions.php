<?php
declare(strict_types=1);

// Azioni POST della dashboard: coda messaggi, annullamento, contatti, logout.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/bedrock.php';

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

// Normalizza un indirizzo: su WhatsApp un numero di telefono diventa @s.whatsapp.net.
function normalize_address(string $channel, string $address): string
{
    if ($channel === 'whatsapp' && $address !== '' && !str_contains($address, '@')) {
        return preg_replace('/\D+/', '', $address) . '@s.whatsapp.net';
    }
    return $address;
}

if ($action === 'queue') {
    $channel = ($_POST['channel'] ?? '') === 'whatsapp' ? 'whatsapp' : 'telegram';
    $chat = trim((string)($_POST['recipient'] ?? ''));
    $text = trim((string)($_POST['text'] ?? ''));
    $when = trim((string)($_POST['send_at'] ?? ''));

    // Se il destinatario è il nome di un contatto, canale e indirizzo vengono dalla rubrica.
    $st = $pdo->prepare('SELECT channel, address FROM contacts WHERE LOWER(name) = LOWER(?) ORDER BY id LIMIT 1');
    $st->execute([$chat]);
    if ($c = $st->fetch()) {
        $channel = $c['channel'];
        $chat = $c['address'];
    }
    $chat = normalize_address($channel, $chat);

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
        $back = (string)($_POST['back'] ?? '');
        if (str_starts_with($back, 'messages.php?')) {
            go($back); // risposta dalla chat: torna alla stessa conversazione
        }
        go('scheduled.php?ok=1');
    }
    go('compose.php?err=1');
}

if ($action === 'recurring_add') {
    require_once __DIR__ . '/../lib/recurring.php';
    [$channel, $chat] = array_pad(explode('|', (string)($_POST['recipient'] ?? ''), 2), 2, '');
    try {
        recurring_add([
            'channel' => $channel,
            'chat_id' => $chat,
            'text' => (string)($_POST['text'] ?? ''),
            'kind' => (string)($_POST['kind'] ?? ''),
            'every_days' => (int)($_POST['every_days'] ?? 1),
            'weekdays' => (array)($_POST['weekdays'] ?? []),
            'time_of_day' => (string)($_POST['time_of_day'] ?? ''),
        ]);
    } catch (InvalidArgumentException $e) {
        go('scheduled.php?err=' . urlencode($e->getMessage()));
    }
    go('scheduled.php?ok=1');
}

if ($action === 'recurring_toggle' || $action === 'recurring_delete') {
    require_once __DIR__ . '/../lib/recurring.php';
    recurring_schema();
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'recurring_delete') {
        $pdo->prepare('DELETE FROM recurring WHERE id = ?')->execute([$id]);
    } else {
        $pdo->prepare('UPDATE recurring SET active = 1 - active WHERE id = ?')->execute([$id]);
    }
    go('scheduled.php');
}

if ($action === 'cancel') {
    $st = $pdo->prepare("UPDATE outbox SET status = 'cancelled' WHERE id = ? AND status = 'pending'");
    $st->execute([(int)($_POST['id'] ?? 0)]);
    go('scheduled.php');
}

if ($action === 'contact_add') {
    $name = trim((string)($_POST['name'] ?? ''));
    $channel = ($_POST['channel'] ?? '') === 'whatsapp' ? 'whatsapp' : 'telegram';
    $address = normalize_address($channel, trim((string)($_POST['address'] ?? '')));

    // Telegram: chat_id numerico (negativo per i gruppi).
    $valid = $name !== '' && mb_strlen($name) <= 80 && $address !== '';
    if ($valid && $channel === 'telegram') {
        $valid = (bool)preg_match('/^-?\d+$/', $address);
    }
    // Da una chat: torna alla stessa conversazione (solo percorsi messages.php interni).
    $back = (string)($_POST['back'] ?? '');
    $fromChat = str_starts_with($back, 'messages.php?');
    if (!$valid) {
        go($fromChat ? $back : 'contacts.php?err=invalid');
    }

    try {
        $st = $pdo->prepare('INSERT INTO contacts (name, channel, address) VALUES (?, ?, ?)');
        $st->execute([$name, $channel, $address]);
    } catch (PDOException) {
        go($fromChat ? $back : 'contacts.php?err=dup');
    }
    go($fromChat ? $back : 'contacts.php?ok=1');
}

if ($action === 'contact_favorite' || $action === 'contact_nickname') {
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'contact_favorite') {
        $pdo->prepare('UPDATE contacts SET favorite = 1 - favorite WHERE id = ?')->execute([$id]);
    } else {
        $nick = mb_substr(trim((string)($_POST['nickname'] ?? '')), 0, 60);
        $pdo->prepare('UPDATE contacts SET nickname = ? WHERE id = ?')->execute([$nick, $id]);
    }
    go('contacts.php');
}

if ($action === 'contact_delete') {
    $st = $pdo->prepare('DELETE FROM contacts WHERE id = ?');
    $st->execute([(int)($_POST['id'] ?? 0)]);
    go('contacts.php');
}

if ($action === 'event_add') {
    $title = trim((string)($_POST['title'] ?? ''));
    $when = trim((string)($_POST['starts_at'] ?? ''));
    try {
        $ts = (new DateTimeImmutable($when, new DateTimeZone('Europe/Rome')))->getTimestamp();
    } catch (Exception) {
        $ts = 0;
    }
    if ($title !== '' && mb_strlen($title) <= 120 && $ts > 0) {
        $st = $pdo->prepare('INSERT INTO events (title, starts_at, created_at) VALUES (?, ?, ?)');
        $st->execute([$title, $ts, time()]);
    }
    go('index.php');
}

if ($action === 'event_delete') {
    $st = $pdo->prepare('DELETE FROM events WHERE id = ?');
    $st->execute([(int)($_POST['id'] ?? 0)]);
    go('index.php');
}

if ($action === 'briefing_save' || $action === 'briefing_test') {
    require_once __DIR__ . '/../lib/briefing.php';
    if ($action === 'briefing_save') {
        foreach (['morning', 'evening'] as $k) {
            $v = trim((string)($_POST[$k] ?? ''));
            state_set('briefing_' . $k, preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '');
        }
        $_SESSION['flash'] = ['ok' => true, 'msg' => 'Orari dei riepiloghi salvati.'];
    } else {
        $kind = ($_POST['kind'] ?? '') === 'evening' ? 'evening' : 'morning';
        $sent = briefing_send(briefing_build($kind));
        $_SESSION['flash'] = $sent
            ? ['ok' => true, 'msg' => 'Riepilogo messo in coda: arriva su Telegram entro pochi secondi.']
            : ['ok' => false, 'msg' => 'Non posso inviarlo: manca TELEGRAM_OWNER_CHAT_ID in /etc/home-dashboard/env.'];
    }
    go('settings.php#riepiloghi');
}

if ($action === 'bedrock_save') {
    $region = (string)($_POST['region'] ?? '');
    $model = trim((string)($_POST['model'] ?? ''));
    if (!array_key_exists($region, BEDROCK_REGIONS) || $model === '') {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'Scegli una regione e un modello.'];
        go('settings.php');
    }
    state_set('bedrock_region', $region);
    state_set('bedrock_model', $model);
    $_SESSION['flash'] = ['ok' => true, 'msg' => 'Impostazioni salvate.'];
    go('settings.php');
}

if ($action === 'bedrock_test') {
    $region = (string)($_POST['region'] ?? '');
    $model = trim((string)($_POST['model'] ?? ''));
    $prompt = trim((string)($_POST['prompt'] ?? ''));
    try {
        $r = bedrock_converse($region, $model, mb_substr($prompt, 0, 200));
        if ($r['text'] === '') {
            $_SESSION['flash'] = ['ok' => false, 'msg' => 'Risposta vuota dal modello ' . $model . ' (motivo: ' . ($r['stop'] ?: 'sconosciuto') . ', token in uscita: ' . $r['out_tokens'] . '). Prova un altro modello.'];
        } else {
            $_SESSION['flash'] = ['ok' => true, 'msg' => 'Risposta: “' . $r['text'] . '” (' . $r['ms'] . ' ms, ' . $region . ', ' . $model . ')'];
        }
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'Test fallito: ' . $e->getMessage()];
    }
    go('settings.php');
}

// Test Postmark: manda una email di prova all'indirizzo indicato, solo su richiesta esplicita.
if ($action === 'postmark_test') {
    require_once __DIR__ . '/../lib/postmark.php';
    $to = trim((string)($_POST['to'] ?? ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => 'Indirizzo email non valido.'];
    } else {
        try {
            postmark_send($to, 'Prova Postmark dalla Home', "Questa è una prova di invio dalla dashboard della Home.\n\nSe la ricevi, Postmark è configurato correttamente.");
            $_SESSION['flash'] = ['ok' => true, 'msg' => 'Email di prova inviata a ' . $to . '.'];
        } catch (Throwable $e) {
            $_SESSION['flash'] = ['ok' => false, 'msg' => $e->getMessage()];
        }
    }
    go('settings.php#postmark');
}

go('index.php');
