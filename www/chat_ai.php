<?php
declare(strict_types=1);

// Chat AI: conversazioni salvate con il modello locale, misuratori in tempo reale e gestione dei modelli.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/chat_ai.php';
require_login();
chat_ai_schema();

$title = 'Chat AI';
$active = 'chat';

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<script>window.CHAT_CSRF = <?= json_encode(csrf(), JSON_HEX_TAG) ?>;</script>
<style>
  .chat-wrap { display: grid; grid-template-columns: 280px 1fr; gap: 16px; align-items: start; }
  @media (max-width: 760px) { .chat-wrap { grid-template-columns: 1fr; } }
  .chat-side { background: var(--bg-surface); border: 1px solid var(--border-subtle); border-radius: 16px; padding: 12px; }
  .chat-item { display: flex; align-items: center; gap: 6px; padding: 8px 10px; border-radius: 8px; cursor: pointer; font-size: 14px; }
  .chat-item:hover { background: var(--bg-hover); }
  .chat-item.is-on { background: var(--accent-soft); color: var(--accent); font-weight: 600; }
  .chat-item span.t { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .chat-main { background: var(--bg-surface); border: 1px solid var(--border-subtle); border-radius: 16px; padding: 12px; display: flex; flex-direction: column; min-height: 60vh; }
  .chat-log { flex: 1; overflow-y: auto; max-height: 56vh; display: flex; flex-direction: column; gap: 10px; padding: 4px 2px; }
  .bubble { max-width: 80%; padding: 9px 13px; border-radius: 14px; white-space: pre-wrap; line-height: 1.45; font-size: 15px; }
  .bubble.user { align-self: flex-end; background: var(--accent); color: var(--bg-surface); border-bottom-right-radius: 4px; }
  .bubble.assistant { align-self: flex-start; background: var(--bg-surface-3); color: var(--text-primary); border-bottom-left-radius: 4px; }
  .bstats { align-self: flex-start; font-size: 11px; color: var(--text-muted); margin: -6px 0 0 6px; font-variant-numeric: tabular-nums; }
  .model-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 8px 0; border-bottom: 1px solid var(--border-subtle); font-size: 13px; }
  .model-row:last-child { border-bottom: 0; }
  .tag { font-size: 11px; padding: 2px 7px; border-radius: 999px; background: var(--accent-soft); color: var(--accent); }
  .tag.auto { background: var(--bg-surface-3); color: var(--text-secondary); }
  .muted2 { color: var(--text-muted); font-size: 12px; }
  .meters { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-bottom: 12px; }
  .meter { background: var(--bg-surface); border: 1px solid var(--border-subtle); border-radius: 14px; padding: 8px 6px 6px; text-align: center; }
  .meter .lbl { font-size: 11px; color: var(--text-muted); text-transform: uppercase; letter-spacing: .06em; }
  .meter .sub { font-size: 11px; color: var(--text-muted); font-variant-numeric: tabular-nums; }
  .speed { background: linear-gradient(135deg,var(--accent-soft),var(--bg-surface)); border: 1px solid var(--border-subtle); border-radius: 12px; padding: 10px 12px; margin-bottom: 12px; }
  .speed .big { font-size: 26px; font-weight: 700; color: var(--accent); font-variant-numeric: tabular-nums; }
</style>

<section>
    <div class="chat-wrap">
      <!-- Colonna sinistra: misuratori, chat salvate e modelli -->
      <div>
        <div class="chat-side">
          <button class="btn btn-primary" type="button" id="newChat" style="width:100%">+ Nuova chat</button>
          <div id="chatList" style="margin-top:10px;display:flex;flex-direction:column;gap:2px"></div>
        </div>

        <div style="height:14px"></div>
        <div class="meters" id="meters">
          <div class="meter"><div class="lbl">CPU</div><div class="muted2">in attesa…</div></div>
        </div>
        <div class="speed" id="speed">
          <div class="lbl muted2">Velocità ultima risposta</div>
          <div class="big" id="speedBig">—</div>
          <div class="muted2" id="speedSub">token al secondo</div>
        </div>

        <details class="chat-side" style="margin-top:14px" id="modelsBox">
          <summary style="cursor:pointer;font-weight:600">Modelli LLM</summary>
          <p class="muted2" style="margin:8px 0">Modello per la chat: <strong id="chatModelName">…</strong><br>Modello per le automazioni (Telegram, programmazione): <strong id="autoModelName">…</strong></p>
          <div id="modelList"></div>
          <form id="pullForm" style="display:flex;gap:6px;margin-top:10px">
            <input class="input" id="pullName" placeholder="es. qwen2.5:7b" maxlength="100" style="flex:1">
            <button class="btn btn-ghost" type="submit">Scarica</button>
          </form>
          <p id="pullStatus" class="muted2" style="margin:8px 0 0"></p>
        </details>
      </div>

      <!-- Colonna destra: conversazione -->
      <div class="chat-main">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px">
          <strong id="chatTitle">Nessuna chat aperta</strong>
          <span class="muted2" id="chatModelTag"></span>
        </div>
        <div class="chat-log" id="chatLog"><p class="muted2">Crea una nuova chat o aprine una dalla lista.</p></div>
        <form id="chatForm" style="display:flex;gap:8px;margin-top:12px">
          <textarea id="chatInput" class="input" rows="2" maxlength="4000" placeholder="Scrivi qui…" style="flex:1;resize:vertical" disabled></textarea>
          <button class="btn btn-primary" type="submit" id="chatSend" disabled>Invia</button>
        </form>
        <p id="chatErr" style="color:#b91c1c;margin:8px 0 0" hidden></p>
      </div>
    </div>
</section>

<script>
(function () {
  var CSRF = window.CHAT_CSRF;
  var currentId = null;
  var chatList = document.getElementById('chatList');
  var chatLog = document.getElementById('chatLog');
  var chatTitle = document.getElementById('chatTitle');
  var chatModelTag = document.getElementById('chatModelTag');
  var input = document.getElementById('chatInput');
  var send = document.getElementById('chatSend');
  var err = document.getElementById('chatErr');

  function api(method, action, body) {
    var opts = { method: method, credentials: 'same-origin', headers: {} };
    if (method === 'POST') {
      opts.headers['Content-Type'] = 'application/json';
      opts.headers['X-CSRF'] = CSRF;
      opts.body = JSON.stringify(Object.assign({ action: action }, body || {}));
      return fetch('api/chat_ai.php', opts).then(readJson);
    }
    var q = 'api/chat_ai.php?action=' + encodeURIComponent(action);
    if (body) Object.keys(body).forEach(function (k) { q += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(body[k]); });
    return fetch(q, opts).then(readJson);
  }
  function readJson(r) {
    return r.json().then(function (j) {
      if (!r.ok) throw new Error(j.error || 'Errore.');
      return j;
    });
  }
  function fail(e) { err.textContent = e.message || 'Errore.'; err.hidden = false; }
  function clearErr() { err.hidden = true; }

  // ---- Misuratori: lancetta circolare, colore verde → ambra → rosso secondo il valore ----
  function gaugeColor(f) { return f < 0.6 ? '#16a34a' : (f < 0.85 ? '#f59e0b' : '#dc2626'); }
  function gauge(label, value, max, unit, sub) {
    var f = value === null || value === undefined ? 0 : Math.max(0, Math.min(1, value / max));
    var len = Math.PI * 50;
    var col = value === null || value === undefined ? 'var(--border-strong)' : gaugeColor(f);
    var shown = value === null || value === undefined ? '—' : (Math.round(value * 10) / 10) + unit;
    return '<div class="meter">' +
      '<div class="lbl">' + label + '</div>' +
      '<svg viewBox="0 0 120 72" style="width:100%;max-width:150px;display:block;margin:2px auto">' +
        '<path d="M10 62 A50 50 0 0 1 110 62" fill="none" style="stroke:var(--border-subtle)" stroke-width="10" stroke-linecap="round"/>' +
        '<path d="M10 62 A50 50 0 0 1 110 62" fill="none" style="stroke:' + col + '" stroke-width="10" stroke-linecap="round" stroke-dasharray="' + (f * len) + ' 999"/>' +
        '<text x="60" y="58" text-anchor="middle" font-size="16" font-weight="700" style="fill:var(--text-primary)">' + shown + '</text>' +
      '</svg>' +
      '<div class="sub">' + (sub || '') + '</div>' +
    '</div>';
  }
  function renderMeters(m) {
    var box = document.getElementById('meters');
    var ram = (m.models_ram || []).map(function (x) { return x.name + ' · ' + x.ram_gb + ' GB'; }).join('<br>');
    var loadPct = (m.load !== null && m.cores) ? (m.load / m.cores * 100) : null;
    box.innerHTML =
      gauge('CPU', m.cpu, 100, '%', m.cores ? m.cores + ' core' : '') +
      gauge('Temperatura', m.temp, 100, '°C', '') +
      gauge('Memoria', m.mem_pct, 100, '%', m.mem_free_gb !== null ? m.mem_free_gb + ' GB liberi' : '') +
      gauge('Carico', loadPct, 100, '%', m.load !== null ? 'load ' + m.load : '') +
      '<div class="meter" style="grid-column:1/-1;text-align:left"><div class="lbl">Modelli in RAM</div>' +
        '<div class="sub" style="font-size:12px">' + (ram || 'nessun modello caricato adesso') + '</div></div>';
  }
  function pollMeters() {
    api('GET', 'meters').then(renderMeters).catch(function () {});
  }

  // ---- Velocità: ultima risposta della chat aperta ----
  function showSpeed(stats) {
    var big = document.getElementById('speedBig');
    var sub = document.getElementById('speedSub');
    if (!stats || stats.tps === null || stats.tps === undefined) {
      big.textContent = '—';
      sub.textContent = 'token al secondo';
      return;
    }
    big.textContent = stats.tps + ' tok/s';
    sub.textContent = stats.tokens_out + ' token in ' + stats.seconds + ' s · ' + stats.model;
  }
  function statsLine(s) {
    if (!s) return '';
    var parts = [];
    if (s.tps !== null && s.tps !== undefined) parts.push(s.tps + ' tok/s');
    parts.push(s.tokens_out + ' token out');
    parts.push(s.tokens_in + ' in');
    parts.push(s.seconds + ' s');
    parts.push(s.model);
    return parts.join(' · ');
  }

  function bubble(role, text) {
    var d = document.createElement('div');
    d.className = 'bubble ' + role;
    d.textContent = text;
    chatLog.appendChild(d);
    chatLog.scrollTop = chatLog.scrollHeight;
    return d;
  }
  function statLine(stats) {
    var d = document.createElement('div');
    d.className = 'bstats';
    d.textContent = statsLine(stats);
    chatLog.appendChild(d);
    return d;
  }

  function renderList(chats) {
    chatList.textContent = '';
    if (!chats.length) {
      var p = document.createElement('p');
      p.className = 'muted2';
      p.textContent = 'Nessuna chat ancora.';
      chatList.appendChild(p);
      return;
    }
    chats.forEach(function (c) {
      var row = document.createElement('div');
      row.className = 'chat-item' + (c.id == currentId ? ' is-on' : '');
      var t = document.createElement('span');
      t.className = 't';
      t.textContent = c.title || 'Nuova chat';
      row.appendChild(t);
      var del = document.createElement('button');
      del.className = 'btn btn-ghost btn-sm';
      del.type = 'button';
      del.textContent = '×';
      del.title = 'Elimina chat';
      del.addEventListener('click', function (e) {
        e.stopPropagation();
        if (!confirm('Eliminare questa chat? L\'operazione non si annulla.')) return;
        api('POST', 'delete', { chat_id: c.id }).then(function () {
          if (currentId == c.id) closeChat();
          loadList();
        }).catch(fail);
      });
      row.appendChild(del);
      row.addEventListener('click', function () { openChat(c.id); });
      chatList.appendChild(row);
    });
  }

  function loadList() {
    return api('GET', 'list').then(function (j) { renderList(j.chats); }).catch(fail);
  }

  function closeChat() {
    currentId = null;
    chatTitle.textContent = 'Nessuna chat aperta';
    chatModelTag.textContent = '';
    chatLog.textContent = '';
    var p = document.createElement('p');
    p.className = 'muted2';
    p.textContent = 'Crea una nuova chat o aprine una dalla lista.';
    chatLog.appendChild(p);
    input.disabled = true; send.disabled = true;
    showSpeed(null);
  }

  function openChat(id) {
    clearErr();
    api('GET', 'get', { id: id }).then(function (j) {
      currentId = j.chat.id;
      chatTitle.textContent = j.chat.title || 'Nuova chat';
      chatModelTag.textContent = 'modello: ' + (j.chat.model || '—');
      chatLog.textContent = '';
      if (!j.chat.messages.length) {
        var p = document.createElement('p');
        p.className = 'muted2';
        p.textContent = 'Scrivi la prima domanda. Il modello gira sul server.';
        chatLog.appendChild(p);
      }
      var lastStats = null;
      j.chat.messages.forEach(function (m) {
        bubble(m.role, m.content);
        if (m.role === 'assistant' && m.stats) { statLine(m.stats); lastStats = m.stats; }
      });
      showSpeed(lastStats);
      input.disabled = false; send.disabled = false;
      input.focus();
      loadList();
    }).catch(fail);
  }

  document.getElementById('newChat').addEventListener('click', function () {
    clearErr();
    api('POST', 'new').then(function (j) { return loadList().then(function () { openChat(j.id); }); }).catch(fail);
  });

  document.getElementById('chatForm').addEventListener('submit', function (e) {
    e.preventDefault();
    clearErr();
    var text = input.value.trim();
    if (!text || currentId === null) return;
    bubble('user', text);
    input.value = '';
    send.disabled = true;
    var thinking = bubble('assistant', '…');
    api('POST', 'send', { chat_id: currentId, message: text }).then(function (j) {
      thinking.textContent = j.answer;
      statLine(j.stats);
      showSpeed(j.stats);
      loadList();
    }).catch(function (ex) {
      thinking.remove();
      fail(ex);
    }).finally(function () {
      send.disabled = false;
      input.focus();
    });
  });

  // ---- Modelli ----
  var pullTimer = null;
  function renderModels(j) {
    document.getElementById('chatModelName').textContent = j.chat_model;
    document.getElementById('autoModelName').textContent = j.auto_model;
    var box = document.getElementById('modelList');
    box.textContent = '';
    if (j.error) {
      var e = document.createElement('p');
      e.className = 'muted2';
      e.textContent = j.error;
      box.appendChild(e);
    }
    j.installed.forEach(function (m) {
      var row = document.createElement('div');
      row.className = 'model-row';
      var name = document.createElement('strong');
      name.textContent = m.name;
      row.appendChild(name);
      var size = document.createElement('span');
      size.className = 'muted2';
      size.textContent = m.size_gb + ' GB';
      row.appendChild(size);
      if (m.name === j.chat_model) row.appendChild(tag('chat'));
      if (m.name === j.auto_model) row.appendChild(tag('auto', 'automazioni'));
      row.appendChild(actionBtn('Usa in chat', function () { setDefault('chat', m.name); }));
      row.appendChild(actionBtn('Usa per automazioni', function () {
        if (!confirm('Il bot Telegram e le programmazioni useranno «' + m.name + '». Continuare?')) return;
        setDefault('auto', m.name);
      }));
      row.appendChild(actionBtn('Elimina', function () {
        if (!confirm('Eliminare il modello «' + m.name + '»? Va riscaricato per riusarlo.')) return;
        api('POST', 'model_delete', { model: m.name }).then(refreshModels).catch(fail);
      }, true));
      box.appendChild(row);
    });
    if (j.pull) {
      var s = j.pull.status;
      var msg = 'Download «' + j.pull.name + '»: ' + s + (j.pull.percent != null ? ' ' + j.pull.percent + '%' : '');
      if (j.pull.error) msg += ' — ' + j.pull.error;
      document.getElementById('pullStatus').textContent = msg;
      if (s === 'in corso') {
        if (!pullTimer) pullTimer = setInterval(refreshModels, 3000);
      } else if (pullTimer) {
        clearInterval(pullTimer); pullTimer = null;
        refreshModels();
      }
    }
  }
  function tag(text, extra) {
    var t = document.createElement('span');
    t.className = 'tag' + (extra === 'auto' ? ' auto' : '');
    t.textContent = text === 'auto' ? 'automazioni' : text;
    return t;
  }
  function actionBtn(label, fn, danger) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'btn btn-ghost btn-sm';
    b.textContent = label;
    if (danger) b.style.color = '#b91c1c';
    b.addEventListener('click', fn);
    return b;
  }
  function setDefault(purpose, name) {
    api('POST', 'set_default', { purpose: purpose, model: name }).then(refreshModels).catch(fail);
  }
  function refreshModels() {
    return api('GET', 'models').then(renderModels).catch(fail);
  }
  document.getElementById('pullForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var name = document.getElementById('pullName').value.trim();
    if (!name) return;
    api('POST', 'pull', { model: name }).then(function () {
      document.getElementById('pullName').value = '';
      refreshModels();
    }).catch(fail);
  });

  loadList();
  refreshModels();
  closeChat();
  pollMeters();
  setInterval(function () { if (!document.hidden) pollMeters(); }, 3000);
})();
</script>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
