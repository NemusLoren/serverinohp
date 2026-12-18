<?php
declare(strict_types=1);

// Aiuto alle risposte: lista delle email da rispondere, bozza con il modello locale,
// apertura della risposta in Thunderbird. Non invia mai nulla: la finestra resta aperta per la tua revisione.
// Il corpo della mail viene letto solo per generare la bozza e non viene salvato.

require_once __DIR__ . '/mcp.php';
require_once __DIR__ . '/llm_local.php';

const REPLY_MIN_AGE_DAYS = 2;   // una mail è "da rispondere" dopo 2 giorni senza risposta
const REPLY_MAX_CHECK = 30;     // quante mail controllare in una volta (ogni controllo è una chiamata a Thunderbird)

// Le mail ricevute in INBOX alle quali non hai ancora risposto. Ritorna solo intestazioni.
function reply_queue_run(int $days): array
{
    $days = max(3, min(30, $days));
    $accounts = mcp_call('mail_accounts', []);
    $me = '';
    foreach ($accounts['accounts'] ?? [] as $a) {
        if (($a['id'] ?? '') === 'account1') {
            $me = strtolower((string)($a['address'] ?? ''));
        }
    }
    if ($me === '') {
        throw new RuntimeException('Account principale non trovato in Thunderbird.');
    }

    $since = date('Y-m-d', time() - $days * 86400);
    $found = mcp_call('mail_search', ['account' => 'account1', 'folder' => '/INBOX', 'since' => $since, 'limit' => REPLY_MAX_CHECK]);
    $messages = $found['messages'] ?? [];

    $candidates = [];
    $tooRecent = 0;
    $answered = 0;
    foreach ($messages as $m) {
        $from = strtolower((string)($m['from']['address'] ?? ''));
        if ($from === $me) {
            continue; // mail inviate da me: non sono da rispondere
        }
        $ts = strtotime((string)($m['date'] ?? '')) ?: 0;
        if ($ts === 0 || time() - $ts < REPLY_MIN_AGE_DAYS * 86400) {
            $tooRecent++;
            continue;
        }
        $thread = mcp_call('mail_thread', ['account' => 'account1', 'id' => $m['id']])['messages'] ?? [];
        $replied = false;
        foreach ($thread as $t) {
            $tAddr = strtolower((string)($t['from']['address'] ?? ''));
            if ($tAddr === $me && (strtotime((string)($t['date'] ?? '')) ?: 0) > $ts) {
                $replied = true;
                break;
            }
        }
        if ($replied) {
            $answered++;
            continue;
        }
        $candidates[] = [
            'id' => $m['id'],
            'from' => ['name' => $m['from']['name'] ?? '', 'address' => $from],
            'subject' => (string)($m['subject'] ?? ''),
            'date' => (string)($m['date'] ?? ''),
            'read' => (bool)($m['read'] ?? false),
        ];
    }

    return [
        'at' => time(),
        'days' => $days,
        'checked' => count($messages),
        'too_recent' => $tooRecent,
        'answered' => $answered,
        'candidates' => $candidates,
        'truncated' => (bool)($found['truncated'] ?? false),
    ];
}

// Bozza di risposta generata dal modello locale. Ritorna solo il testo della bozza.
function reply_draft_run(string $id): array
{
    $mail = mcp_call('mail_read', ['account' => 'account1', 'id' => $id, 'max_chars' => 3000]);
    $headers = $mail['headers'] ?? [];
    $body = trim((string)($mail['text'] ?? ''));
    if ($body === '') {
        throw new RuntimeException('Il messaggio non ha testo da cui preparare una bozza.');
    }
    $system = 'Scrivi una bozza di risposta email in italiano, cordiale e breve (massimo sei righe). '
        . 'Non scrivere oggetto né firma. Usa solo le informazioni presenti nel messaggio: non inventare date, impegni o cifre. '
        . 'Se il messaggio chiede qualcosa che non puoi sapere, rispondi in modo generico e lascia spazio tra parentesi quadre.';
    $user = "Da: " . (string)($headers['from'] ?? '') . "\nOggetto: " . (string)($headers['subject'] ?? '') . "\n\nMessaggio:\n" . $body;
    $draft = llm_local_generate($system, $user, false, 400, 90);
    if ($draft === null) {
        throw new RuntimeException('Il modello locale non ha generato la bozza.');
    }
    // Il corpo non viene restituito né salvato: solo la bozza.
    return ['draft' => $draft];
}

// Apre la finestra di risposta in Thunderbird con il testo dato. Non invia.
function reply_open_run(string $id, string $body): array
{
    return mcp_call('mail_compose', ['account' => 'account1', 'id' => $id, 'kind' => 'reply', 'body' => $body]);
}
