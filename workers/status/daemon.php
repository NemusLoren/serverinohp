<?php
declare(strict_types=1);

// Demone di stato: campiona ogni 5 secondi alimentazione, batteria, temperature, disco,
// Wi-Fi, Tailscale e servizi. Gira come servizio utente di leandro (non serve sudo).
// Il risultato va nello state (status_last), che la dashboard legge.

require_once __DIR__ . '/../../lib/status.php';
require_once __DIR__ . '/../../lib/briefing.php';
require_once __DIR__ . '/../../lib/vnc.php';
require_once __DIR__ . '/../../lib/agent_rules.php';
require_once __DIR__ . '/../../lib/selfheal.php';

// Una sola istanza alla volta.
$lockDir = getenv('XDG_RUNTIME_DIR') ?: sys_get_temp_dir();
$lock = fopen($lockDir . '/serverino-status.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

while (true) {
    $start = microtime(true);
    try {
        status_sample();
    } catch (Throwable $e) {
        error_log('status daemon: ' . $e->getMessage());
    }
    try {
        briefing_tick(); // riepiloghi del mattino e della sera
    } catch (Throwable $e) {
        error_log('briefing: ' . $e->getMessage());
    }
    try {
        agent_tick(); // iniziativa: promemoria eventi, messaggi dei preferiti, mail urgenti
    } catch (Throwable $e) {
        error_log('agent: ' . $e->getMessage());
    }
    try {
        heal_tick(); // auto-riparazione dei servizi
    } catch (Throwable $e) {
        error_log('heal: ' . $e->getMessage());
    }
    try {
        vnc_tick(); // controllo remoto a richiesta, con spegnimento automatico
    } catch (Throwable $e) {
        error_log('vnc: ' . $e->getMessage());
    }
    $rest = 5.0 - (microtime(true) - $start);
    usleep((int)(max(0.0, $rest) * 1000000));
}
