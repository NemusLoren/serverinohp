<?php
declare(strict_types=1);

// API della Chat AI. GET ?action=list|get|models|meters. POST (JSON + X-CSRF) per tutte le modifiche.
require __DIR__ . '/../../lib/web.php';
require __DIR__ . '/../../lib/chat_ai.php';
require __DIR__ . '/../../lib/status.php';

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

// Stato dei modelli: installati, default per chat e automazioni, avanzamento del download.
function chat_models_payload(): array
{
    $installed = [];
    $error = null;
    try {
        $installed = llm_models_installed();
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
    $pull = json_decode(state_get('llm_pull', ''), true);
    return [
        'installed' => $installed,
        'error' => $error,
        'chat_model' => llm_model_for('chat'),
        'auto_model' => llm_model_for('auto'),
        'pull' => is_array($pull) ? $pull : null,
    ];
}

// Lancette live: CPU, temperatura, memoria del sistema, carico, e RAM occupata dai modelli caricati.
function chat_meters_payload(): array
{
    $st = json_decode(state_get('status_last', ''), true);
    $st = is_array($st) ? $st : [];
    $mem = $st['memory'] ?? [];
    $memPct = ($mem['total_gb'] ?? 0) > 0
        ? round((1 - ($mem['available_gb'] ?? 0) / $mem['total_gb']) * 100, 1)
        : null;
    return [
        'at' => $st['at'] ?? null,
        'cpu' => $st['cpu']['total'] ?? null,
        'load' => $st['cpu']['load'][0] ?? null,
        'cores' => count($st['cpu']['cores'] ?? []),
        'temp' => $st['temps']['max'] ?? null,
        'mem_pct' => $memPct,
        'mem_total_gb' => $mem['total_gb'] ?? null,
        'mem_free_gb' => $mem['available_gb'] ?? null,
        'models_ram' => llm_loaded(),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = (string)($_GET['action'] ?? 'list');
    if ($action === 'list') {
        chat_reply(200, ['chats' => chat_ai_list()]);
    }
    if ($action === 'get') {
        $chat = chat_ai_get((int)($_GET['id'] ?? 0));
        if ($chat === null) {
            chat_reply(404, ['error' => 'Chat non trovata.']);
        }
        chat_reply(200, ['chat' => $chat]);
    }
    if ($action === 'models' || $action === 'pull_status') {
        chat_reply(200, chat_models_payload());
    }
    if ($action === 'meters') {
        chat_reply(200, chat_meters_payload());
    }
    chat_reply(400, ['error' => 'Azione non riconosciuta.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    chat_reply(405, ['error' => 'Metodo non consentito.']);
}
if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
    chat_reply(400, ['error' => 'Token di sicurezza non valido.']);
}

$in = json_decode((string)file_get_contents('php://input'), true);
$in = is_array($in) ? $in : [];
$action = (string)($in['action'] ?? '');

try {
    switch ($action) {
        case 'new':
            chat_reply(200, ['id' => chat_ai_create()]);
            break;

        case 'send':
            set_time_limit(200);
            $res = chat_ai_send((int)($in['chat_id'] ?? 0), (string)($in['message'] ?? ''));
            chat_reply(200, $res);
            break;

        case 'rename':
            chat_ai_rename((int)($in['chat_id'] ?? 0), (string)($in['title'] ?? ''));
            chat_reply(200, ['ok' => true]);
            break;

        case 'delete':
            chat_ai_delete((int)($in['chat_id'] ?? 0));
            chat_reply(200, ['ok' => true]);
            break;

        case 'set_model':
            chat_ai_set_model((int)($in['chat_id'] ?? 0), (string)($in['model'] ?? ''));
            chat_reply(200, ['ok' => true]);
            break;

        case 'set_default':
            // Il default va scelto tra i modelli installati, per l'uso indicato.
            $purpose = (string)($in['purpose'] ?? '');
            $name = (string)($in['model'] ?? '');
            if (!in_array($purpose, ['chat', 'auto'], true) || !llm_model_name_ok($name)) {
                throw new RuntimeException('Scelta non valida.');
            }
            $names = array_column(llm_models_installed(), 'name');
            if (!in_array($name, $names, true)) {
                throw new RuntimeException('Il modello non è installato: scaricalo prima.');
            }
            state_set($purpose === 'chat' ? 'llm_chat_model' : 'llm_auto_model', $name);
            chat_reply(200, ['ok' => true]);
            break;

        case 'pull':
            $name = (string)($in['model'] ?? '');
            if (!llm_model_name_ok($name)) {
                throw new RuntimeException('Nome modello non valido (es. qwen2.5:3b).');
            }
            $pull = json_decode(state_get('llm_pull', ''), true);
            if (is_array($pull) && ($pull['status'] ?? '') === 'in corso' && time() - (int)($pull['at'] ?? 0) < 600) {
                throw new RuntimeException('Un download è già in corso: aspetta che finisca.');
            }
            // Il download va in background: la pagina segue l'avanzamento da pull_status.
            $script = __DIR__ . '/../../workers/llm/pull.php';
            exec('nohup php ' . escapeshellarg($script) . ' ' . escapeshellarg($name) . ' >/dev/null 2>&1 &');
            chat_reply(200, ['ok' => true]);
            break;

        case 'model_delete':
            llm_model_delete((string)($in['model'] ?? ''));
            chat_reply(200, ['ok' => true]);
            break;

        default:
            chat_reply(400, ['error' => 'Azione non riconosciuta.']);
    }
} catch (RuntimeException $e) {
    chat_reply(422, ['error' => $e->getMessage()]);
}
