<?php
declare(strict_types=1);

// Posta: lettura dei messaggi di Thunderbird dal web (sola lettura per ora).
require __DIR__ . '/../lib/web.php';
require_login();

$tabTitle = 'Posta';
$title = '';
$active = 'mail';

require __DIR__ . '/partials/head.php';
?>
  <meta name="csrf" content="<?= h(csrf()) ?>" />
  <link rel="stylesheet" href="<?= h(asset('assets/mail.css')) ?>" />
</head>
<body class="mail-page">
<?php require __DIR__ . '/partials/page_top.php'; ?>
<div class="mail" id="mail">
  <aside class="mail-side" aria-label="Cartelle">
    <div class="mail-health" id="mailHealth"><span class="dot"></span> <span>controllo…</span></div>
    <button class="btn btn-secondary btn-sm" id="mailOpenTb" type="button" hidden>Apri Thunderbird</button>
    <button class="btn btn-secondary btn-sm" id="mailReplyQueue" type="button">Da rispondere</button>
    <div class="mail-side-title">Cartelle</div>
    <nav id="mailFolders" class="mail-folders"></nav>
  </aside>

  <section class="mail-list" aria-label="Messaggi">
    <form class="mail-search" id="mailSearch">
      <input class="input" id="mailQuery" type="search" placeholder="Cerca per testo, mittente, oggetto" autocomplete="off">
      <button class="btn btn-primary" type="submit">Cerca</button>
    </form>
    <div class="mail-list-head">
      <span id="mailCount">Caricamento…</span>
      <span class="mail-head-actions">
        <button class="btn btn-secondary btn-sm" id="mailAi" type="button">Priorità AI</button>
        <button class="btn btn-ghost btn-sm" id="mailPlan" type="button">Piano del giorno</button>
        <button class="btn btn-ghost btn-sm" id="mailRefresh" type="button">Aggiorna</button>
      </span>
    </div>
    <div id="mailItems" class="mail-items" role="list"></div>
  </section>

  <article class="mail-read" id="mailRead" aria-live="polite">
    <p class="empty">Seleziona un messaggio per leggerlo.</p>
  </article>
</div>
<script src="<?= h(asset('assets/mail.js')) ?>"></script>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
