<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$title = 'Programmati';
$active = 'scheduled';
$subtitle = 'Messaggi in coda e ricorrenze';
$rows = db()->query('SELECT id, channel, chat_id, text, send_at, status, error FROM outbox ORDER BY (status = \'pending\') DESC, send_at DESC LIMIT 200')->fetchAll();
require_once __DIR__ . '/../lib/recurring.php';
recurring_schema();
$recs = db()->query('SELECT * FROM recurring ORDER BY active DESC, next_run ASC')->fetchAll();
$contacts = db()->query('SELECT name, channel, address FROM contacts ORDER BY name')->fetchAll();
$dayNames = [1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Gio', 5 => 'Ven', 6 => 'Sab', 7 => 'Dom'];

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if (isset($_GET['ok'])): ?><p class="flash-ok">Messaggio messo in coda.</p><?php endif; ?>
<?php if (isset($_GET['err'])): ?><p class="flash-err"><?= h($_GET['err']) ?></p><?php endif; ?>

<h2>Messaggi programmati</h2>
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
<h2>Messaggi ricorrenti</h2>
<form method="post" action="actions.php" class="form-stack" style="margin-bottom:24px">
  <input type="hidden" name="action" value="recurring_add">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Destinatario
    <select class="select" name="recipient" required>
      <option value="">Scegli un contatto…</option>
      <?php foreach ($contacts as $c): ?>
        <option value="<?= h($c['channel'] . '|' . $c['address']) ?>"><?= h($c['name']) ?> (<?= h($c['channel']) ?>)</option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Testo
    <textarea class="textarea" name="text" rows="2" maxlength="4000" required></textarea>
  </label>
  <label>Frequenza
    <select class="select" name="kind" id="recKind">
      <option value="daily">Ogni giorno</option>
      <option value="every">Ogni N giorni</option>
      <option value="weekdays">Giorni della settimana</option>
    </select>
  </label>
  <label id="recEvery" style="display:none">Ogni quanti giorni
    <input class="input" type="number" name="every_days" min="1" max="365" value="2">
  </label>
  <fieldset id="recDays" style="display:none;border:0;padding:0">
    <legend>Giorni</legend>
    <?php foreach ($dayNames as $n => $label): ?>
      <label style="display:inline-flex;gap:4px;margin-right:10px"><input type="checkbox" name="weekdays[]" value="<?= $n ?>"> <?= $label ?></label>
    <?php endforeach; ?>
  </fieldset>
  <label>Ora
    <input class="input" type="time" name="time_of_day" value="09:00" required>
  </label>
  <div><button class="btn btn-primary" type="submit">Programma ricorrenza</button></div>
</form>
<script>
  (function () {
    const kind = document.getElementById('recKind');
    const every = document.getElementById('recEvery');
    const days = document.getElementById('recDays');
    const sync = () => { every.style.display = kind.value === 'every' ? '' : 'none'; days.style.display = kind.value === 'weekdays' ? '' : 'none'; };
    kind.addEventListener('change', sync); sync();
  })();
</script>

<?php if ($recs): ?>
<table class="msg-table" style="margin-bottom:28px">
  <tr><th>Quando</th><th>Canale</th><th>Destinatario</th><th>Testo</th><th>Prossimo invio</th><th></th></tr>
  <?php foreach ($recs as $r):
    $names = [];
    if ($r['kind'] === 'daily') $desc = 'ogni giorno';
    elseif ($r['kind'] === 'every') $desc = 'ogni ' . (int)$r['every_days'] . ' giorni';
    else { foreach (explode(',', (string)$r['weekdays']) as $d) $names[] = $dayNames[(int)$d] ?? '?'; $desc = implode(', ', $names); }
    $who = $r['chat_id'];
    foreach ($contacts as $c) if ($c['address'] === $r['chat_id']) { $who = $c['name']; break; }
  ?>
  <tr>
    <td><?= h($desc) ?> alle <?= h($r['time_of_day']) ?></td>
    <td><span class="msg-tag"><?= h($r['channel']) ?></span></td>
    <td><?= h($who) ?></td>
    <td><?= nl2br(h($r['text'])) ?></td>
    <td><?= $r['active'] ? h(date('d/m/Y H:i', (int)$r['next_run'])) : '<span class="muted">in pausa</span>' ?></td>
    <td>
      <form method="post" action="actions.php" style="display:inline">
        <input type="hidden" name="action" value="recurring_toggle">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit"><?= $r['active'] ? 'Pausa' : 'Riattiva' ?></button>
      </form>
      <form method="post" action="actions.php" style="display:inline">
        <input type="hidden" name="action" value="recurring_delete">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
