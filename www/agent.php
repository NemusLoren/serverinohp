<?php
declare(strict_types=1);

// Pagina Agente: cosa sa, cosa fa da solo e cosa ha fatto. Regole, memoria e registro.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/agent.php';
require_login();

$title = 'Agente';
$active = 'agent';
$subtitle = 'Cosa fa da solo, cosa ricorda e cosa ha fatto';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$memory = agent_memories();
$log = agent_log_recent(100);
$quiet = agent_quiet_setting();
[$qFrom, $qTo] = $quiet !== '' ? explode('-', $quiet) : ['', ''];
$lead = (int)state_get('agent_event_lead', '15');
$pausedUntil = (int)state_get('heal_pause_until', '0');
$statusLabel = ['fatto' => 'fatto', 'chiesto' => 'chiede a te', 'rifiutato' => 'rifiutato', 'errore' => 'problema', 'verificato' => 'verificato'];

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if ($flash): ?><p class="<?= $flash['ok'] ? 'flash-ok' : 'flash-err' ?>"><?= h($flash['msg']) ?></p><?php endif; ?>

<section class="widget">
  <div class="widget-head"><h2 class="widget-title">Cosa può fare da solo</h2></div>
  <div class="list">
    <?php foreach (AGENT_POLICY as $lvl => [$label, $desc]): ?>
    <div class="list-row" style="grid-template-columns:150px 1fr">
      <span><span class="msg-tag agent-lvl-<?= h($lvl) ?>"><?= h($label) ?></span></span>
      <span class="muted"><?= h($desc) ?></span>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="widget">
  <div class="widget-head"><h2 class="widget-title">Regole di iniziativa</h2></div>
  <form method="post" action="actions.php" class="agent-form">
    <input type="hidden" name="action" value="agent_save">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <?php foreach (AGENT_RULES as $key => [$label, $def, $desc]): ?>
    <label class="agent-rule">
      <input type="checkbox" name="rule[<?= h($key) ?>]" value="1"<?= agent_rule_on($key) ? ' checked' : '' ?>>
      <span><strong><?= h($label) ?></strong><small class="muted"><?= h($desc) ?></small></span>
    </label>
    <?php endforeach; ?>
    <div class="agent-fields">
      <label>Promemoria evento, minuti prima
        <input class="input" type="number" name="lead" min="1" max="240" value="<?= $lead ?>">
      </label>
      <label>Silenzio dalle
        <input class="input" type="time" name="quiet_from" value="<?= h($qFrom) ?>">
      </label>
      <label>alle
        <input class="input" type="time" name="quiet_to" value="<?= h($qTo) ?>">
      </label>
    </div>
    <p class="muted" style="margin:0;font-size:12px">Nelle ore di silenzio gli avvisi non urgenti aspettano. Un servizio caduto avvisa sempre. Massimo <?= AGENT_RATE_PER_HOUR ?> avvisi non urgenti all'ora. Lascia vuote le ore per non avere silenzio.</p>
    <div><button class="btn btn-primary" type="submit">Salva</button></div>
  </form>
  <div class="remote-row">
    <span class="remote-state"><span class="dot <?= $pausedUntil > time() ? 'warn' : 'ok' ?>"></span>
      <?= $pausedUntil > time() ? 'Auto-riparazione in pausa fino alle ' . h(date('H:i', $pausedUntil)) : 'Auto-riparazione attiva' ?></span>
    <form method="post" action="actions.php" class="remote-actions">
      <input type="hidden" name="action" value="agent_heal_pause">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <?php if ($pausedUntil > time()): ?>
        <button class="btn btn-primary btn-sm" type="submit" name="mode" value="resume">Riprendi</button>
      <?php else: ?>
        <button class="btn btn-ghost btn-sm" type="submit" name="mode" value="pause">Pausa 1 ora</button>
      <?php endif; ?>
    </form>
  </div>
  <p class="muted" style="margin:0;font-size:12px">Metti in pausa quando fermi un servizio apposta (per provare qualcosa): altrimenti lo rimette in piedi dopo 45 secondi.</p>
</section>

<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title">Memoria</h2>
    <span class="widget-sub"><?= count($memory) ?> voci</span>
  </div>
  <p class="muted" style="margin:0">Ciò che gli dici di ricordare. Lo usa per sapere chi è importante e, nella Chat AI, per conoscerti. Da Telegram: «ricorda …», «cosa ricordi», «dimentica 3», «importante Marco».</p>
  <?php if ($memory): ?>
  <div class="list">
    <?php foreach ($memory as $m): ?>
    <div class="list-row" style="grid-template-columns:90px 1fr auto">
      <span><span class="msg-tag"><?= $m['kind'] === 'vip' ? 'importante' : 'fatto' ?></span></span>
      <span style="overflow-wrap:anywhere"><?= h($m['text']) ?></span>
      <form method="post" action="actions.php">
        <input type="hidden" name="action" value="agent_memory_delete">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit">Dimentica</button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?><p class="empty">Ancora niente.</p><?php endif; ?>
  <form method="post" action="actions.php" class="inline-form" style="grid-template-columns:140px minmax(0,1fr) auto">
    <input type="hidden" name="action" value="agent_memory_add">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <select class="select" name="kind">
      <option value="fact">Un fatto</option>
      <option value="vip">Persona importante</option>
    </select>
    <input class="input" name="text" maxlength="300" placeholder="es. Ste è mio fratello" required>
    <button class="btn btn-primary" type="submit">Aggiungi</button>
  </form>
</section>

<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title">Registro delle azioni</h2>
    <span class="widget-sub">ultime <?= count($log) ?></span>
  </div>
  <?php if (!$log): ?>
    <p class="empty">Ancora niente: finora non ha fatto nulla da solo.</p>
  <?php else: ?>
  <table class="msg-table">
    <tr><th>Quando</th><th>Chi</th><th>Livello</th><th>Esito</th><th>Cosa</th></tr>
    <?php foreach ($log as $r): ?>
    <tr>
      <td style="white-space:nowrap"><?= h(date('d/m H:i', (int)$r['ts'])) ?></td>
      <td><?= h($r['actor']) ?></td>
      <td><span class="msg-tag agent-lvl-<?= h($r['level']) ?>"><?= h(AGENT_POLICY[$r['level']][0] ?? $r['level']) ?></span></td>
      <td><?= h($statusLabel[$r['status']] ?? $r['status']) ?></td>
      <td style="overflow-wrap:anywhere"><?= h($r['summary']) ?><?php if ($r['detail'] !== ''): ?><br><span class="muted" style="font-size:12px"><?= h($r['detail']) ?></span><?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
