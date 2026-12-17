<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$title = 'Programmati';
$active = 'scheduled';
$rows = db()->query('SELECT id, channel, chat_id, text, send_at, status, error FROM outbox ORDER BY send_at DESC LIMIT 200')->fetchAll();

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if (isset($_GET['ok'])): ?><p class="flash-ok">Messaggio messo in coda.</p><?php endif; ?>
<table class="msg-table">
  <tr><th>Invio previsto</th><th>Canale</th><th>Destinatario</th><th>Testo</th><th>Stato</th><th></th></tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><?= h(date('d/m/Y H:i', (int)$r['send_at'])) ?></td>
    <td><span class="msg-tag"><?= h($r['channel']) ?></span></td>
    <td><?= h($r['chat_id']) ?></td>
    <td><?= nl2br(h($r['text'])) ?></td>
    <td><?= h($r['status']) ?><?= $r['error'] ? '<br><span class="flash-err">' . h($r['error']) . '</span>' : '' ?></td>
    <td>
      <?php if ($r['status'] === 'pending'): ?>
      <form method="post" action="actions.php">
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit">Annulla</button>
      </form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted">Nessun messaggio programmato.</td></tr><?php endif; ?>
</table>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
