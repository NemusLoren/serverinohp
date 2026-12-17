// Posta: elenco e lettura dei messaggi tramite la coda (api/mail.php).
(function () {
  const csrf = document.querySelector('meta[name="csrf"]')?.content || '';
  const $ = (id) => document.getElementById(id);
  const state = { folder: '/INBOX', query: '', activeId: null };

  function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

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
      await new Promise((r) => setTimeout(r, 900));
      const jr = await fetch(`api/mail.php?action=job&id=${body.job_id}`);
      const job = await jr.json();
      if (job.status === 'done') return job.result || {};
      if (job.status === 'error') throw new Error(friendly(job.error));
    }
    throw new Error('Thunderbird non ha risposto in tempo. Riprova tra poco.');
  }

  function friendly(code) {
    if (code === 'thunderbird_offline') return 'Thunderbird sul server non è aperto. Aprilo nella sessione grafica e riprova.';
    if (code === 'worker_riavviato') return 'Il worker si è riavviato durante la richiesta. Riprova.';
    return code || 'Errore sconosciuto.';
  }

  function fmtDate(s) {
    const d = new Date(s);
    if (isNaN(d)) return s || '';
    const today = new Date();
    const same = d.toDateString() === today.toDateString();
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
    } catch (e) { /* ignora: riprovo al prossimo giro */ }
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
        state.folder = b.dataset.path; state.query = ''; $('mailQuery').value = '';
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
      const msgs = r.messages || [];
      $('mailCount').textContent = msgs.length ? `${msgs.length} messaggi${r.truncated ? ' (primi)' : ''}` : 'Nessun messaggio';
      if (!msgs.length) {
        $('mailItems').innerHTML = '<div class="mail-empty">Nessun messaggio in questa cartella.</div>';
        return;
      }
      $('mailItems').innerHTML = msgs.map((m) => `
        <button class="mail-item${m.read ? ' is-read' : ''}${m.id === state.activeId ? ' is-active' : ''}" data-id="${esc(m.id)}" type="button" role="listitem">
          <span class="unread" aria-hidden="true"></span>
          <span style="min-width:0">
            <span class="from" style="display:block">${esc(m.from?.name || m.from?.address || 'Sconosciuto')}</span>
            <span class="subj" style="display:block">${esc(m.subject || '(senza oggetto)')}</span>
          </span>
          <span class="when">${esc(fmtDate(m.date))}</span>
        </button>`).join('');
      $('mailItems').querySelectorAll('.mail-item').forEach((b) => b.addEventListener('click', () => openMessage(b.dataset.id)));
    } catch (e) {
      $('mailCount').textContent = '';
      $('mailItems').innerHTML = `<div class="mail-error">${esc(e.message)}</div>`;
    }
  }

  async function openMessage(id) {
    state.activeId = id;
    document.querySelectorAll('.mail-item').forEach((b) => b.classList.toggle('is-active', b.dataset.id === id));
    $('mail').classList.add('show-read');
    $('mailRead').innerHTML = '<p class="empty">Carico il messaggio…</p>';
    try {
      const m = await run('mail_read', { account: 'account1', id, max_chars: 20000 });
      const h = m.headers || {};
      const auth = m.auth || {};
      const badge = (k, v) => `<span class="auth-badge ${v === 'pass' ? 'pass' : v === 'fail' ? 'fail' : ''}">${esc(k)}: ${esc(v || 'n/d')}</span>`;
      $('mailRead').innerHTML = `
        <button class="btn btn-ghost btn-sm mail-back" type="button" id="mailBack">← Elenco</button>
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
        ${m.attachments && m.attachments.length ? `<p class="read-note">Allegati: ${m.attachments.length}</p>` : ''}`;
      $('mailBack').addEventListener('click', () => $('mail').classList.remove('show-read'));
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
  setInterval(loadHealth, 15000);
  loadFolders();
  loadList();
})();
