<?php
declare(strict_types=1);

// Scarica un modello Ollama in background e aggiorna lo stato (llm_pull) con l'avanzamento.
// Avviato dalla pagina Chat AI: php pull.php <nome-modello>. Non riceve nulla dalla rete pubblica.

require_once __DIR__ . '/../../lib/llm_local.php';

$name = $argv[1] ?? '';
if (!llm_model_name_ok($name)) {
    state_set('llm_pull', json_encode(['name' => $name, 'status' => 'errore', 'error' => 'nome non valido', 'at' => time()]));
    exit(1);
}

state_set('llm_pull', json_encode(['name' => $name, 'status' => 'in corso', 'percent' => 0, 'at' => time()]));

$buffer = '';
$lastSave = 0;
$error = null;
$done = false;

$ch = curl_init(LLM_LOCAL_BASE . '/api/pull');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['name' => $name, 'stream' => true], JSON_UNESCAPED_UNICODE),
    CURLOPT_TIMEOUT => 0,
    CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$buffer, &$lastSave, &$error, &$done, $name) {
        $buffer .= $chunk;
        while (($nl = strpos($buffer, "\n")) !== false) {
            $line = substr($buffer, 0, $nl);
            $buffer = substr($buffer, $nl + 1);
            $ev = json_decode($line, true);
            if (!is_array($ev)) {
                continue;
            }
            if (isset($ev['error'])) {
                $error = (string)$ev['error'];
            }
            $percent = null;
            if (!empty($ev['total']) && isset($ev['completed'])) {
                $percent = (int)round($ev['completed'] / $ev['total'] * 100);
            }
            if (($ev['status'] ?? '') === 'success') {
                $done = true;
            }
            // Salvo al massimo una volta al secondo, per non scrivere troppo nel database.
            if (time() - $lastSave >= 1 || $done || $error !== null) {
                state_set('llm_pull', json_encode([
                    'name' => $name,
                    'status' => $error !== null ? 'errore' : ($done ? 'completato' : (string)($ev['status'] ?? 'in corso')),
                    'percent' => $percent,
                    'error' => $error,
                    'at' => time(),
                ], JSON_UNESCAPED_UNICODE));
                $lastSave = time();
            }
        }
        return strlen($chunk);
    },
]);
curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

if ($error === null && !$done) {
    $error = $curlErr !== '' ? $curlErr : ('Ollama ha risposto con codice ' . $code);
}
state_set('llm_pull', json_encode([
    'name' => $name,
    'status' => $error === null ? 'completato' : 'errore',
    'percent' => $error === null ? 100 : null,
    'error' => $error,
    'at' => time(),
], JSON_UNESCAPED_UNICODE));
exit($error === null ? 0 : 1);
