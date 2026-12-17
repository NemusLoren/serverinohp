<?php
declare(strict_types=1);

// Home = Todo Hub, con il menu verso messaggi e WhatsApp.
require __DIR__ . '/../lib/web.php';
require_login();

include __DIR__ . '/partials/head_top.html';
?>
  <link rel="stylesheet" href="assets/app.css" />
  <link rel="stylesheet" href="assets/messaging.css" />
  <link rel="stylesheet" href="assets/liquid.css" />
</head>
<?php include __DIR__ . '/partials/todo_body.html'; ?>
<script src="assets/todo.js"></script>
</body>
</html>
