<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_admin();
require_once __DIR__ . '/../../lib/resignation_notifications.php';

header('Cache-Control: no-store');

try {
    $pdo = db();
    $statement = $pdo->prepare("SELECT username, role FROM admins WHERE id = ? AND status = 'active' LIMIT 1");
    $statement->execute([(int) $_SESSION['dmc_admin_id']]);
    $admin = $statement->fetch();
    if (!$admin || !in_array($admin['role'], ['super_admin', 'admin', 'reviewer'], true)) {
        json_out(403, ['ok' => false, 'error' => 'Access denied.']);
    }
    $canManage = in_array($admin['role'], ['super_admin', 'admin'], true);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (empty($_SESSION['resignation_admin_csrf'])) $_SESSION['resignation_admin_csrf'] = bin2hex(random_bytes(32));
        $filter = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        if (!in_array($filter, ['', 'pending', 'processed'], true)) {
            json_out(422, ['ok' => false, 'error' => 'Invalid resignation status.']);
        }
        $where = $filter === '' ? '' : " WHERE r.status = '" . $filter . "'";
        $page = max(1, min(100000, (int) ($_GET['page'] ?? 1)));
        $offset = ($page - 1) * 25;
        $total = (int) $pdo->query('SELECT COUNT(*) FROM resignation_requests r JOIN members m ON m.id = r.member_id' . $where)->fetchColumn();
        $rows = $pdo->query("SELECT r.id, r.status, r.created_at, r.processed_at, r.processed_by,
                m.membership_number, m.surname, m.other_names,
                received.id AS received_id, received.status AS received_status, received.attempts AS received_attempts, received.last_error AS received_error, received.lease_until AS received_lease,
                processed.id AS processed_id, processed.status AS processed_status, processed.attempts AS processed_attempts, processed.last_error AS processed_error, processed.lease_until AS processed_lease
            FROM resignation_requests r JOIN members m ON m.id = r.member_id
            LEFT JOIN resignation_notifications received ON received.request_id = r.id AND received.event_type = 'received'
            LEFT JOIN resignation_notifications processed ON processed.request_id = r.id AND processed.event_type = 'processed'" . $where . "
            ORDER BY (r.status = 'pending') DESC, r.created_at DESC, r.id DESC LIMIT 25 OFFSET $offset")->fetchAll();
        json_out(200, ['ok' => true, 'requests' => $rows, 'page' => $page, 'total' => $total, 'canManage' => $canManage, 'csrf' => $_SESSION['resignation_admin_csrf']]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        json_out(405, ['ok' => false, 'error' => 'Method not allowed.']);
    }
    if (!$canManage || empty($_SESSION['resignation_admin_csrf']) || !hash_equals($_SESSION['resignation_admin_csrf'], (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
        json_out(403, ['ok' => false, 'error' => 'Access denied.']);
    }
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        json_out(400, ['ok' => false, 'error' => 'Invalid request.']);
    }
    $input = read_json_body();
    $action = $input['action'] ?? '';
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0 || !in_array($action, ['process', 'retry'], true)) {
        json_out(422, ['ok' => false, 'error' => 'Invalid request.']);
    }
    if ($action === 'retry') {
        $status = dmc_send_resignation_notification($pdo, $id);
        if ($status === 'unavailable') json_out(409, ['ok' => false, 'error' => 'This notification is already sent or being attempted.']);
        json_out(200, ['ok' => true, 'notification' => $status]);
    }

    $statement = $pdo->prepare('SELECT member_id FROM resignation_requests WHERE id = ?');
    $statement->execute([$id]);
    $memberId = $statement->fetchColumn();
    if (!$memberId) json_out(404, ['ok' => false, 'error' => 'Request not found.']);
    $pdo->beginTransaction();
    $statement = $pdo->prepare('SELECT id, status, email, surname, other_names, membership_number FROM members WHERE id = ? FOR UPDATE');
    $statement->execute([$memberId]);
    $member = $statement->fetch();
    $statement = $pdo->prepare('SELECT status FROM resignation_requests WHERE id = ? AND member_id = ? FOR UPDATE');
    $statement->execute([$id, $memberId]);
    $requestStatus = $statement->fetchColumn();
    if (!$member || $requestStatus !== 'pending' || !in_array($member['status'], ['active', 'approved'], true)) {
        $pdo->rollBack();
        json_out(409, ['ok' => false, 'error' => 'The request is no longer pending or the membership is not active.']);
    }
    $pdo->prepare("UPDATE members SET status = 'withdrawn' WHERE id = ?")->execute([$memberId]);
    $pdo->prepare("UPDATE resignation_requests SET status = 'processed', processed_at = NOW(), processed_by = ? WHERE id = ?")->execute([$admin['username'], $id]);
    $pdo->prepare('INSERT INTO membership_audit_log (member_id, changed_by, old_status, new_status) VALUES (?, ?, ?, ?)')
        ->execute([$memberId, $admin['username'], $member['status'], 'withdrawn']);
    $notificationId = dmc_queue_resignation_notification($pdo, $id, 'processed', $member);
    $pdo->commit();
    try {
        $notificationStatus = dmc_send_resignation_notification($pdo, $notificationId);
    } catch (Throwable $exception) {
        error_log('Resignation notification could not be attempted: ' . $exception->getMessage());
        $notificationStatus = 'pending';
    }
    json_out(200, ['ok' => true, 'notification' => $notificationStatus]);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Admin resignation error: ' . $exception->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Could not complete the request.']);
}
