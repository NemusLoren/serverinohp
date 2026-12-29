#!/bin/bash
# Calendario del server -> Promemoria del Mac (lista «Outlook»). Il codice di accesso sta nel Portachiavi.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
URL="http://100.77.251.2/api/calendar_feed.php" # raggiungibile solo via Tailscale
TMP="$(mktemp -t serverino-cal)"
trap 'rm -f "$TMP"' EXIT
TOKEN="$(security find-generic-password -s serverino-calendar -w)"
# Il codice passa da stdin, così non compare nell'elenco dei processi. Se la lettura fallisce non tocco nulla.
printf 'header = "Authorization: Bearer %s"\n' "$TOKEN" | curl -fsS --max-time 20 -K - -o "$TMP" "$URL"
echo "$(date '+%d/%m %H:%M') $(osascript -l JavaScript "$HERE/apply.js" "$TMP")"
