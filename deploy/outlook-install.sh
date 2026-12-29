#!/bin/bash
# Installa il calendario Outlook. Da lanciare come leandro (senza sudo), dopo che il repository è aggiornato.
set -euo pipefail
REPO=/var/www/home
[ "$(id -u)" -ne 0 ] || { echo "Lancialo come leandro, non come root."; exit 1; }
# Passando da root con su/sudo la sessione non vede i servizi utente: li indico a mano.
export XDG_RUNTIME_DIR="${XDG_RUNTIME_DIR:-/run/user/$(id -u)}"
cd "$REPO/workers/outlook"
npm install --omit=dev --no-audit --no-fund
npx playwright install chromium
mkdir -p ~/.config/systemd/user
cp "$REPO"/deploy/systemd/user/serverino-calendar.{service,timer} ~/.config/systemd/user/
systemctl --user daemon-reload
systemctl --user enable --now serverino-calendar.timer
systemctl --user restart serverino-status   # ricarica promemoria e riepiloghi
systemctl --user start serverino-calendar.service
journalctl --user -u serverino-calendar -n 15 --no-pager
php "$REPO/workers/outlook/notify-done.php"
