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

    // Se il destinatario è un nome (anche parziale o con un refuso), canale e indirizzo vengono dalla rubrica.
    // Un numero o un identificatore si usa così com'è.
    $looksLikeId = (bool)preg_match('/\d{5,}|@/', $chat);
    if (!$looksLikeId && $chat !== '') {
        require_once __DIR__ . '/../lib/names.php';
        $r = names_resolve($chat);
        if (isset($r['unique'])) {
            $channel = $r['unique']['channel'];
            $chat = $r['unique']['address'];
        } elseif (isset($r['candidates'])) {
            go('compose.php?amb=1&r=' . urlencode((string)($_POST['recipient'] ?? '')));
        } else {
            go('compose.php?nf=1&r=' . urlencode((string)($_POST['recipient'] ?? '')));
        }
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
    go('agenda.php');
}

if ($action === 'event_delete') {
    $st = $pdo->prepare('DELETE FROM events WHERE id = ?');
    $st->execute([(int)($_POST['id'] ?? 0)]);
    go('agenda.php');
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

if (str_starts_with($action, 'agent_')) {
    require_once __DIR__ . '/../lib/agent.php';
    $ok = true;
    $msg = 'Salvato.';
    if ($action === 'agent_save') {
        foreach (array_keys(AGENT_RULES) as $rule) {
            agent_rule_set($rule, isset($_POST['rule'][$rule]));
        }
        state_set('agent_event_lead', (string)max(1, min(240, (int)($_POST['lead'] ?? 15))));
        $from = trim((string)($_POST['quiet_from'] ?? ''));
        $to = trim((string)($_POST['quiet_to'] ?? ''));
        $okTime = fn($t) => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
        state_set('agent_quiet', $okTime($from) && $okTime($to) ? $from . '-' . $to : '');
        agent_log('regole', 'notify', 'fatto', 'Regole dell\'agente aggiornate', 'tu');
        $msg = 'Regole salvate.';
    } elseif ($action === 'agent_memory_add') {
        try {
            $kind = ($_POST['kind'] ?? '') === 'vip' ? 'vip' : 'fact';
            agent_remember($kind, (string)($_POST['text'] ?? ''));
            agent_log('memoria', 'notify', 'fatto', 'Ricordato: ' . mb_substr((string)$_POST['text'], 0, 100), 'tu');
            $msg = 'Ricordato.';
        } catch (Throwable $e) {
            $ok = false;
            $msg = $e->getMessage();
        }
    } elseif ($action === 'agent_memory_delete') {
        agent_forget((int)($_POST['id'] ?? 0));
        agent_log('memoria', 'notify', 'fatto', 'Voce di memoria rimossa', 'tu');
        $msg = 'Dimenticato.';
    } elseif ($action === 'agent_heal_pause') {
        $pause = ($_POST['mode'] ?? '') === 'pause';
        state_set('heal_pause_until', $pause ? (string)(time() + 3600) : '0');
        agent_log('riparazione', 'notify', 'fatto', $pause ? 'Auto-riparazione in pausa per 1 ora' : 'Auto-riparazione ripresa', 'tu');
        $msg = $pause ? 'Auto-riparazione in pausa per 1 ora.' : 'Auto-riparazione ripresa.';
    }
    $_SESSION['flash'] = ['ok' => $ok, 'msg' => $msg];
    go('agent.php');
}

if ($action === 'calendar_token') {
    $token = bin2hex(random_bytes(24));
    state_set('cal_feed_hash', hash('sha256', $token)); // conservo solo l'impronta
    $_SESSION['flash'] = ['ok' => true, 'msg' => 'Codice per il Mac (lo vedi solo ora): ' . $token];
    go('calendar.php');
}

if ($action === 'calendar_prefs') {
    $llm = (string)($_POST['llm'] ?? 'local');
    state_set('cal_important', mb_substr(trim((string)($_POST['important'] ?? '')), 0, 1000));
    state_set('cal_llm', in_array($llm, ['local', 'bedrock', 'off'], true) ? $llm : 'local');
    $_SESSION['flash'] = ['ok' => true, 'msg' => 'Preferenze salvate.'];
    go('calendar.php');
}

if (in_array($action, ['ics_sync_save', 'ics_sync_now', 'ics_sync_off'], true)) {
    require_once __DIR__ . '/../lib/ics_sync.php';
    require_once __DIR__ . '/../lib/agent.php';
    try {
        if ($action === 'ics_sync_off') {
            state_set('ics_sync_url', '');
            state_set('ics_sync_status', '');
            $_SESSION['flash'] = ['ok' => true, 'msg' => 'Sincronizzazione disattivata. Gli eventi già sincronizzati restano finché non li rimuovi.'];
        } else {
            if ($action === 'ics_sync_save') {
                state_set('ics_sync_url', ics_sync_normalize((string)($_POST['url'] ?? '')));
                agent_log('calendario', 'ask', 'fatto', 'Sincronizzazione calendario attivata', 'tu');
            }
            $r = ics_sync_run();
            $_SESSION['flash'] = ['ok' => true, 'msg' => 'Sincronizzati ' . $r['events'] . ' eventi' . ($r['events'] > 0 ? ' fino al ' . date('d/m/Y', $r['to']) : '') . '. Si aggiorna da solo ogni 30 minuti.'];
        }
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => $e->getMessage()];
    }
    go('agenda.php');
}

if ($action === 'ics_import' || $action === 'ics_clear') {
    require_once __DIR__ . '/../lib/ics.php';
    require_once __DIR__ . '/../lib/agent.php';
    try {
        if ($action === 'ics_clear') {
            $n = ics_clear_imported();
            agent_log('calendario', 'ask', 'fatto', "Rimossi $n eventi importati", 'tu');
            $_SESSION['flash'] = ['ok' => true, 'msg' => "Rimossi $n eventi importati."];
        } else {
            $f = $_FILES['ics'] ?? null;
            if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) {
                throw new RuntimeException('Caricamento non riuscito: scegli un file .ics (massimo circa 1 MB).');
            }
            $raw = (string)file_get_contents((string)$f['tmp_name']);
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw); // BOM
            if (!mb_check_encoding($raw, 'UTF-8')) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
            }
            $r = ics_import($raw);
            agent_log('calendario', 'ask', 'fatto', 'Importati ' . $r['events'] . ' eventi da file .ics', 'tu');
            $_SESSION['flash'] = ['ok' => true, 'msg' => 'Importati ' . $r['events'] . ' eventi'
                . ($r['events'] > 0 ? ' dal ' . date('d/m', $r['from']) . ' al ' . date('d/m/Y', $r['to']) : '')
                . ($r['skipped'] > 0 ? ' (' . $r['skipped'] . ' annullati saltati)' : '') . '.'];
        }
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['ok' => false, 'msg' => $e->getMessage()];
    }
    go('agenda.php');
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
