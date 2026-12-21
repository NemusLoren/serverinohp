<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

// Fuso orario unico per tutto il progetto, anche per i worker in background (che di default usano UTC).
date_default_timezone_set('Europe/Rome');

// Connessione SQLite condivisa da dashboard e worker.
// Il database sta in /var/lib/home (fuori dalla web root e dal repo).
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $path = env_get('DB_PATH', '/var/lib/home/home.sqlite');
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('PRAGMA busy_timeout=5000');
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS messages (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            channel   TEXT NOT NULL,            -- telegram | whatsapp
            direction TEXT NOT NULL,            -- in | out
            chat_id   TEXT NOT NULL,
            sender    TEXT,
            text      TEXT,
            ts        INTEGER NOT NULL          -- unix time
        );
        CREATE INDEX IF NOT EXISTS idx_messages_ts ON messages(ts);
        CREATE TABLE IF NOT EXISTS outbox (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            channel    TEXT NOT NULL,
            chat_id    TEXT NOT NULL,
            text       TEXT NOT NULL,
            send_at    INTEGER NOT NULL,        -- unix time: quando inviare
            status     TEXT NOT NULL DEFAULT 'pending', -- pending | sent | error | cancelled
            error      TEXT,
            created_at INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_outbox_due ON outbox(status, send_at);
        CREATE TABLE IF NOT EXISTS state (k TEXT PRIMARY KEY, v TEXT);
        CREATE TABLE IF NOT EXISTS events (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            title      TEXT NOT NULL,
            starts_at  INTEGER NOT NULL,        -- unix time
            created_at INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_events_start ON events(starts_at);
        CREATE TABLE IF NOT EXISTS contacts (
            id      INTEGER PRIMARY KEY AUTOINCREMENT,
            name    TEXT NOT NULL,
            channel TEXT NOT NULL,              -- telegram | whatsapp
            address TEXT NOT NULL,              -- chat_id Telegram | JID WhatsApp
            UNIQUE (channel, address)
        );
        SQL);
    // Preferiti e soprannomi nella rubrica (colonne aggiunte dopo: sicuro anche su database esistenti).
    $cols = array_column($pdo->query('PRAGMA table_info(contacts)')->fetchAll(), 'name');
    if (!in_array('favorite', $cols, true)) {
        $pdo->exec('ALTER TABLE contacts ADD COLUMN favorite INTEGER NOT NULL DEFAULT 0');
    }
    if (!in_array('nickname', $cols, true)) {
        $pdo->exec("ALTER TABLE contacts ADD COLUMN nickname TEXT NOT NULL DEFAULT ''");
    }
    // Eventi importati da calendario (.ics): colonne aggiunte dopo, sicuro anche su database esistenti.
    $evCols = array_column($pdo->query('PRAGMA table_info(events)')->fetchAll(), 'name');
    foreach (['uid' => "TEXT NOT NULL DEFAULT ''", 'source' => "TEXT NOT NULL DEFAULT 'manual'", 'ends_at' => 'INTEGER', 'all_day' => 'INTEGER NOT NULL DEFAULT 0', 'location' => "TEXT NOT NULL DEFAULT ''"] as $col => $def) {
        if (!in_array($col, $evCols, true)) {
            $pdo->exec("ALTER TABLE events ADD COLUMN $col $def");
        }
    }
    return $pdo;
}

function state_get(string $key, string $default = ''): string
{
    $st = db()->prepare('SELECT v FROM state WHERE k = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function state_set(string $key, string $value): void
{
    $st = db()->prepare('INSERT INTO state (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v');
    $st->execute([$key, $value]);
}
