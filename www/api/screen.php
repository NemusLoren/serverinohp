<?php
declare(strict_types=1);

// Schermo del server, a richiesta. Solo per chi è loggato.
//  GET            → ultima immagine (PNG)
//  GET ?action=status → stato della richiesta (richiesta, completata, immagine presente)
//  POST (X-CSRF)  → chiede al demone di fare uno screenshot adesso
require __DIR__ . '/../../lib/db.php';
require __DIR__ . '/../../lib/web.php';

bootstrap_session();
if (empty($_SESSION['auth'])) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Accesso richiesto.';
    exit;
}

$base = getenv('DB_PATH') ? dirname((string)getenv('DB_PATH')) : '/var/lib/home';
$file = $base . '/screen/latest.png';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        http_response_code(400);
        echo json_encode(['error' => 'Token di sicurezza non valido.']);
        exit;
    }
    state_set('screen_request', (string)time());
    echo json_encode(['ok' => true, 'requested' => time()]);
    exit;
}

if (($_GET['action'] ?? '') === 'status') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'requested' => (int)state_get('screen_request', '0'),
        'done' => (int)state_get('screen_done', '0'),
        'has_image' => is_file($file),
        'image_at' => is_file($file) ? filemtime($file) : null,
    ]);
    exit;
}

if (!is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Nessuno screenshot ancora.';
    exit;
}
header('Content-Type: image/png');
header('Cache-Control: no-store');
readfile($file);
