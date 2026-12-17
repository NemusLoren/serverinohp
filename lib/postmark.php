<?php
declare(strict_types=1);

// Invio email con Postmark (API). Il token sta in /etc/home-dashboard/env, mai nel repo.

require_once __DIR__ . '/env.php';

function postmark_configured(): bool
{
    return (env_get('POSTMARK_SERVER_TOKEN', '') ?? '') !== ''
        && (env_get('POSTMARK_FROM', '') ?? '') !== '';
}

// Invia un'email di testo. Lancia RuntimeException con il motivo se Postmark rifiuta.
function postmark_send(string $to, string $subject, string $text): string
{
    $token = (string)env_get('POSTMARK_SERVER_TOKEN', '');
    $from = (string)env_get('POSTMARK_FROM', '');
    if ($token === '' || $from === '') {
        throw new RuntimeException('Postmark non configurato: mancano POSTMARK_SERVER_TOKEN o POSTMARK_FROM.');
    }

    $ch = curl_init('https://api.postmarkapp.com/email');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'X-Postmark-Server-Token: ' . $token,
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'From' => $from,
            'To' => $to,
            'Subject' => $subject,
            'TextBody' => $text,
            'MessageStream' => 'outbound',
        ], JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException('Postmark non raggiungibile: ' . $err);
    }
    $body = json_decode((string)$raw, true) ?: [];
    if ($code !== 200 || ($body['ErrorCode'] ?? 0) !== 0) {
        throw new RuntimeException('Postmark ha rifiutato: ' . ($body['Message'] ?? ('HTTP ' . $code)));
    }
    return (string)($body['MessageID'] ?? '');
}
