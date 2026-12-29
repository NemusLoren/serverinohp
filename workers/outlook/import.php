<?php
declare(strict_types=1);
// Riceve da sync.mjs un calendario .ics e sostituisce gli eventi sincronizzati futuri.

$lib = is_file(__DIR__ . '/../../lib/ics.php') ? __DIR__ . '/../../lib' : '/var/www/home/lib';
require $lib . '/ics.php';

try {
    $r = ics_import((string)stream_get_contents(STDIN), 'sync');
    echo 'Importati nella dashboard: ' . $r['events'] . " eventi\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Importazione non riuscita: ' . $e->getMessage() . "\n");
    exit(1);
}
