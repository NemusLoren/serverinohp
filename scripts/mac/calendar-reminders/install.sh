#!/bin/bash
# Sul Mac: salva il codice nel Portachiavi, fa la prima sincronizzazione e la ripete ogni 15 minuti.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
PLIST="$HOME/Library/LaunchAgents/com.nemus.calendar-reminders.plist"
echo "Incolla il codice generato nella pagina Calendario (non viene mostrato):"
security add-generic-password -U -s serverino-calendar -a "$USER" -w
bash "$HERE/sync.sh"
mkdir -p "$HOME/Library/LaunchAgents" "$HOME/Library/Logs"
cat > "$PLIST" <<PL
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
  <key>Label</key><string>com.nemus.calendar-reminders</string>
  <key>ProgramArguments</key><array><string>/bin/bash</string><string>$HERE/sync.sh</string></array>
  <key>StartInterval</key><integer>900</integer>
  <key>RunAtLoad</key><true/>
  <key>StandardOutPath</key><string>$HOME/Library/Logs/serverino-calendar.log</string>
  <key>StandardErrorPath</key><string>$HOME/Library/Logs/serverino-calendar.log</string>
</dict></plist>
PL
launchctl bootout "gui/$(id -u)" "$PLIST" 2>/dev/null || true
launchctl bootstrap "gui/$(id -u)" "$PLIST"
echo "Fatto: si aggiorna ogni 15 minuti. Registro: ~/Library/Logs/serverino-calendar.log"
