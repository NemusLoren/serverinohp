<?php
declare(strict_types=1);

require __DIR__ . '/../lib/env.php';
require __DIR__ . '/../lib/web.php';
require __DIR__ . '/../lib/login_guard.php';

bootstrap_session();
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $st = login_guard_status($ip);
    if ($st['blocked']) {
        $flash = 'Troppi tentativi falliti: riprova tra ' . $st['retry_after'] . ' second' . ($st['retry_after'] === 1 ? 'o' : 'i') . '.';
    } else {
        $hash = env_get('ADMIN_PASSWORD_HASH', '') ?? '';
        if ($hash !== '' && password_verify((string)($_POST['password'] ?? ''), $hash)) {
            login_guard_reset($ip);
            session_regenerate_id(true);
            $_SESSION['auth'] = true;
            go('index.php');
        }
        $r = login_guard_fail($ip);
        $flash = $r['blocked']
            ? 'Troppi tentativi falliti: riprova tra ' . $r['retry_after'] . ' secondi.'
            : 'Password errata. Ti restano ' . ($r['max'] - $r['falliti']) . ' tentativi.';
    }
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
