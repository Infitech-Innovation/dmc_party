<?php
declare(strict_types=1);

// require __DIR__ . '/env.php';
require_once __DIR__ . '/env.php';
dmc_load_env();

// Fail loudly if any required variable is missing
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $required) {
    if (env($required) === null) {
        error_log("DMC config: missing env var $required");
        http_response_code(500);
        exit('Configuration error — contact the administrator.');
    }
}

define('DB_HOST', (string) env('DB_HOST'));
define('DB_NAME', (string) env('DB_NAME'));
define('DB_USER', (string) env('DB_USER'));
define('DB_PASS', (string) env('DB_PASS'));

define('ADMIN_USER',          (string) env('ADMIN_USER', 'admin'));
define('ADMIN_PASSWORD_HASH', (string) env('ADMIN_PASSWORD_HASH', ''));

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

function json_out(int $code, array $data): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data);
    exit;
}