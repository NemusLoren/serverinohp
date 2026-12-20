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

$subtitle = $greeting . ' · ' . date('d/m/Y H:i');
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>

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
      <a href="scheduled.php"><span class="qi"><svg class="hs-ic" aria-hidden="true"><use href="#ic-clock"></use></svg></span>Messaggi programmati</a>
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

  <!-- Stato del server: in fondo, si aggiorna da solo ogni 5 secondi -->
  <?php require __DIR__ . '/partials/status_widget.php'; ?>
</section>
<script>
// Aggiorna la sezione «Stato del server» ogni 5 secondi, senza ricaricare la pagina.
(function () {
  function refreshStatus() {
    fetch('api/status_widget.php', { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.text() : null; })
      .then(function (html) {
        var old = document.getElementById('statusWidget');
        if (html && old) old.outerHTML = html;
      })
      .catch(function () {});
  }
  setInterval(refreshStatus, 5000);

  // Screenshot a richiesta: il pulsante chiede lo scatto, poi aspetto che sia pronto e mostro l'immagine.
  function screenCsrf() {
    // Il token è già nei moduli della pagina (campo csrf).
    var f = document.querySelector('input[name="csrf"]');
    return Promise.resolve(f ? f.value : '');
  }
  function setScreenMsg(text) {
    var m = document.getElementById('screenMsg');
    if (!m) return;
    m.textContent = text;
    m.hidden = !text;
  }
  function waitForScreen(requestedAt, tries) {
    fetch('api/screen.php?action=status', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (s) {
        if (s.done >= requestedAt && s.has_image) {
          var img = document.getElementById('screenShot');
          if (!img) {
            // Prima immagine: il riquadro non c'era, ricarico la home per mostrarlo.
            location.reload();
            return;
          }
          img.src = 'api/screen.php?v=' + s.image_at;
          var info = document.getElementById('screenInfo');
          if (info) info.textContent = 'ultimo: ' + new Date(s.image_at * 1000).toLocaleTimeString('it-IT');
          setScreenMsg('');
          return;
        }
        if (tries <= 0) { setScreenMsg('Lo screenshot non è arrivato. Il demone dello schermo è attivo?'); return; }
        setTimeout(function () { waitForScreen(requestedAt, tries - 1); }, 1000);
      })
      .catch(function () { setScreenMsg('Errore di connessione.'); });
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('[data-screen-capture]');
    if (!btn) return;
    btn.disabled = true;
    setScreenMsg('Richiesta inviata: aspetto lo screenshot…');
    screenCsrf().then(function (token) {
      return fetch('api/screen.php', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF': token } });
    }).then(function (r) { return r.json(); })
      .then(function (j) { waitForScreen(j.requested, 25); })
      .catch(function () { setScreenMsg('Richiesta non riuscita.'); })
      .finally(function () { setTimeout(function () { btn.disabled = false; }, 1500); });
  });
})();
</script>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
