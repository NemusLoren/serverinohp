<?php
declare(strict_types=1);

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$date = (string)($_GET['d'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}
$raw = state_get('mail_plan_' . $date, '');
$plan = $raw !== '' ? json_decode($raw, true) : null;

$prioLabel = ['high' => 'Urgente', 'medium' => 'Oggi', 'low' => 'Quando puoi'];
$title = 'Piano email';
$active = 'mail';
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<style>
  .plan { max-width: 760px; margin: 0 auto; padding: 8px 4px 40px; line-height: 1.5; }
  .plan h2 { margin: 26px 0 6px; font-size: 1.1rem; }
  .plan .sub { color: var(--text-muted); font-size: 0.9rem; }
  .plan .mail { border-left: 3px solid var(--border-subtle); padding: 8px 12px; margin: 10px 0; }
  .plan .mail.high { border-color: #dc2626; }
  .plan .mail.medium { border-color: #d97706; }
  .plan .mail.low { border-color: var(--text-muted); }
  .plan .tag { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
  .plan .tag.high { color: #dc2626; }
  .plan .tag.medium { color: #d97706; }
  .plan .tag.low { color: var(--text-muted); }
  .plan .meta { color: var(--text-muted); font-size: 0.9rem; }
</style>
<div class="plan">
<?php if (!$plan): ?>
  <p class="muted">Nessun piano per il <?= h(date('d/m/Y', strtotime($date))) ?>. Crealo dalla pagina Posta con «Piano del giorno».</p>
<?php else:
  $counts = ['high' => 0, 'medium' => 0, 'low' => 0];
  foreach ($plan['sections'] as $sec) foreach ($sec['items'] as $it) $counts[$it['priority']] = ($counts[$it['priority']] ?? 0) + 1;
?>
  <h1 class="hs-title" style="margin:0">Piano email · <?= h(date('d/m/Y', strtotime($date))) ?></h1>
  <p class="sub"><strong><?= $counts['high'] ?> urgenti</strong> · <strong><?= $counts['medium'] ?> per oggi</strong> · <strong><?= $counts['low'] ?> quando puoi</strong></p>

  <?php foreach ($plan['sections'] as $sec): if (!$sec['items']) continue; ?>
    <h2><?= h($sec['title']) ?></h2>
    <?php foreach ($sec['items'] as $it): ?>
      <div class="mail <?= h($it['priority']) ?>">
        <span class="tag <?= h($it['priority']) ?>"><?= h($prioLabel[$it['priority']] ?? '') ?></span>
        <div><strong><?= h($it['subject'] !== '' ? $it['subject'] : '(senza oggetto)') ?></strong></div>
        <div class="meta">da <?= h($it['from']) ?><?= $it['due'] !== '' ? ' · <strong>scadenza ' . h(date('d/m', strtotime($it['due']))) . '</strong>' : '' ?></div>
        <?php if ($it['reason'] !== ''): ?><div class="meta"><?= h($it['reason']) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <p class="sub" style="margin-top:24px">Generato il <?= h(date('d/m/Y H:i', (int)$plan['created'])) ?>. Le priorità sono proposte dall'AI in base a mittente, oggetto e data.</p>
<?php endif; ?>
</div>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
