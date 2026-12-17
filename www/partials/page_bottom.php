  </main>
</div>
<?php
require_once __DIR__ . '/../../lib/version.php';
$v = app_version();
?>
<footer class="hs-foot" title="Commit di GitHub installato sul server">
  Versione <code><?= h($v['hash']) ?></code><?= $v['when'] ? ' · ' . h($v['when']) : '' ?>
</footer>
</body>
</html>
