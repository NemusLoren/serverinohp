<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$title = 'Nuovo messaggio';
$active = 'messages';
$subtitle = 'Invia subito o programma per dopo';
$contacts = db()->query('SELECT id, name, channel FROM contacts ORDER BY name COLLATE NOCASE')->fetchAll();

// Se arrivo dalla rubrica ("Scrivi"), il destinatario è già precompilato con il nome.
$preName = '';
$preselect = (int)($_GET['contact'] ?? 0);
if ($preselect > 0) {
    $st = db()->prepare('SELECT name FROM contacts WHERE id = ?');
    $st->execute([$preselect]);
    $preName = (string)($st->fetchColumn() ?: '');
}

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if (isset($_GET['err'])): ?><p class="flash-err">Dati non validi: controlla il destinatario, il testo (max 4000 caratteri) e la data.</p><?php endif; ?>
<form class="form-stack" method="post" action="actions.php">
  <input type="hidden" name="action" value="queue">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Destinatario: cerca per nome nella rubrica, oppure scrivi l'ID o il numero
    <input class="input" name="recipient" list="contact-options" autocomplete="off" required value="<?= h($preName) ?>" placeholder="Es. Nemusloren, 35462451, 39333…">
    <datalist id="contact-options">
      <?php foreach ($contacts as $c): ?>
        <option value="<?= h($c['name']) ?>" label="<?= h($c['channel']) ?>"></option>
      <?php endforeach; ?>
    </datalist>
  </label>
  <?php if (!$contacts): ?><p class="muted">La rubrica è vuota: i contatti compaiono qui appena ti scrivono, oppure puoi aggiungerli dalla pagina <a href="contacts.php">Contatti</a>.</p><?php endif; ?>
  <label>Canale (usato solo se scrivi un ID o un numero, non un nome della rubrica)
    <select class="select" name="channel">
      <option value="telegram">Telegram</option>
      <option value="whatsapp">WhatsApp</option>
    </select>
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
