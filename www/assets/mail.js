// Posta: elenco, lettura, priorità con AI (Bedrock) e creazione di task in Todo.
(function () {
  const csrf = document.querySelector('meta[name="csrf"]')?.content || '';
  const TODO_KEY = 'chrome_todo_hub_v1';
  const RANK = { high: 0, medium: 1, low: 2 };
  const LABEL = { high: 'Alta', medium: 'Media', low: 'Bassa' };
  const $ = (id) => document.getElementById(id);
  const state = { folder: '/INBOX', query: '', activeId: null, list: [], prio: {} };

  function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }
  function isoLocal(d) {
    const p = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
  }

  // Mette un comando in coda e aspetta il risultato (polling leggero).
  async function run(tool, args, timeoutMs = 40000) {
    const res = await fetch('api/mail.php?action=enqueue', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf },
      body: JSON.stringify({ tool, arguments: args })
    });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(body.error || 'Richiesta non accettata.');
    const started = Date.now();
    while (Date.now() - started < timeoutMs) {
      await new Promise((r) => setTimeout(r, 400));
      const jr = await fetch(`api/mail.php?action=job&id=${body.job_id}`);
      const job = await jr.json();
      if (job.status === 'done') return job.result || {};
      if (job.status === 'error') throw new Error(friendly(job.error));
    }
    throw new Error('Thunderbird non ha risposto in tempo. Riprova tra poco.');
  }

  function friendly(code) {
    if (code === 'thunderbird_offline') return 'Thunderbird sul server non è aperto. Usa il pulsante "Apri Thunderbird".';
    if (code === 'worker_riavviato') return 'Il worker si è riavviato durante la richiesta. Riprova.';
    return code || 'Errore sconosciuto.';
  }

  // Chiama l'AI del server (Bedrock). Il browser non vede mai la chiave.
  async function askAi(system, user) {
    const res = await fetch('api/ai.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf },
      body: JSON.stringify({ system, user })
    });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(body.error?.message || 'AI non disponibile.');
    return body.text || '';
  }

  function fmtDate(s) {
    const d = new Date(s);
    if (isNaN(d)) return s || '';
    const same = d.toDateString() === new Date().toDateString();
    return same
      ? d.toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' })
      : d.toLocaleDateString('it-IT', { day: '2-digit', month: 'short' });
  }

  async function loadHealth() {
    try {
      const r = await fetch('api/mail.php?action=health').then((x) => x.json());
      const el = $('mailHealth');
      if (r.thunderbird) { el.className = 'mail-health ok'; el.lastElementChild.textContent = 'Thunderbird online'; }
      else if (r.worker) { el.className = 'mail-health warn'; el.lastElementChild.textContent = 'Thunderbird offline'; }
      else { el.className = 'mail-health bad'; el.lastElementChild.textContent = 'Worker non attivo'; }
      $('mailOpenTb').hidden = !(r.worker && !r.thunderbird);
    } catch (e) { /* riprovo al prossimo giro */ }
  }

  async function loadFolders() {
    try {
      const r = await run('mail_folders', { account: 'account1' });
      const list = (r.folders || []).filter((f) => f.path);
      $('mailFolders').innerHTML = list.map((f) => `
        <button class="mail-folder${f.path === state.folder ? ' is-active' : ''}" data-path="${esc(f.path)}" type="button">
          <span>${esc(f.name)}</span><span class="count">${f.unread ? f.unread : ''}</span>
        </button>`).join('');
      $('mailFolders').querySelectorAll('.mail-folder').forEach((b) => b.addEventListener('click', () => {
        state.folder = b.dataset.path; state.query = ''; $('mailQuery').value = ''; state.view = 'folder';
        $('mailReplyQueue').classList.remove('is-active');
        loadList();
        loadFolders();
      }));
    } catch (e) { $('mailFolders').innerHTML = `<div class="mail-error">${esc(e.message)}</div>`; }
  }

  async function loadList() {
    $('mailCount').textContent = 'Caricamento…';
    $('mailItems').innerHTML = '';
    try {
      const args = { account: 'account1', folder: state.folder, limit: 40 };
      if (state.query) args.text = state.query;
      const r = await run('mail_search', args);
      state.list = r.messages || [];
      $('mailCount').textContent = state.list.length ? `${state.list.length} messaggi${r.truncated ? ' (primi)' : ''}` : 'Nessun messaggio';
      renderList();
    } catch (e) {
      $('mailCount').textContent = '';
      $('mailItems').innerHTML = `<div class="mail-error">${esc(e.message)}</div>`;
    }
  }

  function renderList() {
    const msgs = [...state.list];
    // Con la priorità AI: prima le più urgenti. Senza, ordine del server.
    msgs.sort((a, b) => (RANK[state.prio[a.id]?.priority] ?? 3) - (RANK[state.prio[b.id]?.priority] ?? 3));
    if (!msgs.length) {
      $('mailItems').innerHTML = '<div class="mail-empty">Nessun messaggio in questa cartella.</div>';
      return;
    }
    $('mailItems').innerHTML = msgs.map((m) => {
      const p = state.prio[m.id];
      const badge = p ? `<span class="prio prio-${esc(p.priority)}" title="${esc(p.reason)}">${LABEL[p.priority] || ''}</span>` : '';
      return `
        <div class="mail-item-row">
          <button class="mail-item${m.read ? ' is-read' : ''}${m.id === state.activeId ? ' is-active' : ''}" data-id="${esc(m.id)}" type="button" role="listitem">
            <span class="unread" aria-hidden="true"></span>
            <span style="min-width:0">
              <span class="from" style="display:block">${esc(m.from?.name || m.from?.address || 'Sconosciuto')}</span>
              <span class="subj" style="display:block">${esc(m.subject || '(senza oggetto)')}</span>
              ${p?.reason ? `<span class="prev" style="display:block">${esc(p.reason)}</span>` : ''}
            </span>
            <span class="when">${badge}${esc(fmtDate(m.date))}</span>
          </button>
          <button class="mail-item-trash" type="button" data-id="${esc(m.id)}" title="Sposta nel Cestino" aria-label="Sposta nel Cestino"><svg class="ic" aria-hidden="true"><use href="#ic-trash"></use></svg></button>
        </div>`;
    }).join('');
    $('mailItems').querySelectorAll('.mail-item').forEach((b) => b.addEventListener('click', () => openMessage(b.dataset.id)));
    $('mailItems').querySelectorAll('.mail-item-trash').forEach((b) => b.addEventListener('click', () => trashMail(b.dataset.id)));
  }

  // Sposta nel Cestino (una mail alla volta, con conferma). Non cancella per sempre.
  async function trashMail(id) {
    const meta = state.list.find((m) => m.id === id) || {};
    const from = meta.from?.name || meta.from?.address || '';
    const subj = meta.subject || '(senza oggetto)';
    if (!confirm(`Spostare nel Cestino questa mail?\n\nDa: ${from}\nOggetto: ${subj}\n\nSi può recuperare dal Cestino.`)) return;
    const btn = $('mtTrash');
    if (btn) { btn.disabled = true; }
    try {
      await run('mail_trash', { account: 'account1', ids: [id], confirmed: true });
      state.list = state.list.filter((x) => x.id !== id);
      if (state.activeId === id) {
        state.activeId = null;
        $('mail').classList.remove('show-read');
        $('mailRead').innerHTML = '<p class="empty">Mail spostata nel Cestino.</p>';
      }
      renderList();
      $('mailCount').textContent = `${state.list.length} messaggi · una mail spostata nel Cestino`;
    } catch (e) {
      if (btn) btn.disabled = false;
      $('mailCount').textContent = 'Non spostata: ' + e.message;
    }
  }

  // Apre in Thunderbird una risposta con il testo dato: la rivedi tu e la invii tu.
  async function openReply(id, body, msgEl) {
    const text = (body || '').trim();
    if (!text) { msgEl.textContent = 'Scrivi prima il testo della risposta.'; return; }
    msgEl.textContent = 'Apro la risposta in Thunderbird…';
    try {
      await run('reply_open', { account: 'account1', id, body: text }, 60000);
      msgEl.textContent = 'Risposta aperta in Thunderbird: rivedi e invia tu.';
    } catch (e) { msgEl.textContent = e.message; }
  }

  // Mail ricevute senza risposta da più di 2 giorni (solo intestazioni).
  async function loadReplyQueue() {
    state.view = 'reply';
    document.querySelectorAll('.mail-folder').forEach((b) => b.classList.remove('is-active'));
    $('mailReplyQueue').classList.add('is-active');
    $('mailCount').textContent = 'Controllo le risposte in sospeso…';
    try {
      const r = await run('reply_queue', { account: 'account1', days: 14 }, 120000);
      state.list = r.candidates || [];
      renderList();
      $('mailCount').textContent = `${state.list.length} da rispondere · ${r.answered || 0} già risposte`;
    } catch (e) { $('mailCount').textContent = e.message; }
  }

  // Priorità salvate sul server: si caricano all'apertura e si riusano senza ricalcolare.
  async function loadSavedPrio() {
    try {
      const res = await fetch('api/mail.php?action=prio', { credentials: 'same-origin' });
      if (!res.ok) return;
      const data = await res.json();
      state.prio = { ...(data.prio || {}), ...state.prio };
      if (state.list.length) renderList();
    } catch (e) { /* senza rete resta il calcolo manuale */ }
  }
  async function savePrio(items) {
    if (!items.length) return;
    try {
      await fetch('api/mail.php?action=prio_save', {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf },
        body: JSON.stringify({ items })
      });
    } catch (e) { /* la priorità resta visibile in questa sessione */ }
  }

  // Priorità e scadenze proposte dall'AI in base a mittente, oggetto e data: nessun corpo della mail.
  async function rankWithAi() {
    const btn = $('mailAi');
    if (!state.list.length) return;
    btn.disabled = true;
    btn.textContent = 'Analizzo…';
    try {
      const input = state.list.map((m) => ({
        id: m.id,
        da: m.from?.name || m.from?.address || '',
        oggetto: m.subject || '',
        data: m.date,
        letta: !!m.read
      }));
      const system = 'Ordini le email per urgenza. Rispondi SOLO con un array JSON, senza testo prima o dopo, nel formato: '
        + '[{"id":"...","priorita":"high|medium|low","motivo":"massimo 8 parole","scadenza":"YYYY-MM-DD oppure stringa vuota"}]. '
        + 'Usa solo i dati forniti. Scadenza solo se l\'oggetto indica una data o una richiesta con termine.';
      const text = await askAi(system, 'Email:\n' + JSON.stringify(input));
      const arr = JSON.parse(text.slice(text.indexOf('['), text.lastIndexOf(']') + 1));
      const toSave = [];
      arr.forEach((x) => {
        if (!x || !x.id) return;
        const item = { id: String(x.id), priority: ['high', 'medium', 'low'].includes(x.priorita) ? x.priorita : 'medium', reason: String(x.motivo || ''), due: /^\d{4}-\d{2}-\d{2}$/.test(x.scadenza || '') ? x.scadenza : '' };
        state.prio[item.id] = { priority: item.priority, reason: item.reason, due: item.due };
        toSave.push(item);
      });
      renderList();
      savePrio(toSave);
      $('mailCount').textContent = `Priorità AI su ${arr.length} messaggi`;
    } catch (e) {
      $('mailCount').textContent = 'Priorità AI non disponibile: ' + e.message;
    } finally {
      btn.disabled = false;
      btn.textContent = 'Priorità AI';
    }
  }

  // Piano giornaliero: una pagina con priorità, urgenze e scadenze (salvata sul server),
  // e un task in Todo (lista "Posta") che rimanda alla pagina.
  async function makeDailyPlan() {
    const ranked = state.list
      .map((m) => ({ m, p: state.prio[m.id] }))
      .filter((x) => x.p)
      .sort((a, b) => (RANK[a.p.priority] ?? 3) - (RANK[b.p.priority] ?? 3));
    if (!ranked.length) throw new Error('Calcola prima le priorità AI, poi crea il piano.');

    const d = new Date();
    const today = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const item = (x) => ({
      subject: x.m.subject || '',
      from: x.m.from?.name || x.m.from?.address || '',
      reason: x.p.reason || '',
      due: x.p.due || '',
      priority: x.p.priority
    });
    const sections = [
      { title: 'Urgenti', items: ranked.filter((x) => x.p.priority === 'high').map(item) },
      { title: 'Per oggi', items: ranked.filter((x) => x.p.priority === 'medium').map(item) },
      { title: 'Quando puoi', items: ranked.filter((x) => x.p.priority === 'low').map(item) }
    ];

    const res = await fetch('api/mail.php?action=plan_save', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf },
      body: JSON.stringify({ date: today, sections })
    });
    const saved = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(saved.error || 'Piano non salvato.');
    const url = saved.url;

    let data = null;
    try { data = JSON.parse(localStorage.getItem(TODO_KEY) || 'null'); } catch (e) { data = null; }
    if (!data || !Array.isArray(data.tasks) || !Array.isArray(data.lists)) {
      throw new Error('Todo non è ancora inizializzato in questo browser: apri prima la pagina Todo.');
    }
    const title = `Piano email · ${today.slice(8)}/${today.slice(5, 7)}`;
    const existing = data.tasks.find((t) => t.title === title && !t.archived);
    const high = sections[0].items.length;
    const notes = `Piano di oggi: ${high} urgenti, ${sections[1].items.length} per oggi, ${sections[2].items.length} quando puoi.\nApri il piano: ${url}`;
    if (existing) {
      existing.notes = notes;
      data.updatedAt = new Date().toISOString();
      localStorage.setItem(TODO_KEY, JSON.stringify(data));
      return 'updated';
    }
    let list = data.lists.find((l) => l.name === 'Posta' && !l.archived);
    if (!list) {
      list = { id: 'list-posta-' + Date.now().toString(36), name: 'Posta', description: 'Task creati dalle email', emoji: '✉️', color: '#0ea5e9', archived: false, createdAt: new Date().toISOString() };
      data.lists.push(list);
    }
    data.tasks.unshift({
      id: 'task-plan-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6),
      listId: list.id,
      title,
      notes,
      priority: high ? 'high' : 'medium',
      dueDate: today,
      remindAt: '',
      notifiedFor: '',
      recurrence: 'none',
      checklist: [],
      tagIds: [],
      completed: false,
      archived: false,
      createdAt: new Date().toISOString()
    });
    data.updatedAt = new Date().toISOString();
    localStorage.setItem(TODO_KEY, JSON.stringify(data));
    return 'created';
  }

  // Crea il task in Todo nella lista "Posta". Scrive nello stesso archivio del browser usato da Todo.
  function addTaskFromMail(meta, priority, dueDate) {
    let data = null;
    try { data = JSON.parse(localStorage.getItem(TODO_KEY) || 'null'); } catch (e) { data = null; }
    if (!data || !Array.isArray(data.tasks) || !Array.isArray(data.lists)) {
      throw new Error('Todo non è ancora inizializzato in questo browser: apri prima la pagina Todo.');
    }
    if (data.tasks.some((t) => t.mailRef === meta.id)) return 'exists';
    let list = data.lists.find((l) => l.name === 'Posta' && !l.archived);
    if (!list) {
      list = { id: 'list-posta-' + Date.now().toString(36), name: 'Posta', description: 'Task creati dalle email', emoji: '✉️', color: '#0ea5e9', archived: false, createdAt: new Date().toISOString() };
      data.lists.push(list);
    }
    const from = meta.from?.name || meta.from?.address || '';
    data.tasks.unshift({
      id: 'task-mail-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6),
      listId: list.id,
      title: meta.subject || '(senza oggetto)',
      notes: `Da: ${from}\nRicevuta: ${meta.date || ''}`,
      priority: ['high', 'medium', 'low'].includes(priority) ? priority : 'medium',
      dueDate: dueDate || '',
      remindAt: '',
      notifiedFor: '',
      recurrence: 'none',
      checklist: [],
      tagIds: [],
      completed: false,
      archived: false,
      createdAt: new Date().toISOString(),
      mailRef: meta.id
    });
    data.updatedAt = new Date().toISOString();
    localStorage.setItem(TODO_KEY, JSON.stringify(data));
    return 'ok';
  }

  async function openMessage(id) {
    state.activeId = id;
    const meta = state.list.find((m) => m.id === id) || {};
    document.querySelectorAll('.mail-item').forEach((b) => b.classList.toggle('is-active', b.dataset.id === id));
    $('mail').classList.add('show-read');
    $('mailRead').innerHTML = '<p class="empty">Carico il messaggio…</p>';
    try {
      const m = await run('mail_read', { account: 'account1', id, max_chars: 20000 });
      const h = m.headers || {};
      const auth = m.auth || {};
      const badge = (k, v) => `<span class="auth-badge ${v === 'pass' ? 'pass' : v === 'fail' ? 'fail' : ''}">${esc(k)}: ${esc(v || 'n/d')}</span>`;
      const p = state.prio[id] || {};
      const defDue = p.due || isoLocal(new Date(Date.now() + 2 * 864e5));
      const defPrio = p.priority || 'medium';
      $('mailRead').innerHTML = `
        <div class="read-toolbar">
          <button class="btn btn-ghost btn-sm mail-back" type="button" id="mailBack">← Elenco</button>
          <button class="btn btn-secondary btn-sm mail-trash-btn" type="button" id="mtTrash"><svg class="ic" aria-hidden="true"><use href="#ic-trash"></use></svg> Cestino</button>
          <button class="btn btn-secondary btn-sm" type="button" id="mtDraft">Bozza di risposta</button>
          <button class="btn btn-ghost btn-sm" type="button" id="mtQ1">Ricevuto, ti rispondo entro domani</button>
          <button class="btn btn-ghost btn-sm" type="button" id="mtQ2">Confermo, grazie</button>
          <button class="btn btn-ghost btn-sm" type="button" id="mtQ3">Ci sentiamo la prossima settimana</button>
        </div>
        <div id="mtDraftBox" class="reply-draft" hidden>
          <textarea id="mtDraftText" class="textarea" rows="6" aria-label="Bozza di risposta"></textarea>
          <div class="reply-draft-actions">
            <button class="btn btn-primary btn-sm" type="button" id="mtOpenDraft">Apri risposta in Thunderbird</button>
            <span class="read-note" id="mtDraftMsg" role="status"></span>
          </div>
        </div>
        <h2 class="read-subject">${esc(h.subject || '(senza oggetto)')}</h2>
        <div class="read-meta">
          <div><b>Da:</b> ${esc(h.from || '')}</div>
          <div><b>A:</b> ${esc((h.to || []).join(', '))}</div>
          ${h.cc && h.cc.length ? `<div><b>Cc:</b> ${esc(h.cc.join(', '))}</div>` : ''}
          <div><b>Data:</b> ${esc(h.date || '')}</div>
        </div>
        <div class="auth-row">${badge('SPF', auth.spf)}${badge('DKIM', auth.dkim)}${badge('DMARC', auth.dmarc)}</div>
        <div class="read-body">${esc(m.text || '(nessun testo)')}</div>
        ${m.truncated ? '<p class="read-note">Messaggio troncato alla lunghezza massima.</p>' : ''}
        <section class="mail-task" aria-label="Crea task in Todo">
          <h3>Crea task in Todo</h3>
          ${p.reason ? `<p class="read-note">Suggerimento AI: ${esc(p.reason)}</p>` : ''}
          <div class="mail-task-row">
            <label>Priorità
              <select id="mtPrio" class="select">
                ${['high', 'medium', 'low'].map((k) => `<option value="${k}"${k === defPrio ? ' selected' : ''}>${LABEL[k]}</option>`).join('')}
              </select>
            </label>
            <label>Scadenza
              <input id="mtDue" class="input" type="date" value="${esc(defDue)}">
            </label>
            <button id="mtAdd" class="btn btn-primary" type="button">Aggiungi a Todo</button>
          </div>
          <p id="mtMsg" class="read-note" role="status"></p>
        </section>
        `;
      $('mailBack').addEventListener('click', () => $('mail').classList.remove('show-read'));
      $('mtTrash').addEventListener('click', () => trashMail(id));
      // Bozza: il modello locale scrive, tu rivedi. Nulla viene inviato da qui.
      $('mtDraft').addEventListener('click', async () => {
        $('mtDraftBox').hidden = false;
        $('mtDraftText').value = '';
        $('mtDraftMsg').textContent = 'Preparo la bozza…';
        try {
          const r = await run('reply_draft', { account: 'account1', id }, 120000);
          $('mtDraftText').value = r.draft || '';
          $('mtDraftMsg').textContent = 'Rivedi e modifica la bozza, poi aprila in Thunderbird.';
        } catch (e) { $('mtDraftMsg').textContent = e.message; }
      });
      $('mtOpenDraft').addEventListener('click', () => openReply(id, $('mtDraftText').value, $('mtDraftMsg')));
      [['mtQ1', 'Ricevuto, ti rispondo entro domani.'], ['mtQ2', 'Confermo, grazie.'], ['mtQ3', 'Ci sentiamo la prossima settimana.']].forEach(([btnId, text]) => {
        $(btnId).addEventListener('click', () => openReply(id, text, $('mtDraftMsg')));
      });
      $('mtAdd').addEventListener('click', () => {
        try {
          const r = addTaskFromMail({ ...meta, id, subject: h.subject || meta.subject, from: meta.from, date: h.date || meta.date }, $('mtPrio').value, $('mtDue').value);
          $('mtMsg').textContent = r === 'exists' ? 'Questa mail è già in Todo.' : 'Task creato nella lista Posta.';
        } catch (e) {
          $('mtMsg').textContent = e.message;
        }
      });
    } catch (e) {
      $('mailRead').innerHTML = `<div class="mail-error">${esc(e.message)}</div>`;
    }
  }

  $('mailSearch').addEventListener('submit', (e) => {
    e.preventDefault();
    state.query = $('mailQuery').value.trim();
    loadList();
  });
  $('mailRefresh').addEventListener('click', () => { loadList(); loadHealth(); });
  $('mailAi').addEventListener('click', rankWithAi);
  $('mailReplyQueue').addEventListener('click', loadReplyQueue);
  $('mailPlan').addEventListener('click', async () => {
    try {
      const r = await makeDailyPlan();
      $('mailCount').textContent = r === 'created' ? 'Piano di oggi creato: trovi la pagina Piano email e il task in Todo' : 'Piano di oggi aggiornato in Todo';
      window.open('piano.php?d=' + new Date().toLocaleDateString('sv-SE'), '_blank');
    } catch (e) { $('mailCount').textContent = e.message; }
  });

  // Riapre Thunderbird sul server quando è chiuso, poi ricarica la posta.
  $('mailOpenTb').addEventListener('click', async () => {
    const btn = $('mailOpenTb');
    btn.disabled = true;
    btn.textContent = 'Apro Thunderbird…';
    try {
      const r = await run('thunderbird_open', {}, 100000);
      if (!r.online) throw new Error('Thunderbird non risponde. Controlla la sessione grafica del server.');
      await loadHealth();
      loadFolders();
      loadList();
    } catch (e) {
      $('mailCount').textContent = e.message;
    } finally {
      btn.disabled = false;
      btn.textContent = 'Apri Thunderbird';
    }
  });

  loadHealth();
  setInterval(function () { if (!document.hidden) loadHealth(); }, 15000);
  loadFolders();
  loadSavedPrio();
  loadList();
})();
