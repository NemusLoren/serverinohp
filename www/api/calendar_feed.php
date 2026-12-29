<?php
declare(strict_types=1);
// Prossimi 14 giorni di calendario per lo script dei Promemoria sul Mac. Sola lettura.
// Si accede con il codice generato dalla pagina Calendario, inviato nell'intestazione (mai nell'indirizzo).
require __DIR__ . '/../../lib/calendar.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$hash = state_get('cal_feed_hash', '');
$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
if ($hash === '' || !str_starts_with($auth, 'Bearer ') || !hash_equals($hash, hash('sha256', substr($auth, 7)))) {
    http_response_code(401);
    echo json_encode(['error' => 'codice non valido']);
    exit;
}
$out = [];
foreach (cal_events(strtotime('today 00:00'), strtotime('+14 days 00:00')) as $e) {
    if ($e['free'] || cal_end($e) < time()) {
        continue; // festività, compleanni e impegni già finiti
    }
    $out[] = [
        'key' => md5($e['starts_at'] . '|' . $e['title']),
        'title' => $e['title'],
        'start' => (int)$e['starts_at'],
        'allDay' => (bool)$e['all_day'],
        'location' => (string)$e['location'],
        'high' => $e['level'] === 'alta',
        'teams' => $e['teams'],
    ];
}
echo json_encode(['events' => $out], JSON_UNESCAPED_UNICODE);
