<?php
// Menu superiore unico: su desktop è una barra in alto, su mobile diventa una barra in basso con icone.
// Richiede $title e $active.
$nav = [
    'home' => ['index.php', 'Home', 'ic-home'],
    'todo' => ['todo.php', 'Todo', 'ic-check'],
    'messages' => ['messages.php', 'Messaggi', 'ic-chat'],
    'chat' => ['chat_ai.php', 'Chat AI', 'ic-chat'],
    'mail' => ['mail.php', 'Posta', 'ic-list'],
    'scheduled' => ['scheduled.php', 'Programmati', 'ic-clock'],
    'contacts' => ['contacts.php', 'Contatti', 'ic-users'],
    'compose' => ['compose.php', 'Scrivi', 'ic-send'],
    'settings' => ['settings.php', 'Impostazioni', 'ic-settings'],
];
require __DIR__ . '/icons.php';
?>
<header class="hs-top">
  <a class="hs-brand" href="index.php">
    <span class="hs-logo" aria-hidden="true">H</span>
    <span>Home</span>
  </a>
  <nav class="hs-nav" aria-label="Menu principale">
    <?php foreach ($nav as $key => [$href, $label, $icon]): ?>
      <a class="hs-link<?= $key === $active ? ' is-active' : '' ?>" href="<?= h($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>>
        <svg class="hs-ic" aria-hidden="true"><use href="#<?= h($icon) ?>"></use></svg>
        <span><?= h($label) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <form class="hs-logout" method="post" action="actions.php">
    <input type="hidden" name="action" value="logout">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <button class="hs-iconbtn" type="submit" title="Esci" aria-label="Esci">
      <svg class="hs-ic" aria-hidden="true"><use href="#ic-logout"></use></svg>
    </button>
  </form>
</header>

<div class="hs-page">
  <?php if ($title !== ''): ?><h1 class="hs-title"><?= h($title) ?></h1><?php endif; ?>
  <main class="hs-main">
