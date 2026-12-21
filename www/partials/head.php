<?php
// Testa HTML condivisa. Richiede $title impostato dal chiamante (opzionale $tabTitle per la scheda).
?>
<!DOCTYPE html>
<html lang="it" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <?php
    // Titolo della scheda: nome della pagina (o $tabTitle), poi il nome del sito.
    $tabName = $tabTitle ?? ($title !== '' ? $title : 'Home');
  ?>
  <title><?= h($tabName) ?> · Nemus Home</title>
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%2316a34a'/%3E%3Ctext x='16' y='23' font-family='Arial,sans-serif' font-size='20' font-weight='700' text-anchor='middle' fill='white'%3EN%3C/text%3E%3C/svg%3E" />
<script>(function(){try{var t=localStorage.getItem('chrome_todo_hub_theme_v1');if(t!=='light'&&t!=='dark')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
<?php require __DIR__ . '/head_common.php'; ?>
  <link rel="stylesheet" href="<?= h(asset('assets/app.css')) ?>" />
  <link rel="stylesheet" href="<?= h(asset('assets/home.css')) ?>" />
  <link rel="stylesheet" href="<?= h(asset('assets/messaging.css')) ?>" />
  <link rel="stylesheet" href="<?= h(asset('assets/todo-look.css')) ?>" />
  <link rel="stylesheet" href="<?= h(asset('assets/chat.css')) ?>" />
</head>
<body>
