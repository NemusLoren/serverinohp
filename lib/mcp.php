<?php
declare(strict_types=1);

// Client MCP (stdio) per mcp-for-thunderbird.
// Usato SOLO dal worker mail, che gira come utente leandro: il web (www-data) non lo chiama mai,
// perché il token di connessione sta nel profilo di leandro.

const MCP_BIN = '/usr/bin/mcp-for-thunderbird';

// Esegue un tool MCP e restituisce il risultato decodificato.
// Lancia RuntimeException con 'thunderbird_offline' se il processo non parte o non risponde.
function mcp_call(string $tool, array $args, int $timeout = 25): array
{
    $desc = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['file', '/dev/null', 'a'],
    ];
    $proc = @proc_open([MCP_BIN, 'connect'], $desc, $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('thunderbird_offline');
    }
    stream_set_blocking($pipes[1], false);

    $send = function (array $msg) use ($pipes): void {
        fwrite($pipes[0], json_encode($msg, JSON_UNESCAPED_UNICODE) . "\n");
        fflush($pipes[0]);
    };
    $send(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
        'protocolVersion' => '2025-06-18',
        'capabilities' => new stdClass(),
        'clientInfo' => ['name' => 'serverinohp', 'version' => '0.1'],
    ]]);
    $send(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
    $send(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => [
        'name' => $tool,
        'arguments' => (object)$args,
    ]]);

    $deadline = microtime(true) + $timeout;
    $buf = '';
    $response = null;
    while ($response === null && microtime(true) < $deadline) {
        $read = [$pipes[1]];
        $write = null;
        $except = null;
        if (stream_select($read, $write, $except, 1) === 0) {
            continue;
        }
        $chunk = fread($pipes[1], 65536);
        if ($chunk === false || $chunk === '') {
            if (feof($pipes[1])) {
                break;
            }
            continue;
        }
        $buf .= $chunk;
        while (($nl = strpos($buf, "\n")) !== false) {
            $line = trim(substr($buf, 0, $nl));
            $buf = substr($buf, $nl + 1);
            if ($line === '') {
                continue;
            }
            $m = json_decode($line, true);
            if (is_array($m) && ($m['id'] ?? null) === 2) {
                $response = $m;
                break;
            }
        }
    }

    fclose($pipes[0]);
    fclose($pipes[1]);
    proc_terminate($proc);
    proc_close($proc);

    if ($response === null) {
        throw new RuntimeException('thunderbird_offline: nessuna risposta (timeout)');
    }
    if (isset($response['error'])) {
        throw new RuntimeException('MCP: ' . ($response['error']['message'] ?? 'errore'));
    }

    // Il contenuto è di solito un testo JSON dentro result.content[].text
    $text = '';
    foreach ($response['result']['content'] ?? [] as $part) {
        $text .= $part['text'] ?? '';
    }
    $data = json_decode($text, true);
    return is_array($data) ? $data : ['raw' => $text];
}
