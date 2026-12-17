// Applica il piano a Promemoria di macOS (lista "Todo Hub").
// Uso: osascript -l JavaScript apply.js <piano.json> [--dry]
// Stampa su stdout un JSON: { map, summary }. sync.sh salva la mappa.
// Scrive su Promemoria SOLO se un'attività è nuova o è cambiata (impronta "h"):
// ogni scrittura su Promemoria è lenta, quindi non riscriviamo il resto.

function run(argv) {
  const planPath = argv[0];
  const dry = argv.indexOf("--dry") !== -1;
  const app = Application.currentApplication();
  app.includeStandardAdditions = true;
  const plan = JSON.parse(app.read(Path(planPath)));
  const mapping = plan.map || {};
  const rem = Application("Reminders");

  let list = null;
  try { list = rem.lists.byName(plan.listName); list.name(); } catch (e) { list = null; }
  if (!list && !dry) {
    list = rem.make({ new: "list", withProperties: { name: plan.listName } });
  }

  // Lettura per posizione dentro la lista: più rapida della ricerca per ID.
  const items = list ? list.reminders() : [];
  const itemIds = list ? list.reminders.id() : [];
  const indexById = {};
  for (let i = 0; i < itemIds.length; i++) indexById[itemIds[i]] = i;
  const findReminder = (id) => (id && indexById.hasOwnProperty(id) ? items[indexById[id]] : null);

  const seen = {};
  let created = 0, updated = 0, removed = 0, unchanged = 0;

  for (const it of plan.items) {
    seen[it.taskId] = true;
    const prev = mapping[it.taskId] || {};
    const existing = findReminder(prev.id);
    if (existing && prev.h === it.h) { unchanged++; continue; }

    let due = null;
    if (it.due) {
      const [y, m, d] = it.due.split("-").map(Number);
      due = new Date(y, m - 1, d, 9, 0, 0); // promemoria alle 9:00 del giorno di scadenza
    }

    if (existing) {
      if (!dry) {
        existing.name = it.name;
        existing.body = it.body;
        existing.priority = it.priority;
        existing.completed = it.completed;
        if (due) existing.dueDate = due;
        mapping[it.taskId] = { id: prev.id, h: it.h };
      }
      updated++;
    } else {
      if (!dry) {
        const props = { name: it.name, body: it.body, priority: it.priority, completed: it.completed };
        if (due) props.dueDate = due;
        const r = rem.make({ new: "reminder", at: list, withProperties: props });
        mapping[it.taskId] = { id: r.id(), h: it.h };
      }
      created++;
    }
  }

  for (const taskId of Object.keys(mapping)) {
    if (seen[taskId]) continue;
    const r = findReminder(mapping[taskId].id);
    if (!dry && r) rem.delete(r);
    if (!dry) delete mapping[taskId];
    removed++;
  }

  const summary = `creati ${created}, aggiornati ${updated}, invariati ${unchanged}, rimossi ${removed}`;
  if (dry) return summary + " (dry-run, nulla scritto)";
  return JSON.stringify({ map: mapping, summary: summary });
}
