<?php
declare(strict_types=1);

// Preferiti e ultimi contatti: gestiti da Telegram con comandi semplici (senza modello) e dalla pagina Contatti.
// Un preferito ha un nickname con cui lo richiami: «manda a Ste ciao».

require_once __DIR__ . '/db.php';

const FAV_LIST_KEY = 'tg_last_list'; // ultimi contatti mostrati, per numero

// Elenco numerato dei preferiti.
function fav_list_reply(PDO $pdo): string
{
    $rows = $pdo->query('SELECT name, nickname, channel FROM contacts WHERE favorite = 1 ORDER BY COALESCE(NULLIF(nickname, \'\'), name) COLLATE NOCASE')->fetchAll();
    if (!$rows) {
        return "Nessun preferito. Scrivi «recenti» per vedere gli ultimi contatti e aggiungerne uno.";
    }
    $out = [];
    foreach ($rows as $i => $r) {
        $label = $r['nickname'] !== '' ? $r['nickname'] . ' (' . $r['name'] . ')' : $r['name'];
        $out[] = ($i + 1) . '. ' . $label . ' · ' . ($r['channel'] === 'whatsapp' ? 'WhatsApp' : 'Telegram');
    }
    return "I tuoi preferiti:\n" . implode("\n", $out);
}

// Ultimi contatti che hanno scritto, numerati. Salvo l'elenco per il comando «preferito N».
function fav_recent_reply(PDO $pdo, int $limit = 10): string
{
    $rows = $pdo->query(
        "SELECT m.channel, m.chat_id, MAX(m.ts) AS last_ts, MAX(m.sender) AS sender,
            (SELECT name FROM contacts c WHERE c.channel = m.channel AND c.address = m.chat_id) AS cname,
            (SELECT favorite FROM contacts c WHERE c.channel = m.channel AND c.address = m.chat_id) AS fav
         FROM messages m WHERE m.direction = 'in'
         GROUP BY m.channel, m.chat_id ORDER BY last_ts DESC LIMIT " . (int)$limit
    )->fetchAll();
    if (!$rows) {
        return 'Non ci sono ancora messaggi ricevuti.';
    }
    $list = [];
    $out = [];
    foreach ($rows as $i => $r) {
        $name = (string)($r['cname'] ?: ($r['sender'] ?: $r['chat_id']));
        $list[] = ['channel' => $r['channel'], 'chat_id' => $r['chat_id'], 'name' => $name];
        $star = (int)($r['fav'] ?? 0) === 1 ? ' ★' : '';
        $out[] = ($i + 1) . '. ' . $name . ' · ' . ($r['channel'] === 'whatsapp' ? 'WhatsApp' : 'Telegram') . $star;
    }
    state_set(FAV_LIST_KEY, json_encode($list, JSON_UNESCAPED_UNICODE));
    return "Ultimi contatti:\n" . implode("\n", $out) . "\n\nPer aggiungerne uno ai preferiti: «preferito 3 come Ste».";
}

// Aggiunge (o toglie) un contatto ai preferiti, con nickname opzionale.
function fav_set(PDO $pdo, string $channel, string $address, string $name, string $nickname, bool $favorite): void
{
    $pdo->prepare('INSERT INTO contacts (name, channel, address, favorite, nickname) VALUES (?, ?, ?, ?, ?)
        ON CONFLICT(channel, address) DO UPDATE SET
            favorite = excluded.favorite,
            nickname = CASE WHEN excluded.nickname <> \'\' THEN excluded.nickname ELSE contacts.nickname END')
        ->execute([$name !== '' ? $name : $address, $channel, $address, $favorite ? 1 : 0, $nickname]);
}

// Comandi da Telegram. Ritorna la risposta, o null se il testo non è un comando dei preferiti.
function fav_handle_command(string $text): ?string
{
    $pdo = db();
    $t = trim(mb_strtolower($text));

    if (preg_match('/^(preferiti|i miei preferiti|contatti preferiti)$/u', $t)) {
        return fav_list_reply($pdo);
    }
    if (preg_match('/^(recenti|ultimi contatti|contatti recenti)$/u', $t)) {
        return fav_recent_reply($pdo);
    }
    // «preferito 3» oppure «preferito 3 come Ste»: il numero si riferisce all'ultimo elenco «recenti».
    if (preg_match('/^preferito\s+(\d{1,2})(?:\s+(?:come\s+|=\s*)?(.+))?$/u', $t, $m)) {
        $list = json_decode((string)state_get(FAV_LIST_KEY, '[]'), true) ?: [];
        $idx = (int)$m[1] - 1;
        if (!isset($list[$idx])) {
            return 'Numero non valido: scrivi prima «recenti» e usa un numero della lista.';
        }
        $c = $list[$idx];
        $nick = trim((string)($m[2] ?? ''));
        // Il testo originale (non minuscolo) per il nickname, con le maiuscole scelte da te.
        if ($nick !== '') {
            $nick = trim(mb_substr(trim($text), mb_strlen('preferito ' . $m[1]) + 1));
            $nick = trim((string)preg_replace('/^come\s+|^=\s*/iu', '', $nick));
        }
        fav_set($pdo, (string)$c['channel'], (string)$c['chat_id'], (string)$c['name'], $nick, true);
        return 'Aggiunto ai preferiti: ' . ($nick !== '' ? $nick : $c['name']) . '.';
    }
    if (preg_match('/^(rimuovi|togli)\s+preferito\s+(.+)$/u', $t, $m)) {
        $q = trim($m[2]);
        $st = $pdo->prepare('SELECT channel, address, name FROM contacts WHERE favorite = 1 AND (LOWER(nickname) = ? OR LOWER(name) = ?)');
        $st->execute([$q, $q]);
        $rows = $st->fetchAll();
        if (count($rows) !== 1) {
            return 'Non trovo un preferito con questo nome.';
        }
        fav_set($pdo, (string)$rows[0]['channel'], (string)$rows[0]['address'], (string)$rows[0]['name'], '', false);
        return 'Rimosso dai preferiti: ' . $rows[0]['name'] . '.';
    }
    return null;
}
