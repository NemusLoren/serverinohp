<?php
// Testa HTML condivisa. Richiede $title impostato dal chiamante.
?>
<!DOCTYPE html>
<html lang="it">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= h($title) ?> — Home</title>
  <link rel="stylesheet" href="assets/dashboard.css" />
  <link rel="stylesheet" href="assets/messaging.css" />
</head>
<body>
