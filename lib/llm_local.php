<?php
declare(strict_types=1);

// Modello locale (Ollama, solo 127.0.0.1): risponde a domande semplici e interpreta i comandi.
// Non invia nulla da solo: ogni invio passa dalla conferma su Telegram.
// Se il modello non risponde o sbaglia formato, il chiamante usa Bedrock.

const LLM_LOCAL_URL = 'http://127.0.0.1:11434/api/generate';
const LLM_LOCAL_MODEL = 'qwen2.5:3b';

// Chiamata a Ollama. Ritorna il testo generato, o null se non disponibile o in errore.
function llm_local_generate(string $system, string $user, bool $json, int $maxTokens = 300, int $timeout = 60): ?string
{
    $payload = [
        'model' => LLM_LOCAL_MODEL,
        'system' => $system,
        'prompt' => $user,
        'stream' => false,
        'options' => ['num_predict' => $maxTokens, 'temperature' => 0.2],
    ];
    if ($json) {
        $payload['format'] = 'json';
    }
    $ch = curl_init(LLM_LOCAL_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => $timeout,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) {
        return null;
    }
    $data = json_decode((string)$body, true);
    $text = is_array($data) ? trim((string)($data['response'] ?? '')) : '';
    return $text === '' ? null : $text;
}

// Risposta breve a una domanda semplice. Null se il modello locale non risponde.
function llm_local_answer(string $question): ?string
{
    $system = 'Sei un assistente personale in italiano. Rispondi in modo breve e gentile, massimo tre frasi. '
        . 'Se non sai qualcosa, dillo. Non fingere di aver inviato messaggi o eseguito azioni.';
    return llm_local_generate($system, $question, false, 200, 45);
}
