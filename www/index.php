<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';

date_default_timezone_set('Europe/Rome');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
session_start();

function h(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function go(string $to): never
{
    header('Location: ' . $to);
    exit;
}

$pdo = db();
$flash = '';

// ---------- azioni POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'login') {
        $hash = env_get('ADMIN_PASSWORD_HASH', '') ?? '';
        if ($hash !== '' && password_verify((string)($_POST['password'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['auth'] = true;
            go('index.php');
        }
        $flash = 'Password errata.';
    } else {
        if (empty($_SESSION['auth'])) {
            http_response_code(403);
            exit('Non autenticato.');
        }
        if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
            http_response_code(400);
            exit('Token CSRF non valido.');
        }

        if ($action === 'logout') {
            session_destroy();
            go('index.php');
        }

        if ($action === 'queue') {
            $channel = ($_POST['channel'] ?? '') === 'whatsapp' ? 'whatsapp' : 'telegram';
            $chat = trim((string)($_POST['chat_id'] ?? ''));
            $text = trim((string)($_POST['text'] ?? ''));
            $when = trim((string)($_POST['send_at'] ?? ''));

            // WhatsApp: accetto anche solo il numero, lo trasformo in JID.
            if ($channel === 'whatsapp' && $chat !== '' && !str_contains($chat, '@')) {
                $chat = preg_replace('/\D+/', '', $chat) . '@s.whatsapp.net';
            }

            $ok = $chat !== '' && $text !== '' && mb_strlen($text) <= 4000;
            $sendAt = time();
            if ($ok && $when !== '') {
                try {
                    // datetime-local: "2026-12-18T09:30" nel fuso di Roma
                    $sendAt = (new DateTimeImmutable($when, new DateTimeZone('Europe/Rome')))->getTimestamp();
                } catch (Exception) {
                    $ok = false;
                }
            }

            if ($ok) {
                $st = $pdo->prepare('INSERT INTO outbox (channel, chat_id, text, send_at, created_at) VALUES (?, ?, ?, ?, ?)');
                $st->execute([$channel, $chat, $text, $sendAt, time()]);
                go('index.php?p=scheduled&ok=1');
            }
            $flash = 'Dati non validi: controlla destinatario, testo (max 4000 caratteri) e data.';
        }

        if ($action === 'cancel') {
            $st = $pdo->prepare("UPDATE outbox SET status = 'cancelled' WHERE id = ? AND status = 'pending'");
            $st->execute([(int)($_POST['id'] ?? 0)]);
            go('index.php?p=scheduled');
        }
    }
}

// ---------- login ----------
if (empty($_SESSION['auth'])) {
    ?>
<!DOCTYPE html>
<html lang="it"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Accesso — Home</title>
<style>
body{font-family:system-ui,sans-serif;background:#0f1115;color:#e8eaf0;display:grid;place-items:center;min-height:100vh;margin:0}
form{background:#171a21;padding:28px;border-radius:14px;width:300px;display:grid;gap:12px}
input,button{font:inherit;padding:10px;border-radius:10px;border:1px solid #2a2f3a;background:#0f1115;color:inherit}
button{background:#5b8cff;border:0;cursor:pointer;font-weight:600}
.err{color:#ff8a8a;font-size:14px}
</style></head>
<body>
<form method="post" action="index.php">
  <h1 style="margin:0;font-size:20px">Home</h1>
  <input type="hidden" name="action" value="login">
  <input type="password" name="password" placeholder="Password" required autofocus>
  <?php if ($flash): ?><div class="err"><?= h($flash) ?></div><?php endif; ?>
  <button type="submit">Entra</button>
</form>
</body></html>
<?php
    exit;
}

// ---------- viste ----------
$page = (string)($_GET['p'] ?? 'messages');
if (!in_array($page, ['messages', 'scheduled', 'compose'], true)) {
    $page = 'messages';
}
$token = csrf();
$title = ['messages' => 'Messaggi', 'scheduled' => 'Programmati', 'compose' => 'Nuovo messaggio'][$page];
?>
<!DOCTYPE html>
<html lang="it"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> — Home</title>
<style>
:root{--bg:#0f1115;--card:#171a21;--line:#2a2f3a;--text:#e8eaf0;--muted:#8a93a6;--acc:#5b8cff}
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,sans-serif;background:var(--bg);color:var(--text)}
nav{display:flex;gap:6px;flex-wrap:wrap;padding:12px 16px;border-bottom:1px solid var(--line);align-items:center}
nav a{color:var(--muted);text-decoration:none;padding:8px 12px;border-radius:10px}
nav a.on,nav a:hover{background:var(--card);color:var(--text)}
nav form{margin-left:auto}
main{padding:20px;max-width:1000px}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{text-align:left;padding:8px;border-bottom:1px solid var(--line);vertical-align:top}
th{color:var(--muted);font-weight:500}
.tag{font-size:12px;padding:2px 8px;border-radius:99px;background:var(--line)}
.in{color:#7ddc9a}.out{color:#9fb8ff}
form.box{display:grid;gap:12px;max-width:560px;background:var(--card);padding:20px;border-radius:14px;border:1px solid var(--line)}
input,select,textarea,button{font:inherit;padding:10px;border-radius:10px;border:1px solid var(--line);background:var(--bg);color:var(--text)}
textarea{min-height:120px;resize:vertical}
button{background:var(--acc);border:0;font-weight:600;cursor:pointer;color:#fff}
button.ghost{background:transparent;border:1px solid var(--line);color:var(--muted);padding:4px 10px;font-weight:400}
.note{color:#7ddc9a}.err{color:#ff8a8a}
</style></head>
<body>
<nav>
  <strong style="margin-right:12px">Home</strong>
  <a href="index.php?p=messages" class="<?= $page === 'messages' ? 'on' : '' ?>">Messaggi</a>
  <a href="index.php?p=scheduled" class="<?= $page === 'scheduled' ? 'on' : '' ?>">Programmati</a>
  <a href="index.php?p=compose" class="<?= $page === 'compose' ? 'on' : '' ?>">Nuovo messaggio</a>
  <a href="todo.html">Todo</a>
  <form method="post" action="index.php">
    <input type="hidden" name="action" value="logout">
    <input type="hidden" name="csrf" value="<?= h($token) ?>">
    <button class="ghost" type="submit">Esci</button>
  </form>
</nav>
<main>
<h2 style="margin-top:0"><?= h($title) ?></h2>

<?php if ($page === 'messages'):
    $rows = $pdo->query('SELECT channel, direction, chat_id, sender, text, ts FROM messages ORDER BY ts DESC LIMIT 200')->fetchAll();
    ?>
    <table>
      <tr><th>Data</th><th>Canale</th><th>Verso</th><th>Chat</th><th>Mittente</th><th>Testo</th></tr>
      <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= h(date('d/m/Y H:i', (int)$r['ts'])) ?></td>
        <td><span class="tag"><?= h($r['channel']) ?></span></td>
        <td class="<?= h($r['direction']) ?>"><?= $r['direction'] === 'in' ? 'ricevuto' : 'inviato' ?></td>
        <td><?= h($r['chat_id']) ?></td>
        <td><?= h($r['sender']) ?></td>
        <td><?= nl2br(h($r['text'])) ?></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" style="color:var(--muted)">Nessun messaggio ancora.</td></tr><?php endif; ?>
    </table>

<?php elseif ($page === 'scheduled'):
    $rows = $pdo->query('SELECT id, channel, chat_id, text, send_at, status, error FROM outbox ORDER BY send_at DESC LIMIT 200')->fetchAll();
    if (isset($_GET['ok'])): ?><p class="note">Messaggio programmato.</p><?php endif; ?>
    <table>
      <tr><th>Invio previsto</th><th>Canale</th><th>Destinatario</th><th>Testo</th><th>Stato</th><th></th></tr>
      <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= h(date('d/m/Y H:i', (int)$r['send_at'])) ?></td>
        <td><span class="tag"><?= h($r['channel']) ?></span></td>
        <td><?= h($r['chat_id']) ?></td>
        <td><?= nl2br(h($r['text'])) ?></td>
        <td><?= h($r['status']) ?><?= $r['error'] ? '<br><span class="err">' . h($r['error']) . '</span>' : '' ?></td>
        <td>
          <?php if ($r['status'] === 'pending'): ?>
          <form method="post" action="index.php">
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="csrf" value="<?= h($token) ?>">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="ghost" type="submit">Annulla</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" style="color:var(--muted)">Nessun messaggio programmato.</td></tr><?php endif; ?>
    </table>

<?php else: ?>
    <?php if ($flash): ?><p class="err"><?= h($flash) ?></p><?php endif; ?>
    <form class="box" method="post" action="index.php">
      <input type="hidden" name="action" value="queue">
      <input type="hidden" name="csrf" value="<?= h($token) ?>">
      <label>Canale
        <select name="channel">
          <option value="telegram">Telegram</option>
          <option value="whatsapp">WhatsApp</option>
        </select>
      </label>
      <label>Destinatario (Telegram: chat_id numerico; WhatsApp: numero con prefisso, es. 39333…)
        <input name="chat_id" required>
      </label>
      <label>Testo
        <textarea name="text" required maxlength="4000"></textarea>
      </label>
      <label>Invia il (vuoto = subito, fuso Europe/Rome)
        <input type="datetime-local" name="send_at">
      </label>
      <button type="submit">Metti in coda</button>
    </form>
<?php endif; ?>
</main>
</body></html>
