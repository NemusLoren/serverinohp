<?php
declare(strict_types=1);

// Screenshot a richiesta: non cattura nulla finché non premi «Aggiorna schermo» nella dashboard.
// La richiesta arriva nello stato (screen_request); il demone la controlla ogni secondo e cattura una volta.
// Tiene solo l'ultima immagine (latest.png), sostituita in modo atomico. Gira come utente leandro.

require_once __DIR__ . '/../../lib/db.php';

$base = getenv('DB_PATH') ? dirname((string)getenv('DB_PATH')) : '/var/lib/home';
$dir = $base . '/screen';
if (!is_dir($dir) && !mkdir($dir, 02750, true) && !is_dir($dir)) {
    fwrite(STDERR, "cartella screenshot non creabile\n");
    exit(1);
}
@chmod($dir, 02750);

while (true) {
    $requested = (int)state_get('screen_request', '0');
    $done = (int)state_get('screen_done', '0');
    // Una richiesta vale solo per 60 secondi: se è scaduta, la chiudo senza catturare.
    if ($requested > $done) {
        if (time() - $requested <= 60) {
            $tmp = $dir . '/.capture.png';
            $out = [];
            $rc = 1;
            exec('timeout 20 gnome-screenshot -f ' . escapeshellarg($tmp) . ' 2>&1', $out, $rc);
            if ($rc === 0 && is_file($tmp) && filesize($tmp) > 0) {
                @chmod($tmp, 0640); // leggibile dal gruppo www-data (la pagina), non dagli altri
                rename($tmp, $dir . '/latest.png'); // sostituzione atomica
            } else {
                error_log('screen capture: ' . mb_substr(implode(' ', $out), 0, 200));
            }
        }
        state_set('screen_done', (string)time());
    }
    sleep(1);
}
