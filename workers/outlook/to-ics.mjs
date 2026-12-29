// Converte gli eventi di Outlook sul web (GetCalendarView) nel formato .ics che la dashboard sa già importare.

const escapeText = (s) => String(s ?? '').replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\r?\n/g, '\\n');
const day = (s) => s.slice(0, 10).replace(/-/g, '');
const utc = (s) => new Date(s).toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');

export function toIcs(items) {
  const seen = new Set();
  const lines = ['BEGIN:VCALENDAR', 'VERSION:2.0'];
  let count = 0;
  for (const e of items) {
    if (!e.Start) continue;
    const key = (e.UID || e.ItemId?.Id || e.Subject) + '|' + e.Start;
    if (seen.has(key)) continue;
    seen.add(key);
    count++;
    const date = (name, v) => (e.IsAllDayEvent ? `${name};VALUE=DATE:${day(v)}` : `${name}:${utc(v)}`);
    lines.push('BEGIN:VEVENT', 'UID:' + (e.UID || ''), 'SUMMARY:' + escapeText(e.Subject), date('DTSTART', e.Start));
    if (e.End) lines.push(date('DTEND', e.End));
    if (e.Location?.DisplayName) lines.push('LOCATION:' + escapeText(e.Location.DisplayName));
    if (e.IsCancelled) lines.push('STATUS:CANCELLED');
    lines.push('END:VEVENT');
  }
  lines.push('END:VCALENDAR');
  return { ics: lines.join('\r\n'), count };
}

// Sposta l'intervallo di date nella richiesta della pagina, lasciando invariato il resto.
export function withRange(payload, from, to) {
  let hits = 0;
  const set = (name, value, text) => text.replace(new RegExp(`("${name}"\\s*:\\s*")\\d{4}-\\d{2}-\\d{2}`), (_, a) => (hits++, a + value));
  const out = set('RangeEnd', to, set('RangeStart', from, payload));
  if (hits !== 2) throw new Error('La richiesta di Outlook non ha l\'intervallo di date atteso.');
  return out;
}
