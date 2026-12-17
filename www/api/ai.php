<?php
declare(strict_types=1);

// Endpoint AI per Todo: usa Bedrock con la chiave del server, così la chiave non va mai nel browser.
require __DIR__ . '/../../lib/web.php';
require __DIR__ . '/../../lib/db.php';
require __DIR__ . '/../../lib/bedrock.php';

header('Content-Type: application/json; charset=utf-8');

function ai_reply(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

bootstrap_session();
if (empty($_SESSION['auth'])) {
    ai_reply(401, ['error' => ['message' => 'Sessione scaduta: ricarica la pagina e accedi di nuovo.']]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ai_reply(405, ['error' => ['message' => 'Metodo non consentito.']]);
}
if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
    ai_reply(400, ['error' => ['message' => 'Token di sicurezza non valido: ricarica la pagina.']]);
}
if (!bedrock_key_present()) {
    ai_reply(503, ['error' => ['message' => 'Bedrock non è configurato sul server (manca BEDROCK_API_KEY).']]);
}

$in = json_decode((string)file_get_contents('php://input'), true);
$system = mb_substr((string)($in['system'] ?? ''), 0, 8000);
$user = mb_substr((string)($in['user'] ?? ''), 0, 20000);
if ($user === '') {
    ai_reply(400, ['error' => ['message' => 'Richiesta vuota.']]);
}

$pdo = db();
$get = function (string $k, string $def) use ($pdo): string {
    $st = $pdo->prepare('SELECT v FROM state WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return ($v === false || $v === '') ? $def : (string)$v;
};
$region = $get('bedrock_region', 'eu-central-1');
$model = $get('bedrock_model', '');
if ($model === '') {
    ai_reply(400, ['error' => ['message' => 'Nessun modello Bedrock scelto: vai in Impostazioni e salva un modello.']]);
}

try {
    $text = bedrock_chat($region, $model, $system, $user, 8192);
} catch (Throwable $e) {
    ai_reply(502, ['error' => ['message' => 'Bedrock non ha risposto: ' . $e->getMessage()]]);
}
ai_reply(200, ['text' => $text]);
