<?php
declare(strict_types=1);

// Programmazione in linguaggio naturale via Telegram.
// Il modello (Bedrock) capisce cosa vuoi; il bot ti mostra il riepilogo e programma solo dopo il tuo "sì".
// Il messaggio di conferma resta in attesa per 10 minuti.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/bedrock.php';
require_once __DIR__ . '/recurring.php';
require_once __DIR__ . '/llm_local.php';
require_once __DIR__ . '/favorites.php';
require_once __DIR__ . '/names.php';

const NL_PENDING_TTL = 600;

function nl_system_prompt(): string
{
    return 'Sei un assistente che programma messaggi. Ricevi un messaggio dell\'utente, la data e ora attuali (fuso Europe/Rome) e la rubrica. '
        . 'Rispondi SOLO con un oggetto JSON, senza testo prima o dopo, con questi campi: '
        . '{"azione":"programma|ricorrente|nessuna", "canale":"telegram|whatsapp", "destinatario":"nome esatto in rubrica oppure numero", '
        . '"testo":"il testo del messaggio", "quando":"YYYY-MM-DD HH:MM oppure vuoto", '
        . '"ricorrenza":{"tipo":"giornaliera|ogni_n_giorni|giorni_settimana","ogni_giorni":1,"giorni":[1..7 con lun=1],"ora":"HH:MM"}, '
        . '"domanda":"cosa chiedere se mancano dati, altrimenti vuoto"}. '
        . 'Usa "programma" per un invio singolo, "ricorrente" per invii ripetuti, "nessuna" se non è una richiesta di invio. '
        . 'Il canale è WhatsApp se non è indicato diversamente. Se manca il destinatario, il testo o l\'ora, compila "domanda". '
        . 'Non inventare destinatari: usa solo nomi presenti in rubrica.';
}

// Estrae il primo oggetto JSON dal testo del modello.
function nl_parse_json(string $text): ?array
{
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }
    $data = json_decode(substr($text, $start, $end - $start + 1), true);
    return is_array($data) ? $data : null;
}

// Risolve il destinatario nella rubrica. Ritorna ['channel','chat_id','name'] oppure un messaggio di errore.
function nl_resolve_recipient(PDO $pdo, string $query, string $channelHint): array
{
    $q = trim($query);
    if ($q === '') {
        return ['error' => 'A chi devo mandarlo?'];
    }
    // Un numero o un id diretto: va bene così, senza rubrica.
    if (preg_match('/^\+?[\d@.a-z-]{5,}$/i', $q) && preg_match('/\d{5,}/', $q)) {
        $channel = $channelHint === 'telegram' ? 'telegram' : 'whatsapp';
        $addr = $channel === 'whatsapp' && !str_contains($q, '@') ? preg_replace('/\D/', '', $q) . '@s.whatsapp.net' : $q;
        return ['channel' => $channel, 'chat_id' => $addr, 'name' => $q];
    }
    // Se hai appena scelto tra più candidati per questa stessa ricerca, vale la scelta.
    $force = json_decode(state_get('nl_force', ''), true);
    if (is_array($force) && (int)($force['exp'] ?? 0) > time() && ($force['q'] ?? '') === names_norm($q)) {
        state_set('nl_force', '');
        return ['channel' => $force['channel'], 'chat_id' => $force['address'], 'name' => $force['name']];
    }
    // Ricerca tollerante: accenti, emoji, refusi, nomi parziali e tutti i nomi del contatto.
    $r = names_resolve($q, $channelHint);
    if (isset($r['unique'])) {
        $c = $r['unique'];
        return ['channel' => $c['channel'], 'chat_id' => $c['address'], 'name' => $c['name']];
    }
    if (isset($r['candidates'])) {
        $opts = array_map(fn($c) => ['channel' => $c['channel'], 'address' => $c['address'], 'name' => $c['name']], array_slice($r['candidates'], 0, 5));
        state_set('as_pick', json_encode(['query' => $q, 'options' => $opts, 'text' => (string)($GLOBALS['nl_user_text'] ?? ''), 'exp' => time() + 300], JSON_UNESCAPED_UNICODE));
        $lines = ["Quale «{$q}» intendi?"];
        foreach ($r['candidates'] as $i => $c) {
            if ($i >= 5) break;
            $lines[] = ($i + 1) . ') ' . names_label($c);
        }
        $lines[] = 'Rispondi con il numero.';
        return ['error' => implode("\n", $lines)];
    }
    return ['error' => "Non trovo «{$q}» in rubrica. Prova con un altro nome (anche parziale) o col numero."];
}

// Interpreta il messaggio, prepara il riepilogo e lo mette in attesa di conferma.
function nl_handle(string $userText): string
{
    $GLOBALS['nl_user_text'] = $userText; // serve se bisogna chiederti quale contatto intendi
    $pdo = db();
    $region = (string)state_get('bedrock_region', 'eu-central-1');
    $model = (string)state_get('bedrock_model', '');
    if ($model === '') {
        return 'Bedrock non è configurato: scegli un modello in Impostazioni.';
    }

    $contacts = $pdo->query('SELECT name, channel FROM contacts ORDER BY name LIMIT 300')->fetchAll(PDO::FETCH_ASSOC);
    $ctx = "Ora: " . (new DateTimeImmutable('now', new DateTimeZone(RECURRING_TZ)))->format('Y-m-d H:i (l)') . "\n"
        . "Rubrica: " . json_encode($contacts, JSON_UNESCAPED_UNICODE) . "\n"
        . "Messaggio: " . $userText;

    // Prima il modello locale (gratis, nessun dato esce dal server). Se sbaglia formato, Bedrock.
    $p = null;
    $localRaw = llm_local_generate(nl_system_prompt(), $ctx, true, 400, 60);
    if ($localRaw !== null) {
        $p = nl_parse_json($localRaw);
    }
    if (!$p || !in_array((string)($p['azione'] ?? ''), ['programma', 'ricorrente', 'nessuna'], true)) {
        try {
            $raw = bedrock_chat($region, $model, nl_system_prompt(), $ctx, 1024);
        } catch (Throwable $e) {
            return 'Non riesco a interpretare il messaggio (' . $e->getMessage() . ').';
        }
        $p = nl_parse_json($raw);
    }
    if ($p === null) {
        return "Non ho capito. Prova così: «manda a Marco domani alle 9: ciao» oppure «ogni mercoledì alle 18 a Laura: riunione».";
    }
    $azione = (string)($p['azione'] ?? 'nessuna');
    // Il modello a volte classifica male un invio con orario: se c'è un verbo d'invio e un orario, è un comando.
    if ($azione === 'nessuna' && preg_match('/\b(invia|manda|scrivi|programma|ricorda)\b|messaggio/iu', $userText) && nl_time_from_text($userText) !== null) {
        $azione = 'programma';
        $p['azione'] = 'programma';
    }
    if ($azione === 'nessuna') {
        // Non è un comando: domanda semplice, risposta del modello locale.
        $answer = llm_local_answer($userText);
        return $answer ?? "Non è una richiesta di invio. Esempi: «manda a Marco domani alle 9: ciao», «ogni giorno alle 8 a Mamma: buongiorno».";
    }
    if (!empty($p['domanda'])) {
        return (string)$p['domanda'];
    }

    $res = nl_resolve_recipient($pdo, (string)($p['destinatario'] ?? ''), (string)($p['canale'] ?? ''));
    if (isset($res['error'])) {
        return $res['error'];
    }
    $text = trim((string)($p['testo'] ?? ''));
    if ($text === '') {
        return 'Qual è il testo del messaggio?';
    }

    $pending = [
        'azione' => $azione,
        'channel' => $res['channel'],
        'chat_id' => $res['chat_id'],
        'name' => $res['name'],
        'text' => $text,
        'expires' => time() + NL_PENDING_TTL,
    ];

    if ($azione === 'programma') {
        // L'orario lo calcola il codice, non il modello: «tra 10 minuti», «domani alle 9», «alle 18».
        $fromText = nl_time_from_text($userText);
        if ($fromText !== null) {
            $ts = $fromText['ts'];
            $text = nl_strip_time($text);
        } else {
            $when = trim((string)($p['quando'] ?? ''));
            try {
                $ts = (new DateTimeImmutable($when, new DateTimeZone(RECURRING_TZ)))->getTimestamp();
            } catch (Throwable) {
                // Nessun orario riconoscibile: era una domanda, non un invio.
                return llm_local_answer($userText) ?? 'Quando lo mando? Scrivi data e ora, es. «domani alle 9».';
            }
        }
        if ($ts <= time()) {
            return "L'orario è già passato. Quando lo mando?";
        }
        $pending['send_at'] = $ts;
        $riepilogo = 'Programmo su ' . ($res['channel'] === 'whatsapp' ? 'WhatsApp' : 'Telegram') . ' a ' . $res['name']
            . ' per il ' . date('d/m H:i', $ts) . ':' . "\n«" . $text . '»';
    } else {
        $rule = is_array($p['ricorrenza'] ?? null) ? $p['ricorrenza'] : [];
        $tipo = (string)($rule['tipo'] ?? '');
        $kind = ['giornaliera' => 'daily', 'ogni_n_giorni' => 'every', 'giorni_settimana' => 'weekdays'][$tipo] ?? '';
        $hhmm = (string)($rule['ora'] ?? '');
        if ($kind === '' || !preg_match('/^\d{1,2}:\d{2}$/', $hhmm)) {
            return 'Ricorrenza non chiara: quando e a che ora? Es. «ogni mercoledì alle 18».';
        }
        $hhmm = sprintf('%02d:%s', (int)explode(':', $hhmm)[0], explode(':', $hhmm)[1]);
        $pending['recurring'] = [
            'kind' => $kind,
            'every_days' => (int)($rule['ogni_giorni'] ?? 1),
            'weekdays' => (array)($rule['giorni'] ?? []),
            'time_of_day' => $hhmm,
        ];
        try {
            $probe = $pending['recurring'] + ['channel' => 'telegram', 'chat_id' => '0', 'text' => 'x'];
            recurring_add_validate($probe);
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }
        $riepilogo = 'Programmo un invio ricorrente su ' . ($res['channel'] === 'whatsapp' ? 'WhatsApp' : 'Telegram') . ' a ' . $res['name']
            . ' (' . recurring_describe(['kind' => $kind, 'every_days' => $pending['recurring']['every_days'], 'weekdays' => implode(',', array_map('intval', $pending['recurring']['weekdays'])), 'time_of_day' => $hhmm]) . '):'
            . "\n«" . $text . '»';
    }

    state_set('tg_pending', json_encode($pending, JSON_UNESCAPED_UNICODE));
    return $riepilogo . "\n\nRispondi «sì» per confermare o «no» per annullare.";
}

// Conferma o annullamento della richiesta in attesa.
function nl_confirm(string $answer): ?string
{
    $raw = (string)state_get('tg_pending', '');
    if ($raw === '') {
        return null;
    }
    $pending = json_decode($raw, true);
    state_set('tg_pending', '');
    if (!is_array($pending) || (int)($pending['expires'] ?? 0) < time()) {
        return 'La richiesta è scaduta: riscrivila.';
    }
    if (in_array($answer, ['no', 'annulla', 'annullo'], true)) {
        return 'Annullato.';
    }
    $pdo = db();
    if (($pending['azione'] ?? '') === 'programma') {
        $pdo->prepare('INSERT INTO outbox (channel, chat_id, text, send_at, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$pending['channel'], $pending['chat_id'], $pending['text'], (int)$pending['send_at'], time()]);
        return 'Fatto: programmato per il ' . date('d/m H:i', (int)$pending['send_at']) . '.';
    }
    $rec = $pending['recurring'];
    $id = recurring_add([
        'channel' => $pending['channel'],
        'chat_id' => $pending['chat_id'],
        'text' => $pending['text'],
        'kind' => $rec['kind'],
        'every_days' => $rec['every_days'],
        'weekdays' => $rec['weekdays'],
        'time_of_day' => $rec['time_of_day'],
    ]);
    return "Fatto: ricorrenza #$id attiva.";
}


// Orario da frasi semplici, calcolato in PHP (fuso Europe/Roma). Null se non c'è un orario riconoscibile.
function nl_time_from_text(string $s): ?array
{
    $tz = new DateTimeZone(RECURRING_TZ);
    $now = new DateTimeImmutable('now', $tz);
    $t = mb_strtolower($s);
    if (preg_match('/\btra\s+(\d{1,3})\s+minut[oi]\b/u', $t, $m)) {
        return ['ts' => time() + (int)$m[1] * 60, 'match' => $m[0]];
    }
    if (preg_match('/\btra\s+(\d{1,2})\s+or[ae]\b/u', $t, $m)) {
        return ['ts' => time() + (int)$m[1] * 3600, 'match' => $m[0]];
    }
    if (preg_match('/\b(domani|oggi)?\s*alle\s+(\d{1,2})(?::(\d{2}))?\b/u', $t, $m)) {
        $day = $m[1] ?? '';
        $hh = (int)$m[2];
        $mm = (int)($m[3] ?? 0);
        if ($hh > 23 || $mm > 59) {
            return null;
        }
        $date = $day === 'domani' ? $now->modify('+1 day') : $now;
        $at = new DateTimeImmutable($date->format('Y-m-d') . sprintf(' %02d:%02d', $hh, $mm), $tz);
        // Senza «domani» e con l'ora già passata, vale il giorno dopo.
        if ($day === '' && $at->getTimestamp() <= time()) {
            $at = $at->modify('+1 day');
        }
        return ['ts' => $at->getTimestamp(), 'match' => $m[0]];
    }
    return null;
}

// Toglie dal testo da inviare la frase dell'orario.
function nl_strip_time(string $text): string
{
    $clean = preg_replace('/\btra\s+\d{1,3}\s+(minut[oi]|or[ae])\b[,:]?\s*/iu', '', $text);
    $clean = preg_replace('/\b(domani|oggi)?\s*alle\s+\d{1,2}(:\d{2})?\b[,:]?\s*/iu', '', (string)$clean);
    $clean = trim((string)$clean);
    return $clean !== '' ? $clean : $text;
}

// Stesse regole di recurring_add, senza salvare (per controllare prima di chiedere conferma).
function recurring_add_validate(array $r): void
{
    if (!in_array($r['kind'], RECURRING_KINDS, true)) {
        throw new InvalidArgumentException('Tipo di ricorrenza non valido.');
    }
    if ($r['kind'] === 'weekdays') {
        $days = array_filter(array_map('intval', (array)$r['weekdays']), fn ($d) => $d >= 1 && $d <= 7);
        if (!$days) {
            throw new InvalidArgumentException('Quali giorni della settimana?');
        }
    }
    if ($r['kind'] === 'every' && ((int)$r['every_days'] < 1 || (int)$r['every_days'] > 365)) {
        throw new InvalidArgumentException('Ogni quanti giorni: da 1 a 365.');
    }
}
