<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$title = 'WhatsApp';
$active = 'whatsapp';
$status = state_get('wa_status', 'worker non avviato');
$qr = state_get('wa_qr', '');

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<div class="status-card">
  <p>Stato: <strong><?= h($status) ?></strong></p>
  <?php if ($qr !== ''): ?>
    <div class="qr-box"><img src="<?= h($qr) ?>" alt="QR per collegare WhatsApp"></div>
    <p class="muted">Sul telefono: WhatsApp → Impostazioni → Dispositivi collegati → Collega un dispositivo, poi inquadra il QR. Il QR cambia ogni pochi secondi.</p>
  <?php endif; ?>
  <p class="muted">La pagina si aggiorna da sola ogni 10 secondi.</p>
</div>
<script>setTimeout(() => location.reload(), 10000);</script>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
