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

const insMsg = db.prepare('INSERT INTO messages (channel, direction, chat_id, sender, text, ts) VALUES (?, ?, ?, ?, ?, ?)');
// Rubrica automatica: ogni contatto che scrive viene salvato (se non c'è già).
const insContact = db.prepare('INSERT OR IGNORE INTO contacts (name, channel, address) VALUES (?, ?, ?)');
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

  sock.ev.on('messages.upsert', ({ messages, type }) => {
    if (type !== 'notify') return;
    for (const m of messages) {
      const text = m.message?.conversation ?? m.message?.extendedTextMessage?.text;
      if (!text) continue;
      const jid = m.key.remoteJid;
      if (!m.key.fromMe && jid && !jid.endsWith('@g.us') && jid !== 'status@broadcast') {
        insContact.run(m.pushName || jid, 'whatsapp', jid);
      }
      insMsg.run('whatsapp', m.key.fromMe ? 'out' : 'in', jid, m.pushName ?? null, text, now());
    }
  });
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
      await sock.sendMessage(jid, { text: row.text });
      markOut.run('sent', null, row.id);
      insMsg.run('whatsapp', 'out', jid, null, row.text, now());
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
