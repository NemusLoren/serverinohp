<?php
declare(strict_types=1);

// Controllo mail inviate senza risposta.
// Cerca le mail inviate (cartella e dominio da state), guarda la conversazione e,
// in modalità "apply", sposta quelle senza risposta nella cartella indicata.
// Modalità "dry" (default): elenca soltanto.

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mcp.php';

function followup_run(bool $apply): array
{
    $domain = strtolower(state_get('followup_domain', '@pesi.it'));
    $folder = state_get('followup_folder', '/Posta in uscita/Non risposte');
    $sentFolder = state_get('followup_sent_folder', '/Posta inviata');
    $minAge = max(1, (int)state_get('followup_min_age_h', '48')) * 3600;
    $lookback = max(3, (int)state_get('followup_lookback_days', '7')) * 86400;

    // Il mio indirizzo, letto dall'account invece di scriverlo nel codice.
    $accounts = mcp_call('mail_accounts', []);
    $me = '';
    foreach ($accounts['accounts'] ?? [] as $a) {
        if (($a['id'] ?? '') === 'account1') {
            $me = strtolower((string)($a['address'] ?? ''));
        }
    }
    if ($me === '') {
        throw new RuntimeException('Account posta non trovato.');
    }

    $args = ['account' => 'account1', 'from_me' => true, 'to' => $domain, 'limit' => 50];
    if ($sentFolder !== '') {
        $args['folder'] = $sentFolder;
    }
    $sent = mcp_call('mail_search', $args)['messages'] ?? [];

    $candidates = [];
    $tooRecent = 0;
    $tooOld = 0;
    $replied = 0;
    foreach ($sent as $m) {
        $sentAt = strtotime((string)($m['date'] ?? ''));
        if ($sentAt === false) {
            continue;
        }
        if ($sentAt > time() - $minAge) {
            $tooRecent++;
            continue; // troppo recente: aspetto le 48 ore
        }
        if ($sentAt < time() - $lookback) {
            $tooOld++;
            continue; // fuori dalla finestra di pochi giorni
        }
        $thread = mcp_call('mail_thread', ['account' => 'account1', 'id' => $m['id']])['messages'] ?? [];
        $answered = false;
        foreach ($thread as $t) {
            $from = strtolower((string)($t['from']['address'] ?? ''));
            $when = strtotime((string)($t['date'] ?? ''));
            if ($from !== '' && $from !== $me && $when !== false && $when > $sentAt) {
                $answered = true;
                break;
            }
        }
        if ($answered) {
            $replied++;
            continue;
        }
        $candidates[] = ['id' => $m['id'], 'subject' => mb_substr((string)($m['subject'] ?? ''), 0, 120), 'date' => $m['date'] ?? ''];
    }

    $moved = 0;
    if ($apply && $candidates) {
        $ids = array_slice(array_column($candidates, 'id'), 0, 20);
        mcp_call('mail_move', ['account' => 'account1', 'ids' => $ids, 'folder' => $folder]);
        $moved = count($ids);
    }

    return [
        'mode' => $apply ? 'apply' : 'dry',
        'at' => time(),
        'searched' => count($sent),
        'too_recent' => $tooRecent,
        'too_old' => $tooOld,
        'answered' => $replied,
        'candidates' => $candidates,
        'moved' => $moved,
        'folder' => $folder,
    ];
}
