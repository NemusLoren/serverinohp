<?php
declare(strict_types=1);

// Controllo remoto a richiesta (solo loggati).
//  GET                    → stato: acceso o no, minuti rimasti, indirizzo da usare
//  POST action=on|extend|off [minutes=15|30|60]  (header X-CSRF)
require __DIR__ . '/../../lib/db.php';
require __DIR__ . '/../../lib/web.php';
require __DIR__ . '/../../lib/vnc.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
bootstrap_session();
if (empty($_SESSION['auth'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Accesso richiesto.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        http_response_code(400);
        echo json_encode(['error' => 'Token di sicurezza non valido: ricarica la pagina.']);
        exit;
    }
    $in = json_decode((string)file_get_contents('php://input'), true);
    try {
        vnc_request((string)($in['action'] ?? ''), (int)($in['minutes'] ?? 30));
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

// L'indirizzo è quello con cui stai aprendo la pagina: via Tailscale è l'IP del tailnet.
$host = (string)($_SERVER['SERVER_ADDR'] ?? '');
echo json_encode(vnc_status() + ['address' => $host !== '' ? $host . ':5900' : '']);
