<?php
declare(strict_types=1);

/**
 * DMC Party — shared verification helpers
 *
 * Used by:
 *   - register.php                 (public — applicant-facing)
 *   - admin/api/verification.php   (admin — staff-facing)
 *   - admin/api.php  (if merged)
 *
 * Assumes config.php is already loaded (defines db(), env(), json_out()).
 */

if (!function_exists('dmc_env_bool')) {
    function dmc_env_bool(string $key, bool $default = false): bool
    {
        $v = env($key);
        if ($v === null || $v === '') return $default;
        return in_array(strtolower(trim((string) $v)), ['1', 'true', 'yes', 'on'], true);
    }
}

if (!function_exists('dmc_available_channels')) {
    /**
     * Which verification channels does this member have on file?
     * Returns a subset of ['email', 'sms'].
     */
    function dmc_available_channels(array $member): array
    {
        $channels = [];
        if (!empty($member['email'])) $channels[] = 'email';
        if (!empty($member['phone'])) $channels[] = 'sms';
        return $channels;
    }
}

if (!function_exists('dmc_rate_limit_check')) {
    /**
     * Fixed-window rate limit backed by the `rate_limits` table.
     * Returns ['ok' => bool, 'retry_after' => int seconds].
     */
    function dmc_rate_limit_check(PDO $pdo, string $scope, string $subject, int $maxPerWindow, int $windowSeconds): array
    {
        $now         = time();
        $windowStart = date('Y-m-d H:i:s', $now - ($now % $windowSeconds));

        $pdo->prepare(
            'INSERT INTO rate_limits (scope, subject, window_start, counter)
             VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE counter = counter + 1'
        )->execute([$scope, $subject, $windowStart]);

        $get = $pdo->prepare(
            'SELECT counter FROM rate_limits
             WHERE scope = ? AND subject = ? AND window_start = ?'
        );
        $get->execute([$scope, $subject, $windowStart]);
        $count = (int) $get->fetchColumn();

        if ($count > $maxPerWindow) {
            $windowEnd  = ($now - ($now % $windowSeconds)) + $windowSeconds;
            $retryAfter = max(1, $windowEnd - $now);
            return ['ok' => false, 'retry_after' => $retryAfter];
        }
        return ['ok' => true, 'retry_after' => 0];
    }
}

if (!function_exists('dmc_send_email_otp')) {
    function dmc_send_email_otp(string $toEmail, string $toName, string $code): array
    {
        $host     = env('SMTP_HOST') ?: env('DMC_SMTP_HOST');
        $port     = (int) (env('SMTP_PORT') ?: env('DMC_SMTP_PORT') ?: 465);
        $user     = env('SMTP_USER') ?: env('DMC_SMTP_USERNAME');
        $pass     = env('SMTP_PASS') ?: env('DMC_SMTP_PASSWORD');
        $from     = env('MAIL_FROM') ?: 'info@dmcparty.co.ke';
        $fromName = env('MAIL_FROM_NAME') ?: 'DMC Party';

        if (!$host || !$user || !$pass) {
            return ['ok' => false, 'error' => 'SMTP is not configured'];
        }

        // PHPMailer lives at public_html/PHPMailer/src/
        $base = __DIR__ . '/../PHPMailer/src';
        if (!is_file($base . '/PHPMailer.php')) {
            return ['ok' => false, 'error' => 'PHPMailer library not found at ' . $base];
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
            $mail->Body =
                '<p>Hello ' . htmlspecialchars($toName, ENT_QUOTES, 'UTF-8') . ',</p>'
                . '<p>Your DMC Party verification code is:</p>'
                . '<h2 style="letter-spacing:6px;font-size:28px;color:#003297;">'
                . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</h2>'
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
}

if (!function_exists('dmc_send_sms_otp')) {
    function dmc_send_sms_otp(string $phone, string $code): array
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
            $url  = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";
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
}

if (!function_exists('dmc_issue_verification_code')) {
    /**
     * Generates + stores + attempts to send an OTP for member+channel.
     * Returns [
     *   'ok'         => bool,   true if a code was issued (even if sending failed in debug mode)
     *   'sent'       => bool,   true if the email/SMS actually went out
     *   'error'      => ?string,
     *   'debug_code' => ?string (only when VERIFICATION_DEBUG=true),
     *   'expires_in' => int,
     *   'provider'   => ?string,
     * ]
     */
    function dmc_issue_verification_code(PDO $pdo, int $memberId, string $channel, string $destination): array
    {
        if (!in_array($channel, ['email', 'sms'], true)) {
            return ['ok' => false, 'sent' => false, 'error' => 'Invalid channel'];
        }

        // 60-second cooldown per member+channel
        $rl = $pdo->prepare(
            'SELECT created_at FROM verification_codes
             WHERE member_id = ? AND channel = ?
             ORDER BY id DESC LIMIT 1'
        );
        $rl->execute([$memberId, $channel]);
        $lastSent = $rl->fetchColumn();
        if ($lastSent && (time() - strtotime($lastSent)) < 60) {
            return ['ok' => false, 'sent' => false, 'error' => 'Please wait 60 seconds before requesting another code.'];
        }

        // Max 10 codes per hour per member+channel
        $rl2 = $pdo->prepare(
            'SELECT COUNT(*) FROM verification_codes
             WHERE member_id = ? AND channel = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
        );
        $rl2->execute([$memberId, $channel]);
        if ((int) $rl2->fetchColumn() >= 10) {
            return ['ok' => false, 'sent' => false, 'error' => 'Too many requests. Please try again later.'];
        }

        $code = (string) random_int(100000, 999999);
        $hash = hash('sha256', $code);

        // Clear stale unconsumed codes for this member+channel
        $pdo->prepare(
            'DELETE FROM verification_codes
             WHERE member_id = ? AND channel = ? AND consumed_at IS NULL'
        )->execute([$memberId, $channel]);

        $pdo->prepare(
            'INSERT INTO verification_codes (member_id, channel, destination, code_hash, expires_at)
             VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
        )->execute([$memberId, $channel, $destination, $hash]);

        // Send via channel
        if ($channel === 'email') {
            $nameRow = $pdo->prepare('SELECT surname, other_names FROM members WHERE id = ? LIMIT 1');
            $nameRow->execute([$memberId]);
            $nameData = $nameRow->fetch();
            $toName   = $nameData ? trim($nameData['surname'] . ' ' . $nameData['other_names']) : 'DMC Member';
            $send     = dmc_send_email_otp($destination, $toName, $code);
        } else {
            $send = dmc_send_sms_otp($destination, $code);
        }

        $debug    = dmc_env_bool('VERIFICATION_DEBUG', false);
        $response = [
            'ok'         => true,
            'sent'       => (bool) $send['ok'],
            'error'      => $send['ok'] ? null : ($send['error'] ?? 'Could not send code'),
            'expires_in' => 600,
            'provider'   => $send['provider'] ?? null,
        ];
        if ($debug) {
            $response['debug_code'] = $code;
            error_log("[DMC OTP debug] member={$memberId} channel={$channel} to={$destination} code={$code}");
        }
        return $response;
    }
}

if (!function_exists('dmc_verify_verification_code')) {
    /**
     * Validates an OTP submitted for member+channel and marks the member verified.
     * Returns ['ok' => bool, 'error' => ?string, 'message' => ?string].
     */
    function dmc_verify_verification_code(PDO $pdo, int $memberId, string $channel, string $codeInput): array
    {
        if (!preg_match('/^[0-9]{6}$/', $codeInput)) {
            return ['ok' => false, 'error' => 'Enter the 6-digit code.'];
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
            return ['ok' => false, 'error' => 'No active code. Request a new one.'];
        }
        if (strtotime($row['expires_at']) < time()) {
            return ['ok' => false, 'error' => 'Code expired. Request a new one.'];
        }
        if ((int) $row['attempts'] >= 5) {
            return ['ok' => false, 'error' => 'Too many wrong attempts. Request a new code.'];
        }
        if (!hash_equals($row['code_hash'], hash('sha256', $codeInput))) {
            $pdo->prepare('UPDATE verification_codes SET attempts = attempts + 1 WHERE id = ?')
                ->execute([$row['id']]);
            return ['ok' => false, 'error' => 'Incorrect code.'];
        }

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE verification_codes SET consumed_at = NOW() WHERE id = ?')
            ->execute([$row['id']]);
        if ($channel === 'email') {
            $pdo->prepare('UPDATE members SET email_verified_at = NOW() WHERE id = ?')
                ->execute([$memberId]);
        } else {
            $pdo->prepare('UPDATE members SET phone_verified_at = NOW() WHERE id = ?')
                ->execute([$memberId]);
        }
        $pdo->commit();

        return [
            'ok'      => true,
            'message' => $channel === 'email' ? 'Email verified successfully.' : 'Phone verified successfully.',
        ];
    }
}