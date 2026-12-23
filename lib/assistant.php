<?php
declare(strict_types=1);

// Assistente Telegram (solo dalla tua chat). Comandi in italiano, riconosciuti con regole semplici e prevedibili:
// niente modello che "interpreta" le azioni che modificano qualcosa.
//  - Lettura (subito): agenda, task, posta urgente, stato, cerca, riepilogo.
//  - Scrittura (con conferma «sì»/«no»): nuovo task, nuovo evento.
// Se il testo non è un comando noto ritorna null: allora decide il flusso già esistente (invio messaggi programmati).

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/todo_data.php';
require_once __DIR__ . '/briefing.php';
require_once __DIR__ . '/search.php';
require_once __DIR__ . '/agent.php';
require_once __DIR__ . '/schedule_nl.php';

const ASSISTANT_PENDING_TTL = 600;

function assistant_help(): string
{
    return "Cosa posso fare:\n"
        . "• agenda, oggi, domani, agenda venerdì\n"
        . "• task: i task aperti\n"
        . "• task: comprare il pane domani urgente (aggiunge, dopo la tua conferma)\n"
        . "• evento: dentista domani alle 15 (aggiunge, dopo la tua conferma)\n"
        . "• posta: le mail urgenti già classificate\n"
        . "• cerca <testo>: task, contatti, messaggi, eventi\n"
        . "• stato: come sta il server\n"
        . "• riepilogo / riepilogo sera\n"
        . "• ricorda <frase>, cosa ricordi, dimentica <numero>\n"
        . "• importante <nome> / non importante <nome>: ti avviso quando scrive\n"
        . "• registro: le ultime azioni che ho fatto da solo\n"
        . "• pausa riparazioni / riprendi riparazioni\n"
        . "Per inviare un messaggio scrivimi cosa e a chi, come prima.";
}

// Data da frasi semplici: oggi, domani, dopodomani, giorno della settimana, gg/mm(/aaaa).
function assistant_date(string $text): ?array
{
    $tz = new DateTimeZone('Europe/Rome');
    $today = new DateTimeImmutable('today', $tz);
    $t = mb_strtolower($text);
    if (preg_match('/\bdopodomani\b/u', $t, $m)) {
        return ['date' => $today->modify('+2 day')->format('Y-m-d'), 'match' => $m[0]];
    }
    if (preg_match('/\bdomani\b/u', $t, $m)) {
        return ['date' => $today->modify('+1 day')->format('Y-m-d'), 'match' => $m[0]];
    }
    if (preg_match('/\boggi\b/u', $t, $m)) {
        return ['date' => $today->format('Y-m-d'), 'match' => $m[0]];
    }
    $days = ['lunedì' => 1, 'lunedi' => 1, 'martedì' => 2, 'martedi' => 2, 'mercoledì' => 3, 'mercoledi' => 3,
        'giovedì' => 4, 'giovedi' => 4, 'venerdì' => 5, 'venerdi' => 5, 'sabato' => 6, 'domenica' => 7];
    if (preg_match('/\b(?:(?:il|per|di)\s+)?(?:prossimo\s+)?(lunedì|lunedi|martedì|martedi|mercoledì|mercoledi|giovedì|giovedi|venerdì|venerdi|sabato|domenica)\b/u', $t, $m)) {
        $diff = ($days[$m[1]] - (int)$today->format('N') + 7) % 7;
        $diff = $diff === 0 ? 7 : $diff;
        return ['date' => $today->modify("+$diff day")->format('Y-m-d'), 'match' => $m[0]];
    }
    if (preg_match('/\b(?:il\s+)?(\d{1,2})[\/.](\d{1,2})(?:[\/.](\d{2,4}))?\b/u', $t, $m)) {
        $y = isset($m[3]) ? (int)$m[3] : (int)$today->format('Y');
        $y = $y < 100 ? 2000 + $y : $y;
        if (checkdate((int)$m[2], (int)$m[1], $y)) {
            $d = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, (int)$m[2], (int)$m[1]), $tz);
            if (!isset($m[3]) && $d < $today) {
                $d = $d->modify('+1 year');
            }
            return ['date' => $d->format('Y-m-d'), 'match' => $m[0]];
        }
    }
    return null;
}

// Ora da frasi come «alle 15», «alle 15:30», «ore 9.30». Ritorna ['h','m','match'] o null.
function assistant_time(string $text): ?array
{
    if (preg_match('/\b(?:alle|ore|h)\s+(\d{1,2})(?:[:.](\d{2}))?\b/iu', $text, $m)) {
        $h = (int)$m[1];
        $min = (int)($m[2] ?? 0);
        if ($h <= 23 && $min <= 59) {
            return ['h' => $h, 'm' => $min, 'match' => $m[0]];
        }
    }
    return null;
}

function assistant_clean_title(string $s): string
{
    $s = trim((string)preg_replace('/\s+/u', ' ', $s));
    $s = trim((string)preg_replace('/^(?:di|per|da)\s+/iu', '', trim($s, " \t\n\r:-,.")));
    return trim($s, " \t\n\r:-,.");
}

function assistant_day_text(string $date): string
{
    $ts = strtotime($date . ' 12:00');
    return BRIEFING_DAYS[(int)date('w', $ts)] . ' ' . date('d/m', $ts);
}

// Agenda di un giorno: eventi e task in scadenza.
function assistant_agenda(string $date): string
{
    $start = strtotime($date . ' 00:00');
    $lines = ['📅 ' . ucfirst(assistant_day_text($date))];
    $ev = briefing_events($start, $start + 86400);
    foreach ($ev as $e) {
        $lines[] = '• ' . briefing_event_line($e);
    }
    if (!$ev) {
        $lines[] = '• nessun evento';
    }
    $due = [];
    foreach (todo_open_tasks(todo_load()) as $t) {
        if (($t['dueDate'] ?? '') === $date) {
            $due[] = (string)$t['title'];
        }
    }
    if ($date === date('Y-m-d')) {
        $due = array_merge(briefing_tasks($date)['overdue'], $due);
    }
    if ($due) {
        $lines[] = '✅ Task: ' . briefing_list($due, 8);
    }
    return implode("\n", $lines);
}

function assistant_tasks(): string
{
    $open = todo_open_tasks(todo_load());
    if (!$open) {
        return '✅ Nessun task aperto.';
    }
    usort($open, function ($a, $b) {
        $da = (string)($a['dueDate'] ?? '') ?: '9999';
        $db = (string)($b['dueDate'] ?? '') ?: '9999';
        return [$da, $a['priority'] === 'high' ? 0 : 1] <=> [$db, $b['priority'] === 'high' ? 0 : 1];
    });
    $lines = ['✅ Task aperti (' . count($open) . ')'];
    foreach (array_slice($open, 0, 10) as $t) {
        $due = !empty($t['dueDate']) ? ' — ' . date('d/m', (int)strtotime((string)$t['dueDate'])) : '';
        $lines[] = '• ' . ($t['priority'] === 'high' ? '❗' : '') . $t['title'] . $due;
    }
    if (count($open) > 10) {
        $lines[] = '… e altri ' . (count($open) - 10);
    }
    return implode("\n", $lines);
}

function assistant_mail(): string
{
    $mail = array_filter(briefing_mail_high());
    if (!$mail) {
        return '📧 Nessuna mail urgente tra quelle già classificate. Apri Posta → Priorità AI per aggiornare.';
    }
    return "📧 Mail urgenti (" . count($mail) . ")\n• " . implode("\n• ", array_slice($mail, 0, 8));
}

function assistant_status(): string
{
    $st = json_decode(state_get('status_last', ''), true);
    $lines = ['🖥 Server: ' . briefing_server_line()];
    if (is_array($st)) {
        $bits = [];
        if (isset($st['power']['battery_pct'])) $bits[] = 'batteria ' . $st['power']['battery_pct'] . '%' . (($st['power']['ac'] ?? false) ? ' (alimentatore)' : '');
        if (isset($st['cpu']['total'])) $bits[] = 'CPU ' . $st['cpu']['total'] . '%';
        if (isset($st['disk']['used_pct'])) $bits[] = 'disco ' . $st['disk']['used_pct'] . '%';
        if (isset($st['temps']['max'])) $bits[] = $st['temps']['max'] . '°C';
        if ($bits) $lines[] = implode(' · ', $bits);
    }
    return implode("\n", $lines);
}

function assistant_search_text(string $q): string
{
    $r = search_all($q, 4);
    $names = ['tasks' => '✅ Task', 'contacts' => '👤 Contatti', 'messages' => '💬 Messaggi', 'events' => '📅 Eventi', 'scheduled' => '📤 Programmati'];
    $lines = [];
    foreach ($names as $k => $label) {
        if (!$r[$k]) continue;
        $lines[] = $label;
        foreach ($r[$k] as $it) {
            $lines[] = '• ' . $it['title'] . ($it['meta'] !== '' ? ' (' . $it['meta'] . ')' : '');
        }
    }
    return $lines ? implode("\n", $lines) : "Non trovo niente per «{$q}». La posta si cerca dalla pagina Cerca.";
}

function assistant_set_pending(array $p, string $summary): string
{
    $p['exp'] = time() + ASSISTANT_PENDING_TTL;
    state_set('as_pending', json_encode($p, JSON_UNESCAPED_UNICODE));
    return $summary . "\nConfermi? Rispondi «sì» o «no».";
}

function assistant_prepare_task(string $rest): string
{
    $prio = 'medium';
    if (preg_match('/\b(urgente|importante|alta priorità|priorità alta)\b/iu', $rest)) {
        $prio = 'high';
        $rest = (string)preg_replace('/\b(urgente|importante|alta priorità|priorità alta)\b/iu', '', $rest);
    } elseif (preg_match('/\b(bassa priorità|priorità bassa|non urgente|quando puoi)\b/iu', $rest)) {
        $prio = 'low';
        $rest = (string)preg_replace('/\b(bassa priorità|priorità bassa|non urgente|quando puoi)\b/iu', '', $rest);
    }
    $due = '';
    $d = assistant_date($rest);
    if ($d) {
        $due = $d['date'];
        $rest = (string)preg_replace('/\b(?:per|entro|il)?\s*' . preg_quote($d['match'], '/') . '/iu', ' ', $rest, 1);
    }
    $title = assistant_clean_title($rest);
    if ($title === '') {
        return 'Che titolo ha il task? Esempio: «task: comprare il pane domani».';
    }
    $list = todo_pick_list(todo_load());
    $labels = ['low' => 'bassa', 'medium' => 'media', 'high' => 'alta'];
    return assistant_set_pending(
        ['type' => 'task', 'title' => $title, 'due' => $due, 'priority' => $prio],
        "Aggiungo il task «{$title}»" . ($due !== '' ? ' con scadenza ' . assistant_day_text($due) : '') . ", priorità {$labels[$prio]}"
        . ($list ? ' nella lista «' . $list['name'] . '».' : '.')
    );
}

function assistant_prepare_event(string $rest): string
{
    $tm = assistant_time($rest);
    if (!$tm) {
        return 'A che ora? Riscrivilo con l\'ora, ad esempio «evento: dentista domani alle 15».';
    }
    $rest = (string)preg_replace('/' . preg_quote($tm['match'], '/') . '/iu', ' ', $rest, 1);
    $d = assistant_date($rest);
    $date = date('Y-m-d');
    if ($d) {
        $date = $d['date'];
        $rest = (string)preg_replace('/\b(?:per|il)?\s*' . preg_quote($d['match'], '/') . '/iu', ' ', $rest, 1);
    }
    $ts = strtotime(sprintf('%s %02d:%02d', $date, $tm['h'], $tm['m']));
    if (!$d && $ts <= time()) {
        $ts += 86400; // «alle 9» già passate oggi: vale domani
    }
    $title = assistant_clean_title($rest);
    if ($title === '') {
        return 'Come si chiama l\'evento? Esempio: «evento: dentista domani alle 15».';
    }
    return assistant_set_pending(
        ['type' => 'event', 'title' => $title, 'ts' => $ts],
        "Aggiungo l'evento «{$title}» " . assistant_day_text(date('Y-m-d', $ts)) . ' alle ' . date('H:i', $ts) . '.'
    );
}

// Esegue o annulla l'azione in attesa. Null se non c'è niente da confermare (allora risponde l'altro flusso).
function assistant_confirm(string $answer): ?string
{
    $raw = state_get('as_pending', '');
    if ($raw === '') {
        return null;
    }
    $p = json_decode($raw, true);
    if (!is_array($p) || (int)($p['exp'] ?? 0) < time()) {
        state_set('as_pending', '');
        return null;
    }
    $a = rtrim(mb_strtolower(trim($answer)), '!. ');
    if (in_array($a, ['no', 'annulla', 'annullo', 'stop'], true)) {
        state_set('as_pending', '');
        agent_log('conferma', 'ask', 'rifiutato', 'Azione annullata da te: ' . (string)($p['title'] ?? ''), 'tu');
        return 'Annullato, non ho cambiato niente.';
    }
    if (!in_array($a, ['sì', 'si', 'sí', 'ok', 'conferma', 'va bene', 'yes'], true)) {
        return null;
    }
    state_set('as_pending', '');
    if (($p['type'] ?? '') === 'task') {
        $r = todo_add_task((string)$p['title'], (string)($p['due'] ?? ''), (string)($p['priority'] ?? 'medium'));
        agent_log('nuovo_task', 'ask', 'fatto', 'Task aggiunto: ' . $p['title'], 'tu (conferma)');
        return 'Fatto: task aggiunto in «' . $r['list'] . '». Lo trovi nella pagina Todo.';
    }
    if (($p['type'] ?? '') === 'event') {
        db()->prepare('INSERT INTO events (title, starts_at, created_at) VALUES (?, ?, ?)')
            ->execute([(string)$p['title'], (int)$p['ts'], time()]);
        agent_log('nuovo_evento', 'ask', 'fatto', 'Evento aggiunto: ' . $p['title'], 'tu (conferma)');
        return 'Fatto: evento aggiunto.';
    }
    return null;
}

// Riconosce i comandi. Ritorna la risposta, oppure null se non è un comando dell'assistente.
function assistant_handle(string $text): ?string
{
    $t = trim($text);
    $n = rtrim(mb_strtolower($t), '?!. ');
    if ($n === '') {
        return null;
    }
    // Risposta «1», «2»… a una domanda «quale contatto intendi?»: riprendo il comando di prima con la scelta.
    if (preg_match('/^[1-5]$/', $n)) {
        $pick = json_decode(state_get('as_pick', ''), true);
        if (is_array($pick) && (int)($pick['exp'] ?? 0) > time() && isset($pick['options'][(int)$n - 1])) {
            $c = $pick['options'][(int)$n - 1];
            state_set('as_pick', '');
            state_set('nl_force', json_encode(['q' => names_norm((string)$pick['query']), 'channel' => $c['channel'], 'address' => $c['address'], 'name' => $c['name'], 'exp' => time() + 120], JSON_UNESCAPED_UNICODE));
            return nl_handle((string)$pick['text']);
        }
    }
    if (in_array($n, ['aiuto', 'help', 'comandi', 'cosa sai fare', '/help', '/start'], true)) {
        return assistant_help();
    }
    if (in_array($n, ['stato', 'server', 'stato server', 'come sta il server'], true)) {
        return assistant_status();
    }
    if (in_array($n, ['task', 'tasks', 'todo', 'da fare', 'cose da fare', 'i miei task'], true)) {
        return assistant_tasks();
    }
    if (in_array($n, ['mail', 'posta', 'email', 'mail urgenti'], true)) {
        return assistant_mail();
    }
    if (preg_match('/^(riepilogo|briefing)(?:\s+(sera|serale))?$/u', $n, $m)) {
        return briefing_build(!empty($m[2]) ? 'evening' : 'morning');
    }
    // Agenda: «agenda», «giornata di venerdì», «cosa ho da fare domani», «quali eventi ho»…
    // Le frasi che chiedono di inviare un messaggio restano al flusso nl_handle.
    if (!preg_match('/\b(messaggio|messaggi|mail|e-?mail|posta|whatsapp|telegram|sms)\b/iu', $n)) {
        $agenda_rest = null;
        if (preg_match('/^(?:agenda|giornata|programma|impegni)\b\s*(.*)$/iu', $n, $m)) {
            $agenda_rest = (string)($m[1] ?? '');
        } elseif (preg_match('/^(?:cosa\s+ho|che\s+giornata|quali\s+eventi\s+ho|ho\s+da\s+fare|dimmi\s+cosa\s+ho|hai\s+da\s+fare|che\s+cose\s+ho)\b\s*(.*)$/iu', $n, $m)) {
            $agenda_rest = (string)($m[1] ?? '');
        } elseif (preg_match('/^(?:quest[oa]\s+|prossim[oa]\s+)?(?:il\s+)?(oggi|domani|dopodomani)\b/iu', $n)) {
            $agenda_rest = '';
        }
        if ($agenda_rest !== null) {
            $d = $agenda_rest !== '' ? assistant_date($agenda_rest) : null;
            return assistant_agenda($d['date'] ?? date('Y-m-d'));
        }
    }
    if (preg_match('/^ricorda(?:\s+che)?\s+(.+)$/iu', $t, $m)) {
        $id = agent_remember('fact', $m[1]);
        agent_log('memoria', 'notify', 'fatto', 'Ricordato: ' . $m[1], 'tu');
        return "Ricordato (n. $id). Con «cosa ricordi» li vedi tutti, con «dimentica {$id}» lo tolgo.";
    }
    if (in_array($n, ['cosa ricordi', 'memoria', 'cosa sai di me', 'che cosa ricordi'], true)) {
        $mem = agent_memories();
        if (!$mem) {
            return 'Per ora non ricordo niente. Scrivi «ricorda Ste è mio fratello» per insegnarmi qualcosa.';
        }
        $lines = ['🧠 Ricordo:'];
        foreach ($mem as $x) {
            $lines[] = '• ' . $x['id'] . '. ' . ($x['kind'] === 'vip' ? 'persona importante: ' : '') . $x['text'];
        }
        return implode("\n", $lines);
    }
    if (preg_match('/^dimentica\s+(?:n\.?\s*)?(\d+)$/u', $n, $m)) {
        $ok = agent_forget((int)$m[1]);
        if ($ok) {
            agent_log('memoria', 'notify', 'fatto', 'Dimenticato n. ' . $m[1], 'tu');
        }
        return $ok ? 'Fatto, l\'ho dimenticato.' : 'Non trovo quel numero. Scrivi «cosa ricordi».';
    }
    if (preg_match('/^non importante\s+(.+)$/iu', $t, $m)) {
        $ok = agent_forget_vip($m[1]);
        return $ok ? "Ok, {$m[1]} non è più tra le persone importanti." : "Non avevo {$m[1]} tra le persone importanti.";
    }
    if (preg_match('/^importante\s+(.+)$/iu', $t, $m)) {
        agent_remember('vip', $m[1]);
        agent_log('memoria', 'notify', 'fatto', 'Persona importante: ' . $m[1], 'tu');
        return "Ok, ti avviso quando scrive {$m[1]} (se è tra i tuoi contatti).";
    }
    if (in_array($n, ['registro', 'cosa hai fatto', 'log', 'azioni'], true)) {
        $rows = agent_log_recent(8);
        if (!$rows) {
            return 'Il registro è vuoto: finora non ho fatto niente da solo.';
        }
        $lines = ['📋 Ultime azioni'];
        foreach ($rows as $r) {
            $lines[] = '• ' . date('d/m H:i', (int)$r['ts']) . ' — ' . $r['summary'];
        }
        return implode("\n", $lines);
    }
    if ($n === 'pausa riparazioni') {
        state_set('heal_pause_until', (string)(time() + 3600));
        agent_log('riparazione', 'notify', 'fatto', 'Auto-riparazione in pausa per 1 ora', 'tu');
        return 'Auto-riparazione in pausa per 1 ora. Scrivi «riprendi riparazioni» per riattivarla prima.';
    }
    if ($n === 'riprendi riparazioni') {
        state_set('heal_pause_until', '0');
        return 'Auto-riparazione di nuovo attiva.';
    }
    if (preg_match('/^(?:cerca|trova)\s+(.+)$/iu', $t, $m)) {
        return assistant_search_text(trim($m[1]));
    }
    if (preg_match('/^(?:nuovo\s+task|aggiungi\s+(?:un\s+)?task|task|todo)\s*[:\-]?\s+(.+)$/iu', $t, $m)) {
        return assistant_prepare_task($m[1]);
    }
    if (preg_match('/^(?:nuovo\s+evento|aggiungi\s+(?:un\s+)?evento|evento)\s*[:\-]?\s+(.+)$/iu', $t, $m)) {
        return assistant_prepare_event($m[1]);
    }
    return null;
}
