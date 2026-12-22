<?php
declare(strict_types=1);

// Agenda: prossimi 30 giorni, aggiunta a mano e importazione del calendario da file .ics (es. esportato da Outlook).
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/briefing.php';
require_login();

$title = 'Agenda';
$active = 'agenda';
$subtitle = 'Prossimi 30 giorni, eventi a mano e importazione del calendario';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$dayStart = strtotime('today 00:00');
$st = db()->prepare('SELECT id, title, starts_at, all_day, location, source FROM events WHERE starts_at >= ? AND starts_at < ? ORDER BY starts_at, all_day DESC');
$st->execute([$dayStart, $dayStart + 30 * 86400]);
$byDay = [];
foreach ($st->fetchAll() as $e) {
    $byDay[date('Y-m-d', (int)$e['starts_at'])][] = $e;
}
$last = json_decode(state_get('ics_last_import', ''), true);
$syncUrlSet = state_get('ics_sync_url', '') !== '';
$syncSt = json_decode(state_get('ics_sync_status', ''), true);
$importedFuture = (int)db()->query("SELECT COUNT(*) FROM events WHERE source IN ('ics','sync') AND starts_at >= " . $dayStart)->fetchColumn();

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if ($flash): ?><p class="<?= $flash['ok'] ? 'flash-ok' : 'flash-err' ?>"><?= h($flash['msg']) ?></p><?php endif; ?>

<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title"><svg class="hs-ic" aria-hidden="true"><use href="#ic-calendar"></use></svg>Sincronizzazione automatica (Outlook)</h2>
    <span class="widget-sub"><?php if (!$syncUrlSet): ?>non attiva<?php elseif (is_array($syncSt) && !empty($syncSt['ok'])): ?>attiva · ultimo aggiornamento <?= h(date('d/m H:i', (int)$syncSt['at'])) ?> · <?= (int)$syncSt['events'] ?> eventi<?php elseif (is_array($syncSt)): ?>attiva · ultimo tentativo fallito: <?= h((string)$syncSt['msg']) ?><?php else: ?>attiva · in attesa del primo aggiornamento<?php endif; ?></span>
  </div>
  <form method="post" action="actions.php" class="inline-form" style="grid-template-columns:minmax(0,1fr) auto">
    <input type="hidden" name="action" value="ics_sync_save">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input class="input" type="password" name="url" autocomplete="off" placeholder="<?= $syncUrlSet ? 'Link salvato — incolla qui per sostituirlo' : 'Incolla il link ICS pubblicato da Outlook' ?>" required>
    <button class="btn btn-primary" type="submit">Salva e sincronizza</button>
  </form>
  <?php if ($syncUrlSet): ?>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <form method="post" action="actions.php"><input type="hidden" name="action" value="ics_sync_now"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><button class="btn btn-ghost btn-sm" type="submit">Sincronizza ora</button></form>
    <form method="post" action="actions.php" onsubmit="return confirm('Disattivare la sincronizzazione?');"><input type="hidden" name="action" value="ics_sync_off"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><button class="btn btn-ghost btn-sm" type="submit">Disattiva</button></form>
  </div>
  <?php endif; ?>
  <p class="muted" style="margin:0;font-size:13px">
    Il server legge il link ogni 30 minuti. Con la condivisione «Possono visualizzare l'indisponibilità» vedi gli orari come <strong>Occupato</strong>; con «titoli e luoghi» anche i titoli.
    Se carichi anche un <code>.ics</code> completo qui sotto, per gli eventi alla stessa ora vince il file (con i dettagli). Il link è un segreto: resta solo nel database del server e non viene mai mostrato.
  </p>
  <details>
    <summary style="cursor:pointer;font-weight:600">Dove trovo il link</summary>
    <ol class="muted" style="margin:8px 0 0;padding-left:20px;font-size:13px;line-height:1.6">
      <li>Outlook sul web → Impostazioni → Calendario → <em>Calendari condivisi</em> → <em>Pubblica un calendario</em>.</li>
      <li>Scegli il calendario e il livello (indisponibilità, titoli, tutti i dettagli) → <em>Pubblica</em>.</li>
      <li>Copia il link <strong>ICS</strong> (va bene anche quello HTML) e incollalo qui. Chi ha il link vede il calendario: non condividerlo; con «Annulla la pubblicazione» smette di funzionare.</li>
    </ol>
  </details>
</section>

<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title"><svg class="hs-ic" aria-hidden="true"><use href="#ic-calendar"></use></svg>Importa dal calendario (.ics)</h2>
    <span class="widget-sub"><?= is_array($last) ? 'ultima importazione: ' . h(date('d/m H:i', (int)$last['at'])) . ' · ' . (int)$last['events'] . ' eventi' : 'ancora nessuna importazione' ?></span>
  </div>
  <form method="post" action="actions.php" enctype="multipart/form-data" class="inline-form" style="grid-template-columns:minmax(0,1fr) auto">
    <input type="hidden" name="action" value="ics_import">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input class="input" type="file" name="ics" accept=".ics,text/calendar" required>
    <button class="btn btn-primary" type="submit">Importa</button>
  </form>
  <p class="muted" style="margin:0;font-size:13px">
    Ogni importazione <strong>sostituisce gli eventi futuri importati prima</strong>: così modifiche e cancellazioni arrivano senza doppioni. Gli eventi passati e quelli aggiunti a mano non si toccano.
    Il file non viene conservato: salvo solo titolo, luogo e orario (niente partecipanti né descrizione). Le serie ricorrenti sono espanse per i prossimi 6 mesi.
  </p>
  <details>
    <summary style="cursor:pointer;font-weight:600">Come esportare da Outlook</summary>
    <ol class="muted" style="margin:8px 0 0;padding-left:20px;font-size:13px;line-height:1.6">
      <li>Outlook per Windows (classico): <em>File → Salva calendario</em>.</li>
      <li>Nella finestra scegli il calendario e, in <em>Altre opzioni</em>, l'intervallo di date (consiglio: prossimi 90 giorni) e il livello di dettaglio «Dettagli limitati» o «Tutti i dettagli» (servono i titoli).</li>
      <li>Il file è un <code>.ics</code>. Il limite di caricamento è circa <strong>1 MB</strong>: se è più grande, riduci l'intervallo.</li>
      <li>Se nel tuo Outlook («nuovo Outlook» o web) l'esportazione non c'è o è disabilitata dall'azienda, non c'è altro da fare qui: dipende da una scelta dell'amministratore.</li>
    </ol>
  </details>
  <?php if ($importedFuture > 0): ?>
  <form method="post" action="actions.php" onsubmit="return confirm('Rimuovere tutti gli eventi futuri importati dal calendario? Quelli aggiunti a mano restano.');">
    <input type="hidden" name="action" value="ics_clear">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <button class="btn btn-ghost btn-sm" type="submit">Rimuovi gli <?= $importedFuture ?> eventi importati</button>
  </form>
  <?php endif; ?>
</section>

<section class="widget">
  <div class="widget-head"><h2 class="widget-title">Aggiungi un evento</h2></div>
  <form class="inline-form" method="post" action="actions.php">
    <input type="hidden" name="action" value="event_add">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input class="input" name="title" placeholder="Titolo" required maxlength="120">
    <input class="input" type="datetime-local" name="starts_at" required>
    <button class="btn btn-primary" type="submit">Aggiungi</button>
  </form>
</section>

<?php if (!$byDay): ?>
  <p class="muted">Nessun evento nei prossimi 30 giorni.</p>
<?php endif; ?>
<?php foreach ($byDay as $day => $events): $ts = strtotime($day . ' 12:00'); ?>
<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title"><?= h(ucfirst(BRIEFING_DAYS[(int)date('w', $ts)]) . ' ' . date('d/m', $ts)) ?><?= $day === date('Y-m-d') ? ' · oggi' : '' ?></h2>
    <span class="widget-sub"><?= count($events) ?></span>
  </div>
  <div class="list">
    <?php foreach ($events as $e): ?>
    <div class="list-row" style="grid-template-columns:90px minmax(0,1fr) auto auto">
      <span class="list-time"><?= !empty($e['all_day']) ? 'tutto il giorno' : h(date('H:i', (int)$e['starts_at'])) ?></span>
      <div class="list-main">
        <div class="list-title" style="white-space:normal"><?= h($e['title']) ?></div>
        <?php if ($e['location'] !== ''): ?><div class="list-meta"><?= h($e['location']) ?></div><?php endif; ?>
      </div>
      <span class="msg-tag"><?= $e['source'] === 'ics' ? 'importato' : ($e['source'] === 'sync' ? 'sincronizzato' : 'a mano') ?></span>
      <form method="post" action="actions.php">
        <input type="hidden" name="action" value="event_delete">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
