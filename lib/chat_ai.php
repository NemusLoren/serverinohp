<?php
declare(strict_types=1);

// Chat AI nella dashboard: conversazione con il modello locale (Ollama, solo sul server).
// Lo storico vive nel database, tabella ai_chat. Niente dati esterni: il modello resta sul server.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/llm_local.php';

const CHAT_AI_MAX_CHARS = 1500;
const CHAT_AI_CONTEXT = 8; // ultimi messaggi passati al modello

function chat_ai_schema(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS ai_chat (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        role TEXT NOT NULL,
        content TEXT NOT NULL,
        ts INTEGER NOT NULL
    )');
}

function chat_ai_history(int $limit = 60): array
{
    $st = db()->prepare('SELECT id, role, content, ts FROM ai_chat ORDER BY id DESC LIMIT ?');
    $st->bindValue(1, $limit, PDO::PARAM_INT);
    $st->execute();
    return array_reverse($st->fetchAll());
}

function chat_ai_save(string $role, string $content): void
{
    db()->prepare('INSERT INTO ai_chat (role, content, ts) VALUES (?, ?, ?)')
        ->execute([$role, $content, time()]);
}

// Risponde a un messaggio dell'utente. Restituisce la risposta, o lancia un'eccezione con un messaggio leggibile.
function chat_ai_answer(string $userText): string
{
    $userText = trim($userText);
    if ($userText === '') {
        throw new RuntimeException('Scrivi un messaggio.');
    }
    if (mb_strlen($userText) > CHAT_AI_MAX_CHARS) {
        throw new RuntimeException('Messaggio troppo lungo (massimo ' . CHAT_AI_MAX_CHARS . ' caratteri).');
    }

    chat_ai_schema();
    // Contesto: ultimi messaggi della conversazione, senza quello appena scritto (lo aggiungo io sotto).
    $recent = array_slice(chat_ai_history(CHAT_AI_CONTEXT), -CHAT_AI_CONTEXT);
    $lines = [];
    foreach ($recent as $m) {
        $who = $m['role'] === 'user' ? 'Utente' : 'Assistente';
        $lines[] = $who . ': ' . $m['content'];
    }
    $prompt = ($lines ? "Conversazione finora:\n" . implode("\n", $lines) . "\n\n" : '')
        . 'Messaggio attuale dell\'utente: ' . $userText;

    $system = 'Sei l\'assistente personale di Leandro, sul suo server domestico. Rispondi in italiano, '
        . 'in modo breve e chiaro (massimo cinque frasi). Non inventare dati: se non sai, dillo. '
        . 'Non puoi eseguire comandi né inviare messaggi.';

    $answer = llm_local_generate($system, $prompt, false, 400, 90);
    if ($answer === null || trim($answer) === '') {
        throw new RuntimeException('Il modello locale non ha risposto. Riprova tra poco.');
    }
    return trim($answer);
}
