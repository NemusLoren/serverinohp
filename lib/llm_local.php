<?php
declare(strict_types=1);

// Modelli locali (Ollama, solo 127.0.0.1). Due usi separati, ognuno con il suo modello:
//  - 'auto': automazioni (Telegram, programmazione, risposte rapide). Default qwen2.5:3b.
//  - 'chat': conversazioni nella pagina Chat AI. Default qwen2.5:3b.
// Ogni invio passa comunque dalla conferma su Telegram: il modello non invia nulla da solo.
// Se il modello non risponde o sbaglia formato, il chiamante usa Bedrock.

require_once __DIR__ . '/db.php';

const LLM_LOCAL_BASE = 'http://127.0.0.1:11434';
const LLM_LOCAL_MODEL = 'qwen2.5:3b'; // default di fabbrica, usato se non è stato scelto altro

// Modello scelto per un uso ('auto' o 'chat'). Si cambia dalla pagina Chat AI.
function llm_model_for(string $purpose): string
{
    $key = $purpose === 'chat' ? 'llm_chat_model' : 'llm_auto_model';
    $name = trim(state_get($key, ''));
    return $name !== '' ? $name : LLM_LOCAL_MODEL;
}

// Nome modello accettato: lettere, cifre e . _ / : - (es. qwen2.5:3b, llama3.2:1b).
function llm_model_name_ok(string $name): bool
{
    return (bool)preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._\/:-]{0,99}$/', $name);
}

// Chiamata semplice (un solo messaggio). Ritorna il testo, o null se non disponibile o in errore.
function llm_local_generate(string $system, string $user, bool $json, int $maxTokens = 300, int $timeout = 60, ?string $model = null): ?string
{
    $payload = [
        'model' => $model ?? llm_model_for('auto'),
        'system' => $system,
        'prompt' => $user,
        'stream' => false,
        'options' => ['num_predict' => $maxTokens, 'temperature' => 0.2],
    ];
    if ($json) {
        $payload['format'] = 'json';
    }
    [$code, $body] = llm_http('POST', '/api/generate', $payload, $timeout);
    if ($body === null || $code !== 200) {
        return null;
    }
    $data = json_decode($body, true);
    $text = is_array($data) ? trim((string)($data['response'] ?? '')) : '';
    return $text === '' ? null : $text;
}

// Conversazione con storico: messages = [['role'=>'system|user|assistant','content'=>...], ...].
// Ritorna solo il testo della risposta; lancia RuntimeException con un motivo leggibile se fallisce.
function llm_chat(array $messages, string $model, int $maxTokens = 600, int $timeout = 180): string
{
    return llm_chat_full($messages, $model, $maxTokens, $timeout)['text'];
}

// Come llm_chat, ma restituisce anche le statistiche di Ollama: ['text' => ..., 'stats' => [...]].
// stats: token in ingresso e in uscita, velocità di generazione (token/s) e tempo totale in secondi.
function llm_chat_full(array $messages, string $model, int $maxTokens = 600, int $timeout = 180): array
{
    $payload = [
        'model' => $model,
        'messages' => $messages,
        'stream' => false,
        'options' => ['num_predict' => $maxTokens, 'temperature' => 0.4],
    ];
    [$code, $body] = llm_http('POST', '/api/chat', $payload, $timeout);
    if ($body === null) {
        throw new RuntimeException('Il modello locale non risponde.');
    }
    if ($code !== 200) {
        $err = json_decode($body, true);
        throw new RuntimeException('Modello: ' . ($err['error'] ?? ('errore ' . $code)));
    }
    $data = json_decode($body, true);
    $text = trim((string)($data['message']['content'] ?? ''));
    if ($text === '') {
        throw new RuntimeException('Il modello non ha prodotto una risposta.');
    }
    $evalCount = (int)($data['eval_count'] ?? 0);
    $evalNs = (int)($data['eval_duration'] ?? 0);
    $stats = [
        'model' => $model,
        'tokens_in' => (int)($data['prompt_eval_count'] ?? 0),
        'tokens_out' => $evalCount,
        'tps' => $evalNs > 0 ? round($evalCount / ($evalNs / 1e9), 1) : null,
        'seconds' => round(((int)($data['total_duration'] ?? 0)) / 1e9, 1),
    ];
    return ['text' => $text, 'stats' => $stats];
}

// Modelli caricati in memoria adesso (quanta RAM occupano). Lista vuota se nessuno è caricato.
function llm_loaded(): array
{
    [$code, $body] = llm_http('GET', '/api/ps', null, 5);
    if ($body === null || $code !== 200) {
        return [];
    }
    $data = json_decode($body, true);
    $out = [];
    foreach (($data['models'] ?? []) as $m) {
        $out[] = [
            'name' => (string)($m['name'] ?? ''),
            'ram_gb' => round((float)($m['size'] ?? 0) / 1073741824, 2),
        ];
    }
    return $out;
}

// Modelli installati: [['name', 'size_gb', 'modified']...]. Lancia eccezione se Ollama non risponde.
function llm_models_installed(): array
{
    [$code, $body] = llm_http('GET', '/api/tags', null, 10);
    if ($body === null || $code !== 200) {
        throw new RuntimeException('Ollama non risponde.');
    }
    $data = json_decode($body, true);
    $out = [];
    foreach (($data['models'] ?? []) as $m) {
        $out[] = [
            'name' => (string)($m['name'] ?? ''),
            'size_gb' => round((float)($m['size'] ?? 0) / 1073741824, 2),
            'modified' => (string)($m['modified_at'] ?? ''),
        ];
    }
    return $out;
}

// Elimina un modello. Non elimina quello in uso come default: prima va cambiato il default.
function llm_model_delete(string $name): void
{
    if (!llm_model_name_ok($name)) {
        throw new RuntimeException('Nome modello non valido.');
    }
    foreach (['auto', 'chat'] as $purpose) {
        if (llm_model_for($purpose) === $name) {
            throw new RuntimeException("Il modello «$name» è in uso per " . ($purpose === 'chat' ? 'la chat' : 'le automazioni') . '. Scegline un altro prima.');
        }
    }
    // Prima lo scarico dalla memoria (keep_alive 0), altrimenti resta caricato fino alla scadenza.
    llm_http('POST', '/api/generate', ['model' => $name, 'keep_alive' => 0], 20);
    [$code, $body] = llm_http('DELETE', '/api/delete', ['model' => $name], 30);
    if ($code !== 200) {
        $err = $body ? json_decode($body, true) : null;
        throw new RuntimeException('Eliminazione non riuscita: ' . ($err['error'] ?? ('errore ' . $code)));
    }
}

// Scarica un modello dalla memoria senza eliminarlo (es. dopo un periodo di inattività).
function llm_model_unload(string $name): void
{
    if (!llm_model_name_ok($name)) {
        throw new RuntimeException('Nome modello non valido.');
    }
    llm_http('POST', '/api/generate', ['model' => $name, 'keep_alive' => 0], 20);
}

// Richiesta HTTP verso Ollama. Ritorna [codice, corpo] oppure [0, null] se non raggiungibile.
function llm_http(string $method, string $path, ?array $payload, int $timeout): array
{
    $ch = curl_init(LLM_LOCAL_BASE . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
    ];
    if ($payload !== null) {
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body === false ? null : (string)$body];
}

// Risposta breve a una domanda semplice. Null se il modello locale non risponde.
function llm_local_answer(string $question): ?string
{
    $system = 'Sei un assistente personale in italiano. Rispondi in modo breve e gentile, massimo tre frasi. '
        . 'Se non sai qualcosa, dillo. Non fingere di aver inviato messaggi o eseguito azioni.';
    return llm_local_generate($system, $question, false, 200, 45);
}
