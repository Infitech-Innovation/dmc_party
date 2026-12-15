<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$in        = read_json_body();
$memberId  = (int) ($in['member_id'] ?? 0);
$channel   = (string) ($in['channel'] ?? '');
$action    = (string) ($in['action'] ?? '');
$codeInput = trim((string) ($in['code'] ?? ''));

if ($memberId <= 0 || !in_array($channel, ['email', 'sms'], true) || !in_array($action, ['send', 'verify'], true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid request parameters.']);
    exit;
}

$pdo = db();
$stmt = $pdo->prepare('SELECT * FROM members WHERE id = ? LIMIT 1');
$stmt->execute([$memberId]);
$member = $stmt->fetch();

if (!$member) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Member not found.']);
    exit;
}

$debug = filter_var(env('VERIFICATION_DEBUG', 'false'), FILTER_VALIDATE_BOOL);

function send_email_otp(string $toEmail, string $toName, string $code): array
{
    $host = env('SMTP_HOST') ?: env('DMC_SMTP_HOST');
    $port = (int) (env('SMTP_PORT') ?: env('DMC_SMTP_PORT') ?: 465);
    $user = env('SMTP_USER') ?: env('DMC_SMTP_USERNAME');
    $pass = env('SMTP_PASS') ?: env('DMC_SMTP_PASSWORD');
    $from = env('MAIL_FROM') ?: 'info@dmcparty.co.ke';
    $fromName = env('MAIL_FROM_NAME') ?: 'DMC Party';

    if (!$host || !$user || !$pass) {
        return ['ok' => false, 'error' => 'SMTP is not configured in .env'];
    }

    $base = __DIR__ . '/../../PHPMailer/src';
    if (!is_file($base . '/PHPMailer.php')) {
        return ['ok' => false, 'error' => 'PHPMailer is not present at public_html/PHPMailer/src'];
    }

    require_once $base . '/Exception.php';
    require_once $base . '/PHPMailer.php';
    require_once $base . '/SMTP.php';

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $user;
        $mail->Password   = $pass;
        $mail->SMTPSecure = ($port === 587)
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = $port;

        $mail->setFrom($from, $fromName);
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = 'Your DMC verification code';
        $mail->Body = '<p>Hello ' . htmlspecialchars($toName, ENT_QUOTES, 'UTF-8') . ',</p>'
            . '<p>Your DMC Party verification code is:</p>'
            . '<h2 style="letter-spacing:6px;font-size:28px;color:#003297;">' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</h2>'
            . '<p>This code expires in 10 minutes. If you did not request it, ignore this email.</p>'
            . '<p>— DMC Party</p>';
        $mail->AltBody = "Your DMC Party verification code is: $code (expires in 10 minutes).";
        $mail->send();
        return ['ok' => true];
    } catch (\Throwable $e) {
        error_log('DMC OTP email failed: ' . $mail->ErrorInfo . ' / ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Email send failed'];
    }
}

function send_sms_otp(string $phone, string $code): array
{
    $provider = strtolower((string) (env('SMS_PROVIDER') ?: 'log'));

    if ($provider === 'log') {
        error_log("[DMC SMS OTP] to $phone: $code");
        return ['ok' => true, 'provider' => 'log'];
    }

    if ($provider === 'africastalking') {
        $username = (string) env('AT_USERNAME');
        $apiKey   = (string) env('AT_API_KEY');
        $from     = (string) (env('AT_FROM') ?: 'DMC');
        if ($username === '' || $apiKey === '') {
            return ['ok' => false, 'error' => 'Africa\'s Talking credentials missing'];
        }
        $url = ($username === 'sandbox')
            ? 'https://api.sandbox.africastalking.com/version1/messaging'
            : 'https://api.africastalking.com/version1/messaging';

        $payload = http_build_query([
            'username' => $username,
            'to'       => $phone,
            'message'  => "DMC Party verification code: $code (expires in 10 minutes)",
            'from'     => $from,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'apiKey: ' . $apiKey,
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_TIMEOUT        => 15,
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            error_log('DMC AT SMS failed: ' . $err);
            return ['ok' => false, 'error' => 'SMS gateway unreachable'];
        }
        return ['ok' => true, 'provider' => 'africastalking'];
    }

    if ($provider === 'twilio') {
        $sid   = (string) env('TWILIO_ACCOUNT_SID');
        $token = (string) env('TWILIO_AUTH_TOKEN');
        $from  = (string) env('TWILIO_FROM');
        if ($sid === '' || $token === '' || $from === '') {
            return ['ok' => false, 'error' => 'Twilio credentials missing'];
        }
        $url = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";
        $post = http_build_query([
            'From' => $from,
            'To'   => $phone,
            'Body' => "DMC Party verification code: $code (expires in 10 minutes)",
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD        => $sid . ':' . $token,
            CURLOPT_TIMEOUT        => 15,
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            error_log('DMC Twilio SMS failed: ' . $err);
            return ['ok' => false, 'error' => 'SMS gateway unreachable'];
        }
        return ['ok' => true, 'provider' => 'twilio'];
    }

    return ['ok' => false, 'error' => 'Unknown SMS_PROVIDER'];
}

// ---------------- SEND ----------------
if ($action === 'send') {
    $destination = $channel === 'email' ? (string) ($member['email'] ?? '') : (string) ($member['phone'] ?? '');
    if ($destination === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => "This member has no {$channel} on file."]);
        exit;
    }

    // Rate limit: max one send per 60 seconds per member/channel
    $rl = $pdo->prepare(
        'SELECT created_at FROM verification_codes
         WHERE member_id = ? AND channel = ?
         ORDER BY id DESC LIMIT 1'
    );
    $rl->execute([$memberId, $channel]);
    $lastSent = $rl->fetchColumn();
    if ($lastSent && (time() - strtotime($lastSent)) < 60) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'Please wait 60 seconds before requesting another code.']);
        exit;
    }

    $code = (string) random_int(100000, 999999);
    $hash = hash('sha256', $code);

    $pdo->prepare('DELETE FROM verification_codes WHERE member_id = ? AND channel = ? AND consumed_at IS NULL')
        ->execute([$memberId, $channel]);

    $pdo->prepare(
        'INSERT INTO verification_codes (member_id, channel, destination, code_hash, expires_at)
         VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    )->execute([$memberId, $channel, $destination, $hash]);

    $toName = trim($member['surname'] . ' ' . $member['other_names']);

    if ($channel === 'email') {
        $send = send_email_otp($destination, $toName, $code);
    } else {
        $send = send_sms_otp($destination, $code);
    }

    $response = [
        'ok'       => true,
        'channel'  => $channel,
        'message'  => $send['ok']
            ? ($channel === 'email' ? 'Verification code sent by email.' : 'Verification code sent by SMS.')
            : 'Code generated, but sending failed. Check server logs or VERIFICATION_DEBUG.',
        'sent'     => $send['ok'],
        'provider' => $send['provider'] ?? null,
    ];

    if (!$send['ok'] && !$debug) {
        http_response_code(502);
        $response['ok'] = false;
        $response['error'] = $send['error'] ?? 'Could not send verification code.';
        echo json_encode($response);
        exit;
    }

    if ($debug) {
        // Only expose in test/staging when VERIFICATION_DEBUG=true
        $response['debug_code'] = $code;
        error_log("[DMC OTP debug] member={$memberId} channel={$channel} to={$destination} code={$code}");
    }

    echo json_encode($response);
    exit;
}

// ---------------- VERIFY ----------------
if ($action === 'verify') {
    if (!preg_match('/^[0-9]{6}$/', $codeInput)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Enter the 6-digit code.']);
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT id, code_hash, attempts, expires_at, consumed_at
         FROM verification_codes
         WHERE member_id = ? AND channel = ? AND consumed_at IS NULL
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$memberId, $channel]);
    $row = $stmt->fetch();

    if (!$row) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'No active code. Request a new one.']);
        exit;
    }

    if (strtotime($row['expires_at']) < time()) {
        http_response_code(410);
        echo json_encode(['ok' => false, 'error' => 'Code expired. Request a new one.']);
        exit;
    }

    if ((int) $row['attempts'] >= 5) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'Too many wrong attempts. Request a new code.']);
        exit;
    }

    if (!hash_equals($row['code_hash'], hash('sha256', $codeInput))) {
        $pdo->prepare('UPDATE verification_codes SET attempts = attempts + 1 WHERE id = ?')
            ->execute([$row['id']]);
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Incorrect code.']);
        exit;
    }

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE verification_codes SET consumed_at = NOW() WHERE id = ?')
        ->execute([$row['id']]);

    if ($channel === 'email') {
        $pdo->prepare('UPDATE members SET email_verified_at = NOW() WHERE id = ?')->execute([$memberId]);
    } else {
        $pdo->prepare('UPDATE members SET phone_verified_at = NOW() WHERE id = ?')->execute([$memberId]);
    }
    $pdo->commit();

    echo json_encode([
        'ok'             => true,
        'channel'        => $channel,
        'message'        => $channel === 'email' ? 'Email verified successfully.' : 'Phone verified successfully.',
        'email_verified' => $channel === 'email' ? true : null,
        'phone_verified' => $channel === 'sms' ? true : null,
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unhandled action']);