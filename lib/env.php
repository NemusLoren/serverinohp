<?php
declare(strict_types=1);

// Legge /etc/home-dashboard/env (KEY=valore, una per riga). Il file sta fuori dal repo.
function load_env(string $path = ''): array
{
    // Percorso predefinito del file di configurazione; HOME_ENV_FILE serve solo per le prove in locale.
    if ($path === '') {
        $path = (string)(getenv('HOME_ENV_FILE') ?: '/etc/home-dashboard/env');
    }
    static $env = null;
    if ($env !== null) {
        return $env;
    }
    $env = [];
    if (is_readable($path)) {
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $env[trim($k)] = trim($v);
        }
    }
    return $env;
}

function env_get(string $key, ?string $default = null): ?string
{
    return load_env()[$key] ?? $default;
}
