<?php
declare(strict_types=1);

// La gestione WhatsApp (stato e QR) è in Impostazioni.
require __DIR__ . '/../lib/web.php';
require_login();
go('settings.php#whatsapp');
