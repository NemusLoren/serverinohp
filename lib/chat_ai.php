<?php
declare(strict_types=1);

// Chat AI: conversazioni salvate (come ChatGPT). Ogni chat ha un titolo, un modello e uno storico.
// Il modello gira sul server (Ollama). Lo storico vive nel database: tabelle ai_chats e ai_messages.
// Ogni risposta salva anche le statistiche di generazione (token, token/s, tempo).

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/llm_local.php';

const CHAT_AI_MAX_CHARS = 4000;      // lunghezza massima di un messaggio
const CHAT_AI_CONTEXT_CHARS = 12000; // quanto storico passo al modello (i messaggi più vecchi cadono via)

function chat_ai_schema(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS ai_chats (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL DEFAULT \'\',
        model TEXT NOT NULL DEFAULT \'\',
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    )');
    db()->exec('CREATE TABLE IF NOT EXISTS ai_messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        chat_id INTEGER NOT NULL,
        role TEXT NOT NULL,
        content TEXT NOT NULL,
        ts INTEGER NOT NULL,
        meta TEXT NOT NULL DEFAULT \'\'
    )');
    // Per le installazioni fatte prima della colonna statistiche.
    $cols = array_column(db()->query('PRAGMA table_info(ai_messages)')->fetchAll(), 'name');
    if (!in_array('meta', $cols, true)) {
        db()->exec("ALTER TABLE ai_messages ADD COLUMN meta TEXT NOT NULL DEFAULT ''");
    }
    db()->exec('CREATE INDEX IF NOT EXISTS idx_ai_messages_chat ON ai_messages(chat_id, id)');
}

function chat_ai_list(): array
{
    return db()->query('SELECT id, title, model, updated_at FROM ai_chats ORDER BY updated_at DESC LIMIT 200')->fetchAll();
}

function chat_ai_create(): int
{
    $now = time();
    $model = llm_model_for('chat');
    db()->prepare('INSERT INTO ai_chats (title, model, created_at, updated_at) VALUES (\'\', ?, ?, ?)')
        ->execute([$model, $now, $now]);
    return (int)db()->lastInsertId();
}

function chat_ai_get(int $id): ?array
{
    $st = db()->prepare('SELECT id, title, model, updated_at FROM ai_chats WHERE id = ?');
    $st->execute([$id]);
    $chat = $st->fetch();
    if (!$chat) {
        return null;
    }
    $st = db()->prepare('SELECT role, content, ts, meta FROM ai_messages WHERE chat_id = ? ORDER BY id');
    $st->execute([$id]);
    $messages = [];
    foreach ($st->fetchAll() as $m) {
        $stats = $m['meta'] !== '' ? json_decode($m['meta'], true) : null;
        $messages[] = ['role' => $m['role'], 'content' => $m['content'], 'ts' => $m['ts'], 'stats' => $stats];
    }
    $chat['messages'] = $messages;
    return $chat;
}

function chat_ai_rename(int $id, string $title): void
{
    $title = trim(mb_substr($title, 0, 80));
    db()->prepare('UPDATE ai_chats SET title = ? WHERE id = ?')->execute([$title, $id]);
}

function chat_ai_set_model(int $id, string $model): void
{
    if (!llm_model_name_ok($model)) {
        throw new RuntimeException('Nome modello non valido.');
    }
    db()->prepare('UPDATE ai_chats SET model = ? WHERE id = ?')->execute([$model, $id]);
}

function chat_ai_delete(int $id): void
{
    db()->prepare('DELETE FROM ai_messages WHERE chat_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM ai_chats WHERE id = ?')->execute([$id]);
}

// Manda un messaggio nella chat e salva domanda e risposta.
// Ritorna ['answer' => testo, 'stats' => statistiche di generazione].
function chat_ai_send(int $chatId, string $text): array
{
    $text = trim($text);
    if ($text === '') {
        throw new RuntimeException('Scrivi un messaggio.');
    }
    if (mb_strlen($text) > CHAT_AI_MAX_CHARS) {
        throw new RuntimeException('Messaggio troppo lungo (massimo ' . CHAT_AI_MAX_CHARS . ' caratteri).');
    }
    $chat = chat_ai_get($chatId);
    if ($chat === null) {
        throw new RuntimeException('Chat non trovata.');
    }

    // Storico: parto dai messaggi più recenti e mi fermo quando supero il budget di caratteri.
    $history = [];
    $budget = CHAT_AI_CONTEXT_CHARS;
    foreach (array_reverse($chat['messages']) as $m) {
        $len = mb_strlen($m['content']);
        if ($len > $budget) {
            break;
        }
        $budget -= $len;
        array_unshift($history, ['role' => $m['role'], 'content' => $m['content']]);
    }

    $system = 'Sei l\'assistente personale di Leandro, sul suo server domestico. Rispondi in italiano, chiaro e utile. '
        . 'Non puoi eseguire comandi né inviare messaggi. Se non sai una cosa, dillo.';
    require_once __DIR__ . '/agent.php';
    $memory = agent_memory_context();
    if ($memory !== '') {
        $system .= "\nCose che sai di Leandro (usale solo se servono):\n" . $memory;
    }
    $messages = array_merge([['role' => 'system', 'content' => $system]], $history, [['role' => 'user', 'content' => $text]]);

    $model = $chat['model'] !== '' ? $chat['model'] : llm_model_for('chat');
    $result = llm_chat_full($messages, $model);
    $answer = $result['text'];
    $stats = $result['stats'];

    $now = time();
    $ins = db()->prepare('INSERT INTO ai_messages (chat_id, role, content, ts, meta) VALUES (?, ?, ?, ?, ?)');
    $ins->execute([$chatId, 'user', $text, $now, '']);
    $ins->execute([$chatId, 'assistant', $answer, $now, json_encode($stats, JSON_UNESCAPED_UNICODE)]);
    $title = $chat['title'] !== '' ? $chat['title'] : mb_substr($text, 0, 50);
    db()->prepare('UPDATE ai_chats SET title = ?, updated_at = ? WHERE id = ?')->execute([$title, $now, $chatId]);
    return ['answer' => $answer, 'stats' => $stats];
}
