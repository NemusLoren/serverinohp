<?php
declare(strict_types=1);

// Chat AI: conversazioni salvate con il modello locale, e gestione dei modelli installati.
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
  .chat-side { background: var(--surface, #fff); border: 1px solid var(--border, #e2e8f0); border-radius: 12px; padding: 12px; }
  .chat-item { display: flex; align-items: center; gap: 6px; padding: 8px 10px; border-radius: 8px; cursor: pointer; font-size: 14px; }
  .chat-item:hover { background: #f1f5f9; }
  .chat-item.is-on { background: #dcfce7; color: #14532d; font-weight: 600; }
  .chat-item span.t { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .chat-main { background: var(--surface, #fff); border: 1px solid var(--border, #e2e8f0); border-radius: 12px; padding: 12px; display: flex; flex-direction: column; min-height: 60vh; }
  .chat-log { flex: 1; overflow-y: auto; max-height: 62vh; display: flex; flex-direction: column; gap: 10px; padding: 4px 2px; }
  .bubble { max-width: 80%; padding: 9px 13px; border-radius: 14px; white-space: pre-wrap; line-height: 1.45; font-size: 15px; }
  .bubble.user { align-self: flex-end; background: #16a34a; color: #fff; border-bottom-right-radius: 4px; }
  .bubble.assistant { align-self: flex-start; background: #f1f5f9; color: #0f172a; border-bottom-left-radius: 4px; }
  .model-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 8px 0; border-bottom: 1px solid #e2e8f0; font-size: 13px; }
  .model-row:last-child { border-bottom: 0; }
  .tag { font-size: 11px; padding: 2px 7px; border-radius: 999px; background: #dcfce7; color: #14532d; }
  .tag.auto { background: #ccfbf1; color: #134e4a; }
  .muted2 { color: #64748b; font-size: 12px; }
</style>

<section class="grid">
  <article class="widget w-12">
    <div class="chat-wrap">
      <!-- Colonna sinistra: chat salvate e modelli -->
      <div>
        <div class="chat-side">
          <button class="btn btn-primary" type="button" id="newChat" style="width:100%">+ Nuova chat</button>
          <div id="chatList" style="margin-top:10px;display:flex;flex-direction:column;gap:2px"></div>
        </div>

        <details class="chat-side" style="margin-top:14px" id="modelsBox">
          <summary style="cursor:pointer;font-weight:600">Modelli LLM</summary>
          <p class="muted2" style="margin:8px 0">Modello per la chat: <strong id="chatModelName">…</strong><br>Modello per le automazioni (Telegram, programmazione): <strong id="autoModelName">…</strong></p>
          <div id="modelList"></div>
          <form id="pullForm" style="display:flex;gap:6px;margin-top:10px">
            <input class="input" id="pullName" placeholder="es. llama3.2:1b, qwen2.5:7b" maxlength="100" style="flex:1">
            <button class="btn btn-ghost" type="submit">Scarica</button>
          </form>
          <p id="pullStatus" class="muted2" style="margin:8px 0 0"></p>
          <p class="muted2" style="margin:8px 0 0">I modelli più grandi rispondono più lentamente e occupano più disco. Il default delle automazioni non va cambiato a meno che tu non voglia testare il bot con un modello diverso.</p>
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
  </article>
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
  function fail(e) {
    err.textContent = e.message || 'Errore.';
    err.hidden = false;
  }
  function clearErr() { err.hidden = true; }

  function bubble(role, text) {
    var d = document.createElement('div');
    d.className = 'bubble ' + role;
    d.textContent = text;
    chatLog.appendChild(d);
    chatLog.scrollTop = chatLog.scrollHeight;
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
      j.chat.messages.forEach(function (m) { bubble(m.role, m.content); });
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
      loadList();
    }).catch(function (ex) {
      thinking.remove();
      fail(ex);
    }).finally(function () {
      send.disabled = false;
      input.focus();
    });
  });

  // Modelli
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
})();
</script>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
