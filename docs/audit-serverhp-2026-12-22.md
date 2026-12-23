# Audit completo — serverHP ("serverinohp")

**Data:** 22/12/2026
**Metodo:** lettura completa del repository (read-only). Nessun comando eseguito sul server, nessun file modificato.
**Ambito:** `lib/`, `www/`, `workers/`, `deploy/`, `scripts/`, config nginx/systemd/sudoers versionate.

---

## 1. Panorama

| Metrica | Valore |
|---|---|
| File PHP | 67 (~8.000 righe) |
| File JavaScript/mJS (frontend + worker Node) | 5 (~5.700 righe) |
| Librerie condivise (`lib/`) | 30 file |
| Endpoint API (`www/api/`) | 8 (ai, chat_ai, events, mail, screen, status_widget, todo, vnc) |
| Worker (`workers/`) | 6 (telegram, mail, screen, status, llm, whatsapp-Node) |
| Runtime aggiuntivi | 1 solo Node (`workers/whatsapp/index.mjs`), unico file non-PHP del server |

Struttura reale del repo (già organizzata a cartelle, non più "radice = web root"):

```
lib/       30 file PHP condivisi (db, env, web, agent, assistant, mail, …)
www/       web root (index, login, api/, partials/, assets/)
workers/   6 worker (telegram, mail, screen, status, llm, whatsapp)
deploy/    install.sh, nginx/, systemd/, sudoers/, env.example
scripts/   mac/ (todo-reminders)
docs/      questo audit + mcp-tools.json
```

Flusso di deploy: modifica sulla cartella locale → `git push` → il timer systemd `home-sync.timer` esegue ogni minuto `git fetch` + `git reset --hard origin/main` su `/var/www/home`. Il server legge GitHub con una deploy key in sola lettura (`~/.ssh/home_deploy`, alias SSH `github-home`).

---

## 2. Punti di forza (verificati)

- **Segreti fuori dal repo.** Token, password e chiavi API stanno solo in `/etc/home-dashboard/env` (permessi 640, proprietario `leandro:www-data`). Nel repository esiste solo `deploy/env.example` senza valori. Verificato: `lib/postmark.php`, `lib/bedrock.php`, `lib/mail.php` leggono tutto via `env_get()`.
- **Dati fuori dalla web root.** Il database SQLite sta in `/var/lib/home/` (fuori da `/var/www/home`), quindi il `git reset --hard` non lo sovrascrive e non è esposto via nginx. I backup usano `VACUUM INTO` con verifica di integrità e rotazione (ultime 14 copie, `lib/backup.php`), senza richiedere sudo.
- **Superficie esposta minima.** nginx serve solo `/var/www/home`; file nascosti (`.git`, `.env`, backup) bloccati con 403; accesso solo via Tailscale (100.77.251.2), nessuna porta aperta su internet.
- **Auth coerente.** Tutti gli `www/api/*.php` verificano la sessione prima di rispondere (grep: `$_SESSION['auth']` / `require_login()` presente in tutti gli 8 endpoint) e rispondono 401 JSON se non autenticati. `lib/web.php` espone in un unico punto `bootstrap_session()`, `csrf()`, `check_csrf()`, `go()`, `require_login()`.
- **CSRF coperto sulle API scritte.** Gli endpoint di scrittura confrontano l'header `X-CSRF` con il token di sessione (`hash_equals`); le pagine form usano `csrf()` + hidden field. Verificato: `check_csrf()`/`HTTP_X_CSRF` presenti su `todo.php`, `mail.php`, `screen.php`, `vnc.php`, `ai.php`, `chat_ai.php`; `events.php` e `status_widget.php` sono in sola lettura (nessuna scrittura, quindi nessun token necessario).
- **Sessioni resistenti.** `session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict'])` + `session.use_strict_mode`; le richieste GET/HEAD usano `read_and_close` per non bloccare la sessione.
- **Chat di comando con livelli di autonomia.** `free` / `notify` / `ask` in `lib/agent.php`, registro azioni (`agent_log`), memoria di fatti e contatti VIP, TTL 600s sui pendenze (`as_pending`, `nl_force`, `NL_PENDING_TTL`).
- **LLM con fallback controllato.** Locale (Ollama, solo `127.0.0.1:11434`) → Bedrock (allowlist di regioni), mai host arbitrari.
- **Posta con whitelist esplicita.** `MAIL_TOOLS` in `lib/mail.php` elenca i soli tool permessi; `mail_trash` richiede conferma esplicita dalla pagina.
- **Self-heal controllato.** Riavvii solo su un elenco chiuso di servizi, stop dopo 3 riavvii in un'ora, pausa raggiungibile dalla pagina Agente, regola sudo dedicata (`deploy/sudoers/serverino-heal`).

---

## 3. Debolezze e rischi (con priorità)

### P0 — da sistemare subito

1. **Nessun rate-limiting sul login.** `www/login.php` esegue `password_verify` nudo, senza protezioni: un attaccante sulla rete Tailscale può tentare password alla velocità che vuole. (Nota: la rete è non esposta su internet, il che riduce ma non elimina il rischio — es. dispositivo infetto in LAN.)

### P1 — medium

2. **Nessun test automatizzato e PHP assente dal Mac di Leandro.** `php -l` e test funzionali locali sono impossibili (`php`, `node`, `docker`, `brew` non esistono sulla macchina). Ogni modifica entra in produzione "a occhio". → Opzioni: installare PHP in locale (comando da dare: `brew install php`, richiede ok esplicito), oppure un lint/CI sul server (es. `php -l` in pre-deploy dentro `home-sync.sh`, o un job GitHub Actions con PHP 8.3).
3. **Dipendenza da Thunderbird GUI per il worker mail.** Il worker gira nella sessione grafica di `leandro` e si rompe se la sessione muore. → Restart policy già presente (`deploy/systemd/user/serverino-mail-worker.service`), ma va documentato e monitorato.
4. **Un solo punto di accesso.** Se Tailscale si ferma, la dashboard è irraggiungibile. Accettabile per design (nessuna esposizione pubblica), ma va saputo e monitorato.

### P2 — igiene e coerenza

5. **`CLAUDE.md` describeva la struttura vecchia** ("radice del repo = /var/www/home"): va aggiornato alla struttura reale (`www/`, `workers/`, `lib/`, `deploy/`, `scripts/`, `docs/`).
6. **`git reset --hard` sovrascrive qualsiasi modifica locale sul server.** Regola già in `CLAUDE.md` (mai modificare file in `/var/www/home`), ma va ribadita: vale per tutti, umani e agent.
7. **`workers/whatsapp` è l'unico Node**, giustificato dalla libreria non ufficiale (whatsapp-web.js/Baileys violano i termini di WhatsApp: rischio ban del numero). La decisione sull'uso resta aperta (vedi `CLAUDE.md`).

---

## 4. Modifiche in sospeso nel working tree (non ancora committate)

Al momento dell'audit la working tree conteneva modifiche non committate. Vanno revisionate prima di qualsiasi push:

| File | Stato | Contenuto |
|---|---|---|
| `lib/assistant.php` | modificato | Pattern intent agenda riscritti (frasi come "cosa ho da fare domani", esclusioni per "messaggio/mail/whatsapp/telegram") |
| `lib/login_guard.php` | nuovo file | Rate-limiting login: finestra scorrevole 600s, max 5 falliti, blocco progressivo 60s→3600s, reset al login riuscito; contatori per IP (hash sha256) nella tabella `state` |
| `www/login.php` | modificato | Gancio `login_guard_*`: controllo blocco prima di `password_verify`, reset al successo |
| `docs/audit-serverhp-2026-12-22.md` | nuovo file | Il presente documento |

**Niente di testato localmente** (PHP assente dal Mac): qualsiasi push dovrebbe precedere una review del diff da parte di Leandro.

---

## 5. Raccomandazioni (in ordine di impatto)

1. **Rate-limiting sul login** (P0.1): già implementato nel working tree (`lib/login_guard.php` + gancio in `www/login.php`), da revieware e committare.
2. **Validazione prima del push** (P1.2): installare PHP in locale, oppure aggiungere un job di lint (GitHub Actions con PHP 8.3, o `php -l` dentro `home-sync.sh` prima del `git reset --hard`).
3. **Aggiornare `CLAUDE.md`** alla struttura reale del repo (P2.5).
4. **Badge stato worker in pagina**: health di ogni worker (ultimo heartbeat, errori) già parzialmente coperto da `lib/status.php` + `www/api/status_widget.php`; da estendere se servono metriche per-worker.

---

## 6. Verifica di questa sessione

- Lettura integrale dei file target: `lib/assistant.php` (385 righe), `lib/schedule_nl.php` (287 righe), `www/login.php` (32 righe), `lib/web.php` (69 righe), `lib/todo_data.php`, `lib/briefing.php`, `lib/backup.php`, `lib/selfheal.php`, `lib/agent.php`, `lib/mail.php`, `lib/llm_local.php`, `lib/bedrock.php`.
- Verificati tutti gli endpoint `www/api/*` per auth + CSRF (8/8 con controllo sessione; 6/8 con controllo CSRF su scritture, 2 in sola lettura).
- Working tree verificato: `main`, ultimo commit `63e2a0c`, remote `https://github.com/NemusLoren/serverinohp.git`.

**Nessun test eseguito** (PHP assente dal Mac): ogni modifica va reviewata prima del push.