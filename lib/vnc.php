<?php
declare(strict_types=1);

// Controllo remoto (VNC) a richiesta: spento di norma, si accende dalla Home per un tempo limitato.
// Il web scrive la richiesta nello state; il demone di stato (utente leandro) avvia/ferma il servizio utente.
// Il servizio ascolta solo sul tailnet e il firewall blocca la porta altrove.

require_once __DIR__ . '/db.php';

const VNC_UNIT = 'serverino-vnc';
const VNC_MINUTES = [15, 30, 60];
const VNC_MAX_TOTAL = 120 * 60; // mai oltre 2 ore da adesso, anche prolungando

// Stato letto dal web (non può chiamare systemctl dell'utente leandro).
function vnc_status(): array
{
    $until = (int)state_get('vnc_until', '0');
    $on = $until > time() && state_get('vnc_active', '0') === '1';
    return [
        'on' => $on,
        'pending' => state_get('vnc_request', '') !== '',
        'until' => $on ? $until : 0,
        'left_min' => $on ? (int)ceil(($until - time()) / 60) : 0,
    ];
}

// Richiesta dal web. $action: on | extend | off.
function vnc_request(string $action, int $minutes = 30): void
{
    if (!in_array($action, ['on', 'extend', 'off'], true)) {
        throw new InvalidArgumentException('Azione non valida.');
    }
    if ($minutes !== 0 && !in_array($minutes, VNC_MINUTES, true)) {
        $minutes = 30;
    }
    state_set('vnc_request', $action . ':' . $minutes);
}

function vnc_unit_active(): bool
{
    exec('systemctl --user is-active ' . VNC_UNIT . ' 2>/dev/null', $o, $rc);
    return $rc === 0;
}

function vnc_systemctl(string $verb): void
{
    exec('systemctl --user ' . $verb . ' ' . VNC_UNIT . ' 2>&1', $o, $rc);
    if ($rc !== 0) {
        error_log('vnc ' . $verb . ': ' . implode(' ', $o));
    }
}

// Chiamata dal demone di stato (ogni ciclo): esegue le richieste, spegne alla scadenza,
// e non lascia il servizio acceso se nessuno lo ha chiesto.
function vnc_tick(): void
{
    static $last = 0;
    if (time() - $last < 2) {
        return;
    }
    $last = time();

    $req = state_get('vnc_request', '');
    if ($req !== '') {
        state_set('vnc_request', '');
        [$act, $min] = array_pad(explode(':', $req, 2), 2, '30');
        $until = (int)state_get('vnc_until', '0');
        if ($act === 'on') {
            $until = time() + (int)$min * 60;
            vnc_systemctl('start');
        } elseif ($act === 'extend' && $until > time()) {
            $until = min($until + (int)$min * 60, time() + VNC_MAX_TOTAL);
        } else {
            $until = 0;
            vnc_systemctl('stop');
        }
        state_set('vnc_until', (string)$until);
    }

    $until = (int)state_get('vnc_until', '0');
    $active = vnc_unit_active();
    if ($until > 0 && time() >= $until) {
        vnc_systemctl('stop');
        state_set('vnc_until', '0');
        $until = 0;
        $active = false;
    }
    if ($active && $until === 0) {
        vnc_systemctl('stop'); // acceso senza richiesta dalla Home: lo spengo
        $active = false;
    }
    state_set('vnc_active', $active ? '1' : '0');
}
