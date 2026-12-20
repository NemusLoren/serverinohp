<?php
// Schermo del server: nascosto, a richiesta. «Mostra schermo» chiede uno screenshot e lo mostra; «Nascondi» lo richiude.
// Sta fuori dal widget di stato, che si ridisegna ogni 5 secondi.
?>
<article class="widget w-12" id="screenBox">
  <div class="widget-head">
    <h2 class="widget-title"><svg class="hs-ic" aria-hidden="true"><use href="#ic-monitor"></use></svg>Schermo del server</h2>
    <span style="display:flex;gap:8px;align-items:center">
      <span class="widget-sub" id="screenInfo"></span>
      <button type="button" class="btn btn-ghost btn-sm" data-screen-hide hidden>Nascondi</button>
      <button type="button" class="btn btn-primary btn-sm" data-screen-capture>Mostra schermo</button>
    </span>
  </div>
  <p id="screenMsg" class="muted" style="margin:0;font-size:12px" hidden></p>
  <div id="screenWrap" hidden style="border:1px solid var(--border-subtle);border-radius:12px;overflow:hidden;background:var(--bg-surface-2)">
    <img id="screenShot" alt="Schermo del server" style="width:100%;display:block;max-height:340px;object-fit:contain">
  </div>
</article>
