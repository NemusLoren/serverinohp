<?php
declare(strict_types=1);
// Restituisce la sezione Stato del server, per l'aggiornamento ogni 5 secondi della home.
require __DIR__ . '/../../lib/db.php';
require __DIR__ . '/../../lib/web.php';
require __DIR__ . '/../../lib/status.php';
require_login();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/../partials/status_widget.php';
