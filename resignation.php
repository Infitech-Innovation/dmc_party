<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/verify_helpers.php';
require_once __DIR__ . '/lib/resignation_notifications.php';

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_out(405, ['ok' => false, 'error' => 'Method not allowed.']);
}
if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') || (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) {
    json_out(400, ['ok' => false, 'error' => 'Invalid request.']);
}
$raw = file_get_contents('php://input', false, null, 0, 4097);
if ($raw === false || strlen($raw) > 4096) {
    json_out(400, ['ok' => false, 'error' => 'Invalid request.']);
}
$input = json_decode($raw, true);
if (!is_array($input)) {
    json_out(400, ['ok' => false, 'error' => 'Invalid request.']);
}
$action = is_string($input['action'] ?? null) ? $input['action'] : '';
if (!in_array($action, ['send', 'verify', 'submit'], true)) {
    json_out(400, ['ok' => false, 'error' => 'Invalid request.']);
}

try {
    $pdo = db();
    $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $limit = dmc_rate_limit_check($pdo, 'resign_' . $action . '_ip', $ip, 30, 3600);
    if (!$limit['ok']) {
        json_out(429, ['ok' => false, 'error' => 'Too many requests. Please try again later.']);
    }

    if ($action === 'submit') {
        $verified = $_SESSION['resignation_verified'] ?? null;
        if (!is_array($verified) || ($verified['expires'] ?? 0) <= time() || ($input['confirm'] ?? null) !== true) {
            unset($_SESSION['resignation_verified']);
            json_out(403, ['ok' => false, 'error' => 'Verify your identity again before submitting.']);
        }
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT id, status, email, surname, other_names, membership_number FROM members WHERE id = ? FOR UPDATE');
        $statement->execute([$verified['member_id']]);
        $member = $statement->fetch();
        if (!$member || !in_array($member['status'], ['active', 'approved'], true) || $member['email'] !== $verified['email']) {
            $pdo->rollBack();
            unset($_SESSION['resignation_verified']);
            json_out(422, ['ok' => false, 'error' => 'This membership cannot submit a resignation request. Contact DMC for assistance.']);
        }
        $statement = $pdo->prepare("SELECT id FROM resignation_requests WHERE member_id = ? AND status = 'pending' LIMIT 1");
        $statement->execute([$member['id']]);
        if ($statement->fetchColumn()) {
            $pdo->rollBack();
            unset($_SESSION['resignation_verified']);
            json_out(409, ['ok' => false, 'error' => 'A resignation request is already awaiting review.']);
        }
        $pdo->prepare("INSERT INTO resignation_requests (member_id, status) VALUES (?, 'pending')")->execute([$member['id']]);
        $notificationId = dmc_queue_resignation_notification($pdo, (int) $pdo->lastInsertId(), 'received', $member);
        $pdo->commit();
        unset($_SESSION['resignation_verified']);
        try {
            $notificationStatus = dmc_send_resignation_notification($pdo, $notificationId);
        } catch (Throwable $notificationException) {
            error_log('Resignation notification could not be attempted: ' . $notificationException->getMessage());
            $notificationStatus = 'pending';
        }
        json_out(200, ['ok' => true, 'message' => 'Your resignation request has been received and is awaiting processing.', 'notification' => $notificationStatus]);
    }

    $membership = is_string($input['membershipNumber'] ?? null) ? trim($input['membershipNumber']) : '';
    $idNumber = is_string($input['idNumber'] ?? null) ? $input['idNumber'] : '';
    if ($membership === '' || strlen($membership) > 100 || !preg_match('/^[A-Za-z0-9]{1,50}$/D', $idNumber)) {
        json_out(422, ['ok' => false, 'error' => 'Enter a valid membership number and ID or passport number.']);
    }
    if (preg_match('/01234|12345|23456|34567|45678|56789|98765|87654|76543|65432|54321|43210/', $idNumber)) {
        json_out(422, ['ok' => false, 'error' => 'Enter a valid ID. More than four consecutive digits in sequence are not allowed.']);
    }
    $subject = hash('sha256', strtoupper($membership));
    $limit = dmc_rate_limit_check($pdo, 'resign_' . $action . '_member', $subject, $action === 'send' ? 3 : 15, 3600);
    if (!$limit['ok']) {
        json_out(429, ['ok' => false, 'error' => 'Too many requests. Please try again later.']);
    }

    if ($action === 'send') {
        unset($_SESSION['resignation_verified']);
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT id, surname, other_names, email, status FROM members WHERE membership_number = ? AND id_number = ? LIMIT 1 FOR UPDATE');
        $statement->execute([$membership, $idNumber]);
        $member = $statement->fetch();
        if ($member && in_array($member['status'], ['active', 'approved'], true) && filter_var($member['email'], FILTER_VALIDATE_EMAIL)) {
            $code = (string) random_int(100000, 999999);
            $codeHash = password_hash($code, PASSWORD_DEFAULT);
            $pdo->prepare('INSERT INTO resignation_verification_codes (member_id, code_hash, email, attempts, expires_at, created_at)
                VALUES (?, ?, ?, 0, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())
                ON DUPLICATE KEY UPDATE code_hash = VALUES(code_hash), email = VALUES(email), attempts = 0, expires_at = VALUES(expires_at), created_at = NOW()')
                ->execute([$member['id'], $codeHash, $member['email']]);
            $pdo->commit();
            $sent = dmc_send_email_otp($member['email'], trim($member['surname'] . ' ' . $member['other_names']), $code);
            if (!$sent['ok']) {
                $pdo->prepare('DELETE FROM resignation_verification_codes WHERE member_id = ? AND code_hash = ?')->execute([$member['id'], $codeHash]);
                error_log('Resignation verification email could not be sent.');
            }
        } else {
            $pdo->commit();
        }
        json_out(200, ['ok' => true, 'message' => 'If the details match an eligible member, a code will be sent to the registered email address.']);
    }

    $code = is_string($input['code'] ?? null) ? $input['code'] : '';
    if (!preg_match('/^[0-9]{6}$/D', $code)) {
        json_out(422, ['ok' => false, 'error' => 'Enter the six-digit verification code.']);
    }
    unset($_SESSION['resignation_verified']);
    $pdo->beginTransaction();
    $statement = $pdo->prepare('SELECT id, email, status FROM members WHERE membership_number = ? AND id_number = ? LIMIT 1 FOR UPDATE');
    $statement->execute([$membership, $idNumber]);
    $member = $statement->fetch();
    $verification = false;
    if ($member && in_array($member['status'], ['active', 'approved'], true)) {
        $statement = $pdo->prepare('SELECT code_hash, email, attempts, expires_at > NOW() AS valid FROM resignation_verification_codes WHERE member_id = ? FOR UPDATE');
        $statement->execute([$member['id']]);
        $verification = $statement->fetch();
    }
    if (!$verification || !$verification['valid'] || (int) $verification['attempts'] >= 5 || $verification['email'] !== $member['email'] || !password_verify($code, $verification['code_hash'])) {
        if ($verification) {
            $pdo->prepare('UPDATE resignation_verification_codes SET attempts = attempts + 1 WHERE member_id = ?')->execute([$member['id']]);
        }
        $pdo->commit();
        json_out(422, ['ok' => false, 'error' => 'The code or details are invalid or expired. Request a new code if necessary.']);
    }
    $pdo->prepare('DELETE FROM resignation_verification_codes WHERE member_id = ?')->execute([$member['id']]);
    $pdo->commit();
    session_regenerate_id(true);
    $_SESSION['resignation_verified'] = ['member_id' => (int) $member['id'], 'email' => $member['email'], 'expires' => time() + 600];
    json_out(200, ['ok' => true, 'message' => 'Identity verified. You can now confirm your resignation request.']);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Resignation request error: ' . $exception->getMessage());
    json_out(500, ['ok' => false, 'error' => 'We could not process your request. Please try again later.']);
}
