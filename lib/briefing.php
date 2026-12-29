<?php
declare(strict_types=1);

// Riepilogo del mattino e della sera su Telegram (solo alla tua chat).
// Testo composto con i dati locali: eventi, task, priorità mail già calcolate, invii programmati, stato del server.
// Non legge il corpo delle mail e non usa modelli: niente può uscire dal server se non il riepilogo stesso.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/todo_data.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/calendar.php';

const BRIEFING_DEFAULTS = ['morning' => '08:00', 'evening' => '20:00'];
const BRIEFING_DAYS = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];

// Orari impostati: stringa vuota = spento.
function briefing_times(): array
{
    $out = [];
    foreach (BRIEFING_DEFAULTS as $kind => $def) {
        $v = state_get('briefing_' . $kind, $def);
        $out[$kind] = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '';
    }
    return $out;
}

function briefing_day_label(int $ts): string
{
    return BRIEFING_DAYS[(int)date('w', $ts)] . ' ' . date('d/m', $ts);
}

// Riga di un evento: «10:30 Titolo (luogo)» oppure «tutto il giorno Titolo».
function briefing_event_line(array $e): string
{
    $when = !empty($e['all_day']) ? 'tutto il giorno' : date('H:i', (int)$e['starts_at']);
    $where = (string)($e['location'] ?? '') !== '' ? ' (' . $e['location'] . ')' : '';
    $mark = (($e['level'] ?? '') === 'alta' ? '★ ' : '') . (!empty($e['teams']) ? '💻 ' : '');
    return $when . ' ' . $mark . $e['title'] . $where;
}

function briefing_events(int $from, int $to): array
{
    $events = cal_events($from, $to);
    usort($events, fn($a, $b) => [$b['all_day'], $a['starts_at']] <=> [$a['all_day'], $b['starts_at']]);
    return $events;
}

// Task aperti divisi per scadenza rispetto a $date (YYYY-MM-DD).
function briefing_tasks(string $date): array
{
    $overdue = $today = $high = [];
    foreach (todo_open_tasks(todo_load()) as $t) {
        $due = (string)($t['dueDate'] ?? '');
        $title = (string)($t['title'] ?? '');
        if ($due !== '' && $due < $date) {
            $overdue[] = $title;
        } elseif ($due === $date) {
            $today[] = $title;
        } elseif (($t['priority'] ?? '') === 'high') {
            $high[] = $title;
        }
    }
    return ['overdue' => $overdue, 'today' => $today, 'high' => $high];
}

// Mail ad alta priorità tra quelle già classificate negli ultimi 3 giorni (id e motivo, mai il corpo).
function briefing_mail_high(): array
{
    mail_prio_schema();
    $st = db()->prepare("SELECT reason FROM mail_prio WHERE priority = 'high' AND updated_at >= ? ORDER BY updated_at DESC LIMIT 20");
    $st->execute([time() - 3 * 86400]);
    return array_map(fn($r) => (string)$r['reason'], $st->fetchAll());
}

function briefing_server_line(): string
{
    $st = json_decode(state_get('status_last', ''), true);
    if (!is_array($st)) {
        return 'nessun dato di stato';
    }
    $issues = [];
    if (time() - (int)($st['at'] ?? 0) > 120) {
        $issues[] = 'il demone di stato non risponde';
    }
    if (($st['power']['ac'] ?? true) === false) {
        $issues[] = 'senza corrente (batteria ' . ($st['power']['battery_pct'] ?? '?') . '%)';
    }
    if (($st['disk']['used_pct'] ?? 0) >= 90) {
        $issues[] = 'disco al ' . $st['disk']['used_pct'] . '%';
    }
    foreach (($st['services'] ?? []) as $name => $up) {
        if (!$up) {
            $issues[] = $name . ' fermo';
        }
    }
    if (($st['wifi']['up'] ?? true) === false) {
        $issues[] = 'Wi-Fi giù';
    }
    return $issues ? implode(', ', $issues) : 'tutto ok';
}

function briefing_list(array $items, int $max = 5): string
{
    $shown = array_slice($items, 0, $max);
    $more = count($items) - count($shown);
    return implode('; ', $shown) . ($more > 0 ? " (+$more)" : '');
}

function briefing_build(string $kind): string
{
    $now = time();
    $today = date('Y-m-d', $now);
    $dayStart = strtotime($today . ' 00:00');
    $lines = [];

    if ($kind === 'morning') {
        $lines[] = '☀️ Buongiorno — ' . briefing_day_label($now);
        $ev = briefing_events($dayStart, $dayStart + 86400);
        $lines[] = '';
        $lines[] = '📅 Oggi';
        if ($ev) {
            foreach ($ev as $e) {
                $lines[] = '• ' . briefing_event_line($e);
            }
        } else {
            $lines[] = '• nessun evento';
        }
        $t = briefing_tasks($today);
        $lines[] = '';
        $lines[] = '✅ Task';
        if ($t['overdue']) $lines[] = '• Scaduti (' . count($t['overdue']) . '): ' . briefing_list($t['overdue']);
        if ($t['today']) $lines[] = '• Per oggi (' . count($t['today']) . '): ' . briefing_list($t['today']);
        if ($t['high']) $lines[] = '• Priorità alta (' . count($t['high']) . '): ' . briefing_list($t['high'], 3);
        if (!$t['overdue'] && !$t['today'] && !$t['high']) $lines[] = '• niente in scadenza';
        $mail = briefing_mail_high();
        if ($mail) {
            $lines[] = '';
            $lines[] = '📧 Mail urgenti (' . count($mail) . '): ' . briefing_list(array_filter($mail), 3);
        }
        $st = db()->prepare("SELECT COUNT(*) FROM outbox WHERE status = 'pending' AND send_at >= ? AND send_at < ?");
        $st->execute([$now - 60, $dayStart + 86400]);
        $q = (int)$st->fetchColumn();
        if ($q > 0) {
            $lines[] = '';
            $lines[] = "📤 Invii programmati oggi: $q";
        }
    } else {
        $lines[] = '🌙 Riepilogo serale — ' . briefing_day_label($now);
        $done = [];
        foreach (todo_load()['tasks'] ?? [] as $t) {
            if (!empty($t['completed']) && !empty($t['completedAt']) && date('Y-m-d', (int)strtotime((string)$t['completedAt'])) === $today) {
                $done[] = (string)($t['title'] ?? '');
            }
        }
        $lines[] = '';
        $lines[] = '✅ Completati oggi (' . count($done) . ')' . ($done ? ': ' . briefing_list($done) : '');
        $t = briefing_tasks($today);
        $left = array_merge($t['overdue'], $t['today']);
        if ($left) {
            $lines[] = '↩️ Ancora aperti (' . count($left) . '): ' . briefing_list($left);
        }
        $st = db()->prepare("SELECT COUNT(*) FROM messages WHERE direction = 'in' AND ts >= ?");
        $st->execute([$dayStart]);
        $lines[] = '💬 Messaggi ricevuti oggi: ' . (int)$st->fetchColumn();

        $tom = date('Y-m-d', $dayStart + 86400 + 3600);
        $ev = briefing_events($dayStart + 86400, $dayStart + 2 * 86400);
        $tt = [];
        foreach (todo_open_tasks(todo_load()) as $task) {
            if (($task['dueDate'] ?? '') === $tom) $tt[] = (string)$task['title'];
        }
        $lines[] = '';
        $lines[] = '📅 Domani';
        foreach ($ev as $e) {
            $lines[] = '• ' . briefing_event_line($e);
        }
        if ($tt) $lines[] = '• Task in scadenza: ' . briefing_list($tt);
        if (!$ev && !$tt) $lines[] = '• niente in programma';
        $mail = briefing_mail_high();
        if ($mail) {
            $lines[] = '📧 Mail urgenti ancora da vedere: ' . count($mail);
        }
    }
    array_push($lines, ...cal_briefing_lines($kind));
    $lines[] = '';
    $lines[] = '🖥 Server: ' . briefing_server_line();
    return implode("\n", $lines);
}

// Mette il riepilogo in coda per la tua chat Telegram. False se manca TELEGRAM_OWNER_CHAT_ID.
function briefing_send(string $text): bool
{
    $owner = trim((string)(env_get('TELEGRAM_OWNER_CHAT_ID', '') ?? ''));
    if ($owner === '') {
        state_set('briefing_missed', date('d/m H:i') . ': TELEGRAM_OWNER_CHAT_ID mancante');
        return false;
    }
    db()->prepare("INSERT INTO outbox (channel, chat_id, text, send_at, created_at) VALUES ('telegram', ?, ?, ?, ?)")
        ->execute([$owner, $text, time(), time()]);
    return true;
}

// Chiamata dal demone di stato: ogni 30 secondi controlla se è l'ora di un riepilogo.
function briefing_tick(): void
{
    static $last = 0;
    if (time() - $last < 30) {
        return;
    }
    $last = time();
    $today = date('Y-m-d');
    foreach (briefing_times() as $kind => $at) {
        if ($at === '' || date('H:i') < $at || state_get('briefing_sent_' . $kind, '') === $today) {
            continue;
        }
        state_set('briefing_sent_' . $kind, $today); // segno subito: niente doppioni anche se qualcosa va storto
        // Se il server era spento e l'orario è passato da più di 3 ore, il riepilogo non ha più senso.
        if (time() - strtotime($today . ' ' . $at) > 3 * 3600) {
            continue;
        }
        briefing_send(briefing_build($kind));
    }
}
