<?php
declare(strict_types=1);

// Iniziativa dell'agente: controlla ogni 30 secondi eventi, messaggi nuovi e mail urgenti e ti avvisa su Telegram.
// Solo avvisi (livello «notify»): non modifica niente e non invia messaggi a nessun altro.
// Gli avvisi non urgenti rispettano ore di silenzio e limite orario (vedi agent_notify).

require_once __DIR__ . '/agent.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/calendar.php';

function agent_tick(): void
{
    static $last = 0;
    if (time() - $last < 30) {
        return;
    }
    $last = time();
    if (agent_rule_on('event_reminder')) {
        agent_rule_events();
    }
    if (agent_rule_on('fav_message')) {
        agent_rule_messages();
    }
    if (agent_rule_on('mail_high')) {
        agent_rule_mail();
    }
}

// Avvisa N minuti prima di un evento (N in state agent_event_lead, di norma 15).
function agent_rule_events(): void
{
    $lead = max(1, min(240, (int)state_get('agent_event_lead', '15')));
    $now = time();
    $done = json_decode(state_get('agent_ev_notified', '[]'), true);
    $done = array_values(array_filter(is_array($done) ? $done : [], fn($x) => (int)($x['at'] ?? 0) > $now - 86400));
    $keys = array_column($done, 'key');
    foreach (cal_events($now + 1, $now + $lead * 60 + 1) as $e) {
        // La sincronizzazione ricrea gli eventi (cambia l'id): riconosco l'appuntamento da orario e titolo.
        $key = md5($e['starts_at'] . '|' . $e['title']);
        if ($e['all_day'] || $e['free'] || in_array($key, $keys, true)) {
            continue;
        }
        $min = max(1, (int)ceil(((int)$e['starts_at'] - $now) / 60));
        $mark = ($e['level'] === 'alta' ? '★ ' : '') . ($e['teams'] ? '💻 Teams · ' : '');
        if (agent_notify('⏰ Tra ' . $min . ' min (' . date('H:i', (int)$e['starts_at']) . '): ' . $mark . $e['title'])) {
            $done[] = ['key' => $key, 'at' => $now];
            $keys[] = $key;
            agent_log('promemoria_evento', 'notify', 'fatto', 'Promemoria: ' . $e['title']);
        }
    }
    state_set('agent_ev_notified', json_encode($done));
}

// Avvisa dei messaggi nuovi dei preferiti e delle persone importanti. Di norma senza testo.
function agent_rule_messages(): void
{
    $pdo = db();
    $seen = (int)state_get('agent_msg_seen', '-1');
    if ($seen < 0) { // prima esecuzione: parto da adesso, niente raffica sui vecchi messaggi
        state_set('agent_msg_seen', (string)(int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM messages')->fetchColumn());
        return;
    }
    $owner = agent_owner();
    $st = $pdo->prepare("SELECT id, channel, chat_id, sender, text FROM messages WHERE id > ? AND direction = 'in' ORDER BY id LIMIT 100");
    $st->execute([$seen]);
    $rows = $st->fetchAll();
    if (!$rows) {
        return;
    }
    $vips = agent_vips();
    $withText = agent_rule_on('msg_text');
    $groups = [];
    foreach ($rows as $r) {
        if ($owner !== '' && $r['chat_id'] === $owner) {
            continue; // sei tu che scrivi al bot
        }
        $groups[$r['channel'] . '|' . $r['chat_id']][] = $r;
    }
    $maxProcessed = $seen;
    $byMaxId = [];
    foreach ($groups as $key => $msgs) {
        $byMaxId[$key] = end($msgs)['id'];
    }
    asort($byMaxId);
    foreach (array_keys($byMaxId) as $key) {
        $msgs = $groups[$key];
        [$channel, $chatId] = explode('|', $key, 2);
        $c = $pdo->prepare('SELECT name, nickname, favorite FROM contacts WHERE channel = ? AND address = ?');
        $c->execute([$channel, $chatId]);
        $contact = $c->fetch();
        $name = $contact ? $contact['name'] : ($msgs[0]['sender'] ?: $chatId);
        $important = $contact && (int)$contact['favorite'] === 1;
        if (!$important) {
            foreach ($vips as $v) {
                if ($v !== '' && (mb_stripos((string)$name, $v) !== false || ($contact && mb_stripos((string)$contact['nickname'], $v) !== false))) {
                    $important = true;
                    break;
                }
            }
        }
        if ($important) {
            $n = count($msgs);
            $text = '💬 ' . ($n > 1 ? "$n nuovi messaggi" : 'Nuovo messaggio') . " da $name ($channel)";
            if ($withText) {
                $text .= ': ' . mb_substr((string)end($msgs)['text'], 0, 120);
            }
            if (!agent_notify($text)) {
                break; // silenzio o limite orario: riprovo al prossimo giro senza perdere questi
            }
            agent_log('avviso_messaggio', 'notify', 'fatto', "Avviso: $n messaggi da $name ($channel)");
        }
        $maxProcessed = max($maxProcessed, (int)$byMaxId[$key]);
    }
    // Avanzo fino all'ultimo messaggio gestito; se ho interrotto per silenzio, i restanti restano da fare.
    $stopped = isset($key) && $maxProcessed < (int)end($byMaxId);
    state_set('agent_msg_seen', (string)($stopped ? $maxProcessed : (int)end($rows)['id']));
}

// Avvisa delle mail ad alta priorità comparse dopo l'ultimo controllo (solo motivo, mai il corpo).
function agent_rule_mail(): void
{
    mail_prio_schema();
    $seen = (int)state_get('agent_mail_seen', '0');
    if ($seen === 0) {
        state_set('agent_mail_seen', (string)time());
        return;
    }
    $st = db()->prepare("SELECT reason, updated_at FROM mail_prio WHERE priority = 'high' AND updated_at > ? ORDER BY updated_at LIMIT 5");
    $st->execute([$seen]);
    $rows = $st->fetchAll();
    if (!$rows) {
        return;
    }
    $reasons = array_filter(array_map(fn($r) => (string)$r['reason'], $rows));
    $text = '📧 ' . (count($rows) > 1 ? count($rows) . ' nuove mail urgenti' : 'Nuova mail urgente') . ($reasons ? ': ' . implode('; ', array_slice($reasons, 0, 3)) : '');
    if (agent_notify($text)) {
        state_set('agent_mail_seen', (string)(int)end($rows)['updated_at']);
        agent_log('avviso_mail', 'notify', 'fatto', 'Avviso: ' . count($rows) . ' mail urgenti');
    }
}
