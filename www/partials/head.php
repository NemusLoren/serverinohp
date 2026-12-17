<?php
// Testa HTML condivisa. Richiede $title impostato dal chiamante.
?>
<!DOCTYPE html>
<html lang="it" data-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= h($title) ?> — Home</title>
  <link rel="stylesheet" href="assets/app.css" />
  <link rel="stylesheet" href="assets/home.css" />
  <link rel="stylesheet" href="assets/messaging.css" />
  <link rel="stylesheet" href="assets/todo-look.css" />
  <link rel="stylesheet" href="assets/chat.css" />
</head>
<body>
