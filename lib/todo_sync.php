<?php
declare(strict_types=1);

// Todo sul server e export verso il repo privato su GitHub (todo-sync).
// Solo dati della Todo: nessun codice e nessuna credenziale nel repo.

require_once __DIR__ . '/env.php';

const TODO_SYNC_REPO = 'git@github-todo:NemusLoren/todo-sync.git';

// Il file della Todo sta accanto al database, fuori dalla web root.
function todo_data_path(): string
{
    $db = (string)env_get('DB_PATH', '/var/lib/home/home.sqlite');
    return dirname($db) . '/todo.json';
}

// Scrive in modo atomico: prima un file temporaneo, poi lo rinomino.
function todo_save(array $data): bool
{
    $path = todo_data_path();
    $tmp = $path . '.tmp';
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false || file_put_contents($tmp, $json) === false) {
        return false;
    }
    @chmod($tmp, 0664);
    return rename($tmp, $path);
}

// Copia la Todo nel clone locale del repo e, se è cambiata, fa commit e push.
// Chiamata dal worker ogni 5 minuti (gira come leandro, che ha la chiave del repo).
function todo_export(string $cloneDir = '/var/lib/home/todo-sync'): string
{
    $src = todo_data_path();
    if (!is_file($src)) {
        return 'nessun dato';
    }
    if (!is_dir($cloneDir . '/.git')) {
        $cmd = 'git clone -q ' . escapeshellarg(TODO_SYNC_REPO) . ' ' . escapeshellarg($cloneDir) . ' 2>&1';
        exec($cmd, $out, $code);
        if ($code !== 0) {
            return 'clone fallito: ' . mb_substr(implode(' ', $out), 0, 200);
        }
    }
    $dst = $cloneDir . '/todo.json';
    $new = (string)file_get_contents($src);
    if (is_file($dst) && hash_equals((string)file_get_contents($dst), $new)) {
        return 'invariato';
    }
    file_put_contents($dst, $new);

    $g = 'git -C ' . escapeshellarg($cloneDir) . ' ';
    exec($g . 'add todo.json 2>&1', $o1, $c1);
    exec($g . '-c user.name=serverino -c user.email=serverino@localhost commit -q -m ' . escapeshellarg('sync todo ' . date('Y-m-d H:i')) . ' 2>&1', $o2, $c2);
    if ($c2 !== 0) {
        return 'commit non fatto: ' . mb_substr(implode(' ', $o2), 0, 200);
    }
    exec($g . 'push -q origin HEAD:main 2>&1', $o3, $c3);
    return $c3 === 0 ? 'esportato' : 'push fallito: ' . mb_substr(implode(' ', $o3), 0, 200);
}
