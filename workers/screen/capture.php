<?php
declare(strict_types=1);

// Cattura lo schermo ogni 10 secondi e tiene solo l'ultima immagine (nessuno storico).
// Gira come utente leandro, perché lo schermo appartiene alla sua sessione grafica.
// Il file sta fuori dalla web root e viene servito solo dopo il login (api/screen.php).

require_once __DIR__ . '/../../lib/env.php';

@chmod(dirname(getenv('DB_PATH') ?: '/var/lib/home/home.sqlite') . '/screen', 02750);
$base = getenv('DB_PATH') ? dirname((string)getenv('DB_PATH')) : '/var/lib/home';
$dir = $base . '/screen';
if (!is_dir($dir) && !mkdir($dir, 02750, true) && !is_dir($dir)) {
    fwrite(STDERR, "cartella screenshot non creabile\n");
    exit(1);
}

while (true) {
    $start = microtime(true);
    $tmp = $dir . '/.capture.png';
    $out = [];
    $rc = 1;
    exec('timeout 20 gnome-screenshot -f ' . escapeshellarg($tmp) . ' 2>&1', $out, $rc);
    if ($rc === 0 && is_file($tmp) && filesize($tmp) > 0) {
        @chmod($tmp, 0640); // leggibile dal gruppo www-data (la pagina), non dagli altri
        rename($tmp, $dir . '/latest.png'); // sostituzione atomica: la pagina non legge mai un file a metà
    } else {
        error_log('screen capture: ' . mb_substr(implode(' ', $out), 0, 200));
    }
    $rest = 10.0 - (microtime(true) - $start);
    usleep((int)(max(0.0, $rest) * 1000000));
}
