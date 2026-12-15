<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_admin();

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

$pdo  = db();
$stmt = $pdo->prepare('SELECT status FROM members WHERE id = ?');
$stmt->execute([$id]);
$oldStatus = $stmt->fetchColumn();

if ($oldStatus === false) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Member not found.']);
    exit;
}

$pdo->prepare('UPDATE members SET status = ? WHERE id = ?')->execute([$status, $id]);

$changedBy = $_SESSION['dmc_admin_user'] ?? 'system';

$pdo->prepare(
    'INSERT INTO membership_audit_log (member_id, changed_by, old_status, new_status)
     VALUES (?, ?, ?, ?)'
)->execute([$id, $changedBy, $oldStatus, $status]);

echo json_encode(['ok' => true, 'id' => $id, 'status' => $status]);