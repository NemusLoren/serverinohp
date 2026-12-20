<?php
declare(strict_types=1);

// Lettura e aggiunta task nel file della Todo sul server (todo.json, lo stesso della pagina Todo).
// La pagina sceglie la copia con updatedAt più recente, quindi un task aggiunto qui compare alla prossima apertura.

require_once __DIR__ . '/todo_sync.php';

function todo_load(): array
{
    $p = todo_data_path();
    $d = is_file($p) ? json_decode((string)file_get_contents($p), true) : null;
    return is_array($d) ? $d : ['version' => 1, 'tags' => [], 'lists' => [], 'tasks' => []];
}

// Task non completati, non archiviati e di liste non archiviate. Aggiunge '_list' (nome lista).
function todo_open_tasks(array $d): array
{
    $lists = [];
    foreach ($d['lists'] ?? [] as $l) {
        $lists[$l['id'] ?? ''] = $l;
    }
    $out = [];
    foreach ($d['tasks'] ?? [] as $t) {
        if (!empty($t['completed']) || !empty($t['archived'])) {
            continue;
        }
        $l = $lists[$t['listId'] ?? ''] ?? null;
        if ($l && !empty($l['archived'])) {
            continue;
        }
        $t['_list'] = (string)($l['name'] ?? '');
        $out[] = $t;
    }
    return $out;
}

// Lista di destinazione: per nome se indicata, altrimenti «Oggi & Priorità» o la prima non archiviata.
function todo_pick_list(array $d, string $name = ''): ?array
{
    $active = array_values(array_filter($d['lists'] ?? [], fn($l) => empty($l['archived'])));
    if ($name !== '') {
        foreach ($active as $l) {
            if (mb_strtolower((string)($l['name'] ?? '')) === mb_strtolower($name)) {
                return $l;
            }
        }
    }
    foreach ($active as $l) {
        if (($l['id'] ?? '') === 'list-daily') {
            return $l;
        }
    }
    return $active[0] ?? null;
}

// Aggiunge un task. Lettura-modifica-scrittura con blocco, così non si perdono modifiche concorrenti.
function todo_add_task(string $title, string $due = '', string $priority = 'medium', string $listName = ''): array
{
    $title = mb_substr(trim($title), 0, 300);
    if ($title === '') {
        throw new InvalidArgumentException('Titolo vuoto.');
    }
    if ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
        $due = '';
    }
    if (!in_array($priority, ['low', 'medium', 'high'], true)) {
        $priority = 'medium';
    }
    $lock = fopen(todo_data_path() . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Todo occupata, riprova.');
    }
    try {
        $d = todo_load();
        $list = todo_pick_list($d, $listName);
        if (!$list) {
            throw new RuntimeException('Nessuna lista nella Todo: creane una dalla pagina Todo.');
        }
        $now = gmdate('Y-m-d\TH:i:s') . '.000Z';
        $task = [
            'id' => 'task-' . base_convert((string)(int)(microtime(true) * 1000), 10, 36) . bin2hex(random_bytes(2)),
            'listId' => $list['id'],
            'title' => $title,
            'notes' => '',
            'priority' => $priority,
            'dueDate' => $due,
            'remindAt' => '',
            'notifiedFor' => '',
            'recurrence' => 'none',
            'checklist' => [],
            'tagIds' => [],
            'completed' => false,
            'completedAt' => '',
            'archived' => false,
            'createdAt' => $now,
        ];
        $d['tasks'][] = $task;
        $d['updatedAt'] = $now;
        if (!todo_save($d)) {
            throw new RuntimeException('Salvataggio della Todo non riuscito.');
        }
        return ['task' => $task, 'list' => (string)($list['name'] ?? '')];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
