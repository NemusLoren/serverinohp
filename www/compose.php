<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$title = 'Nuovo messaggio';
$active = 'compose';
$contacts = db()->query('SELECT id, name, channel FROM contacts ORDER BY name COLLATE NOCASE')->fetchAll();
$preselect = (int)($_GET['contact'] ?? 0);

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if (isset($_GET['err'])): ?><p class="flash-err">Dati non validi: scegli un contatto o inserisci il destinatario, poi testo (max 4000 caratteri) e data.</p><?php endif; ?>
<form class="form-stack" method="post" action="actions.php">
  <input type="hidden" name="action" value="queue">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Contatto dalla rubrica
    <select class="select" name="contact_id">
      <option value="0">— nessuno, scrivo il destinatario sotto —</option>
      <?php foreach ($contacts as $c): ?>
        <option value="<?= (int)$c['id'] ?>"<?= (int)$c['id'] === $preselect ? ' selected' : '' ?>><?= h($c['name']) ?> (<?= h($c['channel']) ?>)</option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php if (!$contacts): ?><p class="muted">La rubrica è vuota: aggiungi contatti dalla pagina <a href="contacts.php">Contatti</a>.</p><?php endif; ?>
  <label>Canale (solo se non scegli un contatto)
    <select class="select" name="channel">
      <option value="telegram">Telegram</option>
      <option value="whatsapp">WhatsApp</option>
    </select>
  </label>
  <label>Destinatario manuale (Telegram: chat_id numerico; WhatsApp: numero con prefisso, es. 39333…)
    <input class="input" name="chat_id">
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
