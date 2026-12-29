<?php
declare(strict_types=1);

// Statistiche: andamento settimana per settimana, consigli e domande all'agente.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/stats.php';
require_login();

$thisMonday = strtotime('monday this week 00:00');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $question = mb_substr(trim((string)($_POST['question'] ?? '')), 0, 600);
    $from = (int)($_POST['week'] ?? 0);
    $pending = json_decode(state_get('stats_answer', ''), true);
    $busy = is_array($pending) && !empty($pending['pending']) && time() - (int)$pending['at'] < 320;
    if ($question !== '' && cal_llm() !== 'off' && !$busy) {
        // Una settimana precisa (con la precedente per confronto) oppure le ultime 8.
        $mondays = $from ? [strtotime('-1 week', $from), $from] : array_map(fn($i) => strtotime("-$i week", $thisMonday), range(7, 0));
        state_set('stats_answer', json_encode(['q' => $question, 'at' => time(), 'pending' => true], JSON_UNESCAPED_UNICODE));
        session_write_close();
        header('Location: stats.php#risposta');
        // Rispondo subito al browser e continuo a lavorare: il modello può impiegare qualche minuto.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        ignore_user_abort(true);
        set_time_limit(320);
        try {
            $text = stats_ask(array_map('stats_week', $mondays), $question);
        } catch (Throwable $e) {
            $text = 'Non riuscito: ' . $e->getMessage();
        }
        state_set('stats_answer', json_encode(['q' => $question, 'at' => time(), 'text' => mb_substr($text, 0, 3000)], JSON_UNESCAPED_UNICODE));
        exit;
    }
    go('stats.php#risposta');
}

$title = 'Statistiche';
$active = 'stats';
$subtitle = 'Le tue settimane, dalla più recente';
$count = max(8, min(26, (int)($_GET['n'] ?? 8)));

// Qualche settimana in più per calcolare la media precedente di ognuna.
$weeks = [];
for ($i = 0; $i < $count + 4; $i++) {
    $weeks[$i] = stats_week(strtotime("-$i week", $thisMonday));
}
$avg = function (int $i) use ($weeks): ?float {
    $prev = array_filter(array_slice($weeks, $i + 1, 4), fn($w) => $w['events'] > 0);
    return $prev ? array_sum(array_column($prev, 'hours')) / count($prev) : null;
};
$max = max(1.0, ...array_column(array_slice($weeks, 0, $count), 'hours'));
$answer = json_decode(state_get('stats_answer', ''), true);
$waiting = is_array($answer) && !empty($answer['pending']) && time() - (int)$answer['at'] < 320;
$ideas = [
    'Come sto migliorando nelle ultime settimane?',
    'Dove perdo più tempo e cosa posso togliere?',
    'Proponimi come organizzare la prossima settimana.',
    'Sto lasciando abbastanza spazio alla vita fuori dal lavoro?',
];

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<section class="widget" id="risposta">
  <div class="widget-head">
    <h2 class="widget-title">Chiedi all'agente</h2>
    <span class="widget-sub"><?= cal_llm() === 'off' ? 'spento (si attiva nel Calendario)' : (cal_llm() === 'bedrock' ? 'Bedrock' : 'modello sul server') ?></span>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php foreach ($ideas as $q): ?>
    <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="question" value="<?= h($q) ?>"><button class="btn btn-ghost btn-sm" type="submit"><?= h($q) ?></button></form>
    <?php endforeach; ?>
  </div>
  <form method="post" style="display:grid;gap:8px">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <textarea class="input" name="question" rows="3" maxlength="600" placeholder="Scrivi la tua domanda sul tuo tempo" required></textarea>
    <button class="btn btn-primary" type="submit">Chiedi</button>
  </form>
  <?php if ($waiting): ?>
    <p class="muted" style="margin:0">Sto analizzando «<?= h($answer['q']) ?>»… la pagina si aggiorna da sola.</p>
    <script>setTimeout(function () { location.reload(); }, 8000);</script>
  <?php elseif (is_array($answer) && !empty($answer['text'])): ?>
    <p class="muted" style="margin:0;font-size:13px"><?= h($answer['q']) ?> · <?= h(date('d/m H:i', (int)$answer['at'])) ?></p>
    <p style="margin:0;white-space:pre-line"><?= h($answer['text']) ?></p>
  <?php endif; ?>
</section>

<section class="widget">
  <div class="widget-head"><h2 class="widget-title">Ore occupate per settimana</h2></div>
  <?php for ($i = $count - 1; $i >= 0; $i--): $w = $weeks[$i]; ?>
  <div style="display:grid;grid-template-columns:52px minmax(0,1fr) 64px;gap:8px;align-items:center;font-size:13px">
    <span class="muted"><?= h(date('d/m', $w['monday'])) ?></span>
    <span style="height:10px;border-radius:4px;background:var(--accent,#16a34a);width:<?= round($w['hours'] / $max * 100, 1) ?>%"></span>
    <span style="text-align:right"><?= h(stats_h($w['hours'])) ?></span>
  </div>
  <?php endfor; ?>
  <p class="muted" style="margin:0;font-size:12px">Conta gli impegni con orario (non festività, compleanni o giornate intere). La settimana in corso include quanto è già in agenda.</p>
</section>

<?php for ($i = 0; $i < $count; $i++): $w = $weeks[$i]; ?>
<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title"><?= $i === 0 ? 'Questa settimana' : 'Settimana del ' . h(date('d/m', $w['monday'])) ?></h2>
    <span class="widget-sub"><?= (int)$w['events'] ?> impegni</span>
  </div>
  <p style="margin:0;font-size:14px">
    <strong><?= h(stats_h($w['hours'])) ?></strong> occupate · Teams <?= h(stats_h($w['teams'])) ?> · fuori orario <?= h(stats_h($w['out'])) ?> ·
    <?= (int)$w['focus'] ?> blocchi da 2 h · <?= (int)$w['done'] ?> task completati
  </p>
  <ul style="margin:0;padding-left:18px;font-size:14px;line-height:1.6">
    <?php foreach (stats_advice($w, $avg($i)) as $a): ?><li><?= h($a) ?></li><?php endforeach; ?>
  </ul>
  <?php foreach (['organizers' => 'Riunioni di', 'keywords' => 'Priorità'] as $key => $label): if (!$w[$key]) continue; ?>
  <p class="muted" style="margin:0;font-size:13px"><?= $label ?>: <?= h(implode(', ', array_map(fn($k, $v) => "$k " . stats_h((float)$v), array_keys(array_slice($w[$key], 0, 3, true)), array_slice($w[$key], 0, 3, true)))) ?></p>
  <?php endforeach; ?>
  <?php if (cal_llm() !== 'off' && $w['events'] > 0): ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input type="hidden" name="week" value="<?= (int)$w['monday'] ?>">
    <input type="hidden" name="question" value="<?= h('Com\'è andata la settimana del ' . date('d/m', $w['monday']) . ' rispetto alla precedente, e cosa cambio?') ?>">
    <button class="btn btn-ghost btn-sm" type="submit">Commento dell'agente</button>
  </form>
  <?php endif; ?>
</section>
<?php endfor; ?>
<?php if ($count < 26): ?><p><a class="btn btn-ghost btn-sm" href="?n=26">Mostra 6 mesi</a></p><?php endif; ?>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
