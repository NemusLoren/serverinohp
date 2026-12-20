<?php
declare(strict_types=1);

// Dashboard di Home: eventi, stato dei servizi, messaggi e azioni rapide.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/status.php';
require_login();

$title = 'Dashboard';
$active = 'home';

function dash_rows(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function dash_count(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn();
}

$dayStart = strtotime('today');
$dayEnd = $dayStart + 86400;

$eventsToday = dash_rows('SELECT id, title, starts_at FROM events WHERE starts_at >= ? AND starts_at < ? ORDER BY starts_at', [$dayStart, $dayEnd]);
$upcoming = dash_rows('SELECT id, title, starts_at FROM events WHERE starts_at >= ? ORDER BY starts_at LIMIT 6', [$dayEnd]);
$queued = dash_rows("SELECT channel, chat_id, text, send_at FROM outbox WHERE status = 'pending' ORDER BY send_at LIMIT 6");
$recentIn = dash_rows("SELECT channel, sender, chat_id, text, ts FROM messages WHERE direction = 'in' ORDER BY ts DESC LIMIT 5");

$msgToday = dash_count("SELECT COUNT(*) FROM messages WHERE direction = 'in' AND ts >= ?", [$dayStart]);
$queuedCount = dash_count("SELECT COUNT(*) FROM outbox WHERE status = 'pending'");
$errorCount = dash_count("SELECT COUNT(*) FROM outbox WHERE status = 'error'");

$waStatus = state_get('wa_status', 'worker non avviato');
$waOk = $waStatus === 'connesso';
$tgOk = state_get('tg_offset', '') !== '';

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Buongiorno' : ($hour < 18 ? 'Buon pomeriggio' : 'Buonasera');

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<p class="muted" style="margin:-8px 0 0"><?= h($greeting) ?> · <?= h(date('d/m/Y H:i')) ?></p>

<section class="stats">
  <div class="stat">
    <div class="stat-value"><?= count($eventsToday) ?></div>
    <div class="stat-label">Eventi oggi</div>
  </div>
  <div class="stat">
    <div class="stat-value"><?= $msgToday ?></div>
    <div class="stat-label">Messaggi ricevuti oggi</div>
  </div>
  <div class="stat">
    <div class="stat-value"><?= $queuedCount ?></div>
    <div class="stat-label">In coda</div>
  </div>
  <div class="stat<?= $errorCount > 0 ? ' is-alert' : '' ?>">
    <div class="stat-value"><?= $errorCount ?></div>
    <div class="stat-label">Invii con errore</div>
  </div>
</section>

<section class="grid">
  <!-- Stato del server: alimentazione, temperature, servizi (campionato ogni minuto dal worker di posta) -->
  <article class="widget w-12">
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
    <?php endif; ?>
  </article>

  <!-- Oggi: eventi della giornata e aggiunta rapida -->
  <article class="widget w-5">
    <div class="widget-head">
      <h2 class="widget-title">Oggi</h2>
      <span class="widget-sub"><?= h(date('d/m')) ?></span>
    </div>
    <?php if (!$eventsToday): ?>
      <p class="empty">Nessun evento per oggi.</p>
    <?php else: ?>
      <div class="list">
        <?php foreach ($eventsToday as $e): ?>
        <div class="list-row">
          <span class="list-time"><?= h(date('H:i', (int)$e['starts_at'])) ?></span>
          <div class="list-main"><div class="list-title"><?= h($e['title']) ?></div></div>
          <form method="post" action="actions.php">
            <input type="hidden" name="action" value="event_delete">
            <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
            <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
            <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
          </form>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <form class="inline-form" method="post" action="actions.php">
      <input type="hidden" name="action" value="event_add">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <input class="input" name="title" placeholder="Nuovo evento" required maxlength="120">
      <input class="input" type="datetime-local" name="starts_at" required>
      <button class="btn btn-primary" type="submit">Aggiungi</button>
    </form>
  </article>

  <!-- Azioni rapide -->
  <article class="widget w-7">
    <div class="widget-head">
      <h2 class="widget-title">Azioni rapide</h2>
    </div>
    <div class="quick">
      <a href="compose.php"><span class="qi"><svg class="hs-ic" aria-hidden="true"><use href="#ic-send"></use></svg></span>Nuovo messaggio</a>
      <a href="contacts.php"><span class="qi"><svg class="hs-ic" aria-hidden="true"><use href="#ic-users"></use></svg></span>Rubrica</a>
      <a href="todo.php"><span class="qi"><svg class="hs-ic" aria-hidden="true"><use href="#ic-check"></use></svg></span>Apri Todo</a>
      <a href="settings.php#whatsapp"><span class="qi"><svg class="hs-ic" aria-hidden="true"><use href="#ic-phone"></use></svg></span>Collega WhatsApp</a>
      <a href="messages.php"><span class="qi"><svg class="hs-ic" aria-hidden="true"><use href="#ic-chat"></use></svg></span>Tutti i messaggi</a>
      <a href="scheduled.php">Messaggi programmati</a>
    </div>
  </article>

  <!-- Stato servizi -->
  <article class="widget w-4">
    <div class="widget-head">
      <h2 class="widget-title">Servizi</h2>
    </div>
    <div class="status-line">
      <span><span class="dot <?= $waOk ? 'ok' : 'warn' ?>"></span>WhatsApp</span>
      <span class="muted"><?= h($waStatus) ?></span>
    </div>
    <div class="status-line">
      <span><span class="dot <?= $tgOk ? 'ok' : 'warn' ?>"></span>Telegram</span>
      <span class="muted"><?= $tgOk ? 'ricezione attiva' : 'in attesa di messaggi' ?></span>
    </div>
  </article>

  <!-- Ultimi messaggi -->
  <article class="widget w-4">
    <div class="widget-head">
      <h2 class="widget-title">Ultimi messaggi</h2>
      <a class="widget-sub" href="messages.php">Tutti →</a>
    </div>
    <?php if (!$recentIn): ?>
      <p class="empty">Nessun messaggio ricevuto.</p>
    <?php else: ?>
      <div class="list">
        <?php foreach ($recentIn as $m): ?>
        <div class="list-row" style="grid-template-columns: 1fr auto">
          <div class="list-main">
            <div class="list-title"><?= h($m['sender'] ?: $m['chat_id']) ?></div>
            <div class="list-meta"><?= h($m['text']) ?></div>
          </div>
          <span class="msg-tag"><?= h($m['channel']) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </article>

  <!-- Prossimi eventi -->
  <article class="widget w-4">
    <div class="widget-head">
      <h2 class="widget-title">Prossimi eventi</h2>
    </div>
    <?php if (!$upcoming): ?>
      <p class="empty">Nessun evento in programma.</p>
    <?php else: ?>
      <div class="list">
        <?php foreach ($upcoming as $e): ?>
        <div class="list-row" style="grid-template-columns: 96px 1fr">
          <span class="list-time"><?= h(date('d/m H:i', (int)$e['starts_at'])) ?></span>
          <div class="list-main"><div class="list-title"><?= h($e['title']) ?></div></div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </article>

  <!-- Messaggi programmati -->
  <article class="widget w-12">
    <div class="widget-head">
      <h2 class="widget-title">Prossimi invii programmati</h2>
      <a class="widget-sub" href="scheduled.php">Tutti →</a>
    </div>
    <?php if (!$queued): ?>
      <p class="empty">Nessun messaggio in coda.</p>
    <?php else: ?>
      <div class="list">
        <?php foreach ($queued as $q): ?>
        <div class="list-row" style="grid-template-columns: 96px 1fr auto">
          <span class="list-time"><?= h(date('d/m H:i', (int)$q['send_at'])) ?></span>
          <div class="list-main">
            <div class="list-title"><?= h($q['text']) ?></div>
            <div class="list-meta"><?= h($q['chat_id']) ?></div>
          </div>
          <span class="msg-tag"><?= h($q['channel']) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </article>
</section>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
