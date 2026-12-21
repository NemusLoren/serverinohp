<?php
declare(strict_types=1);

// Ricerca dei nomi in rubrica, tollerante: ignora maiuscole, accenti, emoji e punteggiatura, accetta parole
// parziali («mar ros»), piccoli refusi («Marko») e cerca in tutti i nomi che il contatto ha (nome, nickname,
// nome nella rubrica del telefono, nome scelto da chi scrive). Preferiti e chat recenti passano avanti.

require_once __DIR__ . '/db.php';

// Minuscolo, senza accenti né emoji, parole separate da uno spazio.
function names_norm(string $s): string
{
    static $map = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss',
    ];
    $s = strtr(mb_strtolower($s, 'UTF-8'), $map);
    $s = (string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
    return trim((string)preg_replace('/\s+/', ' ', $s));
}

// Punteggio 0-100 di un nome candidato rispetto alla ricerca (entrambi già normalizzati).
function names_field_score(string $q, array $qt, string $c): int
{
    if ($c === '' || $q === '') {
        return 0;
    }
    if ($c === $q) {
        return 100;
    }
    $ct = explode(' ', $c);
    // Ogni parola cercata è l'inizio di una parola diversa del nome.
    $used = [];
    $all = true;
    foreach ($qt as $t) {
        $hit = false;
        foreach ($ct as $i => $w) {
            if (!isset($used[$i]) && str_starts_with($w, $t)) {
                $used[$i] = true;
                $hit = true;
                break;
            }
        }
        if (!$hit) {
            $all = false;
            break;
        }
    }
    if ($all) {
        return str_starts_with($c, $q) ? 90 : 80;
    }
    if (mb_strlen($q) >= 3 && str_contains($c, $q)) {
        return 60;
    }
    // Refusi: ogni parola cercata è a pochissima distanza da una parola del nome (o dal suo inizio).
    $usedF = [];
    $total = 0;
    foreach ($qt as $t) {
        $best = 99;
        $bi = -1;
        foreach ($ct as $i => $w) {
            if (isset($usedF[$i])) {
                continue;
            }
            $d = min(levenshtein($t, $w), levenshtein($t, substr($w, 0, strlen($t))));
            if ($d < $best) {
                $best = $d;
                $bi = $i;
            }
        }
        $max = strlen($t) >= 7 ? 2 : (strlen($t) >= 4 ? 1 : 0);
        if ($bi < 0 || $best > $max) {
            return 0;
        }
        $usedF[$bi] = true;
        $total += $best;
    }
    return 55 - 5 * $total;
}

// Contatti che corrispondono, dal migliore. Ogni voce: id, name, channel, address, score (corrispondenza), rank (con preferiti e recenti).
function names_search(string $query, int $limit = 8, ?string $channel = null): array
{
    $q = names_norm($query);
    if ($q === '') {
        return [];
    }
    $qt = explode(' ', $q);
    $digits = preg_replace('/\D/', '', $query);
    $pdo = db();
    $recent = [];
    $st = $pdo->prepare('SELECT channel, chat_id, COUNT(*) AS c FROM messages WHERE ts >= ? GROUP BY channel, chat_id');
    $st->execute([time() - 60 * 86400]);
    foreach ($st->fetchAll() as $r) {
        $recent[$r['channel'] . '|' . $r['chat_id']] = (int)$r['c'];
    }
    $out = [];
    foreach ($pdo->query('SELECT id, name, nickname, wa_name, push_name, channel, address, favorite FROM contacts')->fetchAll() as $c) {
        if ($channel !== null && $c['channel'] !== $channel) {
            continue;
        }
        $score = 0;
        foreach (['nickname', 'name', 'wa_name', 'push_name'] as $f) {
            $score = max($score, names_field_score($q, $qt, names_norm((string)$c[$f])));
        }
        if (strlen($digits) >= 4 && str_contains((string)preg_replace('/\D/', '', $c['address']), $digits)) {
            $score = max($score, 70);
        }
        if ($score < 40) {
            continue;
        }
        $rank = $score + ((int)$c['favorite'] === 1 ? 10 : 0) + min(8, intdiv($recent[$c['channel'] . '|' . $c['address']] ?? 0, 5));
        // Nome da mostrare: quello della rubrica del telefono se il nome salvato è solo quello automatico.
        $disp = ($c['wa_name'] !== '' && ($c['name'] === $c['push_name'] || $c['name'] === $c['address'])) ? $c['wa_name'] : (string)$c['name'];
        $out[] = ['id' => (int)$c['id'], 'name' => $disp, 'channel' => $c['channel'], 'address' => $c['address'], 'score' => $score, 'rank' => $rank];
    }
    usort($out, fn($a, $b) => $b['rank'] <=> $a['rank']);
    return array_slice($out, 0, $limit);
}

// Sceglie il contatto giusto o dice quali sono i candidati.
//  ['unique' => contatto] | ['candidates' => [contatti]] | ['none' => true]
function names_resolve(string $query, string $channelHint = ''): array
{
    $list = names_search($query, 8);
    if (in_array($channelHint, ['telegram', 'whatsapp'], true)) {
        $onChannel = array_values(array_filter($list, fn($c) => $c['channel'] === $channelHint));
        if ($onChannel) {
            $list = $onChannel;
        }
    }
    if (!$list) {
        return ['none' => true];
    }
    $top = $list[0];
    $second = $list[1] ?? null;
    if (!$second) {
        return $top['score'] >= 45 ? ['unique' => $top] : ['candidates' => $list];
    }
    // Stesso nome e stesso canale (lo stesso contatto con due identificatori): prendo quello più recente.
    if ($top['channel'] === $second['channel'] && names_norm($top['name']) === names_norm($second['name'])) {
        return ['unique' => $top];
    }
    if ($top['score'] >= 80 && $top['score'] - $second['score'] >= 10) {
        return ['unique' => $top];
    }
    return ['candidates' => array_slice($list, 0, 5)];
}

function names_label(array $c): string
{
    return $c['name'] . ' (' . ($c['channel'] === 'whatsapp' ? 'WhatsApp' : 'Telegram') . ')';
}
