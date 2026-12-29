#!/bin/bash
# Calendario del server -> Promemoria del Mac (lista «Outlook»). Il codice di accesso sta nel Portachiavi.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
URL="http://100.77.251.2/api/calendar_feed.php" # raggiungibile solo via Tailscale
TMP="$(mktemp -t serverino-cal)"
trap 'rm -f "$TMP"' EXIT
# Tengo solo i caratteri del codice: incollando possono entrare spazi o altro.
TOKEN="$(security find-generic-password -s serverino-calendar -w | tr -cd '0-9a-f')"
[ "${#TOKEN}" -eq 48 ] || { echo "Il codice salvato è di ${#TOKEN} caratteri invece di 48: generane uno nuovo e rilancia install.sh" >&2; exit 1; }
# Il codice passa da stdin, così non compare nell'elenco dei processi. Se la lettura fallisce non tocco nulla.
printf 'header = "Authorization: Bearer %s"\n' "$TOKEN" | curl -fsS --max-time 20 -K - -o "$TMP" "$URL"
echo "$(date '+%d/%m %H:%M') $(osascript -l JavaScript "$HERE/apply.js" "$TMP")"
