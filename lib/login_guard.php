<?php
declare(strict_types=1);

// Protezione del login: conta i tentativi falliti per IP (saldo a finestre scorrevoli)
// e blocca in modo progressivo chi sbaglia troppo. Nessun dato in chiaro dell'IP:
// la chiave è solo l'hash sha256. I conteggi vivono nella tabella «state» (come il resto
// dei contatori del server), così funzionano anche se la sessione non esiste ancora.

require_once __DIR__ . '/db.php';

const LOGIN_GUARD_WINDOW = 600;  // secondi della finestra scorrevole
const LOGIN_GUARD_MAX = 5;       // fallimenti consentiti nella finestra
const LOGIN_GUARD_BASE = 60;    // durata del blocco: 60s, poi raddoppia
const LOGIN_GUARD_CAP = 3600;  // tetto massimo del blocco (1 ora)

// Registro dei tentativi di un IP: {falliti: [timestamp...], blocked_until: ts, block_n: numero}
function login_guard_load(string $ip): array
{
    $raw = state_get('login_guard_' . hash('sha256', strtolower(trim($ip))), '');
    if ($raw === '') {
        return ['falliti' => [], 'blocked_until' => 0, 'block_n' => 0];
    }
    $d = json_decode($raw, true);
    if (!is_array($d)) {
        return ['falliti' => [], 'blocked_until' => 0, 'block_n' => 0];
    }
    return [
        'falliti' => array_values(array_map('intval', is_array($d['falliti'] ?? null) ? $d['falliti'] : [])),
        'blocked_until' => (int)($d['blocked_until'] ?? 0),
        'block_n' => (int)($d['block_n'] ?? 0),
    ];
}

function login_guard_save(string $ip, array $d): void
{
    state_set('login_guard_' . hash('sha256', strtolower(trim($ip))), json_encode([
        'falliti' => array_values(array_map('intval', $d['falliti'])),
        'blocked_until' => (int)$d['blocked_until'],
        'block_n' => (int)$d['block_n'],
    ]));
}

// Pulisci i tentativi vecchi: la finestra scivola in avanti.
function login_guard_prune(array $d): array
{
    $now = time();
    $d['falliti'] = array_values(array_filter($d['falliti'], static fn(int $t): bool => $t > $now - LOGIN_GUARD_WINDOW));
    return $d;
}

function login_guard_lockout(array $d): int
{
    return max(0, (int)$d['blocked_until'] - time());
}

function login_guard_status(string $ip): array
{
    $d = login_guard_load($ip);
    $d = login_guard_prune($d);
    return [
        'falliti' => count($d['falliti']),
        'max' => LOGIN_GUARD_MAX,
        'blocked' => login_guard_lockout($d) > 0,
        'retry_after' => login_guard_lockout($d),
    ];
}

// Registra un tentativo fallito. Se si supera il massimo, scatta il blocco
// (il blocco si allunga a ogni tentativi consecutivo: 60s, 120s, 240s… fino a 1ora).
function login_guard_fail(string $ip): array
{
    $d = login_guard_prune(login_guard_load($ip));
    $d['falliti'][] = time();
    $out = ['falliti' => count($d['falliti']), 'max' => LOGIN_GUARD_MAX, 'blocked' => false, 'retry_after' => 0];
    if (count($d['falliti']) >= LOGIN_GUARD_MAX) {
        $d['block_n'] = max(0, (int)$d['block_n']) + 1;
        $dur = min(LOGIN_GUARD_CAP, LOGIN_GUARD_BASE * (2 ** (max(0, (int)$d['block_n']) - 1)));
        $d['blocked_until'] = time() + $dur;
        $d['falliti'] = []; // riparte pulito dopo il blocco
        $out['blocked'] = true;
        $out['retry_after'] = $dur;
    }
    login_guard_save($ip, $d);
    return $out;
}

// Azzerare i contatori dopo un login riuscito.
function login_guard_reset(string $ip): void
{
    state_set('login_guard_' . hash('sha256', strtolower(trim($ip))), '');
}
