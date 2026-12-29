# Progetto: dashboard su nemusagent ("serverinohp")

Questo file dà a Claude Code il contesto del progetto. Leandro lavora da questa cartella sul suo MacBook; il codice vive su GitHub e il server si aggiorna da solo.

## Infrastruttura

| Cosa | Valore |
|---|---|
| Server | nemusagent (macchina HP, Ubuntu), raggiungibile solo via Tailscale |
| IP Tailscale | 100.77.251.2 — nessun IP pubblico, nessuna porta aperta su internet |
| Utente | leandro (ha sudo, con password) |
| Stack | nginx 1.24, PHP 8.3 + php-fpm, SQLite 3.45 |
| Fuso orario PHP | Europe/Rome (in /etc/php/8.3/fpm/conf.d/99-timezone.ini) |
| Web root | /var/www/home/www — nginx serve solo la sottocartella `www/` del repository (gruppo www-data, setgid) |
| Config nginx | /etc/nginx/sites-enabled/home — `root /var/www/home/www`; file nascosti (.git, .env, backup) bloccati con 403 |
| URL | http://100.77.251.2/ (dashboard); health.php = controllo PHP/SQLite |

## Struttura del repository

```
lib/       librerie PHP condivise (db, env, web, agent, assistant, mail, …)
www/       web root servita da nginx (index, login, api/, partials/, assets/)
workers/   worker in background (telegram, mail, screen, status, llm, whatsapp)
deploy/    install.sh, config nginx/, unit systemd/, sudoers/, env.example
scripts/   script del Mac (todo-reminders)
docs/      audit e mcp-tools.json
```

## Accesso SSH dal Mac

- Leandro: `ssh leandro@100.77.251.2`
- Agente (Claude Code): `ssh -i ~/.ssh/claude-agent_ed25519 leandro@100.77.251.2`
  La chiave agente ha `no-agent-forwarding,no-X11-forwarding,no-port-forwarding`.
- I comandi con sudo chiedono la password: non eseguirli in autonomia, proporli a Leandro.

## Flusso di deploy (GitHub → server)

- Repository privato: `NemusLoren/serverinohp` (ramo `main`). È la fonte di verità.
- Sul server, /var/www/home è un clone del repository. Il timer systemd `home-sync.timer` lancia ogni minuto `~/bin/home-sync.sh`, che fa `git fetch` e, se origin/main è cambiato, `git reset --hard origin/main`.
- Il server legge GitHub con una deploy key in sola lettura (`~/.ssh/home_deploy`, alias SSH `github-home`).

Quindi:
1. si modifica in questa cartella, poi `git add`, `git commit`, `git push`;
2. entro un minuto il server è aggiornato;
3. **mai** modificare file direttamente in /var/www/home: verrebbero sovrascritti.

Log del sync: `journalctl -u home-sync -n 20 --no-pager`

Il sync aggiorna solo /var/www/home. Servizi in background (worker, bot) e config di sistema vanno installati a parte (vedi "Decisioni aperte").

## Regole

- **Nessun segreto nel repository.** Token, password, chiavi API vanno sul server in un file fuori dalla web root (es. /etc/home-dashboard/env, permessi 640, proprietario leandro:www-data). Nel repository solo un `env.example` senza valori.
- **Dati fuori dalla web root.** Database SQLite e file generati in /var/lib/home/ (non dentro /var/www/home), altrimenti il reset --hard li sovrascrive o li espone.
- **Niente esposizione pubblica del server.** Se un'integrazione richiede un webhook raggiungibile da internet, esporre solo quel percorso (Tailscale Funnel o Cloudflare Tunnel) e chiederlo prima a Leandro.
- **Preferire soluzioni semplici:** PHP + SQLite + systemd. Aggiungere un altro linguaggio/runtime (es. Node per un worker) solo se serve davvero e dopo averlo detto.
- **Prima di toccare nginx, systemd o pacchetti di sistema**, mostrare il comando e aspettare l'ok.

## Calendario Outlook

- `workers/outlook/sync.mjs` (Node + Playwright) legge Outlook sul web con la sessione salvata in `~/.outlook-profile` e importa in `events` (source `sync`); `plan.php` prepara il commento dell'agente.
- Timer utente `serverino-calendar.timer` ogni 30 minuti; installazione: `bash /var/www/home/deploy/outlook-install.sh` (come leandro).
- Accesso Microsoft scaduto: dal desktop del server `cd /var/www/home/workers/outlook && node sync.mjs --login`.
- Priorità, spazi liberi e riepiloghi: `lib/calendar.php`; pagina `www/calendar.php`.

## Obiettivo: dashboard completa

Evoluzione della Todo Hub attuale in una dashboard con menu, che integri:

### Telegram
Bot via Bot API. Funziona in long polling senza IP pubblico: un worker systemd (`getUpdates`) salva i messaggi in SQLite; la dashboard li legge e può inviare risposte.

### WhatsApp — da decidere con Leandro
- **WhatsApp Cloud API (ufficiale Meta):** richiede un numero dedicato, un'app Meta Business e un webhook pubblico per i messaggi in arrivo → servirebbe Funnel/Tunnel su un solo percorso.
- **Librerie non ufficiali (whatsapp-web.js, Baileys):** niente webhook pubblico, ma violano i termini di WhatsApp e il numero può essere bannato.
- Nota: l'account Meta Business aziendale è stato coinvolto in un incidente di sicurezza; non riusarlo senza conferma di Leandro.

### Thunderbird
Thunderbird è solo un client: la "sync" si fa sui protocolli che usa, così dashboard e Thunderbird vedono gli stessi dati:
- posta → IMAP/SMTP (estensione PHP `imap` o libreria tipo webklex/php-imap);
- calendario → CalDAV; contatti → CardDAV.

Chiarire con Leandro quale provider/account e quali dati servono (solo lettura? invio? calendario?).

## Decisioni aperte

- **Struttura del repository:** il repo è già strutturato a cartelle (`www/`, `workers/`, `lib/`, `deploy/`, `scripts/`, `docs/`); nginx serve solo `www/`. Un'eventuale ulteriore divisione (es. separare `workers/` in un repo a parte) va decisa prima di farla.
- **Autenticazione della dashboard:** c'è già un login (`ADMIN_PASSWORD_HASH` + rate limiting con `lib/login_guard.php`). Da valutare: 2FA e timeout di sessione se entrano dati più sensibili (posta, messaggi).
- **GitHub dal Mac:** il Mac non è ancora autenticato su GitHub (`ssh -T git@github.com` → Permission denied): la chiave `~/.ssh/id_ed25519.pub` va aggiunta all'account GitHub (Settings → SSH and GPG keys) prima di poter fare push da qui.
