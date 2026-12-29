<?php
// Menu superiore unico. Richiede $title e $active; opzionali $subtitle e $actions (HTML dei pulsanti d'azione).
//  - Voci principali: sempre visibili (su mobile diventano la barra in basso).
//  - «Altro»: le funzioni usate di meno (Programmati, Contatti, Impostazioni).
$primary = [
    'home' => ['index.php', 'Home', 'ic-home'],
    'todo' => ['todo.php', 'Todo', 'ic-check'],
    'mail' => ['mail.php', 'Posta', 'ic-mail'],
    'messages' => ['messages.php', 'Messaggi', 'ic-chat'],
    'calendar' => ['calendar.php', 'Calendario', 'ic-calendar'],
];
$more = [
    'stats' => ['stats.php', 'Statistiche', 'ic-spark', 'Le tue settimane e come usare meglio il tempo'],
    'chat' => ['chat_ai.php', 'Chat AI', 'ic-spark', 'Conversazioni con i modelli'],
    'agenda' => ['agenda.php', 'Agenda', 'ic-calendar', 'Eventi e importazione calendario'],
    'scheduled' => ['scheduled.php', 'Programmati', 'ic-clock', 'Invii futuri e ricorrenze'],
    'contacts' => ['contacts.php', 'Contatti', 'ic-users', 'Rubrica e preferiti'],
    'agent' => ['agent.php', 'Agente', 'ic-bot', 'Cosa fa da solo, memoria e registro'],
    'settings' => ['settings.php', 'Impostazioni', 'ic-settings', 'Modelli, e-mail, WhatsApp, dati'],
];
$inMore = isset($more[$active]);
$subtitle ??= '';
$actions ??= '';
require __DIR__ . '/icons.php';
?>
<header class="hs-top">
  <a class="hs-brand" href="index.php" aria-label="Nemus Home">
    <span class="hs-logo" aria-hidden="true">N</span>
    <span>Nemus Home</span>
  </a>
  <nav class="hs-nav" aria-label="Menu principale">
    <?php foreach ($primary as $key => [$href, $label, $icon]): ?>
      <a class="hs-link<?= $key === $active ? ' is-active' : '' ?>" href="<?= h($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>>
        <svg class="hs-ic" aria-hidden="true"><use href="#<?= h($icon) ?>"></use></svg>
        <span><?= h($label) ?></span>
      </a>
    <?php endforeach; ?>
    <button type="button" class="hs-link hs-more-btn<?= $inMore ? ' is-active' : '' ?>" id="hsMoreBtn" aria-haspopup="true" aria-expanded="false" aria-controls="hsMore">
      <svg class="hs-ic" aria-hidden="true"><use href="#ic-more"></use></svg>
      <span>Altro</span>
    </button>
  </nav>
  <a class="hs-iconbtn<?= $active === 'search' ? ' is-on' : '' ?>" href="search.php" title="Cerca ovunque (tasto /)" aria-label="Cerca">
    <svg class="hs-ic" aria-hidden="true"><use href="#ic-search"></use></svg>
  </a>
  <button type="button" class="hs-iconbtn hs-theme" id="hsTheme" title="Tema chiaro/scuro" aria-label="Cambia tema">
    <svg class="hs-ic hs-ic-moon" aria-hidden="true"><use href="#ic-moon"></use></svg>
    <svg class="hs-ic hs-ic-sun" aria-hidden="true"><use href="#ic-sun"></use></svg>
  </button>
  <form class="hs-logout" method="post" action="actions.php">
    <input type="hidden" name="action" value="logout">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <button class="hs-iconbtn" type="submit" title="Esci" aria-label="Esci">
      <svg class="hs-ic" aria-hidden="true"><use href="#ic-logout"></use></svg>
    </button>
  </form>
</header>

<div class="hs-more" id="hsMore" role="menu" hidden>
  <?php foreach ($more as $key => [$href, $label, $icon, $hint]): ?>
    <a class="hs-more-item<?= $key === $active ? ' is-active' : '' ?>" role="menuitem" href="<?= h($href) ?>">
      <span class="qi"><svg class="hs-ic" aria-hidden="true"><use href="#<?= h($icon) ?>"></use></svg></span>
      <span class="hs-more-text"><strong><?= h($label) ?></strong><small><?= h($hint) ?></small></span>
    </a>
  <?php endforeach; ?>
</div>
<script>
  (function () {
    var tb = document.getElementById('hsTheme');
    if (tb) tb.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-theme');
      var next = cur === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('chrome_todo_hub_theme_v1', next); } catch (e) {}
    });
  })();
  (function () {
    var btn = document.getElementById('hsMoreBtn'), panel = document.getElementById('hsMore');
    if (!btn || !panel) return;
    function close() { panel.hidden = true; btn.setAttribute('aria-expanded', 'false'); }
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = panel.hidden;
      panel.hidden = !open;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) { if (!panel.contains(e.target)) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    // Tasto «/» = cerca ovunque (se non stai scrivendo in un campo)
    document.addEventListener('keydown', function (e) {
      var t = e.target, typing = t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable);
      if (e.key === '/' && !typing && !e.metaKey && !e.ctrlKey && !e.altKey) { e.preventDefault(); location.href = 'search.php'; }
    });
  })();
</script>

<div class="hs-page">
  <?php if ($inMore): ?>
  <nav class="hs-tabs" aria-label="Sezioni">
    <?php foreach ($more as $key => [$href, $label]): ?>
      <a class="hs-tab<?= $key === $active ? ' is-active' : '' ?>" href="<?= h($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <?php if ($title !== ''): ?>
  <div class="hs-head">
    <div>
      <h1 class="hs-title"><?= h($title) ?></h1>
      <?php if ($subtitle !== ''): ?><p class="hs-sub"><?= h($subtitle) ?></p><?php endif; ?>
    </div>
    <?php if ($actions !== ''): ?><div class="hs-actions"><?= $actions ?></div><?php endif; ?>
  </div>
  <?php endif; ?>
  <main class="hs-main">
