<?php
declare(strict_types=1);

/**
 * Load key=value pairs from a .env file into an associative array.
 */
function load_env(string $envPath): array
{
    $vars = [];
    if (!is_file($envPath) || !is_readable($envPath)) {
        return $vars;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return $vars;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $pos));
        $val = trim(substr($trimmed, $pos + 1));

        if (
            strlen($val) >= 2 &&
            (($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
             ($val[0] === "'" && $val[strlen($val) - 1] === "'"))
        ) {
            $val = substr($val, 1, -1);
        }

        if ($key !== '') {
            $vars[$key] = $val;
        }
    }

    return $vars;
}

function env_str(array $env, string $key, string $default = ''): string
{
    return isset($env[$key]) && $env[$key] !== '' ? (string) $env[$key] : $default;
}

function env_float(array $env, string $key, float $default = 0.0): float
{
    return isset($env[$key]) && is_numeric($env[$key]) ? (float) $env[$key] : $default;
}

function env_int(array $env, string $key, int $default = 0): int
{
    return isset($env[$key]) && is_numeric($env[$key]) ? (int) $env[$key] : $default;
}

function env_bool(array $env, string $key, bool $default = false): bool
{
    if (!isset($env[$key]) || $env[$key] === '') {
        return $default;
    }
    return in_array(strtolower((string) $env[$key]), ['1', 'true', 'yes', 'on'], true);
}
