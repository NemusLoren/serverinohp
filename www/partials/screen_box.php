<?php
// Schermo e controllo remoto del server, entrambi a richiesta.
//  - Schermo: «Mostra schermo» chiede uno screenshot e lo mostra; «Nascondi» lo richiude.
//  - Controllo remoto (VNC): spento di norma; lo accendi per 15/30/60 minuti e si spegne da solo.
// Sta fuori dal widget di stato, che si ridisegna ogni 5 secondi.
?>
<article class="widget w-12" id="screenBox">
  <div class="widget-head">
    <h2 class="widget-title"><svg class="hs-ic" aria-hidden="true"><use href="#ic-monitor"></use></svg>Schermo e controllo remoto</h2>
    <span style="display:flex;gap:8px;align-items:center">
      <span class="widget-sub" id="screenInfo"></span>
      <button type="button" class="btn btn-ghost btn-sm" data-screen-hide hidden>Nascondi</button>
      <button type="button" class="btn btn-primary btn-sm" data-screen-capture>Mostra schermo</button>
    </span>
  </div>
  <p id="screenMsg" class="muted" style="margin:0;font-size:12px" hidden></p>
  <div id="screenWrap" hidden style="border:1px solid var(--border-subtle);border-radius:12px;overflow:hidden;background:var(--bg-surface-2)">
    <img id="screenShot" alt="Schermo del server" style="width:100%;display:block;max-height:340px;object-fit:contain">
  </div>

  <div class="remote-row" id="remoteRow">
    <span class="remote-state"><span class="dot" id="remoteDot"></span><span id="remoteText">Controllo remoto: controllo…</span></span>
    <span class="remote-actions">
      <a class="btn btn-ghost btn-sm" id="remoteOpen" href="#" hidden>Apri</a>
      <select class="select" id="remoteMin" style="width:auto;min-height:32px">
        <option value="15">15 min</option>
        <option value="30" selected>30 min</option>
        <option value="60">60 min</option>
      </select>
      <button type="button" class="btn btn-primary btn-sm" id="remoteOn">Attiva</button>
      <button type="button" class="btn btn-ghost btn-sm" id="remoteExtend" hidden>+30 min</button>
      <button type="button" class="btn btn-ghost btn-sm" id="remoteOff" hidden>Disattiva</button>
    </span>
  </div>
  <p class="muted" style="margin:0;font-size:12px" id="remoteHint">Si collega con un client VNC (su Mac: Finder → Cmd+K) dalla rete Tailscale, con la password che hai scelto. Si spegne da solo.</p>
</article>
<script>
(function () {
  var csrfEl = document.querySelector('input[name="csrf"]');
  var $ = function (id) { return document.getElementById(id); };
  var pollTimer = null;

  function render(s) {
    var on = !!s.on;
    $('remoteDot').className = 'dot ' + (on ? 'ok' : (s.pending ? 'warn' : ''));
    $('remoteText').textContent = on ? 'Controllo remoto acceso: ancora ' + s.left_min + ' min' : (s.pending ? 'Controllo remoto: avvio in corso…' : 'Controllo remoto spento');
    $('remoteOn').hidden = on; $('remoteMin').hidden = on;
    $('remoteExtend').hidden = !on; $('remoteOff').hidden = !on;
    var open = $('remoteOpen');
    open.hidden = !on || !s.address;
    if (s.address) open.href = 'vnc://' + s.address;
    $('remoteHint').textContent = on && s.address
      ? 'Indirizzo: ' + s.address + ' — su Mac: Finder → Cmd+K, oppure il pulsante Apri. Password: quella che hai scelto tu.'
      : 'Si collega con un client VNC (su Mac: Finder → Cmd+K) dalla rete Tailscale, con la password che hai scelto. Si spegne da solo.';
    return s;
  }
  function load() {
    return fetch('api/vnc.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(render).catch(function () {});
  }
  function send(action, minutes) {
    $('remoteText').textContent = 'Un attimo…';
    return fetch('api/vnc.php', { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': csrfEl ? csrfEl.value : '' },
      body: JSON.stringify({ action: action, minutes: minutes }) })
      .then(function (r) { return r.json(); }).then(render).then(function () {
        // Il servizio parte entro pochi secondi: ricontrollo finché non cambia.
        var tries = 0;
        clearInterval(pollTimer);
        pollTimer = setInterval(function () { tries++; load().then(function (s) { if ((s && !s.pending) || tries > 12) clearInterval(pollTimer); }); }, 1500);
      });
  }
  $('remoteOn').addEventListener('click', function () { send('on', parseInt($('remoteMin').value, 10)); });
  $('remoteExtend').addEventListener('click', function () { send('extend', 30); });
  $('remoteOff').addEventListener('click', function () { send('off', 0); });
  load();
  setInterval(function () { if (!document.hidden) load(); }, 20000);
})();
</script>
