<?php
declare(strict_types=1);

// API posta (JSON). Il web mette in coda, il worker esegue su Thunderbird.
require __DIR__ . '/../../lib/web.php';
require __DIR__ . '/../../lib/mail.php';

header('Content-Type: application/json; charset=utf-8');

function mail_reply(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

bootstrap_session();
if (empty($_SESSION['auth'])) {
    mail_reply(401, ['error' => 'Accesso richiesto.']);
}

$action = (string)($_GET['action'] ?? '');

if ($action === 'health') {
    mail_reply(200, mail_health());
}

if ($action === 'prio' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    mail_reply(200, ['prio' => mail_prio_list()]);
}

if ($action === 'prio_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        mail_reply(400, ['error' => 'Token di sicurezza non valido: ricarica la pagina.']);
    }
    $in = json_decode((string)file_get_contents('php://input'), true);
    mail_reply(200, ['saved' => mail_prio_save(is_array($in['items'] ?? null) ? $in['items'] : [])]);
}

if ($action === 'job') {
    $job = mail_job((int)($_GET['id'] ?? 0));
    if (!$job) {
        mail_reply(404, ['error' => 'Job non trovato.']);
    }
    mail_reply(200, $job);
}

if ($action === 'enqueue' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        mail_reply(400, ['error' => 'Token di sicurezza non valido: ricarica la pagina.']);
    }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) {
        mail_reply(400, ['error' => 'Richiesta non valida.']);
    }
    try {
        $id = mail_enqueue((string)($in['tool'] ?? ''), is_array($in['arguments'] ?? null) ? $in['arguments'] : [], 'web');
    } catch (InvalidArgumentException $e) {
        mail_reply(400, ['error' => $e->getMessage()]);
    }
    mail_reply(202, ['job_id' => $id]);
}

mail_reply(400, ['error' => 'Azione sconosciuta.']);
