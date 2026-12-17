<?php
declare(strict_types=1);

// Todo Hub: la lista dei task (app.css e todo.js originali, invariati).
require __DIR__ . '/../lib/web.php';
require_login();

include __DIR__ . '/partials/head_top.html';
?>
  <link rel="stylesheet" href="assets/app.css" />
</head>
<?php include __DIR__ . '/partials/todo_body.html'; ?>
<script src="assets/todo.js"></script>
</body>
</html>
