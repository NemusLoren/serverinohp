<?php
declare(strict_types=1);

require __DIR__ . '/../lib/env.php';
require __DIR__ . '/../lib/web.php';

bootstrap_session();
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hash = env_get('ADMIN_PASSWORD_HASH', '') ?? '';
    if ($hash !== '' && password_verify((string)($_POST['password'] ?? ''), $hash)) {
        session_regenerate_id(true);
        $_SESSION['auth'] = true;
        go('index.php');
    }
    $flash = 'Password errata.';
}

$title = 'Accesso';
require __DIR__ . '/partials/head.php';
?>
<div class="login-wrap">
  <form class="quick-add-card login-card" method="post" action="login.php">
    <div class="hs-brand"><span class="hs-logo" aria-hidden="true">N</span><h1 class="brand-title">Nemus Home</h1></div>
    <input class="input" type="password" name="password" placeholder="Password" required autofocus>
    <?php if ($flash): ?><p class="flash-err"><?= h($flash) ?></p><?php endif; ?>
    <button class="btn btn-primary" type="submit">Entra</button>
  </form>
</div>
</body>
</html>
