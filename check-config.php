<?php

header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/env.php';

dmc_load_env();

echo "=== ENVIRONMENT DIAGNOSTIC ===\n\n";

foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $key) {
    $value = env($key);

    echo $key . ': ' .
        ($value === null ? 'NULL' :
        ($value === '' ? 'EMPTY STRING' : 'LOADED')) .
        PHP_EOL;
}

echo "\n=== CONFIGURATION TEST ===\n";

require_once __DIR__ . '/config.php';

echo "Configuration loaded successfully.\n";

echo "\n=== DATABASE TEST ===\n";

try {
    db();
    echo "Database connection successful.\n";
} catch (PDOException $e) {
    error_log('DMC database error: ' . $e->getMessage());
    echo "Database connection failed. Check PHP error log.\n";
}