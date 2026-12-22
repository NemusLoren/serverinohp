<?php
declare(strict_types=1);

// Importazione di un calendario .ics (Outlook, Google, Apple…).
// Legge solo titolo, luogo, orario e ricorrenze: non salva partecipanti, descrizione né il file stesso.
// Ogni importazione sostituisce gli eventi FUTURI importati prima (così modifiche e cancellazioni arrivano
// senza doppioni); gli eventi passati e quelli inseriti a mano non si toccano.

require_once __DIR__ . '/db.php';

const ICS_HORIZON_DAYS = 180;
const ICS_MAX_PER_SERIES = 400;
const ICS_MAX_BYTES = 8 * 1024 * 1024;

// Nomi di fuso di Windows (usati da Outlook) → fusi standard.
const ICS_TZ_MAP = [
    'W. Europe Standard Time' => 'Europe/Berlin',
    'Romance Standard Time' => 'Europe/Paris',
    'Central Europe Standard Time' => 'Europe/Budapest',
    'Central European Standard Time' => 'Europe/Warsaw',
    'GMT Standard Time' => 'Europe/London',
    'Greenwich Standard Time' => 'Atlantic/Reykjavik',
    'GTB Standard Time' => 'Europe/Bucharest',
    'FLE Standard Time' => 'Europe/Kiev',
    'E. Europe Standard Time' => 'Europe/Chisinau',
    'Eastern Standard Time' => 'America/New_York',
    'Central Standard Time' => 'America/Chicago',
    'Mountain Standard Time' => 'America/Denver',
    'Pacific Standard Time' => 'America/Los_Angeles',
    'UTC' => 'UTC',
    'Customized Time Zone' => 'Europe/Rome',
    'tzone://Microsoft/Custom' => 'Europe/Rome',
];

function ics_tz(string $tzid): DateTimeZone
{
    $tzid = trim($tzid, " \"");
    try {
        return new DateTimeZone(ICS_TZ_MAP[$tzid] ?? $tzid);
    } catch (Exception) {
        return new DateTimeZone('Europe/Rome');
    }
}

// Righe del file con le continuazioni (righe che iniziano con spazio o tab) riunite.
function ics_lines(string $raw): array
{
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);
    $out = [];
    foreach (explode("\n", $raw) as $line) {
        if ($line !== '' && ($line[0] === ' ' || $line[0] === "\t") && $out) {
            $out[count($out) - 1] .= substr($line, 1);
        } else {
            $out[] = $line;
        }
    }
    return $out;
}

// «NOME;PARAM=x:valore» → ['name','params'=>[...],'value']
function ics_prop(string $line): ?array
{
    $inQuote = false;
    $colon = -1;
    for ($i = 0, $n = strlen($line); $i < $n; $i++) {
        if ($line[$i] === '"') {
            $inQuote = !$inQuote;
        } elseif ($line[$i] === ':' && !$inQuote) {
            $colon = $i;
            break;
        }
    }
    if ($colon < 1) {
        return null;
    }
    $left = substr($line, 0, $colon);
    $parts = explode(';', $left);
    $name = strtoupper(array_shift($parts));
    $params = [];
    foreach ($parts as $p) {
        if (str_contains($p, '=')) {
            [$k, $v] = explode('=', $p, 2);
            $params[strtoupper($k)] = trim($v, '"');
        }
    }
    return ['name' => $name, 'params' => $params, 'value' => substr($line, $colon + 1)];
}

function ics_unescape(string $v): string
{
    return str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $v);
}

// Data/ora di una proprietà → ['dt'=>DateTimeImmutable,'all_day'=>bool] oppure null.
function ics_dt(array $prop): ?array
{
    $v = trim($prop['value']);
    $isDate = ($prop['params']['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $v);
    $tz = isset($prop['params']['TZID']) ? ics_tz($prop['params']['TZID']) : new DateTimeZone('Europe/Rome');
    try {
        if ($isDate && preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m)) {
            return ['dt' => new DateTimeImmutable("$m[1]-$m[2]-$m[3] 00:00:00", new DateTimeZone('Europe/Rome')), 'all_day' => true];
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/', $v, $m)) {
            $zone = $m[7] === 'Z' ? new DateTimeZone('UTC') : $tz;
            $dt = new DateTimeImmutable("$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]", $zone);
            return ['dt' => $dt->setTimezone(new DateTimeZone('Europe/Rome')), 'all_day' => false, 'zone' => $zone];
        }
    } catch (Exception) {
    }
    return null;
}

// Eventi grezzi del file (VEVENT), uno per voce.
function ics_events(string $raw): array
{
    $events = [];
    $cur = null;
    foreach (ics_lines($raw) as $line) {
        $u = strtoupper(trim($line));
        if ($u === 'BEGIN:VEVENT') {
            $cur = ['exdates' => []];
            continue;
        }
        if ($u === 'END:VEVENT') {
            if ($cur !== null && isset($cur['start'])) {
                $events[] = $cur;
            }
            $cur = null;
            continue;
        }
        if ($cur === null || ($p = ics_prop($line)) === null) {
            continue;
        }
        switch ($p['name']) {
            case 'UID': $cur['uid'] = trim($p['value']); break;
            case 'SUMMARY': $cur['title'] = trim(ics_unescape($p['value'])); break;
            case 'LOCATION': $cur['location'] = trim(ics_unescape($p['value'])); break;
            case 'STATUS': $cur['status'] = strtoupper(trim($p['value'])); break;
            case 'DTSTART': $cur['start'] = ics_dt($p); break;
            case 'DTEND': $cur['end'] = ics_dt($p); break;
            case 'RRULE': $cur['rrule'] = trim($p['value']); break;
            case 'RECURRENCE-ID':
                $r = ics_dt($p);
                if ($r) {
                    $cur['recurrence'] = $r['dt']->getTimestamp();
                }
                break;
            case 'EXDATE':
                foreach (explode(',', $p['value']) as $one) {
                    $d = ics_dt(['value' => $one, 'params' => $p['params']]);
                    if ($d) {
                        $cur['exdates'][] = $d['dt']->getTimestamp();
                        $cur['exdays'][] = $d['dt']->format('Y-m-d');
                    }
                }
                break;
        }
        if (!isset($cur['start']) && $p['name'] === 'DTSTART') {
            unset($cur['start']);
        }
    }
    return $events;
}

// Occorrenze di una serie con RRULE (fino a $to, massimo ICS_MAX_PER_SERIES). Ritorna timestamp di inizio.
function ics_occurrences(array $ev, int $from, int $to): array
{
    $start = $ev['start']['dt'];
    $zone = $ev['start']['zone'] ?? $start->getTimezone();
    $start = $start->setTimezone($zone); // l'ora locale dell'evento: i cambi d'ora legale restano coerenti
    $rule = [];
    foreach (explode(';', (string)$ev['rrule']) as $part) {
        if (str_contains($part, '=')) {
            [$k, $v] = explode('=', $part, 2);
            $rule[strtoupper($k)] = $v;
        }
    }
    $freq = $rule['FREQ'] ?? '';
    $interval = max(1, (int)($rule['INTERVAL'] ?? 1));
    $count = isset($rule['COUNT']) ? (int)$rule['COUNT'] : PHP_INT_MAX;
    $until = PHP_INT_MAX;
    if (isset($rule['UNTIL'])) {
        $u = ics_dt(['value' => $rule['UNTIL'], 'params' => []]);
        if ($u) {
            $until = $u['dt']->getTimestamp() + (preg_match('/^\d{8}$/', $rule['UNTIL']) ? 86399 : 0);
        }
    }
    $wd = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];
    $byday = [];
    foreach (array_filter(explode(',', $rule['BYDAY'] ?? '')) as $d) {
        if (preg_match('/^([+-]?\d)?(MO|TU|WE|TH|FR|SA|SU)$/', trim($d), $m)) {
            $byday[] = ['ord' => $m[1] !== '' ? (int)$m[1] : 0, 'n' => $wd[$m[2]]];
        }
    }
    $bymd = array_map('intval', array_filter(explode(',', $rule['BYMONTHDAY'] ?? ''), 'strlen'));
    $bymonth = array_map('intval', array_filter(explode(',', $rule['BYMONTH'] ?? ''), 'strlen'));
    $h = (int)$start->format('H');
    $i = (int)$start->format('i');
    $mk = fn(string $ymd) => $zone && ($d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', "$ymd " . sprintf('%02d:%02d:00', $h, $i), $zone)) ? $d->getTimestamp() : null;

    $cands = []; // date candidate (Y-m-d) in ordine, per periodo
    $out = [];
    $n = 0;
    $startDate = $start->format('Y-m-d');
    for ($k = 0; $k < 2500 && $n < $count && count($out) < ICS_MAX_PER_SERIES; $k++) {
        $dates = [];
        if ($freq === 'DAILY') {
            $dates[] = $start->modify('+' . ($k * $interval) . ' day')->format('Y-m-d');
        } elseif ($freq === 'WEEKLY') {
            $weekStart = $start->modify('monday this week')->modify('+' . ($k * $interval) . ' week');
            foreach (($byday ?: [['ord' => 0, 'n' => (int)$start->format('N')]]) as $b) {
                $dates[] = $weekStart->modify('+' . ($b['n'] - 1) . ' day')->format('Y-m-d');
            }
            sort($dates);
        } elseif ($freq === 'MONTHLY') {
            $first = $start->modify('first day of this month')->modify('+' . ($k * $interval) . ' month');
            $ym = $first->format('Y-m');
            $dim = (int)$first->format('t');
            if ($byday) {
                foreach ($byday as $b) {
                    $days = [];
                    for ($d = 1; $d <= $dim; $d++) {
                        if ((int)(new DateTimeImmutable("$ym-" . sprintf('%02d', $d)))->format('N') === $b['n']) {
                            $days[] = $d;
                        }
                    }
                    if ($b['ord'] > 0 && isset($days[$b['ord'] - 1])) {
                        $dates[] = "$ym-" . sprintf('%02d', $days[$b['ord'] - 1]);
                    } elseif ($b['ord'] < 0 && isset($days[count($days) + $b['ord']])) {
                        $dates[] = "$ym-" . sprintf('%02d', $days[count($days) + $b['ord']]);
                    } elseif ($b['ord'] === 0) {
                        foreach ($days as $d) {
                            $dates[] = "$ym-" . sprintf('%02d', $d);
                        }
                    }
                }
            } else {
                foreach (($bymd ?: [(int)$start->format('j')]) as $d) {
                    if ($d >= 1 && $d <= $dim) {
                        $dates[] = "$ym-" . sprintf('%02d', $d);
                    }
                }
            }
            sort($dates);
        } elseif ($freq === 'YEARLY') {
            $y = (int)$start->format('Y') + $k * $interval;
            foreach (($bymonth ?: [(int)$start->format('n')]) as $mo) {
                foreach (($bymd ?: [(int)$start->format('j')]) as $d) {
                    if (checkdate($mo, $d, $y)) {
                        $dates[] = sprintf('%04d-%02d-%02d', $y, $mo, $d);
                    }
                }
            }
            sort($dates);
        } else {
            return [];
        }
        foreach ($dates as $date) {
            if ($date < $startDate) {
                continue;
            }
            $ts = $mk($date);
            if ($ts === null || $ts > $until) {
                return $out;
            }
            if (++$n > $count) {
                return $out;
            }
            if ($ts > $to) {
                return $out;
            }
            if ($ts >= $from) {
                $out[] = $ts;
            }
        }
        // oltre l'orizzonte non servono altri periodi
        if (($ts ?? 0) > $to) {
            break;
        }
    }
    return $out;
}

// Importa il contenuto di un .ics. Ritorna ['events'=>n, 'series'=>n, 'from'=>ts, 'to'=>ts, 'skipped'=>n].
function ics_import(string $raw, string $source = 'ics'): array
{
    $source = $source === 'sync' ? 'sync' : 'ics';
    if (strlen($raw) > ICS_MAX_BYTES) {
        throw new RuntimeException('File troppo grande (massimo 8 MB).');
    }
    if (stripos($raw, 'BEGIN:VCALENDAR') === false) {
        throw new RuntimeException('Non sembra un file calendario (.ics).');
    }
    $raws = ics_events($raw);
    if (!$raws) {
        throw new RuntimeException('Nel file non ci sono eventi.');
    }
    $from = strtotime('today 00:00');
    $to = time() + ICS_HORIZON_DAYS * 86400;

    // Istanze modificate di una serie (RECURRENCE-ID), indicizzate per UID e orario originale.
    $overrides = [];
    $masters = [];
    foreach ($raws as $e) {
        if (isset($e['recurrence'])) {
            $overrides[($e['uid'] ?? '') . '|' . $e['recurrence']] = $e;
        } else {
            $masters[] = $e;
        }
    }

    $rows = [];
    $skipped = 0;
    $series = 0;
    $usedOverrides = [];
    $add = function (array $e, int $ts, ?int $endTs) use (&$rows, &$skipped, $source) {
        if (($e['status'] ?? '') === 'CANCELLED') {
            $skipped++;
            return;
        }
        $title = mb_substr(trim($e['title'] ?? '') !== '' ? $e['title'] : ($source === 'sync' ? 'Occupato' : '(senza titolo)'), 0, 150);
        $rows[] = [$title, $ts, $endTs, (int)($e['start']['all_day'] ?? false), mb_substr((string)($e['location'] ?? ''), 0, 120), (string)($e['uid'] ?? '')];
    };

    foreach ($masters as $e) {
        $dur = isset($e['end']) ? max(0, $e['end']['dt']->getTimestamp() - $e['start']['dt']->getTimestamp()) : 0;
        if (!empty($e['rrule'])) {
            $series++;
            $skipDays = $e['exdays'] ?? [];
            foreach (ics_occurrences($e, $from - 86400, $to) as $ts) {
                $isEx = in_array($ts, $e['exdates'], true) || (($e['start']['all_day'] ?? false) && in_array(date('Y-m-d', $ts), $skipDays, true));
                if ($isEx || $ts < $from) {
                    continue;
                }
                $ov = $overrides[($e['uid'] ?? '') . '|' . $ts] ?? null;
                if ($ov) {
                    $usedOverrides[($e['uid'] ?? '') . '|' . $ts] = true;
                    $ots = $ov['start']['dt']->getTimestamp();
                    if ($ots >= $from && $ots <= $to) {
                        $add($ov, $ots, isset($ov['end']) ? $ov['end']['dt']->getTimestamp() : null);
                    }
                    continue;
                }
                $add($e, $ts, $dur ? $ts + $dur : null);
            }
        } else {
            $ts = $e['start']['dt']->getTimestamp();
            if ($ts >= $from && $ts <= $to) {
                $add($e, $ts, $dur ? $ts + $dur : null);
            }
        }
    }
    // Istanze modificate senza la serie nel file (invito a una sola occorrenza)
    foreach ($overrides as $key => $ov) {
        if (!isset($usedOverrides[$key])) {
            $ots = $ov['start']['dt']->getTimestamp();
            if ($ots >= $from && $ots <= $to) {
                $add($ov, $ots, isset($ov['end']) ? $ov['end']['dt']->getTimestamp() : null);
            }
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM events WHERE source = ? AND starts_at >= ?')->execute([$source, $from]);
        $ins = $pdo->prepare('INSERT INTO events (title, starts_at, created_at, uid, source, ends_at, all_day, location) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        // Il file caricato a mano (con i dettagli) vince sulla sincronizzazione (solo disponibilità):
        // se due eventi iniziano alla stessa ora, tengo quello del file.
        $other = $source === 'sync' ? 'ics' : 'sync';
        $taken = [];
        if ($source === 'sync') {
            $q = $pdo->prepare("SELECT starts_at FROM events WHERE source = 'ics' AND starts_at >= ?");
            $q->execute([$from]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $t) {
                $taken[(int)$t] = true;
            }
        }
        $seen = [];
        foreach ($rows as [$title, $ts, $endTs, $allDay, $loc, $uid]) {
            $k = $uid . '|' . $ts;
            if ($uid !== '' && isset($seen[$k])) {
                continue; // stessa occorrenza ripetuta nel file
            }
            $seen[$k] = true;
            if (isset($taken[$ts])) {
                continue;
            }
            $ins->execute([$title, $ts, time(), $uid, $source, $endTs, $allDay, $loc]);
            if ($source === 'ics') {
                $pdo->prepare('DELETE FROM events WHERE source = ? AND starts_at = ?')->execute([$other, $ts]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $times = array_column($rows, 1);
    $summary = [
        'at' => time(),
        'events' => count($seen),
        'series' => $series,
        'from' => $times ? min($times) : 0,
        'to' => $times ? max($times) : 0,
        'skipped' => $skipped,
    ];
    state_set($source === 'sync' ? 'ics_last_sync' : 'ics_last_import', json_encode($summary));
    return $summary;
}

function ics_clear_imported(): int
{
    $st = db()->prepare("DELETE FROM events WHERE source IN ('ics', 'sync')");
    $st->execute();
    state_set('ics_last_import', '');
    return $st->rowCount();
}
