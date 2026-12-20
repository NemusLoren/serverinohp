<?php
declare(strict_types=1);

// Cerca ovunque: task, contatti, messaggi, eventi e invii programmati (subito) + posta (via Thunderbird, un attimo dopo).
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/search.php';
require_login();

$q = trim((string)($_GET['q'] ?? ''));
$title = 'Cerca';
$active = 'search';
$subtitle = 'Task, contatti, messaggi, eventi, invii programmati e posta';
$results = $q !== '' ? search_all($q, 10) : [];
$groups = [
    'tasks' => ['Task', 'ic-check'],
    'contacts' => ['Contatti', 'ic-users'],
    'messages' => ['Messaggi', 'ic-chat'],
    'events' => ['Eventi', 'ic-calendar'],
    'scheduled' => ['Invii programmati', 'ic-clock'],
];
$total = 0;
foreach ($results as $r) {
    $total += count($r);
}

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<form method="get" action="search.php" class="search-bar" role="search">
  <input class="input" type="search" name="q" id="searchQ" value="<?= h($q) ?>" placeholder="Cerca…" autocomplete="off" autofocus>
  <button class="btn btn-primary" type="submit">Cerca</button>
</form>

<?php if ($q !== '' && mb_strlen($q) < 2): ?>
  <p class="muted">Scrivi almeno 2 caratteri.</p>
<?php elseif ($q !== ''): ?>
  <?php foreach ($groups as $key => [$label, $icon]): if (!$results[$key]) continue; ?>
  <section class="widget">
    <div class="widget-head">
      <h2 class="widget-title"><svg class="hs-ic" aria-hidden="true"><use href="#<?= h($icon) ?>"></use></svg><?= h($label) ?></h2>
      <span class="widget-sub"><?= count($results[$key]) ?></span>
    </div>
    <div class="list">
      <?php foreach ($results[$key] as $it): ?>
      <a class="list-row search-row" href="<?= h($it['url']) ?>">
        <div class="list-main">
          <div class="list-title" style="white-space:normal"><?= h($it['title']) ?></div>
          <div class="list-meta"><?= h($it['meta']) ?></div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>

  <section class="widget" id="mailResults">
    <div class="widget-head">
      <h2 class="widget-title"><svg class="hs-ic" aria-hidden="true"><use href="#ic-mail"></use></svg>Posta (in arrivo)</h2>
      <span class="widget-sub" id="mailState">cerco in Thunderbird…</span>
    </div>
    <div class="list" id="mailList"></div>
  </section>

  <?php if ($total === 0): ?><p class="muted">Niente nei dati locali per «<?= h($q) ?>».</p><?php endif; ?>
  <meta name="csrf" content="<?= h(csrf()) ?>">
  <script>
  (function () {
    var q = <?= json_encode($q, JSON_UNESCAPED_UNICODE) ?>;
    var csrf = document.querySelector('meta[name="csrf"]').content;
    var state = document.getElementById('mailState'), list = document.getElementById('mailList');
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
    function fmt(s) { var d = new Date(s); return isNaN(d) ? '' : d.toLocaleDateString('it-IT', { day: '2-digit', month: 'short' }); }
    async function run() {
      var res = await fetch('api/mail.php?action=enqueue', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf },
        body: JSON.stringify({ tool: 'mail_search', arguments: { folder: '/INBOX', text: q, limit: 15 } }) });
      var body = await res.json().catch(function () { return {}; });
      if (!res.ok) throw new Error(body.error || 'Richiesta non accettata.');
      var t0 = Date.now();
      while (Date.now() - t0 < 40000) {
        await new Promise(function (r) { setTimeout(r, 900); });
        var job = await (await fetch('api/mail.php?action=job&id=' + body.job_id)).json();
        if (job.status === 'done') return (job.result && job.result.messages) || [];
        if (job.status === 'error') throw new Error(job.error === 'thunderbird_offline' ? 'Thunderbird sul server non è aperto.' : (job.error || 'Errore.'));
      }
      throw new Error('Thunderbird non ha risposto in tempo.');
    }
    run().then(function (msgs) {
      state.textContent = msgs.length ? msgs.length + ' trovate' : 'nessuna';
      list.innerHTML = msgs.map(function (m) {
        return '<a class="list-row search-row" href="mail.php"><div class="list-main"><div class="list-title" style="white-space:normal">' + esc(m.subject || '(senza oggetto)') +
          '</div><div class="list-meta">' + esc((m.from && (m.from.name || m.from.address)) || '') + ' · ' + esc(fmt(m.date)) + '</div></div></a>';
      }).join('');
    }).catch(function (e) { state.textContent = e.message; });
  })();
  </script>
<?php endif; ?>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
