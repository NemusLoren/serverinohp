<?php
// Verifica rapida che PHP risponda. Non espone phpinfo().
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok'     => true,
    'php'    => PHP_VERSION,
    'sqlite' => class_exists('SQLite3') ? SQLite3::version()['versionString'] : null,
    'time'   => date('c'),
], JSON_PRETTY_PRINT), "\n";
