<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if (!is_admin_logged_in()) {
    echo json_encode(['ok' => true, 'authenticated' => false]);
    exit;
}

try {
    $stmt = db()->prepare(
        'SELECT id, username, full_name, role, status FROM admins WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['dmc_admin_id']]);
    $row = $stmt->fetch();

    if (!$row || $row['status'] !== 'active') {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        echo json_encode(['ok' => true, 'authenticated' => false]);
        exit;
    }

    echo json_encode([
        'ok'            => true,
        'authenticated' => true,
        'user'          => $row['username'],
        'name'          => $row['full_name'],
        'role'          => $row['role'],
    ]);
} catch (Throwable $e) {
    error_log('DMC session check failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'authenticated' => false, 'error' => 'Session check failed']);
}