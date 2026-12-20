<?php
declare(strict_types=1);

// API della Chat AI: GET restituisce lo storico, POST invia un messaggio e riceve la risposta.
require __DIR__ . '/../../lib/web.php';
require __DIR__ . '/../../lib/chat_ai.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function chat_reply(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

bootstrap_session();
if (empty($_SESSION['auth'])) {
    chat_reply(401, ['error' => 'Accesso richiesto.']);
}

chat_ai_schema();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    chat_reply(200, ['messages' => chat_ai_history()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    chat_reply(405, ['error' => 'Metodo non consentito.']);
}
if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
    chat_reply(400, ['error' => 'Token di sicurezza non valido.']);
}

$payload = json_decode((string)file_get_contents('php://input'), true);
$text = is_array($payload) ? (string)($payload['message'] ?? '') : '';

try {
    $answer = chat_ai_answer($text);
} catch (RuntimeException $e) {
    chat_reply(422, ['error' => $e->getMessage()]);
}

chat_ai_save('user', trim($text));
chat_ai_save('assistant', $answer);
chat_reply(200, ['answer' => $answer]);
