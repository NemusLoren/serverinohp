<?php
// Parti comuni di <head>: app installabile (manifest, icone), precaricamento delle pagine del menu, service worker.
?>
  <meta name="theme-color" content="#16a34a" />
  <link rel="manifest" href="manifest.webmanifest" />
  <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-title" content="Nemus" />
  <meta name="apple-mobile-web-app-status-bar-style" content="default" />
  <!-- Chrome/Edge: appena passi il mouse (o tocchi) su una voce del menu la pagina viene già caricata. Solo pagine in lettura. -->
  <script type="speculationrules">{"prefetch":[{"where":{"selector_matches":".hs-link, .hs-tab, .hs-more-item"},"eagerness":"moderate"}]}</script>
  <script>
    // Service worker: tiene in cache solo CSS, JavaScript e icone (mai le pagine). Serve una connessione protetta (HTTPS).
    if ('serviceWorker' in navigator && window.isSecureContext) {
      window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () {}); });
    }
  </script>
