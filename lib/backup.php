<?php
declare(strict_types=1);

// Backup del database SQLite: copia consistente con VACUUM INTO, verifica di integrità,
// rotazione (tiene le ultime 14 copie). Non richiede sudo: la cartella è accanto al database.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/status.php';

function backup_dir(): string
{
    $dbPath = getenv('DB_PATH') ?: '/var/lib/home/home.sqlite';
    return dirname($dbPath) . '/backups';
}

function backup_run(): string
{
    $dir = backup_dir();
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('cartella di backup non creabile');
    }
    $file = $dir . '/home-' . date('Ymd-His') . '.sqlite';
    db()->exec('VACUUM INTO ' . db()->quote($file));

    // Verifica: riapro la copia e controllo l'integrità.
    $copy = new PDO('sqlite:' . $file);
    $check = (string)$copy->query('PRAGMA integrity_check')->fetchColumn();
    $copy = null;
    @chmod($file, 0600); // le copie contengono dati personali: solo chi le ha create
    if ($check !== 'ok') {
        @unlink($file);
        throw new RuntimeException('copia non valida: ' . $check);
    }

    // Rotazione: tengo le ultime 14.
    $files = glob($dir . '/home-*.sqlite') ?: [];
    sort($files);
    foreach (array_slice($files, 0, max(0, count($files) - 14)) as $old) {
        @unlink($old);
    }

    $mb = round((float)filesize($file) / 1048576, 1);
    $msg = date('d/m H:i') . " · ok · {$mb} MB · " . min(14, count($files)) . ' copie';
    state_set('backup_last', $msg);
    return $msg;
}
