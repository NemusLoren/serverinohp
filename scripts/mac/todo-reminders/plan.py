#!/usr/bin/env python3
"""Legge todo.json (repo todo-sync) e prepara il piano per i Promemoria di macOS.

Non tocca Promemoria: scrive solo un piano JSON. Lo applica apply.js.
Uso: plan.py <todo.json> <mappa.json> <piano.json>
"""
import hashlib
import json
import os
import sys

PRIORITY = {"high": 1, "medium": 5, "low": 9}  # valori di Promemoria: 1 alta, 5 media, 9 bassa


def load(path, default):
    if not os.path.exists(path):
        return default
    with open(path, encoding="utf-8") as f:
        return json.load(f)


def main():
    todo_path, map_path, out_path = sys.argv[1], sys.argv[2], sys.argv[3]
    data = load(todo_path, None)
    if not data:
        print("todo.json assente: niente da fare")
        return 0
    raw = load(map_path, {})  # id attività Todo -> {id promemoria, h impronta}
    mapping = {k: (v if isinstance(v, dict) else {"id": v, "h": ""}) for k, v in raw.items()}

    lists = {l["id"]: l.get("name", "") for l in data.get("lists", [])}
    items = []
    seen = set()
    for t in data.get("tasks", []):
        if t.get("archived"):
            continue  # archiviate: il promemoria viene rimosso sotto
        tid = t["id"]
        seen.add(tid)
        due = t.get("dueDate") or ""
        notes = (t.get("notes") or "").strip()
        payload = json.dumps([t.get("title", ""), notes, due, PRIORITY.get(t.get("priority"), 5), bool(t.get("completed")), lists.get(t.get("listId"), "")], ensure_ascii=False)
        items.append({
            "h": hashlib.sha1(payload.encode("utf-8")).hexdigest(),
            "taskId": tid,
            "name": t.get("title", "(senza titolo)"),
            "body": ("Lista: " + lists.get(t.get("listId"), "") + "\n" + notes).strip() + "\n\ntodo:" + tid,
            "due": due if due[:4].isdigit() else "",
            "priority": PRIORITY.get(t.get("priority"), 5),
            "completed": bool(t.get("completed")),
            "reminderId": mapping.get(tid, {}).get("id", ""),
        })

    # Promemoria di attività eliminate o archiviate: da rimuovere.
    removals = [{"taskId": k, "reminderId": v.get("id", "")} for k, v in mapping.items() if k not in seen and v.get("id")]

    plan = {"listName": "Todo Hub", "items": items, "removals": removals, "map": mapping}
    with open(out_path, "w", encoding="utf-8") as f:
        json.dump(plan, f, ensure_ascii=False, indent=1)
    print(f"attività: {len(items)} · da rimuovere: {len(removals)}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
