// Worker WhatsApp (libreria non ufficiale Baileys). Collegamento via QR come "dispositivo collegato".
// ATTENZIONE: viola i termini di WhatsApp; il numero può essere bloccato. Vedi CLAUDE.md.
// Stato e QR vengono salvati nella tabella state, così la dashboard (whatsapp.php) li mostra.
import makeWASocket, { useMultiFileAuthState, DisconnectReason, Browsers, fetchLatestBaileysVersion } from '@whiskeysockets/baileys';
import { DatabaseSync } from 'node:sqlite';
import pino from 'pino';
import QRCode from 'qrcode';

const AUTH_DIR = process.env.WA_AUTH_DIR ?? '/var/lib/home/wa-auth';
const DB_PATH = process.env.DB_PATH ?? '/var/lib/home/home.sqlite';
const log = pino({ level: 'warn' });

const db = new DatabaseSync(DB_PATH);
// Stesso schema di lib/db.php (IF NOT EXISTS): chiunque parta per primo crea le tabelle.
db.exec(`
  PRAGMA journal_mode=WAL;
  PRAGMA busy_timeout=5000;
  CREATE TABLE IF NOT EXISTS messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT NOT NULL, direction TEXT NOT NULL,
    chat_id TEXT NOT NULL, sender TEXT, text TEXT, ts INTEGER NOT NULL);
  CREATE INDEX IF NOT EXISTS idx_messages_ts ON messages(ts);
  CREATE TABLE IF NOT EXISTS outbox (
    id INTEGER PRIMARY KEY AUTOINCREMENT, channel TEXT NOT NULL, chat_id TEXT NOT NULL,
    text TEXT NOT NULL, send_at INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'pending',
    error TEXT, created_at INTEGER NOT NULL);
  CREATE INDEX IF NOT EXISTS idx_outbox_due ON outbox(status, send_at);
  CREATE TABLE IF NOT EXISTS contacts (
    id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, channel TEXT NOT NULL,
    address TEXT NOT NULL, UNIQUE (channel, address));
  CREATE TABLE IF NOT EXISTS state (k TEXT PRIMARY KEY, v TEXT);
`);

// Migrazioni leggere, uguali a quelle di lib/db.php (chi parte per primo le applica).
const cols = (t) => db.prepare(`PRAGMA table_info(${t})`).all().map((c) => c.name);
if (!cols('messages').includes('ext_id')) db.exec('ALTER TABLE messages ADD COLUMN ext_id TEXT');
db.exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_messages_ext ON messages(channel, ext_id) WHERE ext_id IS NOT NULL');
db.exec('CREATE INDEX IF NOT EXISTS idx_messages_chat ON messages(channel, chat_id, ts)');
for (const c of ['wa_name', 'push_name']) {
  if (!cols('contacts').includes(c)) db.exec(`ALTER TABLE contacts ADD COLUMN ${c} TEXT NOT NULL DEFAULT ''`);
}

// Un messaggio per id: se WhatsApp rimanda la cronologia dopo una disconnessione non si duplica.
const insMsg = db.prepare('INSERT OR IGNORE INTO messages (channel, direction, chat_id, sender, text, ts, ext_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
const updMsgText = db.prepare("UPDATE messages SET text = ? WHERE channel = 'whatsapp' AND ext_id = ?");
// Rubrica: nome da telefono (wa_name) e nome scelto da chi scrive (push_name) sono campi a parte e si aggiornano
// senza toccare il «name» che puoi aver modificato tu. Un contatto nuovo parte con il nome migliore disponibile.
const upContact = db.prepare(`INSERT INTO contacts (name, channel, address, wa_name, push_name) VALUES (?, 'whatsapp', ?, ?, ?)
  ON CONFLICT(channel, address) DO UPDATE SET
    wa_name = CASE WHEN excluded.wa_name <> '' THEN excluded.wa_name ELSE contacts.wa_name END,
    push_name = CASE WHEN excluded.push_name <> '' THEN excluded.push_name ELSE contacts.push_name END`);
const updPush = db.prepare("UPDATE contacts SET push_name = ? WHERE channel = 'whatsapp' AND address = ? AND push_name <> ?");
// Il nome mostrato passa a quello della rubrica solo se era automatico (l'indirizzo o il nome scelto da chi scrive):
// un nome che hai cambiato tu non si tocca.
// Gruppi: il nome è l'oggetto del gruppo. Se prima portava il nome di un partecipante (o l'indirizzo) lo correggo.
const fixGroupName = db.prepare(`UPDATE contacts SET name = ? WHERE channel = 'whatsapp' AND address = ?
  AND (name = address OR name = '' OR name IN (SELECT sender FROM messages WHERE chat_id = contacts.address AND sender IS NOT NULL))`);
const fixName = db.prepare("UPDATE contacts SET name = ? WHERE channel = 'whatsapp' AND address = ? AND (name = address OR name = '' OR name = push_name)");
const dueOut = db.prepare("SELECT id, chat_id, text FROM outbox WHERE channel = 'whatsapp' AND status = 'pending' AND send_at <= ? ORDER BY send_at LIMIT 20");
const markOut = db.prepare('UPDATE outbox SET status = ?, error = ? WHERE id = ?');
const setState = db.prepare('INSERT INTO state (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v');

const now = () => Math.floor(Date.now() / 1000);
const saveState = (k, v) => setState.run(k, String(v));
let sock = null;
let ready = false;

async function start() {
  const { state, saveCreds } = await useMultiFileAuthState(AUTH_DIR);
  // Usa la versione del protocollo WhatsApp più recente: quella di default della libreria può essere vecchia.
  const { version } = await fetchLatestBaileysVersion().catch(() => ({ version: undefined }));
  sock = makeWASocket({ auth: state, version, logger: log, browser: Browsers.ubuntu('Home Dashboard') });
  sock.ev.on('creds.update', saveCreds);

  sock.ev.on('connection.update', async ({ connection, lastDisconnect, qr }) => {
    if (qr) {
      saveState('wa_status', 'in attesa di scansione del QR');
      saveState('wa_qr', await QRCode.toDataURL(qr));
      console.log('QR pronto: aprilo dalla dashboard, pagina WhatsApp');
    }
    if (connection === 'open') {
      ready = true;
      saveState('wa_status', 'connesso');
      saveState('wa_qr', '');
      console.log('WhatsApp connesso');
      // Una volta per connessione chiedo l'elenco di tutti i gruppi: così ognuno ha subito il suo nome in rubrica.
      setTimeout(async () => {
        try {
          const all = await sock.groupFetchAllParticipating();
          saveGroups(Object.values(all ?? {}));
          console.log(`Gruppi aggiornati: ${Object.keys(all ?? {}).length}`);
        } catch (e) {
          console.error('elenco gruppi non disponibile:', e?.message ?? e);
        }
      }, 8000);
    }
    if (connection === 'close') {
      ready = false;
      const code = lastDisconnect?.error?.output?.statusCode;
      if (code === DisconnectReason.loggedOut) {
        saveState('wa_status', 'sessione scollegata: elimina la cartella di autenticazione e riavvia');
        console.error(`Sessione scollegata. Elimina ${AUTH_DIR} e riavvia per ricollegare.`);
        process.exit(1);
      }
      saveState('wa_status', 'disconnesso, riconnessione in corso');
      console.log(`Connessione chiusa (codice ${code ?? '?'}: ${lastDisconnect?.error?.message ?? 'nessun dettaglio'}), riconnessione tra 5s`);
      setTimeout(() => start().catch((e) => console.error(e)), 5000);
    }
  });

  // Messaggi nuovi (notify) e cronologia recapitata dopo una disconnessione (append).
  sock.ev.on('messages.upsert', ({ messages, type }) => {
    if (type !== 'notify' && type !== 'append') return;
    for (const m of messages) {
      try { handleMessage(m, type === 'append'); } catch (e) { console.error('messaggio non salvato:', e?.message ?? e); }
    }
  });

  // Nomi dalla rubrica del telefono e dei gruppi.
  sock.ev.on('contacts.upsert', (cs) => saveContacts(cs));
  sock.ev.on('contacts.update', (cs) => saveContacts(cs));
  sock.ev.on('groups.upsert', (gs) => saveGroups(gs));
  sock.ev.on('groups.update', (gs) => saveGroups(gs));
  sock.ev.on('messaging-history.set', ({ chats, contacts, messages }) => {
    saveContacts(contacts ?? []);
    saveGroups((chats ?? []).filter((c) => c.id?.endsWith('@g.us') && c.name).map((c) => ({ id: c.id, subject: c.name })));
    for (const m of messages ?? []) {
      try { handleMessage(m, true); } catch (e) { /* un messaggio rovinato non ferma gli altri */ }
    }
  });
}

const toSec = (t) => (t && typeof t === 'object' && typeof t.toNumber === 'function' ? t.toNumber() : Number(t)) || now();

// Toglie gli involucri (messaggi a scomparsa, visualizzazione singola, documento con didascalia).
function unwrap(message) {
  let m = message;
  for (let i = 0; i < 5 && m; i++) {
    const inner = m.ephemeralMessage?.message ?? m.viewOnceMessage?.message ?? m.viewOnceMessageV2?.message
      ?? m.viewOnceMessageV2Extension?.message ?? m.documentWithCaptionMessage?.message ?? m.editedMessage?.message;
    if (!inner) break;
    m = inner;
  }
  return m;
}

// Testo da salvare. I contenuti multimediali non si scaricano: si registra solo cosa sono.
function describe(m) {
  const cap = (label, c) => (c ? `${label} ${c}` : label);
  if (m.conversation) return m.conversation;
  if (m.extendedTextMessage?.text) return m.extendedTextMessage.text;
  if (m.imageMessage) return cap('[foto]', m.imageMessage.caption);
  if (m.videoMessage) return cap(m.videoMessage.gifPlayback ? '[gif]' : '[video]', m.videoMessage.caption);
  if (m.audioMessage) return m.audioMessage.ptt ? '[messaggio vocale]' : '[audio]';
  if (m.documentMessage) return cap('[documento]', m.documentMessage.fileName || m.documentMessage.title);
  if (m.stickerMessage) return '[sticker]';
  if (m.locationMessage || m.liveLocationMessage) return cap('[posizione]', (m.locationMessage ?? m.liveLocationMessage).name);
  if (m.contactMessage) return cap('[contatto]', m.contactMessage.displayName);
  if (m.contactsArrayMessage) return '[contatti]';
  const poll = m.pollCreationMessage ?? m.pollCreationMessageV2 ?? m.pollCreationMessageV3;
  if (poll) return cap('[sondaggio]', poll.name);
  if (m.buttonsResponseMessage?.selectedDisplayText) return m.buttonsResponseMessage.selectedDisplayText;
  if (m.listResponseMessage?.title) return m.listResponseMessage.title;
  if (m.templateButtonReplyMessage?.selectedDisplayText) return m.templateButtonReplyMessage.selectedDisplayText;
  return null; // reazioni, chiavi di cifratura e altro: niente da salvare
}

const groupNames = new Map();
const groupFetching = new Set();
// Nome del gruppo: si chiede una volta a WhatsApp e si salva in rubrica (così la conversazione ha un nome vero).
async function ensureGroup(jid) {
  if (groupNames.has(jid) || groupFetching.has(jid) || !sock || !ready) return;
  groupFetching.add(jid);
  try {
    const md = await sock.groupMetadata(jid);
    if (md?.subject) { groupNames.set(jid, md.subject); saveGroups([{ id: jid, subject: md.subject }]); }
  } catch {
    groupNames.set(jid, ''); // limite di richieste o gruppo non più accessibile: riprovo più tardi
    setTimeout(() => groupNames.delete(jid), 10 * 60 * 1000);
  } finally {
    groupFetching.delete(jid);
  }
}

function saveGroups(gs) {
  for (const g of gs ?? []) {
    if (!g?.id?.endsWith('@g.us') || !g.subject) continue;
    groupNames.set(g.id, g.subject);
    upContact.run(g.subject, g.id, g.subject, '');
    fixGroupName.run(g.subject, g.id);
  }
}

// Rubrica del telefono: lo stesso contatto può comparire con il numero e con l'identificatore @lid, li aggiorno entrambi.
function saveContacts(cs) {
  for (const c of cs ?? []) {
    if (!c?.id || c.id.endsWith('@g.us') || c.id === 'status@broadcast') continue;
    const name = c.name || c.verifiedName || '';
    const notify = c.notify || '';
    const addrs = [c.id, c.lid, c.phoneNumber && !String(c.phoneNumber).includes('@') ? `${c.phoneNumber}@s.whatsapp.net` : c.phoneNumber].filter(Boolean);
    for (const a of new Set(addrs)) {
      if (name) { upContact.run(name, a, name, notify); fixName.run(name, a); }
      else if (notify) updPush.run(notify, a, notify); // solo per chi è già in rubrica
    }
  }
}

function handleMessage(m, isHistory) {
  const jid = m.key?.remoteJid;
  if (!jid || jid === 'status@broadcast' || jid.endsWith('@newsletter') || !m.message) return;
  const ts = toSec(m.messageTimestamp);
  if (isHistory && now() - ts > 30 * 86400) return; // dalla cronologia prendo solo l'ultimo mese
  const msg = unwrap(m.message);
  if (!msg) return;

  // Messaggio modificato o eliminato: aggiorno quello già salvato.
  const pm = msg.protocolMessage;
  if (pm) {
    const target = pm.key?.id;
    if (target && pm.editedMessage) {
      const t = describe(unwrap(pm.editedMessage) ?? {});
      if (t) updMsgText.run(`${t} (modificato)`, target);
    } else if (target && pm.type === 0) {
      updMsgText.run('[messaggio eliminato]', target);
    }
    return;
  }

  const text = describe(msg);
  if (!text) return;
  const isGroup = jid.endsWith('@g.us');
  const fromMe = !!m.key.fromMe;
  // Nei gruppi chi scrive è il partecipante: il suo nome scelto, altrimenti il numero.
  const who = isGroup ? (m.pushName || (m.key.participant ?? '').split('@')[0] || null) : (m.pushName ?? null);
  if (isGroup) ensureGroup(jid);
  else if (!fromMe) upContact.run(m.pushName || jid, jid, '', m.pushName || '');
  insMsg.run('whatsapp', fromMe ? 'out' : 'in', jid, fromMe ? null : who, text, ts, m.key.id ?? null);
}

// I numeri di telefono (@s.whatsapp.net) vanno verificati: WhatsApp può usare un identificatore diverso.
// Gli indirizzi @lid e i gruppi sono già validi e si usano così come sono.
async function resolveJid(addr) {
  if (!addr.endsWith('@s.whatsapp.net')) return addr;
  const [r] = (await sock.onWhatsApp(addr.split('@')[0])) ?? [];
  if (!r?.exists) throw new Error('numero non presente su WhatsApp');
  return r.jid;
}

// Invio dei messaggi in coda.
setInterval(async () => {
  if (!ready) return;
  for (const row of dueOut.all(now())) {
    try {
      const jid = await resolveJid(row.chat_id);
      const sent = await sock.sendMessage(jid, { text: row.text });
      markOut.run('sent', null, row.id);
      insMsg.run('whatsapp', 'out', jid, null, row.text, now(), sent?.key?.id ?? null);
    } catch (e) {
      markOut.run('error', String(e?.message ?? e), row.id);
      console.error('invio fallito #' + row.id, e?.message ?? e);
    }
  }
}, 5000);

saveState('wa_status', 'avvio');
start().catch((e) => {
  console.error(e);
  process.exit(1);
});
