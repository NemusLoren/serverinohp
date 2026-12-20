<?php
declare(strict_types=1);

// Stato del server: alimentazione, batteria, temperature, disco, memoria, servizi.
// Legge solo file di sistema e comandi che non richiedono sudo. Il worker di posta
// chiama status_sample() ogni minuto e salva il risultato nello state (status_last).
// Gli avvisi di cambio stato finiscono nella coda outbox per Telegram al proprietario.

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/db.php';

function status_file(string $path): ?string
{
    $v = @file_get_contents($path);
    return $v === false ? null : trim($v);
}

function status_power(): array
{
    $ac = null;
    $batDir = null;
    foreach (glob('/sys/class/power_supply/*') ?: [] as $dir) {
        $type = status_file("$dir/type");
        if ($type === 'Mains' || $type === 'USB') {
            $on = status_file("$dir/online");
            if ($on !== null) {
                $ac = ($ac === true) || $on === '1';
            }
        } elseif ($type === 'Battery' && $batDir === null) {
            $batDir = $dir;
        }
    }

    $out = ['ac' => $ac, 'battery_pct' => null, 'battery_state' => null, 'health_pct' => null, 'cycles' => null];
    if ($batDir !== null) {
        $out['battery_pct'] = (int)status_file("$batDir/capacity");
        $out['battery_state'] = status_file("$batDir/status") ?? '';
        $full = (float)(status_file("$batDir/energy_full") ?? status_file("$batDir/charge_full") ?? 0);
        $design = (float)(status_file("$batDir/energy_full_design") ?? status_file("$batDir/charge_full_design") ?? 0);
        $out['health_pct'] = $design > 0 ? (int)round($full / $design * 100) : null;
        $cycles = status_file("$batDir/cycle_count");
        $out['cycles'] = ($cycles !== null && $cycles !== '') ? (int)$cycles : null;
    }
    return $out;
}

function status_temps(): array
{
    $zones = [];
    foreach (glob('/sys/class/thermal/thermal_zone*') ?: [] as $dir) {
        $temp = status_file("$dir/temp");
        if ($temp === null || !is_numeric($temp)) {
            continue;
        }
        $c = (float)$temp / 1000;
        if ($c <= 0 || $c > 150) {
            continue; // valore non plausibile
        }
        $zones[status_file("$dir/type") ?? basename($dir)] = round($c, 1);
    }
    return ['max' => $zones ? max($zones) : null, 'zones' => $zones];
}

function status_disk(): array
{
    $total = disk_total_space('/');
    $free = disk_free_space('/');
    if ($total === false || $free === false || $total <= 0) {
        return ['used_pct' => null, 'free_gb' => null];
    }
    return [
        'used_pct' => (int)round(($total - $free) / $total * 100),
        'free_gb' => round($free / 1073741824, 1),
    ];
}

function status_memory(): array
{
    $raw = status_file('/proc/meminfo') ?? '';
    preg_match('/MemTotal:\s+(\d+)/', $raw, $t);
    preg_match('/MemAvailable:\s+(\d+)/', $raw, $a);
    $total = isset($t[1]) ? (int)$t[1] / 1048576 : null;
    $avail = isset($a[1]) ? (int)$a[1] / 1048576 : null;
    return [
        'total_gb' => $total !== null ? round($total, 1) : null,
        'available_gb' => $avail !== null ? round($avail, 1) : null,
    ];
}

function status_uptime(): array
{
    $up = (int)explode(' ', (string)status_file('/proc/uptime'))[0];
    return ['seconds' => $up, 'boot_at' => time() - $up];
}

function status_services(): array
{
    $out = [];
    foreach (['telegram-worker', 'whatsapp-worker', 'nginx', 'php8.3-fpm'] as $unit) {
        $state = trim((string)shell_exec('systemctl is-active ' . escapeshellarg($unit) . ' 2>/dev/null'));
        $out[$unit] = $state === 'active';
    }
    return $out;
}

function status_mail_worker(): array
{
    $row = db()->query('SELECT at, thunderbird_online FROM worker_heartbeat WHERE id = 1')->fetch();
    if (!$row) {
        return ['ok' => false, 'age' => null, 'thunderbird' => false];
    }
    $age = time() - (int)$row['at'];
    return ['ok' => $age < 90, 'age' => $age, 'thunderbird' => (bool)$row['thunderbird_online']];
}

// L'interfaccia tailscale0 è di tipo tun: nel formato breve di `ip` lo stato è UNKNOWN quando è attiva,
// quindi conto come attiva se ha uno stato UP o UNKNOWN e un indirizzo.
function status_tailscale(): bool
{
    $out = (string)shell_exec('ip -br addr show tailscale0 2>/dev/null');
    return (bool)preg_match('/^tailscale0\s+(UP|UNKNOWN)\s+\S*\d+\.\d+/m', $out);
}

function status_queue(): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM outbox WHERE status = 'pending' AND send_at < ?");
    $st->execute([time() - 3600]);
    return (int)$st->fetchColumn();
}

// Interfaccia Wi-Fi: stato operativo da /sys (nessun comando, nessun sudo).
function status_wifi(): array
{
    foreach (glob('/sys/class/net/*/wireless') ?: [] as $marker) {
        $iface = basename(dirname($marker));
        $oper = status_file("/sys/class/net/$iface/operstate");
        return ['iface' => $iface, 'up' => $oper === 'up'];
    }
    return ['iface' => null, 'up' => false];
}

// CPU per core, calcolata sulla differenza tra due campioni (il demone campiona ogni 5 secondi).
// Il primo campione non ha confronto e restituisce null.
function status_cpu(): array
{
    $cores = [];
    $snap = [];
    foreach (explode("\n", (string)status_file('/proc/stat')) as $line) {
        if (!preg_match('/^(cpu\d*)\s+(.*)$/', $line, $m)) {
            continue;
        }
        $f = array_map('intval', preg_split('/\s+/', trim($m[2])));
        $idle = ($f[3] ?? 0) + ($f[4] ?? 0);
        $total = array_sum(array_slice($f, 0, 8));
        $snap[$m[1]] = [$total, $idle];
    }
    $prev = json_decode(state_get('cpu_prev', ''), true) ?: [];
    state_set('cpu_prev', json_encode($snap));

    $pct = [];
    foreach ($snap as $name => [$total, $idle]) {
        if (!isset($prev[$name])) {
            $pct[$name] = null;
            continue;
        }
        [$pt, $pi] = $prev[$name];
        $dt = $total - $pt;
        $pct[$name] = $dt > 0 ? round((1 - ($idle - $pi) / $dt) * 100, 1) : 0.0;
    }
    $total = array_shift($pct); // "cpu" è la riga complessiva
    foreach ($pct as $name => $v) {
        if ($name !== 'cpu') {
            $cores[] = $v;
        }
    }
    $load = array_map('floatval', array_slice(explode(' ', (string)status_file('/proc/loadavg')), 0, 3));
    return ['total' => $total, 'cores' => $cores, 'load' => $load];
}

// Processi che consumano più CPU, con la percentuale tra due campioni (come htop).
function status_procs(int $limit = 12): array
{
    $clk = 100; // CLK_TCK: 100 su Linux, tranne casi rari
    $now = microtime(true);
    $prev = json_decode(state_get('proc_prev', ''), true) ?: ['at' => 0, 'ticks' => []];
    $ticks = [];
    $rows = [];
    foreach (glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: [] as $dir) {
        $pid = (int)basename($dir);
        $stat = @file_get_contents("$dir/stat");
        if ($stat === false || !preg_match('/\)\s(.*)$/', $stat, $m)) {
            continue;
        }
        $f = explode(' ', $m[1]);
        $t = (int)($f[11] ?? 0) + (int)($f[12] ?? 0);
        $ticks[$pid] = $t;
        $name = preg_match('/\((.*)\)/', $stat, $n) ? $n[1] : '?';
        $rss = (int)(explode(' ', (string)status_file("$dir/statm"))[1] ?? 0) * 4096 / 1048576;
        $uid = @fileowner($dir);
        $user = $uid !== false ? (posix_getpwuid($uid)['name'] ?? (string)$uid) : '?';
        $rows[] = ['pid' => $pid, 'user' => $user, 'name' => $name, 'mem_mb' => round($rss), 'ticks' => $t];
    }
    state_set('proc_prev', json_encode(['at' => $now, 'ticks' => $ticks]));

    $dt = $now - (float)($prev['at'] ?? 0);
    foreach ($rows as &$r) {
        $pt = $prev['ticks'][$r['pid']] ?? null;
        $r['cpu'] = ($pt === null || $dt <= 0) ? 0.0 : round(max(0, $r['ticks'] - $pt) / ($clk * $dt) * 100, 1);
        unset($r['ticks']);
    }
    unset($r);
    usort($rows, fn($a, $b) => $b['cpu'] <=> $a['cpu'] ?: $b['mem_mb'] <=> $a['mem_mb']);
    return array_slice($rows, 0, $limit);
}

function status_collect(): array
{
    $dbPath = getenv('DB_PATH') ?: '/var/lib/home/home.sqlite';
    $size = is_file($dbPath) ? filesize($dbPath) : null;
    return [
        'at' => time(),
        'power' => status_power(),
        'temps' => status_temps(),
        'disk' => status_disk(),
        'memory' => status_memory(),
        'uptime' => status_uptime(),
        'cpu' => status_cpu(),
        'procs' => status_procs(),
        'load' => (string)explode(' ', (string)status_file('/proc/loadavg'))[0],
        'services' => status_services(),
        'mail_worker' => status_mail_worker(),
        'wifi' => status_wifi(),
        'tailscale' => status_tailscale(),
        'queue_old' => status_queue(),
        'db_bytes' => $size,
        'backup_last' => state_get('backup_last', ''),
    ];
}

function status_alert(string $text): void
{
    $owner = trim((string)(env_get('TELEGRAM_OWNER_CHAT_ID', '') ?? ''));
    if ($owner === '') {
        // Nessun destinatario configurato: l'avviso resta visibile nello state.
        state_set('status_alert_missed', date('d/m H:i') . ' ' . $text);
        return;
    }
    db()->prepare("INSERT INTO outbox (channel, chat_id, text, send_at, created_at) VALUES ('telegram', ?, ?, ?, ?)")
        ->execute([$owner, '⚠ ' . $text, time(), time()]);
}

// Campionamento periodico: salva lo stato e manda avvisi solo quando qualcosa cambia.
function status_sample(): void
{
    $now = status_collect();
    $prev = json_decode(state_get('status_last', ''), true);
    $prev = is_array($prev) ? $prev : [];

    $alerts = [];
    $pAc = $prev['power']['ac'] ?? null;
    $nAc = $now['power']['ac'];
    $pct = $now['power']['battery_pct'];
    if ($pAc === true && $nAc === false) {
        $alerts[] = 'Corrente mancante: il server usa la batteria' . ($pct !== null ? " ($pct%)." : '.');
    }
    if ($pAc === false && $nAc === true) {
        $alerts[] = 'Corrente ripristinata.';
    }
    $prevPct = $prev['power']['battery_pct'] ?? null;
    if ($nAc === false && $pct !== null && $pct <= 20 && ($prevPct === null || $prevPct > 20)) {
        $alerts[] = "Batteria sotto il 20% ($pct%).";
    }

    $t = $now['temps']['max'];
    $pt = $prev['temps']['max'] ?? null;
    if ($t !== null && $t >= 85 && ($pt === null || $pt < 85)) {
        $alerts[] = "Temperatura alta: {$t} °C.";
    }

    $d = $now['disk']['used_pct'];
    $pd = $prev['disk']['used_pct'] ?? null;
    if ($d !== null && $d >= 90 && ($pd === null || $pd < 90)) {
        $alerts[] = "Disco quasi pieno: {$d}% usato.";
    }

    // Servizi: avviso solo se restano fermi per almeno 2 minuti, così un riavvio rapido non genera rumore.
    // Quando tornano attivi, avviso una volta sola se avevo già avvisato.
    $downSince = json_decode(state_get('svc_down', ''), true) ?: [];
    $alerted = json_decode(state_get('svc_alerted', ''), true) ?: [];
    foreach ($now['services'] as $name => $up) {
        if ($up) {
            unset($downSince[$name]);
            if (!empty($alerted[$name])) {
                $alerts[] = "Servizio di nuovo attivo: $name.";
                unset($alerted[$name]);
            }
            continue;
        }
        $downSince[$name] ??= time();
        if (time() - $downSince[$name] >= 120 && empty($alerted[$name])) {
            $alerts[] = "Servizio fermo da oltre 2 minuti: $name.";
            $alerted[$name] = true;
        }
    }
    state_set('svc_down', json_encode($downSince));
    state_set('svc_alerted', json_encode($alerted));

    // Rete: il primo campionamento non avvisa, avvisa solo sui cambiamenti.
    $pWifi = $prev['wifi']['up'] ?? null;
    $nWifi = $now['wifi']['up'];
    if ($pWifi === true && $nWifi === false) {
        $alerts[] = 'Wi-Fi caduto: il server non ha più rete.';
    }
    if ($pWifi === false && $nWifi === true) {
        $alerts[] = 'Wi-Fi di nuovo connesso.';
    }
    $pTs = $prev['tailscale'] ?? null;
    $nTs = $now['tailscale'];
    if ($pTs === true && $nTs === false) {
        $alerts[] = 'Tailscale disconnesso: il server non è più raggiungibile dal tuo tailnet.';
    }
    if ($pTs === false && $nTs === true) {
        $alerts[] = 'Tailscale di nuovo connesso.';
    }

    foreach ($alerts as $a) {
        status_alert($a);
    }
    state_set('status_last', json_encode($now, JSON_UNESCAPED_UNICODE));

    // Storico per i grafici: ultimi 120 campioni (circa 10 minuti).
    $mem = $now['memory'];
    $memPct = ($mem['total_gb'] ?? 0) > 0 ? round((1 - ($mem['available_gb'] ?? 0) / $mem['total_gb']) * 100, 1) : null;
    $hist = json_decode(state_get('status_hist', ''), true) ?: [];
    $hist[] = [
        't' => $now['at'],
        'cpu' => $now['cpu']['total'],
        'temp' => $now['temps']['max'],
        'mem' => $memPct,
        'load' => $now['cpu']['load'][0] ?? null,
    ];
    state_set('status_hist', json_encode(array_slice($hist, -120)));
}

// Linea SVG di un andamento. $values può contenere null (campioni mancanti).
function status_sparkline(array $values, string $color, int $w = 300, int $h = 70): string
{
    $clean = array_values(array_filter($values, fn($v) => $v !== null));
    if (count($clean) < 2) {
        return '<div style="height:' . $h . 'px;display:flex;align-items:center;color:var(--text-muted);font-size:12px">in attesa di dati…</div>';
    }
    $max = max(max($clean), 1.0);
    $min = min(0.0, min($clean));
    $span = max($max - $min, 1.0);
    $n = count($values);
    $pts = [];
    foreach ($values as $i => $v) {
        if ($v === null) {
            continue;
        }
        $x = $n > 1 ? $i * $w / ($n - 1) : 0;
        $y = $h - (($v - $min) / $span) * ($h - 6) - 3;
        $pts[] = round($x, 1) . ',' . round($y, 1);
    }
    $id = 'g' . substr(md5($color . count($values) . $max), 0, 8);
    $line = implode(' ', $pts);
    $area = '0,' . $h . ' ' . $line . ' ' . $w . ',' . $h;
    return '<svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" style="width:100%;height:' . $h . 'px;display:block">'
        . '<defs><linearGradient id="' . $id . '" x1="0" x2="0" y1="0" y2="1">'
        . '<stop offset="0%" stop-color="' . $color . '" stop-opacity="0.45"/>'
        . '<stop offset="100%" stop-color="' . $color . '" stop-opacity="0"/></linearGradient></defs>'
        . '<polygon points="' . $area . '" fill="url(#' . $id . ')"/>'
        . '<polyline points="' . $line . '" fill="none" stroke="' . $color . '" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>'
        . '</svg>';
}

// Colore da verde a rosso secondo la percentuale (0 → verde, 100 → rosso).
function status_heat(?float $pct): string
{
    if ($pct === null) {
        return '#64748b';
    }
    $hue = (int)round(120 - max(0, min(100, $pct)) * 1.2);
    return "hsl($hue, 70%, 40%)";
}

function status_uptime_text(int $seconds): string
{
    $d = intdiv($seconds, 86400);
    $h = intdiv($seconds % 86400, 3600);
    $m = intdiv($seconds % 3600, 60);
    $parts = [];
    if ($d > 0) {
        $parts[] = "$d g";
    }
    $parts[] = "$h h";
    $parts[] = "$m min";
    return implode(' ', $parts);
}
