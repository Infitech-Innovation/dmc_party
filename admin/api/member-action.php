<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_admin();
require_once __DIR__ . '/../../lib/member_status.php';
require_once __DIR__ . '/../../lib/member_status_mail.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$in     = read_json_body();
$id     = (int) ($in['id'] ?? 0);
$status = trim((string) ($in['status'] ?? ''));

$allowed = ['pending', 'in_review', 'active', 'rejected', 'withdrawn'];
if ($id <= 0 || !in_array($status, $allowed, true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid member or status.']);
    exit;
}

try {
    $result = dmc_change_member_status(db(), $id, $status, (string) ($_SESSION['dmc_admin_user'] ?? 'system'));
    if ($result === null) {
        json_out(404, ['ok' => false, 'error' => 'Member not found.']);
    }
    $emailStatus = 'not_requested';
    if ($result['changed'] && in_array($result['status'], ['active', 'rejected', 'withdrawn'], true)) {
        if (empty($result['member']['email']) || !filter_var($result['member']['email'], FILTER_VALIDATE_EMAIL)) {
            $emailStatus = 'missing';
        } else {
            try {
                $emailStatus = dmc_send_member_status_email($result['member'], $result['status']) ? 'sent' : 'failed';
            } catch (Throwable $emailException) {
                error_log('Member status email could not be attempted: ' . $emailException->getMessage());
                $emailStatus = 'failed';
            }
        }
    }
    json_out(200, ['ok' => true, 'id' => $id, 'status' => $result['status'], 'changed' => $result['changed'], 'emailStatus' => $emailStatus]);
} catch (Throwable $exception) {
    error_log('Member status update failed: ' . $exception->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Could not update the status. Please contact the administrator.']);
}
