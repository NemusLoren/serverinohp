#!/usr/bin/env bash
# Installazione una tantum sul server nemusagent. Da lanciare come leandro:
#   sudo bash /var/www/home/deploy/install.sh
# NON modifica nginx: il passo nginx è stampato alla fine, da applicare a mano.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "Esegui con sudo: sudo bash $0" >&2
  exit 1
fi

REPO=/var/www/home
DATA=/var/lib/home
ETC=/etc/home-dashboard
OWNER=leandro

echo "==> Cartella dati (fuori dalla web root)"
install -d -o "$OWNER" -g www-data -m 2775 "$DATA"
install -d -o "$OWNER" -g www-data -m 2770 "$DATA/wa-auth"

echo "==> File di configurazione segreti"
install -d -o root -g root -m 755 "$ETC"
if [ ! -f "$ETC/env" ]; then
  install -o "$OWNER" -g www-data -m 640 "$REPO/deploy/env.example" "$ETC/env"
  echo "    creato $ETC/env: inserisci ADMIN_PASSWORD_HASH e TELEGRAM_BOT_TOKEN, poi rilancia lo script"
fi

echo "==> Dipendenze worker WhatsApp (come $OWNER)"
sudo -u "$OWNER" bash -c "cd '$REPO/workers/whatsapp' && npm install --omit=dev --no-audit --no-fund"

echo "==> Unit systemd"
install -m 644 "$REPO/deploy/systemd/telegram-worker.service" /etc/systemd/system/
install -m 644 "$REPO/deploy/systemd/whatsapp-worker.service" /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now telegram-worker.service

cat <<'EOF'

==> Worker Telegram avviato. Verifica:
    journalctl -u telegram-worker -n 20 --no-pager

==> WhatsApp NON avviato (serve la scansione del QR). Quando sei pronto:
    sudo systemctl enable --now whatsapp-worker.service
    journalctl -u whatsapp-worker -f        # mostra il QR, scansionalo dal telefono

==> Nginx (da fare a mano, dopo approvazione): la web root deve diventare
    /var/www/home/www, altrimenti workers/ e lib/ diventano raggiungibili via http.
    Snippet da inserire in /etc/nginx/sites-enabled/home:

      root /var/www/home/www;
      index index.php todo.html;
      location / { try_files $uri $uri/ =404; }
      location ~ \.php$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:/run/php/php8.3-fpm.sock; }
      location ~ /\. { deny all; }

    poi: sudo nginx -t && sudo systemctl reload nginx
EOF
