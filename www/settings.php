<?php
declare(strict_types=1);

// Impostazioni globali della Home: configurazione Bedrock, scelta regione e modello, test.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/bedrock.php';
require_login();

$title = 'Impostazioni';
$active = 'settings';
$subtitle = 'Modelli, e-mail, WhatsApp e dati';

$region = state_get('bedrock_region', 'eu-central-1');
if (!array_key_exists($region, BEDROCK_REGIONS)) {
    $region = 'eu-central-1';
}
$model = state_get('bedrock_model', '');
$keyOk = bedrock_key_present();

// Regione scelta nel form (se diversa da quella salvata, si caricano i modelli di quella).
$viewRegion = (string)($_GET['region'] ?? $region);
if (!array_key_exists($viewRegion, BEDROCK_REGIONS)) {
    $viewRegion = $region;
}

$models = [];
$modelsErr = '';
if ($keyOk) {
    try {
        $models = bedrock_models($viewRegion, isset($_GET['refresh']));
    } catch (Throwable $e) {
        $modelsErr = $e->getMessage();
    }
} else {
    $modelsErr = 'Chiave mancante: aggiungi BEDROCK_API_KEY in /etc/home-dashboard/env sul server.';
}

// Esito dell'ultima azione (salvataggio o test), passato dalla sessione.
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>

<?php if ($flash): ?>
  <p class="<?= $flash['ok'] ? 'flash-ok' : 'flash-err' ?>"><?= h($flash['msg']) ?></p>
<?php endif; ?>

<?php
require_once __DIR__ . '/../lib/briefing.php';
$bt = briefing_times();
$ownerSet = trim((string)(env_get('TELEGRAM_OWNER_CHAT_ID', '') ?? '')) !== '';
?>
<section class="widget" id="riepiloghi">
  <div class="widget-head">
    <h2 class="widget-title">Riepiloghi su Telegram</h2>
    <span class="msg-tag"><?= $ownerSet ? 'attivi' : 'manca TELEGRAM_OWNER_CHAT_ID' ?></span>
  </div>
  <p class="muted" style="margin:0">Ogni giorno ti scrivo eventi, task, mail urgenti e stato del server. Lascia vuoto un orario per spegnere quel riepilogo. Il testo non esce dal server se non verso la tua chat.</p>
  <form method="post" action="actions.php" class="inline-form" style="grid-template-columns:repeat(2,minmax(0,1fr)) auto">
    <input type="hidden" name="action" value="briefing_save">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <label style="display:grid;gap:6px">Mattino
      <input class="input" type="time" name="morning" value="<?= h($bt['morning']) ?>">
    </label>
    <label style="display:grid;gap:6px">Sera
      <input class="input" type="time" name="evening" value="<?= h($bt['evening']) ?>">
    </label>
    <button class="btn btn-primary" type="submit" style="align-self:end">Salva</button>
  </form>
  <form method="post" action="actions.php" style="display:flex;gap:8px;flex-wrap:wrap">
    <input type="hidden" name="action" value="briefing_test">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <button class="btn btn-ghost" type="submit" name="kind" value="morning">Invia ora il riepilogo del mattino</button>
    <button class="btn btn-ghost" type="submit" name="kind" value="evening">Invia ora quello della sera</button>
  </form>
</section>

<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title">Amazon Bedrock</h2>
    <span class="msg-tag"><?= $keyOk ? 'chiave presente' : 'chiave mancante' ?></span>
  </div>
  <p class="muted" style="margin:0">La chiave non viene mai mostrata né salvata nel database: resta nel file <code>/etc/home-dashboard/env</code> sul server.</p>

  <!-- 1. Scelta regione: ricarica l'elenco dei modelli di quella regione -->
  <form method="get" action="settings.php" class="inline-form">
    <label style="display:grid;gap:6px;flex:1">Regione
      <select class="select" name="region">
        <?php foreach (BEDROCK_REGIONS as $code => $label): ?>
          <option value="<?= h($code) ?>"<?= $code === $viewRegion ? ' selected' : '' ?>><?= h($code) ?> — <?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="btn btn-secondary" type="submit" name="refresh" value="1">Carica modelli</button>
  </form>

  <?php if ($modelsErr): ?>
    <p class="flash-err"><?= h($modelsErr) ?></p>
  <?php endif; ?>

  <!-- 2. Salvataggio regione e modello predefinito -->
  <form method="post" action="actions.php" class="inline-form">
    <input type="hidden" name="action" value="bedrock_save">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input type="hidden" name="region" value="<?= h($viewRegion) ?>">
    <label style="display:grid;gap:6px;flex:1">Modello predefinito
      <select class="select" name="model" <?= $models ? '' : 'disabled' ?>>
        <?php foreach ($models as $m): ?>
          <option value="<?= h($m['id']) ?>"<?= $m['id'] === $model && $viewRegion === $region ? ' selected' : '' ?>><?= h($m['name']) ?></option>
        <?php endforeach; ?>
        <?php if (!$models): ?><option value="">— nessun modello disponibile —</option><?php endif; ?>
      </select>
    </label>
    <button class="btn btn-primary" type="submit" <?= $models ? '' : 'disabled' ?>>Salva come predefinito</button>
  </form>
  <p class="muted" style="margin:0">Salvato ora: <strong><?= h($region) ?></strong><?= $model ? ' · ' . h($model) : '' ?></p>
</section>

<?php require_once __DIR__ . '/../lib/postmark.php'; ?>
<!-- Postmark: invio email (token solo nel file del server) -->
<section class="widget" id="postmark">
  <div class="widget-head">
    <h2 class="widget-title">Postmark · email</h2>
    <span class="msg-tag"><?= postmark_configured() ? 'configurato' : 'da configurare' ?></span>
  </div>
  <p class="muted" style="margin:0">Il token e il mittente stanno in <code>/etc/home-dashboard/env</code>, mai in chat né nel repo. Il mittente deve essere un indirizzo verificato in Postmark.</p>
  <form method="post" action="actions.php" class="inline-form">
    <input type="hidden" name="action" value="postmark_test">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input class="input" type="email" name="to" placeholder="Indirizzo per la prova" required>
    <button class="btn btn-secondary" type="submit" <?= postmark_configured() ? '' : 'disabled' ?>>Invia email di prova</button>
  </form>
</section>

<!-- Todo: dati salvati nel browser (copia, ripristino, cancellazione) -->
<section class="widget" id="todo-dati">
  <div class="widget-head">
    <h2 class="widget-title">Todo · dati</h2>
  </div>
  <p class="muted" style="margin:0">I task sono salvati nel browser di questo dispositivo. Da qui puoi scaricarne una copia, ripristinarla o cancellarli.</p>
  <div class="inline-form">
    <button type="button" class="btn btn-secondary" id="todoExport">Scarica copia JSON</button>
    <label class="btn btn-secondary" style="cursor:pointer">Importa JSON<input type="file" id="todoImport" accept="application/json,.json" hidden></label>
    <button type="button" class="btn btn-secondary" id="todoWipe" style="color:var(--danger)">Cancella tutti i dati Todo</button>
  </div>
  <p class="muted" id="todoMsg" style="margin:0"></p>
</section>
<script>
(function () {
  const KEY = 'chrome_todo_hub_v1';
  const msg = document.getElementById('todoMsg');
  const say = (t) => { msg.textContent = t; };
  document.getElementById('todoExport').addEventListener('click', () => {
    const raw = localStorage.getItem(KEY) || '{}';
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([raw], { type: 'application/json' }));
    a.download = 'todo-hub-backup-' + new Date().toISOString().slice(0, 10) + '.json';
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    say('Copia scaricata.');
  });
  document.getElementById('todoImport').addEventListener('change', (e) => {
    const f = e.target.files && e.target.files[0];
    if (!f) return;
    const reader = new FileReader();
    reader.onload = () => {
      try {
        const data = JSON.parse(String(reader.result));
        if (!data || typeof data !== 'object') throw new Error('formato');
        if (!confirm('Sostituire i task attuali con quelli del file?')) return;
        localStorage.setItem(KEY, JSON.stringify(data));
        say('Dati importati. Apri Todo per vederli.');
      } catch (err) {
        say('File non valido: serve una copia JSON esportata da Todo.');
      }
      e.target.value = '';
    };
    reader.readAsText(f);
  });
  document.getElementById('todoWipe').addEventListener('click', () => {
    if (!confirm('Cancellare tutti i task e le liste di Todo su questo browser? Non si può annullare, a meno di una copia JSON.')) return;
    localStorage.removeItem(KEY);
    say('Dati Todo cancellati.');
  });
})();
</script>

<!-- WhatsApp: stato del collegamento e QR -->
<section class="widget" id="whatsapp">
  <div class="widget-head">
    <h2 class="widget-title">WhatsApp</h2>
    <span class="msg-tag"><?= h(state_get('wa_status', 'worker non avviato')) ?></span>
  </div>
  <?php $waQr = state_get('wa_qr', ''); ?>
  <?php if ($waQr !== ''): ?>
    <div class="qr-box"><img src="<?= h($waQr) ?>" alt="QR per collegare WhatsApp"></div>
    <p class="muted" style="margin:0">Sul telefono: WhatsApp → Impostazioni → Dispositivi collegati → Collega un dispositivo, poi inquadra il QR. Il QR cambia ogni pochi secondi.</p>
  <?php else: ?>
    <p class="muted" style="margin:0">Nessun QR da mostrare: il collegamento è attivo, oppure il worker è in avvio.</p>
  <?php endif; ?>
</section>

<!-- 3. Test reale del modello scelto -->
<section class="widget">
  <div class="widget-head">
    <h2 class="widget-title">Test del modello</h2>
  </div>
  <form method="post" action="actions.php" class="inline-form">
    <input type="hidden" name="action" value="bedrock_test">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input type="hidden" name="region" value="<?= h($viewRegion) ?>">
    <select class="select" name="model" <?= $models ? '' : 'disabled' ?>>
      <?php foreach ($models as $m): ?>
        <option value="<?= h($m['id']) ?>"<?= $m['id'] === $model && $viewRegion === $region ? ' selected' : '' ?>><?= h($m['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input class="input" name="prompt" maxlength="200" value="Rispondi solo con la parola OK." required>
    <button class="btn btn-primary" type="submit" <?= $models ? '' : 'disabled' ?>>Testa</button>
  </form>
  <p class="muted" style="margin:0">Se il test fallisce con un errore di accesso, abilita il modello nella console AWS Bedrock (sezione Model access) per quella regione.</p>
</section>

<?php require __DIR__ . '/partials/page_bottom.php'; ?>
