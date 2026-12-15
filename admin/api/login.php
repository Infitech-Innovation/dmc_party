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

$pdo = db();
$ip  = $_SERVER['REMOTE_ADDR'] ?? null;

function log_admin_attempt(PDO $pdo, string $username, ?int $adminId, ?string $ip, string $result): void
{
    try {
        $ua   = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $stmt = $pdo->prepare(
            'INSERT INTO admin_login_logs (username, admin_id, ip_address, user_agent, result)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$username, $adminId, $ip, $ua, $result]);
    } catch (Throwable $e) {
        error_log('DMC admin login log failed: ' . $e->getMessage());
    }
}

$stmt = $pdo->prepare(
    'SELECT id, username, full_name, role, password_hash, status,
            failed_attempts, locked_until, NOW() AS db_now
     FROM admins WHERE username = ? LIMIT 1'
);
$stmt->execute([$username]);
$admin = $stmt->fetch();

if (!$admin) {
    log_admin_attempt($pdo, $username, null, $ip, 'unknown_user');
    usleep(250000);
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid username or password.']);
    exit;
}

$adminId = (int) $admin['id'];

if ($admin['status'] !== 'active') {
    log_admin_attempt($pdo, $username, $adminId, $ip, 'suspended');
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Your admin account has been suspended.']);
    exit;
}

$locked = $admin['locked_until'] !== null && $admin['locked_until'] > $admin['db_now'];
if ($locked) {
    log_admin_attempt($pdo, $username, $adminId, $ip, 'locked');
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many failed attempts. Please try again in 15 minutes.']);
    exit;
}

if (!password_verify($password, $admin['password_hash'])) {
    $attempts = (int) $admin['failed_attempts'] + 1;

    if ($attempts >= 5) {
        $pdo->prepare(
            'UPDATE admins SET failed_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE)
             WHERE id = ?'
        )->execute([$adminId]);
    } else {
        $pdo->prepare('UPDATE admins SET failed_attempts = failed_attempts + 1 WHERE id = ?')
            ->execute([$adminId]);
    }

    log_admin_attempt($pdo, $username, $adminId, $ip, 'invalid_password');
    usleep(250000);
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid username or password.']);
    exit;
}

$pdo->prepare(
    'UPDATE admins
     SET failed_attempts = 0, locked_until = NULL,
         last_login_at = NOW(), last_login_ip = ?
     WHERE id = ?'
)->execute([$ip, $adminId]);

session_regenerate_id(true);
$_SESSION['dmc_admin']      = true;
$_SESSION['dmc_admin_id']   = $adminId;
$_SESSION['dmc_admin_user'] = $admin['username'];
$_SESSION['dmc_admin_name'] = $admin['full_name'];
$_SESSION['dmc_admin_role'] = $admin['role'];

log_admin_attempt($pdo, $username, $adminId, $ip, 'success');

echo json_encode([
    'ok'   => true,
    'user' => $admin['username'],
    'name' => $admin['full_name'],
    'role' => $admin['role'],
]);