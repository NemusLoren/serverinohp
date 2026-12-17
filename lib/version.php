<?php
declare(strict_types=1);

// Versione attualmente installata sul server: legge il commit di HEAD direttamente da .git.
// Il sync porta /var/www/home su origin/main, quindi questo è il commit di GitHub.
function app_version(): array
{
    $gitDir = dirname(__DIR__) . '/.git';
    $head = @file_get_contents($gitDir . '/HEAD');
    if ($head === false) {
        return ['hash' => 'n/d', 'when' => ''];
    }
    $head = trim($head);
    $hash = '';
    $refFile = null;
    if (str_starts_with($head, 'ref: ')) {
        $ref = substr($head, 5);
        $refFile = $gitDir . '/' . $ref;
        $hash = trim((string)@file_get_contents($refFile));
        if ($hash === '') {
            // il ref può essere solo in packed-refs
            foreach (@file($gitDir . '/packed-refs', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (str_ends_with($line, ' ' . $ref)) {
                    $hash = explode(' ', $line)[0];
                    break;
                }
            }
        }
    } else {
        $hash = $head;
    }

    $when = '';
    if ($refFile !== null && is_file($refFile)) {
        $when = date('d/m H:i', (int)filemtime($refFile));
    }
    return ['hash' => $hash !== '' ? substr($hash, 0, 7) : 'n/d', 'when' => $when];
}
