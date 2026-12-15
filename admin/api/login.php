<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$in       = read_json_body();
$username = trim((string) ($in['username'] ?? ''));
$password = (string) ($in['password'] ?? '');

if ($username === '' || $password === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please enter both username and password.']);
    exit;
}

$validUser = hash_equals((string) ADMIN_USER, $username);

$validPass = false;
$hash = trim((string) ADMIN_PASSWORD_HASH);
if ($hash !== '' && strpos($hash, 'CHANGE-ME') === false) {
    $validPass = password_verify($password, $hash);
} elseif (env('ADMIN_PASSWORD')) {
    $validPass = hash_equals((string) env('ADMIN_PASSWORD'), $password);
}

if (!$validUser || !$validPass) {
    usleep(250000);
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid username or password.']);
    exit;
}

session_regenerate_id(true);
$_SESSION['dmc_admin']      = true;
$_SESSION['dmc_admin_user'] = ADMIN_USER;

echo json_encode(['ok' => true, 'user' => ADMIN_USER]);