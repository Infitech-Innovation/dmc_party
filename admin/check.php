<?php
header('Content-Type: text/plain; charset=utf-8');

require __DIR__ . '/env.php';
dmc_load_env();

echo "=== PATHS CHECK ===\n";
$path1 = dirname(__DIR__) . '/env';
$path2 = __DIR__ . '/.env';
echo "Looking for: $path1  => " . (is_readable($path1) ? "READABLE" : "NOT FOUND") . "\n";
echo "Looking for: $path2  => " . (is_readable($path2) ? "READABLE" : "NOT FOUND") . "\n\n";

echo "=== ENV VARIABLES LOADED ===\n";
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $k) {
    $val = env($k);
    if ($val === null) {
        echo "$k = [MISSING!]\n";
    } else {
        echo "$k = " . str_repeat('*', max(0, strlen($val)-3)) . substr($val, -3) . " (length: " . strlen($val) . ")\n";
    }
}