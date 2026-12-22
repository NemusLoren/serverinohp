<?php
declare(strict_types=1);

// Sincronizzazione automatica del calendario da un link ICS pubblicato (Outlook: Impostazioni → Calendario →
// Calendari condivisi → Pubblica un calendario). L'indirizzo è un segreto: sta solo nel database del server
// (stato 'ics_sync_url'), non viene mai mostrato, scritto nei log né messo nel repository.

require_once __DIR__ . '/ics.php';

const ICS_SYNC_EVERY = 1800; // ogni 30 minuti

function ics_sync_normalize(string $url): string
{
    $url = trim($url);
    $url = preg_replace('/calendar\.html(\?.*)?$/i', 'calendar.ics', $url) ?? $url;
    if (!preg_match('#^https://#i', $url)) {
        throw new RuntimeException('L\'indirizzo deve iniziare con https://');
    }
    if (!ics_sync_host_ok($url)) {
        throw new RuntimeException('Per sicurezza accetto solo link pubblicati da Outlook (outlook.office365.com o outlook.live.com).');
    }
    return $url;
}

function ics_sync_host_ok(string $url): bool
{
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    return $host === 'outlook.office365.com' || $host === 'outlook.live.com' || (bool)preg_match('/\.(office365|outlook)\.com$/', $host);
}

function ics_sync_fetch(string $url): string
{
    for ($hop = 0; $hop < 4; $hop++) {
        $buf = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HEADER => false,
            CURLOPT_HTTPHEADER => ['Accept: text/calendar'],
            CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$buf) {
                $buf .= $chunk;
                return strlen($buf) > ICS_MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        $redirect = '';
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($c, $h) use (&$redirect) {
            if (stripos($h, 'location:') === 0) {
                $redirect = trim(substr($h, 9));
            }
            return strlen($h);
        });
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($code >= 300 && $code < 400 && $redirect !== '') {
            if (!preg_match('#^https://#i', $redirect) || !ics_sync_host_ok($redirect)) {
                throw new RuntimeException('Il link rimanda a un altro sito: non lo seguo.');
            }
            $url = $redirect;
            continue;
        }
        if ($ok === false || $code !== 200) {
            throw new RuntimeException($code === 404 || $code === 403 ? 'Link non valido o pubblicazione annullata (errore ' . $code . ').' : 'Calendario non raggiungibile' . ($code ? ' (errore ' . $code . ')' : '') . '.');
        }
        return $buf;
    }
    throw new RuntimeException('Troppi reindirizzamenti.');
}

// Esegue una sincronizzazione. Ritorna il riepilogo di ics_import; salva l'esito (mai l'indirizzo) in 'ics_sync_status'.
function ics_sync_run(): array
{
    $url = state_get('ics_sync_url', '');
    if ($url === '') {
        throw new RuntimeException('Nessun link configurato.');
    }
    try {
        $raw = ics_sync_fetch($url);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $r = ics_import($raw, 'sync');
        state_set('ics_sync_status', json_encode(['at' => time(), 'ok' => true, 'events' => $r['events'], 'msg' => '']));
        return $r;
    } catch (Throwable $e) {
        state_set('ics_sync_status', json_encode(['at' => time(), 'ok' => false, 'events' => 0, 'msg' => $e->getMessage()]));
        throw $e;
    }
}

function ics_sync_tick(): void
{
    if (state_get('ics_sync_url', '') === '') {
        return;
    }
    $st = json_decode(state_get('ics_sync_status', ''), true);
    if (is_array($st) && time() - (int)($st['at'] ?? 0) < ICS_SYNC_EVERY) {
        return;
    }
    try {
        ics_sync_run();
    } catch (Throwable $e) {
        error_log('sync calendario: ' . $e->getMessage());
    }
}
