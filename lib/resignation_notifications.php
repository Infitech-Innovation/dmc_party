<?php
declare(strict_types=1);

require_once __DIR__ . '/email_template.php';

function dmc_queue_resignation_notification(PDO $pdo, int $requestId, string $event, array $member): int
{
    $pdo->prepare('INSERT INTO resignation_notifications (request_id, event_type, recipient_email, recipient_name, membership_number) VALUES (?, ?, ?, ?, ?)')
        ->execute([$requestId, $event, $member['email'], trim($member['surname'] . ' ' . $member['other_names']), $member['membership_number']]);
    return (int) $pdo->lastInsertId();
}

function dmc_send_resignation_notification(PDO $pdo, int $notificationId): string
{
    $token = bin2hex(random_bytes(16));
    $claim = $pdo->prepare("UPDATE resignation_notifications SET status = 'sending', attempts = attempts + 1, claim_token = ?, lease_until = DATE_ADD(NOW(), INTERVAL 2 MINUTE), last_error = NULL WHERE id = ? AND (status IN ('pending', 'failed') OR (status = 'sending' AND lease_until < NOW()))");
    $claim->execute([$token, $notificationId]);
    if (!$claim->rowCount()) return 'unavailable';

    $statement = $pdo->prepare('SELECT * FROM resignation_notifications WHERE id = ? AND claim_token = ?');
    $statement->execute([$notificationId, $token]);
    $notification = $statement->fetch();
    if (!$notification) return 'unavailable';
    try {
        $host = env('SMTP_HOST') ?: env('DMC_SMTP_HOST');
        $port = (int) (env('SMTP_PORT') ?: env('DMC_SMTP_PORT') ?: 465);
        $user = env('SMTP_USER') ?: env('DMC_SMTP_USERNAME');
        $password = env('SMTP_PASS') ?: env('DMC_SMTP_PASSWORD');
        if (!$host || !$user || !$password) throw new RuntimeException('SMTP is not configured');

        require_once __DIR__ . '/../PHPMailer/src/Exception.php';
        require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../PHPMailer/src/SMTP.php';
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $password;
        $mail->SMTPSecure = $port === 587 ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = $port;
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(env('MAIL_FROM') ?: $user, env('MAIL_FROM_NAME') ?: 'DMC Party');
        $mail->addAddress($notification['recipient_email'], $notification['recipient_name']);
        $processed = $notification['event_type'] === 'processed';
        $title = $processed ? 'Your resignation has been processed' : 'Your resignation request has been received';
        $message = $processed ? 'Your DMC membership has been withdrawn following your resignation request.' : 'Your resignation request has been received and is awaiting processing. Your membership remains active until it is processed.';
        $mail->Subject = $title;
        $mail->AltBody = "Hello {$notification['recipient_name']},\n\n{$message}\n\nMembership number: {$notification['membership_number']}\n\nDMC Party";
        $mail->isHTML(true);
        $content = '<p style="line-height:1.6;">Hello ' . dmc_email_escape($notification['recipient_name']) . ',</p>'
            . '<p style="line-height:1.6;">' . dmc_email_escape($message) . '</p>'
            . '<p style="line-height:1.6;"><strong>Membership number:</strong> ' . dmc_email_escape($notification['membership_number']) . '</p>'
            . '<p style="line-height:1.6;">DMC Party</p>';
        $mail->Body = dmc_email_template($mail, 'Membership services', $title, $content);
        $mail->send();
        $status = 'sent';
        $error = null;
    } catch (Throwable $exception) {
        error_log('DMC resignation notification failed: ' . $exception->getMessage());
        $status = 'failed';
        $error = 'Email could not be sent. Check server logs and SMTP configuration.';
    }
    $update = $pdo->prepare('UPDATE resignation_notifications SET status = ?, last_error = ?, sent_at = IF(? = \'sent\', NOW(), NULL), claim_token = NULL, lease_until = NULL WHERE id = ? AND claim_token = ?');
    $update->execute([$status, $error, $status, $notificationId, $token]);
    return $update->rowCount() ? $status : 'unavailable';
}
