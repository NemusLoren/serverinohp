<?php
declare(strict_types=1);

// Calendario: prossimo impegno, commento dell'agente e settimana con priorità e spazi liberi.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/briefing.php';
require_login();

$title = 'Calendario';
$active = 'calendar';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$week = max(-4, min(15, (int)($_GET['w'] ?? 0)));
$monday = strtotime(($week >= 0 ? "+$week" : (string)$week) . ' week', strtotime('monday this week 00:00'));
$sync = json_decode(state_get('cal_sync_status', ''), true);
$subtitle = !is_array($sync) ? 'Outlook non ancora sincronizzato'
    : (!empty($sync['ok']) ? 'Outlook aggiornato il ' . date('d/m \a\l\l\e H:i', (int)$sync['at']) : 'Ultima sincronizzazione fallita: ' . $sync['msg']);
$actions = '<a class="btn btn-ghost btn-sm" href="stats.php">Statistiche</a> <a class="btn btn-ghost btn-sm" href="agenda.php">Aggiungi o importa</a>';

$next = null;
foreach (cal_events(strtotime('today 00:00'), strtotime('+7 days')) as $e) {
    if (!$e['all_day'] && !$e['free'] && cal_end($e) > time()) {
        $next = $e;
        break;
    }
}

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if ($flash): ?><p class="<?= $flash['ok'] ? 'flash-ok' : 'flash-err' ?>"><?= h($flash['msg']) ?></p><?php endif; ?>

<?php if ($next): ?>
<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title"><?= (int)$next['starts_at'] <= time() ? 'In corso' : 'Prossimo' ?></h2>
    <span class="widget-sub"><?= h(briefing_day_label((int)$next['starts_at'])) ?></span>
  </div>
  <p style="margin:0"><?= h(cal_line($next)) ?></p>
</section>
<?php endif; ?>

<?php foreach (['evening' => 'Check della sera', 'morning' => 'Piano del mattino'] as $kind => $label): $c = cal_comment($kind); if (!$c) continue; ?>
<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title"><?= h($label) ?></h2>
    <span class="widget-sub">agente · <?= h(date('H:i', (int)$c['at'])) ?></span>
  </div>
  <p style="margin:0;white-space:pre-line"><?= h($c['text']) ?></p>
</section>
<?php endforeach; ?>

<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
  <a class="btn btn-ghost btn-sm" href="?w=<?= $week - 1 ?>">← Precedente</a>
  <a class="btn btn-ghost btn-sm" href="?w=0">Questa settimana</a>
  <a class="btn btn-ghost btn-sm" href="?w=<?= $week + 1 ?>">Successiva →</a>
</div>

<?php for ($i = 0; $i < 7; $i++):
    $day = strtotime("+$i day", $monday);
    $date = date('Y-m-d', $day);
    $events = cal_events($day, strtotime('+1 day', $day));
    if (!$events && $i > 4) continue;
    $slots = $i < 5 && $date >= date('Y-m-d') ? cal_free_slots($date, $events) : [];
?>
<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title"><?= h(ucfirst(briefing_day_label($day))) ?><?= $date === date('Y-m-d') ? ' · oggi' : '' ?></h2>
    <span class="widget-sub"><?= count($events) ?></span>
  </div>
  <?php foreach (cal_conflicts($events) as $c): ?><p class="flash-err" style="margin:0">Sovrapposizione: <?= h($c) ?></p><?php endforeach; ?>
  <div class="list">
    <?php foreach ($events as $e): ?>
    <div class="list-row" style="grid-template-columns:100px minmax(0,1fr) auto">
      <span class="list-time"><?= $e['all_day'] ? 'tutto il giorno' : h(date('H:i', (int)$e['starts_at']) . '–' . date('H:i', cal_end($e))) ?></span>
      <div class="list-main">
        <div class="list-title" style="white-space:normal<?= $e['level'] === 'alta' ? ';font-weight:700' : '' ?>"><?= h($e['title']) ?></div>
        <div class="list-meta"><?= h(implode(' · ', array_filter([$e['location'], $e['organizer'], $e['pending'] ? 'da confermare' : '']))) ?></div>
      </div>
      <?php if ($e['level'] !== 'bassa'): ?><span class="msg-tag"><?= $e['level'] === 'alta' ? '★ alta' : 'media' ?></span><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php if ($slots): ?><p class="muted" style="margin:0;font-size:13px">Liberi: <?= h(cal_slots_text($slots)) ?></p><?php endif; ?>
</section>
<?php endfor; ?>

<section class="widget">
  <div class="widget-head"><h2 class="widget-title">Cosa è importante per me</h2></div>
  <form method="post" action="actions.php" style="display:grid;gap:10px">
    <input type="hidden" name="action" value="calendar_prefs">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <textarea class="input" name="important" rows="4" maxlength="1000" placeholder="Parole o nomi, uno per riga (es. un cliente, un progetto, un collega)"><?= h(state_get('cal_important', '')) ?></textarea>
    <label style="display:grid;gap:6px">Commento dell'agente
      <select class="input" name="llm">
        <?php foreach (['local' => 'Modello sul server (i dati restano qui)', 'bedrock' => 'Bedrock (titoli e nomi vanno ad AWS)', 'off' => 'Spento'] as $v => $l): ?>
        <option value="<?= $v ?>"<?= cal_llm() === $v ? ' selected' : '' ?>><?= h($l) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="btn btn-primary" type="submit">Salva</button>
  </form>
  <p class="muted" style="margin:0;font-size:13px">Priorità alta: riunioni Teams, importanza alta o le parole qui sopra. Promemoria e riepiloghi arrivano su Telegram (orari nelle <a href="settings.php#riepiloghi">Impostazioni</a>).</p>
</section>

<section class="widget">
  <div class="widget-head"><h2 class="widget-title">Promemoria sul Mac</h2></div>
  <p class="muted" style="margin:0;font-size:13px">Genera il codice che lo script del Mac usa per leggere il calendario. Generarne uno nuovo annulla il precedente.</p>
  <form method="post" action="actions.php">
    <input type="hidden" name="action" value="calendar_token">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <button class="btn btn-ghost btn-sm" type="submit"><?= state_get('cal_feed_hash', '') === '' ? 'Genera codice' : 'Genera un codice nuovo' ?></button>
  </form>
</section>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
