<?php
declare(strict_types=1);

// Utility web condivise: escape, sessione, CSRF, redirect, accesso.

function h(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function bootstrap_session(): void
{
    date_default_timezone_set('Europe/Rome');
    if (session_status() === PHP_SESSION_ACTIVE) {
        return; // le impostazioni della sessione si cambiano solo prima di session_start()
    }
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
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
