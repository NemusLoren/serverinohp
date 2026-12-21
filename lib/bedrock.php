<?php
declare(strict_types=1);

// Client minimale per Amazon Bedrock con chiave API singola (Bearer).
// La chiave sta in /etc/home-dashboard/env come BEDROCK_API_KEY, mai nel repo.

require_once __DIR__ . '/env.php';

// Regioni ammesse (allowlist: il server non chiama mai host arbitrari).
const BEDROCK_REGIONS = [
    'eu-central-1' => 'Francoforte',
    'eu-west-1' => 'Irlanda',
    'eu-west-3' => 'Parigi',
    'us-east-1' => 'Virginia del Nord',
    'us-west-2' => 'Oregon',
];

function bedrock_key_present(): bool
{
    return (env_get('BEDROCK_API_KEY', '') ?? '') !== '';
}

function bedrock_assert_region(string $region): void
{
    if (!array_key_exists($region, BEDROCK_REGIONS)) {
        throw new InvalidArgumentException('Regione non ammessa: ' . $region);
    }
}

// Chiamata HTTP con Bearer token. Restituisce il JSON o lancia un'eccezione con il messaggio di AWS.
function bedrock_call(string $url, ?array $body = null): array
{
    $key = env_get('BEDROCK_API_KEY', '') ?? '';
    if ($key === '') {
        throw new RuntimeException('BEDROCK_API_KEY mancante in /etc/home-dashboard/env');
    }

    $headers = ['Authorization: Bearer ' . $key, 'Accept: application/json'];
    $ch = curl_init($url);
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);

    if ($raw === false) {
        throw new RuntimeException('Connessione fallita: ' . $err);
    }
    $json = json_decode((string)$raw, true);
    if ($status >= 400) {
        $msg = is_array($json) ? ($json['message'] ?? $json['Message'] ?? null) : null;
        throw new RuntimeException(($msg ?: 'Errore HTTP ' . $status) . ' (HTTP ' . $status . ')');
    }
    return is_array($json) ? $json : [];
}

// Modelli di testo disponibili nella regione, più i profili di inferenza
// (per molti modelli, in Europa, il profilo "eu." è l'unico che funziona davvero).
// Elenco dei modelli: si chiede ad AWS al massimo una volta all'ora per regione (era ~1 s a ogni apertura di Impostazioni).
function bedrock_models(string $region, bool $refresh = false): array
{
    bedrock_assert_region($region);
    $key = 'bedrock_models_' . $region;
    if (!$refresh) {
        $cached = json_decode(state_get($key, ''), true);
        if (is_array($cached) && time() - (int)($cached['at'] ?? 0) < 3600 && is_array($cached['models'] ?? null)) {
            return $cached['models'];
        }
    }
    $out = [];

    $profiles = bedrock_call("https://bedrock.$region.amazonaws.com/inference-profiles?maxResults=1000");
    foreach ($profiles['inferenceProfileSummaries'] ?? [] as $p) {
        $out[] = [
            'id' => $p['inferenceProfileId'],
            'name' => '[profilo] ' . ($p['inferenceProfileName'] ?? $p['inferenceProfileId']),
        ];
    }

    $models = bedrock_call("https://bedrock.$region.amazonaws.com/foundation-models?byOutputModality=TEXT");
    foreach ($models['modelSummaries'] ?? [] as $m) {
        $types = $m['inferenceTypesSupported'] ?? [];
        if (!in_array('ON_DEMAND', $types, true)) {
            continue; // senza ON_DEMAND va usato il profilo di inferenza
        }
        $out[] = [
            'id' => $m['modelId'],
            'name' => trim(($m['providerName'] ?? '') . ' ' . ($m['modelName'] ?? $m['modelId'])),
        ];
    }

    usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    state_set($key, json_encode(['at' => time(), 'models' => $out], JSON_UNESCAPED_UNICODE));
    return $out;
}

// Prova reale: manda un messaggio breve al modello scelto e restituisce la risposta e il tempo.
// Chat con system prompt, usata dall'AI di Todo. Restituisce solo il testo.
function bedrock_chat(string $region, string $modelId, string $system, string $user, int $maxTokens = 2048): string
{
    bedrock_assert_region($region);
    $r = bedrock_call('https://bedrock-runtime.' . $region . '.amazonaws.com/model/' . rawurlencode($modelId) . '/converse', [
        'system' => [['text' => $system]],
        'messages' => [['role' => 'user', 'content' => [['text' => $user]]]],
        'inferenceConfig' => ['maxTokens' => $maxTokens],
    ]);
    $text = '';
    foreach ($r['output']['message']['content'] ?? [] as $part) {
        $text .= $part['text'] ?? '';
    }
    return trim($text);
}

function bedrock_converse(string $region, string $modelId, string $prompt): array
{
    bedrock_assert_region($region);
    $t0 = microtime(true);
    $r = bedrock_call(
        "https://bedrock-runtime.$region.amazonaws.com/model/" . rawurlencode($modelId) . '/converse',
        [
            'messages' => [['role' => 'user', 'content' => [['text' => $prompt]]]],
            // Alcuni modelli usano parte dei token per ragionare prima di rispondere:
            // con 120 la risposta può restare vuota (stopReason = max_tokens).
            'inferenceConfig' => ['maxTokens' => 1024],
        ]
    );
    $text = '';
    foreach ($r['output']['message']['content'] ?? [] as $part) {
        $text .= $part['text'] ?? '';
    }
    return [
        'text' => trim($text),
        'ms' => (int)round((microtime(true) - $t0) * 1000),
        'stop' => (string)($r['stopReason'] ?? ''),
        'out_tokens' => (int)($r['usage']['outputTokens'] ?? 0),
    ];
}
