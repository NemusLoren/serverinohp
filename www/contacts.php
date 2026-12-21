<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$title = 'Contatti';
$active = 'contacts';
$subtitle = 'Rubrica, preferiti e nickname';
$pdo = db();

// Recupero dei contatti già presenti nei messaggi ricevuti prima della rubrica automatica.
$pdo->exec("INSERT OR IGNORE INTO contacts (name, channel, address)
            SELECT COALESCE(MAX(sender), chat_id), channel, chat_id FROM messages
            WHERE direction = 'in' AND chat_id NOT LIKE '%@g.us' GROUP BY channel, chat_id");

$contacts = $pdo->query('SELECT id, name, nickname, wa_name, push_name, favorite, channel, address FROM contacts ORDER BY favorite DESC, name COLLATE NOCASE')->fetchAll();

// Chat che hanno già scritto e non sono ancora in rubrica.
$recent = $pdo->query(
    "SELECT m.channel, m.chat_id, MAX(m.sender) AS sender, MAX(m.ts) AS last_ts
     FROM messages m
     WHERE m.direction = 'in'
       AND NOT EXISTS (SELECT 1 FROM contacts c WHERE c.channel = m.channel AND c.address = m.chat_id)
     GROUP BY m.channel, m.chat_id
     ORDER BY last_ts DESC
     LIMIT 30"
)->fetchAll();

$prefillChannel = ($_GET['channel'] ?? '') === 'whatsapp' ? 'whatsapp' : 'telegram';
$prefillName = (string)($_GET['name'] ?? '');
$prefillAddress = (string)($_GET['address'] ?? '');

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if (isset($_GET['ok'])): ?><p class="flash-ok">Contatto salvato.</p><?php endif; ?>
<?php if (isset($_GET['err'])): ?>
  <p class="flash-err"><?= $_GET['err'] === 'dup' ? 'Esiste già un contatto con questo canale e indirizzo.' : 'Controlla nome, canale e indirizzo (Telegram: solo numeri).' ?></p>
<?php endif; ?>

<form class="form-stack form-row" method="post" action="actions.php">
  <input type="hidden" name="action" value="contact_add">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Nome
    <input class="input" name="name" required maxlength="80" value="<?= h($prefillName) ?>">
  </label>
  <label>Canale
    <select class="select" name="channel">
      <option value="telegram"<?= $prefillChannel === 'telegram' ? ' selected' : '' ?>>Telegram</option>
      <option value="whatsapp"<?= $prefillChannel === 'whatsapp' ? ' selected' : '' ?>>WhatsApp</option>
    </select>
  </label>
  <label>Indirizzo <span class="muted" style="text-transform:none;letter-spacing:0">(Telegram: chat_id · WhatsApp: numero con 39… o @lid)</span>
    <input class="input" name="address" required value="<?= h($prefillAddress) ?>">
  </label>
  <button class="btn btn-primary" type="submit">Salva contatto</button>
</form>

<h3 class="section-title">Rubrica</h3>
<table class="msg-table">
  <tr><th>Preferito</th><th>Nome</th><th>Nickname</th><th>Canale</th><th>Indirizzo</th><th></th></tr>
  <?php foreach ($contacts as $c): ?>
  <tr>
    <td>
      <form method="post" action="actions.php" style="display:inline">
        <input type="hidden" name="action" value="contact_favorite">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit" title="Preferito"><?= (int)$c['favorite'] === 1 ? '★' : '☆' ?></button>
      </form>
    </td>
    <td><?= h($c['name']) ?>
      <?php $alts = array_filter(array_unique([$c['wa_name'], $c['push_name']]), fn($x) => $x !== '' && $x !== $c['name']); ?>
      <?php if ($alts): ?><br><span class="muted" style="font-size:12px"><?= h(implode(' · ', $alts)) ?></span><?php endif; ?>
      <?php if (str_ends_with($c['address'], '@g.us')): ?><br><span class="muted" style="font-size:12px">gruppo</span><?php endif; ?>
    </td>
    <td>
      <form method="post" action="actions.php" style="display:flex;gap:4px">
        <input type="hidden" name="action" value="contact_nickname">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <input class="input" name="nickname" maxlength="60" value="<?= h($c['nickname']) ?>" placeholder="es. Ste" style="max-width:140px">
        <button class="btn btn-ghost btn-sm" type="submit">Salva</button>
      </form>
    </td>
    <td><span class="msg-tag"><?= h($c['channel']) ?></span></td>
    <td><?= h($c['address']) ?></td>
    <td>
      <a class="btn btn-ghost btn-sm" href="compose.php?contact=<?= (int)$c['id'] ?>">Scrivi</a>
      <form method="post" action="actions.php" style="display:inline">
        <input type="hidden" name="action" value="contact_delete">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$contacts): ?><tr><td colspan="6" class="muted">Nessun contatto ancora.</td></tr><?php endif; ?>
</table>

<h3 class="section-title">Chat recenti senza contatto</h3>
<table class="msg-table">
  <tr><th>Ultimo messaggio</th><th>Canale</th><th>Nome visto</th><th>Indirizzo</th><th></th></tr>
  <?php foreach ($recent as $r): ?>
  <tr>
    <td><?= h(date('d/m/Y H:i', (int)$r['last_ts'])) ?></td>
    <td><span class="msg-tag"><?= h($r['channel']) ?></span></td>
    <td><?= h($r['sender']) ?></td>
    <td><?= h($r['chat_id']) ?></td>
    <td><a class="btn btn-ghost btn-sm" href="contacts.php?name=<?= urlencode((string)$r['sender']) ?>&channel=<?= h($r['channel']) ?>&address=<?= urlencode((string)$r['chat_id']) ?>">Salva in rubrica</a></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$recent): ?><tr><td colspan="5" class="muted">Nessuna chat nuova.</td></tr><?php endif; ?>
</table>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
