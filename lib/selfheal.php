<?php
declare(strict_types=1);

// Auto-riparazione: se un servizio resta fermo per più di 45 secondi lo riavvia, ne legge il log per capire perché,
// e ti scrive cosa ha trovato e cosa ha fatto. Solo riavvii di servizi in un elenco chiuso:
//  - servizi UTENTE (serverino-mail-worker): systemctl --user, senza sudo
//  - servizi di SISTEMA (telegram, whatsapp, nginx, php-fpm): solo se hai installato la regola sudo dedicata
//    (vedi deploy/sudoers/serverino-heal); altrimenti ti dico il comando da lanciare.
// Dopo 3 riavvii in un'ora smette e ti chiede di intervenire. Si può mettere in pausa dalla pagina Agente.

require_once __DIR__ . '/agent.php';

const HEAL_USER = ['serverino-mail-worker'];
const HEAL_SYSTEM = ['telegram-worker', 'whatsapp-worker', 'nginx', 'php8.3-fpm'];
const HEAL_AFTER = 45;
const HEAL_MAX_PER_HOUR = 3;

// Capisce la causa probabile dalle ultime righe del log del servizio.
function heal_diagnose(string $unit, bool $user): string
{
    $cmd = 'journalctl ' . ($user ? '--user ' : '') . '-u ' . escapeshellarg($unit) . ' -n 40 --no-pager -o cat 2>&1';
    $log = (string)shell_exec($cmd);
    $rules = [
        '/Bad MAC|loggedOut|logged out|restart required|statusCode: 401/i' => 'sessione da rinnovare (probabile nuovo QR di WhatsApp)',
        '/ETIMEDOUT|ENOTFOUND|EAI_AGAIN|Could not resolve|Connection timed out|ECONNRESET|ENETUNREACH|network is unreachable/i' => 'rete assente o instabile',
        '/database is locked|SQLITE_BUSY/i' => 'database occupato',
        '/Out of memory|oom-kill|Killed process/i' => 'memoria esaurita',
        '/Address already in use|EADDRINUSE/i' => 'porta già occupata',
        '/TOKEN mancante|Parse error|Fatal error|Cannot find module/i' => 'errore di configurazione o di codice',
    ];
    $cause = 'causa non chiara';
    foreach ($rules as $re => $label) {
        if (preg_match($re, $log)) {
            $cause = $label;
            break;
        }
    }
    $lines = array_values(array_filter(array_map('trim', explode("\n", $log))));
    $last = $lines ? mb_substr(agent_redact((string)end($lines)), 0, 140) : '';
    return $cause . ($last !== '' ? " — ultima riga: $last" : '');
}

function heal_restart(string $unit, bool $user): bool
{
    $cmd = $user
        ? 'systemctl --user restart ' . escapeshellarg($unit) . ' 2>&1'
        : 'sudo -n /usr/bin/systemctl restart ' . escapeshellarg($unit) . ' 2>&1';
    exec($cmd, $out, $rc);
    return $rc === 0;
}

function heal_tick(): void
{
    static $last = 0;
    if (time() - $last < 10) {
        return;
    }
    $last = time();
    if (!agent_rule_on('self_heal') || (int)state_get('heal_pause_until', '0') > time()) {
        return;
    }
    $st = json_decode(state_get('status_last', ''), true);
    if (!is_array($st) || time() - (int)($st['at'] ?? 0) > 60) {
        return; // senza dati freschi non decido niente
    }

    $down = [];
    foreach (($st['services'] ?? []) as $name => $up) {
        if (!$up && in_array($name, HEAL_SYSTEM, true)) {
            $down[$name] = false;
        }
    }
    // Il worker della posta gira come servizio utente: lo considero fermo se non batte da oltre 2 minuti.
    $mw = $st['mail_worker'] ?? [];
    if (($mw['age'] ?? null) !== null && (int)$mw['age'] >= 120) {
        $down['serverino-mail-worker'] = true;
    }

    $since = json_decode(state_get('heal_since', '{}'), true);
    $since = is_array($since) ? $since : [];
    $pending = json_decode(state_get('heal_pending', '{}'), true);
    $pending = is_array($pending) ? $pending : [];
    $hist = json_decode(state_get('heal_hist', '{}'), true);
    $hist = is_array($hist) ? $hist : [];

    // Servizi tornati attivi: se li avevo riavviati io, lo verifico e lo dico.
    foreach ($pending as $name => $at) {
        if (!isset($down[$name])) {
            unset($pending[$name]);
            agent_log('riparazione', 'notify', 'verificato', "$name di nuovo attivo dopo il riavvio");
            agent_notify("✅ $name è di nuovo attivo.", true);
        } elseif (time() - (int)$at > 90) {
            unset($pending[$name]); // riavviato ma ancora giù: se ne riparla al prossimo giro (con il limite orario)
            unset($since[$name]);
        }
    }
    foreach (array_keys($since) as $name) {
        if (!isset($down[$name])) {
            unset($since[$name]);
        }
    }

    foreach ($down as $name => $isUser) {
        $since[$name] ??= time();
        if (time() - (int)$since[$name] < HEAL_AFTER || isset($pending[$name])) {
            continue;
        }
        $user = in_array($name, HEAL_USER, true);
        $tries = array_values(array_filter((array)($hist[$name] ?? []), fn($t) => (int)$t > time() - 3600));
        $why = heal_diagnose($name, $user);
        $downFor = time() - (int)$since[$name];

        if (count($tries) >= HEAL_MAX_PER_HOUR) {
            if (($hist[$name . '_esc'] ?? 0) < time() - 3600) {
                agent_notify("⚠ $name continua a fermarsi (" . count($tries) . " riavvii nell'ultima ora). Causa: $why. Ho smesso di riavviarlo: serve un tuo intervento.", true);
                agent_log('riparazione', 'notify', 'errore', "$name: troppi riavvii, mi fermo", 'agente', $why);
                $hist[$name . '_esc'] = time();
            }
            continue;
        }

        if (heal_restart($name, $user)) {
            $tries[] = time();
            $pending[$name] = time();
            agent_log('riparazione', 'notify', 'fatto', "Riavviato $name (fermo da {$downFor}s)", 'agente', $why);
            agent_notify("🔧 $name era fermo da {$downFor}s. Causa probabile: $why. L'ho riavviato.", true);
        } else {
            // Niente sudo per i servizi di sistema: lo dico una sola volta per fermo, con il comando esatto.
            if (!isset($hist[$name . '_proposed']) || $hist[$name . '_proposed'] !== $since[$name]) {
                $hist[$name . '_proposed'] = $since[$name];
                agent_notify("⚠ $name è fermo da {$downFor}s. Causa probabile: $why. Non posso riavviarlo da solo: sul server lancia «sudo systemctl restart {$name}».", true);
                agent_log('riparazione', 'ask', 'chiesto', "$name fermo: serve il tuo sudo", 'agente', $why);
            }
        }
        $hist[$name] = $tries;
    }

    state_set('heal_since', json_encode($since));
    state_set('heal_pending', json_encode($pending));
    state_set('heal_hist', json_encode($hist));
}
