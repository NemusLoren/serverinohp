// Legge il calendario da Outlook sul web (sessione salvata) e lo importa nella dashboard.
// Uso (come leandro):  node sync.mjs             legge e importa
//                      node sync.mjs --dry-run   legge e conta, senza toccare il database
//                      node sync.mjs --login     apre la finestra per rifare l'accesso (dal desktop)
// La pagina fa le sue richieste; qui si ripetono cambiando solo le date. Token e cookie restano in memoria
// e nel profilo del browser: non vengono mai scritti altrove né stampati.

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import { mkdirSync, chmodSync } from 'node:fs';
import { homedir } from 'node:os';
import { fileURLToPath } from 'node:url';
import { toRows, withRange } from './rows.mjs';

const PROFILE = homedir() + '/.outlook-profile';
const START = 'https://outlook.office.com/calendar/view/week';
const WINDOW_DAYS = 28;
const WINDOWS = 4; // circa 16 settimane
const HISTORY_WEEKS = 26; // passato da recuperare, una volta sola, per le statistiche
const login = process.argv.includes('--login');
const dryRun = process.argv.includes('--dry-run');

process.umask(0o077);
mkdirSync(PROFILE, { recursive: true });
chmodSync(PROFILE, 0o700);

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const isoDay = (offset) => {
  const d = new Date();
  d.setDate(d.getDate() + offset);
  return [d.getFullYear(), d.getMonth() + 1, d.getDate()].map((n) => String(n).padStart(2, '0')).join('-');
};

const importer = (args, input) => execFileSync('php', [fileURLToPath(new URL('./import.php', import.meta.url)), ...args], { input, encoding: 'utf8' });

const context = await chromium.launchPersistentContext(PROFILE, {
  headless: !login,
  viewport: login ? null : { width: 1400, height: 900 },
  serviceWorkers: 'block',
});

try {
  // Una richiesta per ogni calendario mostrato dalla pagina.
  const templates = new Map();
  let lastSeen = 0;
  context.on('request', async (req) => {
    if (!req.url().includes('action=GetCalendarView')) return;
    try {
      const headers = await req.allHeaders();
      const inHeader = headers['x-owa-urlpostdata'];
      const payload = inHeader ? decodeURIComponent(inHeader) : req.postData() || '';
      const key = payload.replace(/"Range(Start|End)"\s*:\s*"[^"]*"/g, '');
      templates.set(key, { url: req.url(), headers, payload, inHeader: Boolean(inHeader) });
      lastSeen = Date.now();
    } catch {
      // richiesta annullata dalla pagina
    }
  });

  const page = context.pages()[0] || (await context.newPage());
  await page.goto(START);
  const deadline = Date.now() + (login ? 10 : 2) * 60_000;
  while (Date.now() < deadline && !(lastSeen && Date.now() - lastSeen > 20_000)) await sleep(1000);
  if (!templates.size) throw new Error('Nessun calendario ricevuto: probabilmente l\'accesso è scaduto (rifai con --login).');

  // Legge una finestra di giorni (rispetto a oggi) da tutti i calendari.
  const fetchRange = async (fromDay, toDay) => {
    const items = [];
    for (const t of templates.values()) {
      const headers = Object.fromEntries(Object.entries(t.headers)
        .filter(([k]) => !k.startsWith(':') && !['content-length', 'cookie', 'host'].includes(k)));
      for (let day = fromDay; day < toDay; day += WINDOW_DAYS) {
        const payload = withRange(t.payload, isoDay(day), isoDay(Math.min(day + WINDOW_DAYS, toDay)));
        if (t.inHeader) headers['x-owa-urlpostdata'] = encodeURIComponent(payload);
        const res = await context.request.post(t.url, { headers, data: t.inHeader ? undefined : payload });
        const body = res.ok() ? (await res.json())?.Body : null;
        // Se manca anche un solo pezzo non importo nulla: l'importazione sostituisce gli eventi dell'intervallo.
        if (!Array.isArray(body?.Items) || body.ResponseClass === 'Error') {
          throw new Error(`Outlook ha rifiutato la richiesta (HTTP ${res.status()} ${body?.ResponseCode || ''}).`);
        }
        items.push(...body.Items);
      }
    }
    return items;
  };

  const items = await fetchRange(0, WINDOWS * WINDOW_DAYS);
  const events = toRows(items);
  console.log(`Calendari: ${templates.size}, eventi letti: ${events.length}`);
  if (!dryRun) {
    console.log(importer([], JSON.stringify({ events })).trim());
    if (process.argv.includes('--history') || importer(['--need-history'], '').trim() === '1') {
      const past = toRows(await fetchRange(-HISTORY_WEEKS * 7, 0));
      console.log(importer(['--history', String(HISTORY_WEEKS)], JSON.stringify({ events: past })).trim());
    }
  }
} catch (e) {
  const reason = e.message.split('\n')[0];
  console.error('Errore: ' + reason);
  if (!dryRun && !login) {
    try {
      importer(['--error', reason], '');
    } catch {
      // il database non è disponibile: resta il messaggio nel journal
    }
  }
  process.exitCode = 1;
} finally {
  await context.close().catch(() => {});
}
