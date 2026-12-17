<?php
declare(strict_types=1);

// Messaggi ricorrenti: ogni giorno, ogni N giorni, o in certi giorni della settimana.
// Il worker Telegram (sempre attivo) li controlla e mette in coda in outbox quando sono dovuti.

const RECURRING_TZ = 'Europe/Rome';
const RECURRING_KINDS = ['daily', 'every', 'weekdays'];

function recurring_schema(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS recurring (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        channel     TEXT NOT NULL,
        chat_id     TEXT NOT NULL,
        text        TEXT NOT NULL,
        kind        TEXT NOT NULL,              -- daily | every | weekdays
        every_days  INTEGER NOT NULL DEFAULT 1,
        weekdays    TEXT NOT NULL DEFAULT \'\',   -- giorni ISO 1=lun ... 7=dom, separati da virgola
        time_of_day TEXT NOT NULL,              -- HH:MM
        next_run    INTEGER NOT NULL,
        active      INTEGER NOT NULL DEFAULT 1,
        created_at  INTEGER NOT NULL
    )');
}

// Prossimo invio strettamente dopo $after, alle ore $hhmm (fuso Europa/Roma).
function recurring_next(string $kind, int $every, string $weekdays, string $hhmm, int $after): int
{
    $tz = new DateTimeZone(RECURRING_TZ);
    $base = (new DateTimeImmutable('@' . $after))->setTimezone($tz);
    $days = $weekdays === '' ? [] : array_map('intval', explode(',', $weekdays));
    // "every": un giorno ogni N a partire dal giorno del precedente invio.
    $offsets = $kind === 'every' ? [$every] : range(0, 400);
    foreach ($offsets as $k) {
        $day = $base->modify('+' . $k . ' days');
        if ($kind === 'weekdays' && !in_array((int)$day->format('N'), $days, true)) {
            continue;
        }
        $candidate = new DateTimeImmutable($day->format('Y-m-d') . ' ' . $hhmm, $tz);
        if ($candidate->getTimestamp() > $after) {
            return $candidate->getTimestamp();
        }
    }
    throw new RuntimeException('nessuna data successiva');
}

// Valida e salva una ricorrenza. Ritorna l'id o lancia un'eccezione con un messaggio leggibile.
function recurring_add(array $r): int
{
    recurring_schema();
    $channel = ($r['channel'] ?? '') === 'whatsapp' ? 'whatsapp' : 'telegram';
    $chatId = trim((string)($r['chat_id'] ?? ''));
    $text = trim((string)($r['text'] ?? ''));
    $kind = (string)($r['kind'] ?? '');
    $every = (int)($r['every_days'] ?? 1);
    $weekdays = '';
    $hhmm = (string)($r['time_of_day'] ?? '');

    if ($chatId === '' || $text === '' || mb_strlen($text) > 4000) {
        throw new InvalidArgumentException('Destinatario o testo mancanti.');
    }
    if (!in_array($kind, RECURRING_KINDS, true)) {
        throw new InvalidArgumentException('Tipo di ricorrenza non valido.');
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hhmm)) {
        throw new InvalidArgumentException('Ora non valida (usa HH:MM).');
    }
    if ($kind === 'every') {
        if ($every < 1 || $every > 365) {
            throw new InvalidArgumentException('Ogni quanti giorni: da 1 a 365.');
        }
    } else {
        $every = 1;
    }
    if ($kind === 'weekdays') {
        $days = array_values(array_unique(array_filter(array_map('intval', (array)($r['weekdays'] ?? [])), fn ($d) => $d >= 1 && $d <= 7)));
        if (!$days) {
            throw new InvalidArgumentException('Scegli almeno un giorno della settimana.');
        }
        sort($days);
        $weekdays = implode(',', $days);
    }

    // Primo invio: la prima occorrenza futura (o quella di oggi, se l'ora non è ancora passata).
    $first = recurring_next($kind, $every, $weekdays, $hhmm, time() - 1);
    db()->prepare('INSERT INTO recurring (channel, chat_id, text, kind, every_days, weekdays, time_of_day, next_run, active, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)')
        ->execute([$channel, $chatId, $text, $kind, $every, $weekdays, $hhmm, $first, time()]);
    return (int)db()->lastInsertId();
}

// Mette in coda i messaggi ricorrenti dovuti e calcola la prossima occasione.
function recurring_tick(): int
{
    recurring_schema();
    $pdo = db();
    $now = time();
    $due = $pdo->query('SELECT * FROM recurring WHERE active = 1 AND next_run <= ' . $now)->fetchAll();
    $queued = 0;
    foreach ($due as $r) {
        $ins = $pdo->prepare('INSERT INTO outbox (channel, chat_id, text, send_at, created_at) VALUES (?, ?, ?, ?, ?)');
        $ins->execute([$r['channel'], $r['chat_id'], $r['text'], (int)$r['next_run'], $now]);
        $queued++;
        $next = $now;
        try {
            $next = recurring_next($r['kind'], (int)$r['every_days'], (string)$r['weekdays'], $r['time_of_day'], (int)$r['next_run']);
        } catch (Throwable $e) {
            $next = 0;
            $pdo->prepare('UPDATE recurring SET active = 0 WHERE id = ?')->execute([$r['id']]);
        }
        if ($next > 0) {
            $pdo->prepare('UPDATE recurring SET next_run = ? WHERE id = ?')->execute([$next, $r['id']]);
        }
    }
    return $queued;
}

// Testo leggibile di una regola, per l'elenco e le conferme.
function recurring_describe(array $r): string
{
    $hhmm = $r['time_of_day'];
    if ($r['kind'] === 'daily') {
        return "ogni giorno alle $hhmm";
    }
    if ($r['kind'] === 'every') {
        return 'ogni ' . (int)$r['every_days'] . " giorni alle $hhmm";
    }
    $names = [1 => 'lun', 2 => 'mar', 3 => 'mer', 4 => 'gio', 5 => 'ven', 6 => 'sab', 7 => 'dom'];
    $days = array_map(fn ($d) => $names[(int)$d] ?? '?', explode(',', (string)$r['weekdays']));
    return implode(', ', $days) . " alle $hhmm";
}
