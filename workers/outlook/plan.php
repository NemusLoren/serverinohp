<?php
declare(strict_types=1);
// Prepara il commento dell'agente poco prima dei riepiloghi del mattino e della sera.
// Uso: php plan.php            solo se è l'ora e non è già pronto
//      php plan.php morning    subito (anche evening)

$lib = is_file(__DIR__ . '/../../lib/calendar.php') ? __DIR__ . '/../../lib' : '/var/www/home/lib';
require $lib . '/briefing.php';

$forced = $argv[1] ?? '';
foreach (briefing_times() as $kind => $at) {
    $due = $at !== '' && time() >= strtotime("today $at") - 45 * 60 && !cal_comment($kind);
    if ($forced === '' ? !$due : $forced !== $kind) {
        continue;
    }
    try {
        echo cal_comment_generate($kind) ? "Commento $kind pronto\n" : "Commento $kind non prodotto\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "Commento $kind: " . $e->getMessage() . "\n");
    }
}
