<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$title = 'Messaggi';
$active = 'messages';
$rows = db()->query('SELECT channel, direction, chat_id, sender, text, ts FROM messages ORDER BY ts DESC LIMIT 200')->fetchAll();

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<table class="msg-table">
  <tr><th>Data</th><th>Canale</th><th>Verso</th><th>Chat</th><th>Mittente</th><th>Testo</th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><?= h(date('d/m/Y H:i', (int)$r['ts'])) ?></td>
    <td><span class="msg-tag"><?= h($r['channel']) ?></span></td>
    <td class="dir-<?= h($r['direction']) ?>"><?= $r['direction'] === 'in' ? 'ricevuto' : 'inviato' ?></td>
    <td><?= h($r['chat_id']) ?></td>
    <td><?= h($r['sender']) ?></td>
    <td><?= nl2br(h($r['text'])) ?></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted">Nessun messaggio ancora.</td></tr><?php endif; ?>
</table>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
