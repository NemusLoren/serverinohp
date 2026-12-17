<?php
// Shell comune delle pagine: menu laterale raggruppato e area contenuto.
// Richiede $title e $active.
$groups = [
    'Home' => [
        'home' => ['index.php', 'Dashboard'],
    ],
    'Comunicazione' => [
        'messages' => ['messages.php', 'Messaggi'],
        'scheduled' => ['scheduled.php', 'Programmati'],
        'compose' => ['compose.php', 'Nuovo messaggio'],
        'contacts' => ['contacts.php', 'Contatti'],
        'whatsapp' => ['whatsapp.php', 'WhatsApp'],
    ],
    'Strumenti' => [
        'todo' => ['todo.php', 'Todo'],
    ],
];
?>
<div class="app-shell">
  <aside class="sidebar" aria-label="Navigazione">
    <a class="brand" href="index.php">
      <span class="brand-mark" aria-hidden="true">H</span>
      <span class="brand-name">Home</span>
    </a>

    <?php foreach ($groups as $label => $items): ?>
      <p class="nav-label"><?= h($label) ?></p>
      <nav class="nav">
        <?php foreach ($items as $key => [$href, $text]): ?>
          <a class="nav-link<?= $key === $active ? ' is-active' : '' ?>" href="<?= h($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= h($text) ?></a>
        <?php endforeach; ?>
      </nav>
    <?php endforeach; ?>

    <form class="sidebar-foot" method="post" action="actions.php">
      <input type="hidden" name="action" value="logout">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <button class="nav-link nav-logout" type="submit">Esci</button>
    </form>
  </aside>

  <main class="main-area">
    <header class="topbar">
      <h1 class="page-title"><?= h($title) ?></h1>
    </header>
    <div class="page-body">
