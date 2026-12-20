<?php
// Sezione «Stato del server»: usata dalla home e dall'endpoint di aggiornamento (api/status_widget.php).
?>
  <article class="widget w-12" id="statusWidget">
    <?php $st = json_decode(state_get('status_last', ''), true); $st = is_array($st) ? $st : null; ?>
    <div class="widget-head">
      <h2 class="widget-title">Stato del server</h2>
      <span class="widget-sub"><?= $st ? 'aggiornato ' . h(date('H:i', (int)$st['at'])) : 'in attesa del primo controllo' ?></span>
    </div>
    <?php if (!$st): ?>
      <p class="empty">Il primo controllo parte appena il worker di posta è attivo (ogni minuto).</p>
    <?php else:
      $p = $st['power']; $tp = $st['temps']['max']; $dk = $st['disk']; $mm = $st['memory'];
      $srv = $st['services'];
    ?>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:2px 28px">
        <div class="status-line">
          <span><span class="dot <?= $p['ac'] === false ? 'warn' : 'ok' ?>"></span>Alimentazione</span>
          <span class="muted"><?= $p['ac'] === true ? 'rete' : ($p['ac'] === false ? 'batteria' : 'non rilevata') ?><?= $p['battery_pct'] !== null ? ' · ' . (int)$p['battery_pct'] . '%' : '' ?></span>
        </div>
        <div class="status-line">
          <span><span class="dot <?= ($p['health_pct'] ?? 100) < 70 ? 'warn' : 'ok' ?>"></span>Salute batteria</span>
          <span class="muted"><?= $p['health_pct'] !== null ? (int)$p['health_pct'] . '% della capacità originale' : 'non disponibile' ?><?= $p['cycles'] !== null ? ' · ' . (int)$p['cycles'] . ' cicli' : '' ?></span>
        </div>
        <div class="status-line">
          <span><span class="dot <?= ($tp ?? 0) >= 80 ? 'warn' : 'ok' ?>"></span>Temperatura</span>
          <span class="muted"><?= $tp !== null ? h($tp) . ' °C (massima)' : 'non disponibile' ?></span>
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
        <?php foreach ($srv as $name => $up): ?>
        <div class="status-line">
          <span><span class="dot <?= $up ? 'ok' : 'warn' ?>"></span><?= h($name) ?></span>
          <span class="muted"><?= $up ? 'attivo' : 'fermo' ?></span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php $cpu = $st['cpu'] ?? null; $procs = $st['procs'] ?? []; ?>
      <?php if ($cpu): ?>
      <div class="status-line" style="margin-top:12px">
        <span><span class="dot <?= ($cpu['total'] ?? 0) >= 85 ? 'warn' : 'ok' ?>"></span>CPU</span>
        <span class="muted"><?= $cpu['total'] !== null ? h($cpu['total']) . '% totale' : 'in misurazione' ?> · load <?= h(implode(' / ', $cpu['load'])) ?></span>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:6px 14px;margin:8px 0">
        <?php foreach ($cpu['cores'] as $i => $c): ?>
        <div style="font-size:12px">
          <div class="muted">core <?= (int)$i ?> · <?= $c !== null ? h($c) . '%' : '…' ?></div>
          <div style="height:6px;border-radius:3px;background:#e5e7eb;overflow:hidden"><div style="height:100%;width:<?= $c !== null ? (float)$c : 0 ?>%;background:#2563eb"></div></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if ($procs): ?>
      <div class="list" style="font-size:13px">
        <?php foreach ($procs as $p): ?>
        <div class="list-row" style="grid-template-columns: 70px 1fr 90px 90px">
          <span class="muted"><?= (int)$p['pid'] ?></span>
          <span><?= h($p['name']) ?> <span class="muted">· <?= h($p['user']) ?></span></span>
          <span><?= h($p['cpu']) ?>% CPU</span>
          <span class="muted"><?= h($p['mem_mb']) ?> MB</span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </article>
