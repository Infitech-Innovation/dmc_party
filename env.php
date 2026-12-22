<?php
declare(strict_types=1);

/**
 * Minimal .env loader — no Composer required.
 * Search order:
 *   1. DMC_ENV_PATH environment variable (if set)
 *   2. ../.env   (one level above the web root — Layout 1)
 *   3. ./.env    (same folder as this file — Layout 2)
 */
function dmc_load_env(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }

    $candidates = array_filter([
        getenv('DMC_ENV_PATH') ?: null,
        dirname(__DIR__) . '/.env',
        __DIR__ . '/.env',
    ]);

    $path = null;
    foreach ($candidates as $candidate) {
        if (is_string($candidate) && is_readable($candidate)) {
            $path = $candidate;
            break;
        }
    }

    if ($path === null) {
        error_log('DMC: .env file not found. Tried: ' . implode(', ', $candidates));
        http_response_code(500);
        exit('Configuration error — contact the administrator.');
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        error_log("DMC: cannot read $path");
        http_response_code(500);
        exit('Configuration error — contact the administrator.');
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $eq = strpos($line, '=');
        if ($eq === false) {
            continue;
        }
        $key = trim(substr($line, 0, $eq));
        $value = trim(substr($line, $eq + 1));

        if ($key === '') {
            continue;
        }

        // Strip matching outer quotes
        $len = strlen($value);
        if ($len >= 2) {
            $first = $value[0];
            $last = $value[$len - 1];
            if (($first === '"' && $last === '"') ||
                ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }

        // Never override variables already set by the real environment
        if (getenv($key) !== false) {
            continue;
        }

        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv("$key=$value");
    }

    $loaded = true;

    if (filter_var($_ENV['APP_DEBUG'] ?? 'false', FILTER_VALIDATE_BOOL)) {
        ini_set('display_errors', '1');
        error_reporting(E_ALL);
    }
}

/**
 * Read a value from the loaded environment.
 */
// dev less strict
// function env(string $key, ?string $default = null): ?string
// {
//     $value = getenv($key);

//     if ($value !== false) {
//         return $value;
//     }

//     if (array_key_exists($key, $_ENV)) {
//         return (string) $_ENV[$key];
//     }

//     return $default;
// }

// prod strict

function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);

    if ($value !== false) {
        return $value;
    }

    if (array_key_exists($key, $_ENV)) {
        return (string) $_ENV[$key];
    }

    if (array_key_exists($key, $_SERVER)) {
        return (string) $_SERVER[$key];
    }

    return $default;
}

// function env(string $key, ?string $default = null): ?string
// {
//     $value = getenv($key);
//     if ($value !== false && $value !== '') {
//         return $value;
//     }
//     if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
//         return (string) $_ENV[$key];
//     }
//     return $default;
// }