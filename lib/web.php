<?php
declare(strict_types=1);

// Utility web condivise: escape, sessione, CSRF, redirect, accesso.

function h(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// URL di un file statico con la data di modifica: il browser lo tiene in cache e lo riscarica solo se cambia.
function asset(string $path): string
{
    $f = __DIR__ . '/../www/' . $path;
    return $path . '?v=' . (is_file($f) ? filemtime($f) : 0);
}

function bootstrap_session(): void
{
    static $done = false;
    date_default_timezone_set('Europe/Rome');
    if ($done || session_status() === PHP_SESSION_ACTIVE) {
        return; // una sola volta per richiesta: la sessione può essere già stata letta e rilasciata
    }
    $done = true;
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
    // Le richieste di sola lettura (GET) leggono la sessione e la rilasciano subito: PHP altrimenti la blocca per tutta
    // la durata della richiesta e gli aggiornamenti automatici (stato, misuratori) mettono in coda le altre pagine.
    // Se la pagina deve scrivere nella sessione (messaggio di esito da mostrare una volta, token CSRF mancante)
    // la riapro normalmente, prima di qualsiasi output.
    if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        session_start(['read_and_close' => true]);
        if (isset($_SESSION['flash']) || (!empty($_SESSION['auth']) && empty($_SESSION['csrf']))) {
            session_start();
        }
        return;
    }
    session_start();
}

function csrf(): string
{
    bootstrap_session();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function check_csrf(): void
{
    bootstrap_session();
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Token CSRF non valido.');
    }
}

function go(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function require_login(): void
{
    bootstrap_session();
    if (empty($_SESSION['auth'])) {
        go('login.php');
    }
}
