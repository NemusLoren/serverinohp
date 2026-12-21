<?php
declare(strict_types=1);

// Ricerca sui dati locali del server: task, contatti, messaggi, eventi, invii programmati.
// La posta non è qui: sta in Thunderbird e si cerca con un comando separato (vedi www/search.php).

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/todo_data.php';

function search_like(string $q): string
{
    return '%' . addcslashes($q, '%_\\') . '%';
}

function search_snip(string $text, string $q, int $len = 90): string
{
    $text = trim((string)preg_replace('/\s+/u', ' ', $text));
    $pos = mb_stripos($text, $q);
    $start = $pos === false ? 0 : max(0, $pos - 25);
    $out = mb_substr($text, $start, $len);
    return ($start > 0 ? '…' : '') . $out . (mb_strlen($text) > $start + $len ? '…' : '');
}

// Ritorna ['tasks'=>[], 'contacts'=>[], 'messages'=>[], 'events'=>[], 'scheduled'=>[]]. Ogni voce ha 'title', 'meta', 'url'.
function search_all(string $q, int $limit = 8): array
{
    $q = trim($q);
    $out = ['tasks' => [], 'contacts' => [], 'messages' => [], 'events' => [], 'scheduled' => []];
    if (mb_strlen($q) < 2) {
        return $out;
    }
    $like = search_like($q);
    $pdo = db();

    $lists = [];
    $data = todo_load();
    foreach ($data['lists'] ?? [] as $l) {
        $lists[$l['id'] ?? ''] = (string)($l['name'] ?? '');
    }
    foreach ($data['tasks'] ?? [] as $t) {
        $hay = ($t['title'] ?? '') . "\n" . ($t['notes'] ?? '');
        foreach ((array)($t['checklist'] ?? []) as $c) {
            $hay .= "\n" . (is_array($c) ? ($c['text'] ?? $c['title'] ?? '') : (string)$c);
        }
        if (mb_stripos($hay, $q) === false) {
            continue;
        }
        $meta = ($lists[$t['listId'] ?? ''] ?? '') . (!empty($t['dueDate']) ? ' · scade ' . date('d/m', (int)strtotime((string)$t['dueDate'])) : '');
        if (!empty($t['completed'])) {
            $meta .= ' · fatto';
        }
        $out['tasks'][] = ['title' => (string)($t['title'] ?? ''), 'meta' => ltrim($meta, ' ·'), 'url' => 'todo.php'];
        if (count($out['tasks']) >= $limit) {
            break;
        }
    }

    $st = $pdo->prepare("SELECT name, nickname, channel, address FROM contacts WHERE name LIKE ? ESCAPE '\\' OR nickname LIKE ? ESCAPE '\\' OR address LIKE ? ESCAPE '\\' ORDER BY favorite DESC, name LIMIT $limit");
    $st->execute([$like, $like, $like]);
    foreach ($st->fetchAll() as $c) {
        $out['contacts'][] = ['title' => $c['name'] . ($c['nickname'] !== '' ? ' (' . $c['nickname'] . ')' : ''), 'meta' => $c['channel'] . ' · ' . $c['address'], 'url' => 'contacts.php'];
    }

    $st = $pdo->prepare("SELECT channel, direction, sender, chat_id, text, ts FROM messages WHERE text LIKE ? ESCAPE '\\' OR sender LIKE ? ESCAPE '\\' ORDER BY ts DESC LIMIT $limit");
    $st->execute([$like, $like]);
    foreach ($st->fetchAll() as $m) {
        $who = $m['direction'] === 'out' ? 'tu → ' . $m['chat_id'] : ($m['sender'] ?: $m['chat_id']);
        $out['messages'][] = ['title' => search_snip((string)$m['text'], $q), 'meta' => date('d/m H:i', (int)$m['ts']) . ' · ' . $m['channel'] . ' · ' . $who, 'url' => 'messages.php'];
    }

    $st = $pdo->prepare("SELECT title, starts_at, all_day FROM events WHERE title LIKE ? ESCAPE '\\' ORDER BY starts_at DESC LIMIT $limit");
    $st->execute([$like]);
    foreach ($st->fetchAll() as $e) {
        $out['events'][] = ['title' => $e['title'], 'meta' => !empty($e['all_day']) ? date('d/m/Y', (int)$e['starts_at']) . ' · tutto il giorno' : date('d/m/Y H:i', (int)$e['starts_at']), 'url' => 'agenda.php'];
    }

    $st = $pdo->prepare("SELECT channel, chat_id, text, send_at, status FROM outbox WHERE text LIKE ? ESCAPE '\\' ORDER BY send_at DESC LIMIT $limit");
    $st->execute([$like]);
    foreach ($st->fetchAll() as $o) {
        $out['scheduled'][] = ['title' => search_snip((string)$o['text'], $q), 'meta' => date('d/m H:i', (int)$o['send_at']) . ' · ' . $o['channel'] . ' · ' . $o['status'], 'url' => 'scheduled.php'];
    }
    return $out;
}
