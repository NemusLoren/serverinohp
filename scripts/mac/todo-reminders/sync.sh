#!/bin/bash
# Sincronizza la Todo del server con i Promemoria di macOS.
# 1) scarica l'ultima copia da GitHub (repo privato todo-sync)
# 2) prepara il piano e lo applica ai Promemoria, lista "Todo Hub"
# Uso: sync.sh [--dry]

set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
BASE="$HOME/Library/Application Support/serverino-todo-sync"
REPO_DIR="$BASE/repo"
REPO_URL="https://github.com/NemusLoren/todo-sync.git"
MAP="$BASE/map.json"
PLAN="$BASE/plan.json"
DRY=""
[ "${1:-}" = "--dry" ] && DRY="--dry"

mkdir -p "$BASE"

if [ -d "$REPO_DIR/.git" ]; then
  git -C "$REPO_DIR" fetch -q origin
  git -C "$REPO_DIR" reset -q --hard origin/main
else
  git clone -q "$REPO_URL" "$REPO_DIR"
fi

TODO="$REPO_DIR/todo.json"
if [ ! -f "$TODO" ]; then
  echo "todo.json non ancora nel repo: niente da sincronizzare"
  exit 0
fi

/usr/bin/python3 "$HERE/plan.py" "$TODO" "$MAP" "$PLAN"
OUT="$(/usr/bin/osascript -l JavaScript "$HERE/apply.js" "$PLAN" "$MAP" $DRY)"
if [ -z "$DRY" ]; then
  # salva la mappa id attività -> promemoria, così il run successivo aggiorna invece di duplicare
  printf '%s' "$OUT" | /usr/bin/python3 -c 'import json,sys; d=json.load(sys.stdin); json.dump(d["map"], open(sys.argv[1],"w"), indent=1); print(d["summary"])' "$MAP"
else
  echo "$OUT"
fi
