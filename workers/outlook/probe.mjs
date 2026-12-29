// Prova: Chromium riesce ad accedere a Outlook sul web, e che forma hanno gli eventi?
// Uso (come leandro):  node probe.mjs              finestra visibile, per il primo accesso
//                      node probe.mjs --headless   senza finestra, per vedere se la sessione regge
// Il rapporto contiene solo nomi di campi e tipi, mai titoli, persone o orari.

import { chromium } from 'playwright';
import { mkdirSync, chmodSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { findEvents, safeUrl } from './shape.mjs';

const PROFILE = homedir() + '/.outlook-profile';
const REPORT = homedir() + '/outlook-probe.txt';
const START = 'https://outlook.office.com/calendar/view/week';
const headless = process.argv.includes('--headless');
const waitMs = (headless ? 2 : 10) * 60 * 1000;

process.umask(0o077);
mkdirSync(PROFILE, { recursive: true });
chmodSync(PROFILE, 0o700);

const found = new Map();
const jsonSeen = new Set();
let firstHit = 0;

const context = await chromium.launchPersistentContext(PROFILE, {
  headless,
  viewport: null,
  serviceWorkers: 'block', // altrimenti le risposte possono non passare da qui
});

context.on('response', async (res) => {
  try {
    if (!/(^|\.)(office|office365|cloud\.microsoft|outlook)(\.com)?$/.test(new URL(res.url()).hostname)) return;
    if (!(res.headers()['content-type'] || '').includes('json')) return;
    const action = new URL(res.url()).searchParams.get('action') || '';
    const key = res.request().method() + ' ' + safeUrl(res.url()) + (action ? ' action=' + action : '');
    jsonSeen.add(key);
    const events = findEvents(await res.json());
    if (events.length) {
      found.set(key, events);
      firstHit ||= Date.now();
      console.log('Trovati eventi in: ' + key);
    }
  } catch {
    // risposta non leggibile (pagina chiusa, corpo vuoto): si ignora
  }
});

const page = context.pages()[0] || (await context.newPage());
await page.goto(START).catch((e) => console.log('Apertura non riuscita: ' + e.message.split('\n')[0]));
if (!headless) console.log('Fai l\'accesso nella finestra, apri il Calendario e passa alla settimana successiva.');

const begin = Date.now();
while (Date.now() - begin < waitMs && context.pages().length) {
  if (firstHit && Date.now() - firstHit > 45_000) break;
  await new Promise((r) => setTimeout(r, 1000));
}

const last = context.pages()[0];
const report = JSON.stringify({
  headless,
  finalPage: last ? safeUrl(last.url()) : 'finestra chiusa',
  events: Object.fromEntries(found),
  otherJson: found.size ? undefined : [...jsonSeen].slice(0, 60),
}, null, 2);
await context.close().catch(() => {});
writeFileSync(REPORT, report, { mode: 0o600 });
console.log(report);
console.log('\nRapporto salvato in ' + REPORT);
