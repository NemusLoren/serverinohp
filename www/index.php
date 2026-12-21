<?php
declare(strict_types=1);

// Home: stato del server in tempo reale. Lo schermo del server si mostra solo a richiesta.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/status.php';
require_login();

$title = 'Home';
$active = 'home';

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Buongiorno' : ($hour < 18 ? 'Buon pomeriggio' : 'Buonasera');
$subtitle = $greeting . ' · ' . date('d/m/Y H:i');

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<section class="grid">
  <?php require __DIR__ . '/partials/status_widget.php'; ?>
  <?php require __DIR__ . '/partials/screen_box.php'; ?>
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
  setInterval(function () { if (!document.hidden) refreshStatus(); }, 5000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) refreshStatus(); });

  // Schermo a richiesta: «Mostra schermo» chiede lo scatto, aspetta che sia pronto e lo mostra; «Nascondi» lo richiude.
  function screenCsrf() {
    var f = document.querySelector('input[name="csrf"]');
    return Promise.resolve(f ? f.value : '');
  }
  function setScreenMsg(text) {
    var m = document.getElementById('screenMsg');
    if (!m) return;
    m.textContent = text;
    m.hidden = !text;
  }
  function showScreen(s) {
    document.getElementById('screenShot').src = 'api/screen.php?v=' + s.image_at;
    document.getElementById('screenWrap').hidden = false;
    document.querySelector('[data-screen-hide]').hidden = false;
    document.querySelector('[data-screen-capture]').textContent = 'Aggiorna';
    document.getElementById('screenInfo').textContent = 'scattato alle ' + new Date(s.image_at * 1000).toLocaleTimeString('it-IT');
    setScreenMsg('');
  }
  function waitForScreen(requestedAt, tries) {
    fetch('api/screen.php?action=status', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (s) {
        if (s.done >= requestedAt && s.has_image) { showScreen(s); return; }
        if (tries <= 0) { setScreenMsg('Lo screenshot non è arrivato. Il servizio dello schermo è attivo?'); return; }
        setTimeout(function () { waitForScreen(requestedAt, tries - 1); }, 1000);
      })
      .catch(function () { setScreenMsg('Errore di connessione.'); });
  }
  document.addEventListener('click', function (e) {
    var hide = e.target.closest && e.target.closest('[data-screen-hide]');
    if (hide) {
      document.getElementById('screenWrap').hidden = true;
      hide.hidden = true;
      document.querySelector('[data-screen-capture]').textContent = 'Mostra schermo';
      document.getElementById('screenInfo').textContent = '';
      return;
    }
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
