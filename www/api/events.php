<?php
declare(strict_types=1);
// Eventi del calendario del server (importati, sincronizzati o a mano) per un intervallo di date: li usa il Todo.
require __DIR__ . '/../../lib/db.php';
require __DIR__ . '/../../lib/web.php';
require_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$from = (string)($_GET['from'] ?? '');
$to = (string)($_GET['to'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    http_response_code(400);
    echo json_encode(['error' => 'intervallo non valido']);
    exit;
}
$a = strtotime($from . ' 00:00');
$b = strtotime($to . ' 00:00');
if ($a === false || $b === false || $b < $a || $b - $a > 120 * 86400) {
    http_response_code(400);
    echo json_encode(['error' => 'intervallo non valido']);
    exit;
}
$st = db()->prepare('SELECT id, title, starts_at, ends_at, all_day, location, source FROM events WHERE starts_at >= ? AND starts_at < ? ORDER BY starts_at, all_day DESC LIMIT 2000');
$st->execute([$a, $b + 86400]);
$out = [];
foreach ($st->fetchAll() as $e) {
    $allDay = (int)$e['all_day'] === 1;
    $out[] = [
        'id' => (int)$e['id'],
        'title' => (string)$e['title'],
        'date' => date('Y-m-d', (int)$e['starts_at']),
        'time' => $allDay ? '' : date('H:i', (int)$e['starts_at']),
        'endTime' => (!$allDay && $e['ends_at']) ? date('H:i', (int)$e['ends_at']) : '',
        'location' => (string)($e['location'] ?? ''),
        'source' => (string)$e['source'],
    ];
}
echo json_encode(['events' => $out], JSON_UNESCAPED_UNICODE);
