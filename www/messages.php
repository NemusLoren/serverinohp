<?php
declare(strict_types=1);

// Messaggi come chat: conversazioni a sinistra, thread con storico e invio a destra.
require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/web.php';
require_login();

$title = 'Messaggi';
$active = 'messages';
$subtitle = 'Conversazioni Telegram e WhatsApp';
$actions = '<a class="btn btn-primary" href="compose.php">Nuovo messaggio</a>';
$pdo = db();

// Elenco conversazioni: una per canale + indirizzo, con ultimo messaggio.
$convs = $pdo->query(
    "SELECT m.channel, m.chat_id, MAX(m.ts) AS last_ts,
        (SELECT text FROM messages x WHERE x.channel = m.channel AND x.chat_id = m.chat_id ORDER BY ts DESC, id DESC LIMIT 1) AS last_text,
        (SELECT direction FROM messages x WHERE x.channel = m.channel AND x.chat_id = m.chat_id ORDER BY ts DESC, id DESC LIMIT 1) AS last_dir,
        (SELECT sender FROM messages x WHERE x.channel = m.channel AND x.chat_id = m.chat_id AND direction = 'in' AND sender IS NOT NULL ORDER BY ts DESC LIMIT 1) AS sender,
        (SELECT CASE WHEN c.wa_name <> '' AND (c.name = c.push_name OR c.name = c.address) THEN c.wa_name ELSE c.name END FROM contacts c WHERE c.channel = m.channel AND c.address = m.chat_id) AS contact
     FROM messages m GROUP BY m.channel, m.chat_id ORDER BY last_ts DESC LIMIT 100"
)->fetchAll();

// Conversazione selezionata: ?chat=canale|indirizzo (la prima se manca).
$sel = (string)($_GET['chat'] ?? '');
if ($sel === '' && $convs) {
    $sel = $convs[0]['channel'] . '|' . $convs[0]['chat_id'];
}
[$selChannel, $selChat] = array_pad(explode('|', $sel, 2), 2, '');
$selChannel = $selChannel === 'whatsapp' ? 'whatsapp' : 'telegram';

$selInfo = null;
foreach ($convs as $c) {
    if ($c['channel'] === $selChannel && $c['chat_id'] === $selChat) {
        $selInfo = $c;
        break;
    }
}

// Nome da mostrare: contatto in rubrica, altrimenti chi scrive, altrimenti l'indirizzo.
function conv_name(array $c): string
{
    return (string)($c['contact'] ?: ($c['sender'] ?: $c['chat_id']));
}
function initials(string $name): string
{
    $name = trim($name);
    return $name === '' ? '?' : mb_strtoupper(mb_substr($name, 0, 1));
}

// Il nome di chi scrive si mostra solo nei gruppi (Telegram: id negativo; WhatsApp: @g.us).
$isGroup = str_starts_with($selChat, '-') || str_ends_with($selChat, '@g.us');

$thread = [];
$pending = [];
if ($selChat !== '') {
    $st = $pdo->prepare('SELECT direction, sender, text, ts FROM messages WHERE channel = ? AND chat_id = ? ORDER BY ts ASC, id ASC LIMIT 300');
    $st->execute([$selChannel, $selChat]);
    $thread = $st->fetchAll();

    $st = $pdo->prepare("SELECT text, send_at, status, error FROM outbox WHERE channel = ? AND chat_id = ? AND status IN ('pending', 'error') ORDER BY send_at ASC");
    $st->execute([$selChannel, $selChat]);
    $pending = $st->fetchAll();
}

$emoji = ['😀', '😂', '😍', '🥰', '😎', '🤔', '😢', '😡', '👍', '👎', '👏', '🙏', '🔥', '❤️', '🎉', '✅', '❌', '👀', '🤝', '😅'];

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/page_top.php';
?>
<?php if (!$convs): ?>
  <section class="widget">
    <p class="empty">Nessuna conversazione ancora. Appena qualcuno ti scrive su Telegram o WhatsApp, compare qui.</p>
  </section>
<?php else: ?>
<div class="chat">
  <aside class="chat-list" aria-label="Conversazioni">
    <div class="chat-list-head">Chat <a class="widget-sub" href="messages.php">Aggiorna</a></div>
    <?php foreach ($convs as $c):
        $name = conv_name($c);
        $isActive = $c['channel'] === $selChannel && $c['chat_id'] === $selChat;
        $snip = (string)($c['last_text'] ?? '');
        if (($c['last_dir'] ?? '') === 'out') {
            $snip = 'Tu: ' . $snip;
        }
    ?>
    <a class="conv<?= $isActive ? ' is-active' : '' ?>" href="messages.php?chat=<?= urlencode($c['channel'] . '|' . $c['chat_id']) ?>">
      <span class="avatar<?= $c['channel'] === 'whatsapp' ? ' wa' : '' ?>"><?= h(initials($name)) ?></span>
      <span class="conv-main">
        <span class="conv-name"><?= h($name) ?></span>
        <span class="conv-snip"><?= h($snip) ?></span>
      </span>
      <span class="conv-time"><?= h(date('H:i', (int)$c['last_ts'])) ?></span>
    </a>
    <?php endforeach; ?>
  </aside>

  <section class="chat-main">
    <?php
    $headName = $selInfo ? conv_name($selInfo) : $selChat;
    ?>
    <?php
    $inContacts = false;
    if ($selChat !== '') {
        $stc = $pdo->prepare('SELECT 1 FROM contacts WHERE channel = ? AND address = ? LIMIT 1');
        $stc->execute([$selChannel, $selChat]);
        $inContacts = (bool)$stc->fetchColumn();
    }
    $chatBack = 'messages.php?chat=' . urlencode($selChannel . '|' . $selChat);
    ?>
    <header class="chat-head">
      <span class="avatar<?= $selChannel === 'whatsapp' ? ' wa' : '' ?>"><?= h(initials($headName)) ?></span>
      <div>
        <div class="who"><?= h($headName) ?></div>
        <div class="sub"><?= $selChannel === 'whatsapp' ? 'WhatsApp' : 'Telegram' ?> · <?= h($selChat) ?></div>
      </div>
      <?php if ($selChat !== '' && !$inContacts): ?>
        <form method="post" action="actions.php" style="margin-left:auto">
          <input type="hidden" name="action" value="contact_add">
          <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
          <input type="hidden" name="name" value="<?= h($headName) ?>">
          <input type="hidden" name="channel" value="<?= h($selChannel) ?>">
          <input type="hidden" name="address" value="<?= h($selChat) ?>">
          <input type="hidden" name="back" value="<?= h($chatBack) ?>">
          <button class="btn btn-sm" type="submit">+ Salva in rubrica</button>
        </form>
      <?php endif; ?>
    </header>

    <div class="chat-thread" id="thread">
      <?php if (!$thread && !$pending): ?>
        <p class="empty-thread">Nessun messaggio in questa chat.</p>
      <?php endif; ?>
      <?php
      $lastDay = '';
      foreach ($thread as $m):
        $day = date('d/m/Y', (int)$m['ts']);
        if ($day !== $lastDay): $lastDay = $day; ?>
          <div class="day"><?= h($day === date('d/m/Y') ? 'Oggi' : $day) ?></div>
        <?php endif; ?>
        <div class="bubble <?= $m['direction'] === 'out' ? 'out' : 'in' ?>">
          <?php if ($isGroup && $m['direction'] === 'in' && !empty($m['sender'])): ?>
            <div class="bubble-sender"><?= h($m['sender']) ?></div>
          <?php endif; ?>
          <div class="bubble-text"><?= h($m['text']) ?></div>
          <div class="bubble-meta"><?= h(date('H:i', (int)$m['ts'])) ?><?= $m['direction'] === 'out' ? ' ✓' : '' ?></div>
        </div>
      <?php endforeach; ?>

      <?php foreach ($pending as $p): ?>
        <div class="bubble out <?= $p['status'] === 'error' ? 'error' : 'pending' ?>">
          <div class="bubble-text"><?= h($p['text']) ?></div>
          <div class="bubble-meta"><?= $p['status'] === 'error' ? 'errore: ' . h($p['error']) : ((int)$p['send_at'] > time() ? 'programmato per ' . h(date('d/m H:i', (int)$p['send_at'])) : 'in invio…') ?></div>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($selChat !== ''): ?>
    <form class="chat-compose" method="post" action="actions.php">
      <input type="hidden" name="action" value="queue">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
      <input type="hidden" name="channel" value="<?= h($selChannel) ?>">
      <input type="hidden" name="recipient" value="<?= h($selChat) ?>">
      <input type="hidden" name="back" value="<?= h('messages.php?chat=' . urlencode($selChannel . '|' . $selChat)) ?>">
      <div class="emoji-bar" aria-label="Emoji">
        <?php foreach ($emoji as $e): ?>
          <button type="button" class="emoji-btn" data-emoji="<?= h($e) ?>"><?= $e ?></button>
        <?php endforeach; ?>
      </div>
      <div class="compose-row">
        <textarea id="msg-text" class="textarea" name="text" rows="1" maxlength="4000" required placeholder="Scrivi un messaggio"></textarea>
        <div class="sched" id="msgSched">
          <button class="btn btn-ghost btn-sm" type="button" id="schedToggle" title="Programma l'invio">🗓 Programma</button>
          <div class="sched-box" id="schedBox" hidden>
            <div class="sched-chips">
              <button type="button" class="chip" data-when="tomorrow" data-time="09:00">Domani 9:00</button>
              <button type="button" class="chip" data-when="tomorrow" data-time="18:00">Domani 18:00</button>
              <button type="button" class="chip" data-when="dayafter" data-time="09:00">Dopodomani 9:00</button>
              <button type="button" class="chip" data-when="monday" data-time="09:00">Lunedì 9:00</button>
            </div>
            <div class="sched-fields">
              <input type="date" id="schedDate" class="input" aria-label="Data d'invio">
              <input type="time" id="schedTime" class="input" value="09:00" aria-label="Ora d'invio">
              <button type="button" class="btn btn-ghost btn-sm" id="schedClear">Annulla programmazione</button>
            </div>
          </div>
          <input type="hidden" name="send_at" id="msgWhen" value="">
        </div>
        <button class="btn btn-primary" type="submit" id="msg-send">Invia</button>
      </div>
    </form>
    <script>
      (function () {
        // Calendario per l'invio programmato: data, ora e scorciatoie.
        const pad = (n) => String(n).padStart(2, '0');
        const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
        const sched = {
          toggle: document.getElementById('schedToggle'),
          box: document.getElementById('schedBox'),
          date: document.getElementById('schedDate'),
          time: document.getElementById('schedTime'),
          when: document.getElementById('msgWhen'),
          send: document.getElementById('msg-send'),
        };
        const today = new Date();
        sched.date.min = iso(today);
        function refreshSched() {
          sched.when.value = sched.date.value ? sched.date.value + 'T' + (sched.time.value || '09:00') : '';
          sched.send.textContent = sched.when.value ? 'Programma' : 'Invia';
          sched.toggle.textContent = sched.when.value ? '🗓 ' + sched.date.value.split('-').reverse().join('/') + ' ' + sched.time.value : '🗓 Programma';
        }
        function setDay(offset, time) {
          const d = new Date(today);
          d.setDate(d.getDate() + offset);
          sched.date.value = iso(d);
          sched.time.value = time;
          refreshSched();
        }
        sched.toggle.addEventListener('click', () => { sched.box.hidden = !sched.box.hidden; });
        sched.date.addEventListener('change', refreshSched);
        sched.time.addEventListener('change', refreshSched);
        document.querySelectorAll('.chip').forEach((c) => c.addEventListener('click', () => {
          const w = c.dataset.when;
          if (w === 'tomorrow') setDay(1, c.dataset.time);
          else if (w === 'dayafter') setDay(2, c.dataset.time);
          else { const d = new Date(today); d.setDate(d.getDate() + ((8 - d.getDay()) % 7 || 7)); sched.date.value = iso(d); sched.time.value = c.dataset.time; refreshSched(); }
        }));
        document.getElementById('schedClear').addEventListener('click', () => {
          sched.date.value = ''; sched.time.value = '09:00'; refreshSched(); sched.box.hidden = true;
        });
        const box = document.getElementById('msg-text');
        document.querySelectorAll('.emoji-btn').forEach((b) => {
          b.addEventListener('click', () => {
            const start = box.selectionStart ?? box.value.length;
            const end = box.selectionEnd ?? box.value.length;
            box.value = box.value.slice(0, start) + b.dataset.emoji + box.value.slice(end);
            box.focus();
            box.selectionStart = box.selectionEnd = start + b.dataset.emoji.length;
          });
        });
        box.addEventListener('keydown', (e) => {
          if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); box.form.requestSubmit(); }
        });
        const thread = document.getElementById('thread');
        thread.scrollTop = thread.scrollHeight;
      })();
    </script>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>
<?php require __DIR__ . '/partials/page_bottom.php'; ?>
