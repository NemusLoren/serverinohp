<?php
declare(strict_types=1);

// Chat AI: conversazione con il modello locale sul server. Accesso solo dopo il login.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/chat_ai.php';
require_login();

chat_ai_schema();
$history = chat_ai_history();

$title = 'Chat AI';
$active = 'chat';

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<script>window.CHAT_CSRF = <?= json_encode(csrf(), JSON_HEX_TAG) ?>;</script>
<section class="grid">
  <article class="widget w-12">
    <div class="widget-head">
      <h2 class="widget-title">Chat AI</h2>
      <span class="widget-sub">modello locale, sul tuo server</span>
    </div>
    <div id="chatLog" style="max-height:60vh;overflow-y:auto;display:flex;flex-direction:column;gap:10px;padding:4px 2px">
      <?php if (!$history): ?>
        <p class="empty">Scrivi una domanda. Il modello gira sul server: il testo non esce da casa.</p>
      <?php endif; ?>
      <?php foreach ($history as $m): ?>
        <div style="align-self:<?= $m['role'] === 'user' ? 'flex-end' : 'flex-start' ?>;max-width:78%;padding:8px 12px;border-radius:12px;background:<?= $m['role'] === 'user' ? '#2563eb' : '#f1f5f9' ?>;color:<?= $m['role'] === 'user' ? '#fff' : 'inherit' ?>;white-space:pre-wrap"><?= h($m['content']) ?></div>
      <?php endforeach; ?>
    </div>
    <form id="chatForm" style="display:flex;gap:8px;margin-top:12px">
      <textarea id="chatInput" class="input" rows="2" maxlength="1500" placeholder="Scrivi qui…" style="flex:1;resize:vertical" required></textarea>
      <button class="btn btn-primary" type="submit" id="chatSend">Invia</button>
    </form>
    <p id="chatErr" class="muted" style="color:#b91c1c;margin:8px 0 0" hidden></p>
  </article>
</section>
<script>
(function () {
  var log = document.getElementById('chatLog');
  var form = document.getElementById('chatForm');
  var input = document.getElementById('chatInput');
  var send = document.getElementById('chatSend');
  var err = document.getElementById('chatErr');
  log.scrollTop = log.scrollHeight;

  function bubble(role, text) {
    var empty = log.querySelector('.empty');
    if (empty) empty.remove();
    var d = document.createElement('div');
    d.style.cssText = 'align-self:' + (role === 'user' ? 'flex-end' : 'flex-start') +
      ';max-width:78%;padding:8px 12px;border-radius:12px;white-space:pre-wrap;background:' +
      (role === 'user' ? '#2563eb;color:#fff' : '#f1f5f9');
    d.textContent = text;
    log.appendChild(d);
    log.scrollTop = log.scrollHeight;
    return d;
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = input.value.trim();
    if (!text) return;
    err.hidden = true;
    bubble('user', text);
    input.value = '';
    send.disabled = true;
    var thinking = bubble('assistant', '…');
    fetch('api/chat_ai.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': window.CHAT_CSRF },
      body: JSON.stringify({ message: text })
    }).then(function (r) {
      return r.json().then(function (j) { return { ok: r.ok, body: j }; });
    }).then(function (res) {
      if (res.ok) {
        thinking.textContent = res.body.answer;
      } else {
        thinking.remove();
        err.textContent = res.body.error || 'Errore sconosciuto.';
        err.hidden = false;
      }
    }).catch(function () {
      thinking.remove();
      err.textContent = 'Connessione assente: riprova.';
      err.hidden = false;
    }).finally(function () {
      send.disabled = false;
      input.focus();
    });
  });
})();
</script>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
