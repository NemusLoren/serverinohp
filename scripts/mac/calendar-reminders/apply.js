// Allinea la lista Promemoria «Outlook» agli eventi ricevuti. Tocca solo i promemoria creati da questo script.
// Uso: osascript -l JavaScript apply.js <eventi.json>
const LIST = 'Outlook';
const MARK = 'serverino:';
const LEAD_MS = 15 * 60 * 1000;

function run(argv) {
  const text = $.NSString.stringWithContentsOfFileEncodingError(argv[0], $.NSUTF8StringEncoding, null).js;
  const events = JSON.parse(text).events;
  const app = Application('Reminders');
  if (!app.lists.name().includes(LIST)) app.lists.push(app.List({ name: LIST }));
  const list = app.lists.byName(LIST);

  const wanted = new Map(events.map((e) => [e.key, e]));
  const bodies = list.reminders.body();
  const ids = list.reminders.id();
  const have = new Set();
  let removed = 0;
  bodies.forEach((body, i) => {
    const m = /serverino:([0-9a-f]{32})/.exec(body || '');
    if (!m) return; // aggiunto da te: non lo tocco
    if (wanted.has(m[1]) && !have.has(m[1])) have.add(m[1]);
    else { app.delete(list.reminders.byId(ids[i])); removed++; } // passato, spostato o annullato
  });

  let added = 0;
  for (const e of events) {
    if (have.has(e.key)) continue;
    const start = new Date(e.start * 1000);
    const hm = e.allDay ? '' : start.toTimeString().slice(0, 5) + ' ';
    const props = {
      name: hm + (e.teams ? '💻 ' : '') + e.title,
      body: (e.location ? e.location + '\n' : '') + MARK + e.key,
      priority: e.high ? 1 : 0,
    };
    if (e.allDay) props.alldayDueDate = start;
    else {
      props.dueDate = start;
      props.remindMeDate = new Date(start.getTime() - LEAD_MS);
    }
    list.reminders.push(app.Reminder(props));
    added++;
  }
  return `Promemoria: ${added} aggiunti, ${removed} rimossi, ${events.length} in agenda`;
}
