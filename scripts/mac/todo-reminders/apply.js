#!/usr/bin/env osascript -l JavaScript
// Applica il piano a Promemoria di macOS (lista "Todo Hub").
// Uso: osascript -l JavaScript apply.js <piano.json> <mappa.json> [--dry]
// Con --dry non modifica nulla: stampa soltanto cosa farebbe.

function readText(path) {
  const app = Application.currentApplication();
  app.includeStandardAdditions = true;
  return app.read(Path(path));
}
function writeText(path, text) {
  const app = Application.currentApplication();
  app.includeStandardAdditions = true;
  app.write(text, { to: Path(path) });
}

function dueToDate(iso) {
  if (!iso) return null;
  const [y, m, d] = iso.split("-").map(Number);
  return new Date(y, m - 1, d, 9, 0, 0); // promemoria alle 9:00 del giorno di scadenza
}

function run(argv) {  // risultato: JSON con la mappa aggiornata e il riepilogo (stdout)
  const planPath = argv[0];
  const mapPath = argv[1];
  const dry = argv.indexOf("--dry") !== -1;
  const plan = JSON.parse(readText(planPath));
  const mapping = plan.map || {};
  const rem = Application("Reminders");

  let list = null;
  try { list = rem.lists.byName(plan.listName); list.name(); } catch (e) { list = null; }
  if (!list && !dry) {
    list = rem.make({ new: "list", withProperties: { name: plan.listName } });
  }

  const log = [];
  let created = 0, updated = 0, removed = 0;

  // Una sola lettura dei promemoria della lista: molto più rapida che cercare per ID uno alla volta.
  const existingIds = {};
  if (list) {
    const ids = list.reminders.id();
    for (let i = 0; i < ids.length; i++) existingIds[ids[i]] = true;
  }
  function findReminder(id) {
    return id && existingIds.hasOwnProperty(id) ? rem.reminders.byId(id) : null;
  }

  for (const it of plan.items) {
    const existing = findReminder(it.reminderId);
    const props = {
      name: it.name,
      body: it.body,
      priority: it.priority,
      completed: it.completed,
    };
    const due = dueToDate(it.due);
    if (due) props.dueDate = due;

    if (existing) {
      if (dry) { log.push("aggiorno: " + it.name); updated++; continue; }
      existing.name = props.name;
      existing.body = props.body;
      existing.priority = props.priority;
      existing.completed = props.completed;
      if (due) existing.dueDate = due;
      updated++;
    } else {
      if (dry) { log.push("creo: " + it.name); created++; continue; }
      const r = rem.make({ new: "reminder", at: list, withProperties: props });
      mapping[it.taskId] = r.id();
      created++;
    }
    if (!dry) mapping[it.taskId] = mapping[it.taskId] || it.reminderId;
  }

  for (const rm of plan.removals) {
    const r = findReminder(rm.reminderId);
    if (dry) { log.push("rimuovo: " + rm.taskId); removed++; continue; }
    if (r) { rem.delete(r); removed++; }
    delete mapping[rm.taskId];
  }

  if (dry) {
    return log.join("\n") + `\n(dry-run) creare ${created}, aggiornare ${updated}, rimuovere ${removed}`;
  }
  return JSON.stringify({ map: mapping, summary: `creati ${created}, aggiornati ${updated}, rimossi ${removed}` });
}
