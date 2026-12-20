<?php
// Sezione «Stato del server»: usata dalla home e dall'endpoint di aggiornamento (api/status_widget.php).
// Stile scuro da cruscotto: colori che cambiano con il carico, grafici degli ultimi 10 minuti.
$st = json_decode(state_get('status_last', ''), true);
$st = is_array($st) ? $st : null;
$hist = json_decode(state_get('status_hist', ''), true);
$hist = is_array($hist) ? $hist : [];
$screenOk = is_file(dirname((string)(getenv('DB_PATH') ?: '/var/lib/home/home.sqlite')) . '/screen/latest.png');

$series = fn(string $k) => array_map(fn($r) => $r[$k] ?? null, $hist);
$lastOf = fn(string $k) => $hist ? ($hist[count($hist) - 1][$k] ?? null) : null;
?>
  <article class="widget w-12" id="statusWidget" style="background:#ffffff;color:#0f172a;border:1px solid #e2e8f0;box-shadow:0 6px 24px rgba(22,163,74,.10);font-family:ui-monospace,SFMono-Regular,Menlo,monospace">
    <div class="widget-head" style="border-bottom:1px solid #e2e8f0;margin-bottom:12px;padding-bottom:8px">
      <h2 class="widget-title" style="color:#16a34a;letter-spacing:.08em;text-transform:uppercase">▌ Stato del server</h2>
      <span class="widget-sub" style="color:#64748b"><?= $st ? 'live · ' . h(date('H:i:s', (int)$st['at'])) : 'in attesa del primo controllo' ?></span>
    </div>
    <?php if (!$st): ?>
      <p style="color:#64748b">Il primo controllo parte appena il demone di stato è attivo.</p>
    <?php else:
      $p = $st['power']; $tp = $st['temps']['max']; $dk = $st['disk']; $mm = $st['memory'];
      $cpu = $st['cpu'] ?? null; $procs = $st['procs'] ?? [];
      $cpuTotal = $cpu['total'] ?? null;
      $memPct = ($mm['total_gb'] ?? 0) > 0 ? round((1 - ($mm['available_gb'] ?? 0) / $mm['total_gb']) * 100, 1) : null;
      $loadNow = $cpu['load'][0] ?? null;
      $cards = [
        ['CPU', $cpuTotal, '%', '#16a34a', $series('cpu')],
        ['Temperatura', $tp, '°C', '#ea580c', $series('temp')],
        ['Memoria', $memPct, '%', '#7c3aed', $series('mem')],
        ['Load 1 min', $loadNow, '', '#0d9488', $series('load')],
      ];
    ?>

    <!-- Schermo del server: a richiesta. Il pulsante chiede uno screenshot; l'immagine compare quando è pronta. -->
    <div style="margin-bottom:14px;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;position:relative;background:#f8fafc">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 10px;background:#fff;border-bottom:1px solid #e2e8f0">
        <span style="color:#16a34a;font-size:12px;letter-spacing:.06em">SCHERMO DEL SERVER</span>
        <span style="display:flex;gap:8px;align-items:center">
          <span id="screenInfo" style="color:#64748b;font-size:11px"><?= $screenOk ? 'ultimo: ' . h(date('d/m H:i:s', (int)filemtime(dirname((string)(getenv('DB_PATH') ?: '/var/lib/home/home.sqlite')) . '/screen/latest.png'))) : 'nessuno screenshot ancora' ?></span>
          <button type="button" data-screen-capture class="btn btn-primary btn-sm">Aggiorna schermo</button>
        </span>
      </div>
      <?php if ($screenOk): ?>
      <img id="screenShot" src="api/screen.php?v=<?= (int)filemtime(dirname((string)(getenv('DB_PATH') ?: '/var/lib/home/home.sqlite')) . '/screen/latest.png') ?>" alt="Schermo del server" style="width:100%;display:block;max-height:420px;object-fit:contain">
      <?php endif; ?>
      <p id="screenMsg" class="muted" style="margin:0;padding:6px 10px;font-size:12px" hidden></p>
    </div>

    <!-- Grafici degli ultimi minuti -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-bottom:14px">
      <?php foreach ($cards as [$label, $now, $unit, $color, $values]): ?>
      <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px">
        <div style="display:flex;justify-content:space-between;align-items:baseline">
          <span style="color:#64748b;font-size:12px;letter-spacing:.06em;text-transform:uppercase"><?= h($label) ?></span>
          <span style="color:<?= h($color) ?>;font-size:22px;font-weight:700;text-shadow:0 0 12px <?= h($color) ?>66"><?= $now !== null ? h($now) . h($unit) : '—' ?></span>
        </div>
        <?= status_sparkline($values, $color) ?>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Core della CPU: il colore va dal verde (libero) al rosso (saturo) -->
    <?php if ($cpu): ?>
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;margin-bottom:14px">
      <div style="color:#64748b;font-size:12px;letter-spacing:.06em;text-transform:uppercase;margin-bottom:8px">
        Core · totale <span style="color:<?= status_heat($cpuTotal) ?>"><?= $cpuTotal !== null ? h($cpuTotal) . '%' : '…' ?></span>
        · load <?= h(implode(' / ', $cpu['load'])) ?>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px 12px">
        <?php foreach ($cpu['cores'] as $i => $c): $col = status_heat($c); ?>
        <div style="font-size:11px">
          <div style="color:#64748b">C<?= (int)$i ?> <span style="color:<?= $col ?>"><?= $c !== null ? h($c) . '%' : '…' ?></span></div>
          <div style="height:8px;border-radius:4px;background:#0f172a;overflow:hidden;box-shadow:inset 0 0 0 1px #e2e8f0">
            <div style="height:100%;width:<?= $c !== null ? (float)$c : 0 ?>%;background:<?= $col ?>;box-shadow:0 0 8px <?= $col ?>"></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Processi: i più attivi, con colore per uso di CPU -->
    <?php if ($procs): ?>
    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;margin-bottom:14px;font-size:12px">
      <div style="color:#64748b;font-size:12px;letter-spacing:.06em;text-transform:uppercase;margin-bottom:6px">Processi</div>
      <div style="display:grid;grid-template-columns:70px 1fr 90px 90px;gap:4px 10px;color:#64748b;border-bottom:1px solid #e2e8f0;padding-bottom:4px;margin-bottom:4px">
        <span>PID</span><span>nome · utente</span><span>CPU</span><span>RAM</span>
      </div>
      <?php foreach ($procs as $pr): $col = status_heat((float)$pr['cpu']); ?>
      <div style="display:grid;grid-template-columns:70px 1fr 90px 90px;gap:4px 10px;padding:2px 0">
        <span style="color:#64748b"><?= (int)$pr['pid'] ?></span>
        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h($pr['name']) ?> <span style="color:#64748b">· <?= h($pr['user']) ?></span></span>
        <span style="color:<?= $col ?>;font-weight:700"><?= h($pr['cpu']) ?>%</span>
        <span style="color:#7c3aed"><?= h($pr['mem_mb']) ?> MB</span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Stato generale -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:4px 24px;font-size:13px">
      <div class="status-line">
        <span><span class="dot <?= $p['ac'] === false ? 'warn' : 'ok' ?>"></span>Alimentazione</span>
        <span class="muted"><?= $p['ac'] === true ? 'rete' : ($p['ac'] === false ? 'batteria' : 'non rilevata') ?><?= $p['battery_pct'] !== null ? ' · ' . (int)$p['battery_pct'] . '%' : '' ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot <?= ($p['health_pct'] ?? 100) < 70 ? 'warn' : 'ok' ?>"></span>Salute batteria</span>
        <span class="muted"><?= $p['health_pct'] !== null ? (int)$p['health_pct'] . '% della capacità originale' : 'non disponibile' ?><?= $p['cycles'] !== null ? ' · ' . (int)$p['cycles'] . ' cicli' : '' ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot <?= ($dk['used_pct'] ?? 0) >= 90 ? 'warn' : 'ok' ?>"></span>Disco</span>
        <span class="muted"><?= $dk['used_pct'] !== null ? (int)$dk['used_pct'] . '% usato · ' . h($dk['free_gb']) . ' GB liberi' : 'non disponibile' ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot ok"></span>Memoria</span>
        <span class="muted"><?= $mm['available_gb'] !== null ? h($mm['available_gb']) . ' GB liberi su ' . h($mm['total_gb']) : 'non disponibile' ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot ok"></span>Acceso da</span>
        <span class="muted"><?= h(status_uptime_text((int)$st['uptime']['seconds'])) ?> · avviato <?= h(date('d/m H:i', (int)$st['uptime']['boot_at'])) ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot <?= $st['mail_worker']['ok'] ? 'ok' : 'warn' ?>"></span>Worker posta</span>
        <span class="muted"><?= $st['mail_worker']['ok'] ? 'attivo' : 'non risponde' ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot <?= $st['tailscale'] ? 'ok' : 'warn' ?>"></span>Tailscale</span>
        <span class="muted"><?= $st['tailscale'] ? 'connesso' : 'non connesso' ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot <?= $st['queue_old'] === 0 ? 'ok' : 'warn' ?>"></span>Coda in uscita</span>
        <span class="muted"><?= $st['queue_old'] === 0 ? 'nessun invio bloccato' : (int)$st['queue_old'] . ' invii fermi da oltre un\'ora' ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot <?= $st['wifi']['up'] ? 'ok' : 'warn' ?>"></span>Wi-Fi</span>
        <span class="muted"><?= $st['wifi']['iface'] === null ? 'nessuna interfaccia Wi-Fi' : ($st['wifi']['up'] ? 'connesso (' . h($st['wifi']['iface']) . ')' : 'caduto') ?></span>
      </div>
      <div class="status-line">
        <span><span class="dot <?= $st['backup_last'] !== '' ? 'ok' : 'warn' ?>"></span>Backup</span>
        <span class="muted"><?= $st['backup_last'] !== '' ? h($st['backup_last']) : 'nessun backup ancora' ?></span>
      </div>
      <?php foreach ($st['services'] as $name => $up): ?>
      <div class="status-line">
        <span><span class="dot <?= $up ? 'ok' : 'warn' ?>"></span><?= h($name) ?></span>
        <span class="muted"><?= $up ? 'attivo' : 'fermo' ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </article>
