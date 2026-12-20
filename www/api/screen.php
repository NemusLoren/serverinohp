<?php
declare(strict_types=1);

// Ultimo screenshot dello schermo del server. Solo per chi è loggato.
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
if (!is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Nessuno screenshot ancora.';
    exit;
}

header('Content-Type: image/png');
header('Cache-Control: no-store');
readfile($file);
