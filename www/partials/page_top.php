<?php
// Shell delle pagine messaggi: stessa sidebar e stesso main-area della Todo.
// Richiede $title, $active ('messages' | 'scheduled' | 'compose').
$navItems = [
    'todo' => ['index.php', 'Todo'],
    'messages' => ['messages.php', 'Messaggi'],
    'scheduled' => ['scheduled.php', 'Programmati'],
    'contacts' => ['contacts.php', 'Contatti'],
    'compose' => ['compose.php', 'Nuovo messaggio'],
    'whatsapp' => ['whatsapp.php', 'WhatsApp'],
];
?>
<div class="app-shell">
  <aside class="sidebar" aria-label="Navigazione">
    <div class="brand-header">
      <div class="brand">
        <div class="brand-logo" aria-hidden="true">✓</div>
        <div>
          <h1 class="brand-title">Home</h1>
          <p class="brand-sub">Todo • Messaggi</p>
        </div>
      </div>
      <button class="icon-btn" id="themeToggleBtn" title="Cambia tema Chiaro / Scuro" aria-label="Cambia tema" type="button">
        <svg class="ic" aria-hidden="true"><use href="#i-moon"></use></svg>
      </button>
    </div>

    <div class="lists-stack" style="margin-bottom:14px;display:grid;gap:6px">
      <?php foreach ($navItems as $key => [$href, $label]): ?>
        <a class="btn btn-ghost btn-sm<?= $key === $active ? ' has-active' : '' ?>" href="<?= h($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
      <?php endforeach; ?>
    </div>

    <div class="sidebar-footer">
      <form method="post" action="actions.php">
        <input type="hidden" name="action" value="logout">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
        <button class="btn btn-secondary btn-sm" type="submit">Esci</button>
      </form>
    </div>
  </aside>

  <main class="main-area">
    <header class="topbar">
      <div class="topbar-left">
        <h2 class="page-title"><?= h($title) ?></h2>
      </div>
    </header>
    <div class="page-body">
