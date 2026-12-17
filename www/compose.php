<?php
declare(strict_types=1);

require __DIR__ . '/../lib/web.php';
require_login();

$title = 'Nuovo messaggio';
$active = 'compose';

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if (isset($_GET['err'])): ?><p class="flash-err">Dati non validi: controlla destinatario, testo (max 4000 caratteri) e data.</p><?php endif; ?>
<form class="form-stack" method="post" action="actions.php">
  <input type="hidden" name="action" value="queue">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Canale
    <select class="select" name="channel">
      <option value="telegram">Telegram</option>
      <option value="whatsapp">WhatsApp</option>
    </select>
  </label>
  <label>Destinatario (Telegram: chat_id numerico; WhatsApp: numero con prefisso, es. 39333…)
    <input class="input" name="chat_id" required>
  </label>
  <label>Testo
    <textarea class="textarea" name="text" required maxlength="4000"></textarea>
  </label>
  <label>Invia il (vuoto = subito, fuso Europe/Rome)
    <input class="input" type="datetime-local" name="send_at">
  </label>
  <button class="btn btn-primary" type="submit">Metti in coda</button>
</form>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
