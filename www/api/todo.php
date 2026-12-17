<?php
declare(strict_types=1);

// Todo sul server: una sola copia, letta e salvata da Todo nel browser.
// Il file sta fuori dalla web root (accanto al database) e viene esportato su GitHub dal worker.
require __DIR__ . '/../../lib/web.php';
require __DIR__ . '/../../lib/todo_sync.php';

header('Content-Type: application/json; charset=utf-8');

function todo_reply(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

bootstrap_session();
if (empty($_SESSION['auth'])) {
    todo_reply(401, ['error' => 'Accesso richiesto.']);
}
if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
    todo_reply(400, ['error' => 'Token di sicurezza non valido.']);
}

$path = todo_data_path();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!is_file($path)) {
        todo_reply(200, ['data' => null]);
    }
    $raw = (string)file_get_contents($path);
    $data = json_decode($raw, true);
    todo_reply(200, ['data' => is_array($data) ? $data : null]);
}

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $raw = (string)file_get_contents('php://input');
    if (strlen($raw) > 5 * 1024 * 1024) {
        todo_reply(413, ['error' => 'Dati troppo grandi.']);
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['lists'], $data['tasks']) || !is_array($data['lists']) || !is_array($data['tasks'])) {
        todo_reply(400, ['error' => 'Formato Todo non valido.']);
    }
    if (!todo_save($data)) {
        todo_reply(500, ['error' => 'Salvataggio non riuscito.']);
    }
    todo_reply(200, ['ok' => true, 'updatedAt' => $data['updatedAt'] ?? null]);
}

todo_reply(405, ['error' => 'Metodo non consentito.']);
