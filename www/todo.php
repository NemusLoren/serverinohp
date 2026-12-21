<?php
declare(strict_types=1);

// Todo Hub: stesso aspetto di prima, dentro il menu comune della Home.
require __DIR__ . '/../lib/web.php';
require_login();

$tabTitle = 'Todo';
$title = ''; // il titolo è già nel menu in alto
$active = 'todo';

include __DIR__ . '/partials/head_top.html';
?>
  <meta name="csrf" content="<?= h(csrf()) ?>" />
  <link rel="stylesheet" href="<?= h(asset('assets/app.css')) ?>" />
  <link rel="stylesheet" href="<?= h(asset('assets/home.css')) ?>" />
</head>
<body class="todo-page">
<?php require __DIR__ . '/partials/page_top.php'; ?>
<div class="todo-embed">
<?php include __DIR__ . '/partials/todo_body.html'; ?>
</div>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
<script src="<?= h(asset('assets/todo.js')) ?>"></script>
</body>
</html>
