<?php
declare(strict_types=1);

require_once __DIR__ . '/email_template.php';

function dmc_send_member_status_email(array $member, string $status): bool
{
    $host = env('SMTP_HOST') ?: env('DMC_SMTP_HOST');
    $port = (int) (env('SMTP_PORT') ?: env('DMC_SMTP_PORT') ?: 465);
    $user = env('SMTP_USER') ?: env('DMC_SMTP_USERNAME');
    $password = env('SMTP_PASS') ?: env('DMC_SMTP_PASSWORD');
    if (!$host || !$user || !$password) {
        error_log('Member status email: SMTP is not configured.');
        return false;
    }
    require_once __DIR__ . '/../PHPMailer/src/Exception.php';
    require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/../PHPMailer/src/SMTP.php';
    try {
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
        $name = trim($member['surname'] . ' ' . $member['other_names']);
        $mail->addAddress($member['email'], $name);
        $approved = $status === 'active';
        $withdrawn = $status === 'withdrawn';
        $title = $withdrawn ? 'Your DMC membership status has changed' : ($approved ? 'Your DMC membership application was approved' : 'Your DMC membership application was not approved');
        $message = $withdrawn
            ? 'Your DMC application or membership has been withdrawn. Please contact DMC if you have any questions.'
            : ($approved ? 'Your DMC membership application has been approved. Thank you for joining DMC.' : 'Your DMC membership application was not approved. Please contact DMC if you have any questions.');
        $mail->Subject = $title;
        $mail->AltBody = "Hello {$name},\n\n{$message}\n\nMembership number: {$member['membership_number']}\n\nDMC Party";
        $mail->isHTML(true);
        $content = '<p style="line-height:1.6;">Hello ' . dmc_email_escape($name) . ',</p>'
            . '<p style="line-height:1.6;">' . dmc_email_escape($message) . '</p>'
            . '<p style="line-height:1.6;"><strong>Membership number:</strong> ' . dmc_email_escape($member['membership_number']) . '</p>'
            . '<p style="line-height:1.6;">DMC Party</p>';
        $mail->Body = dmc_email_template($mail, 'Membership application', $title, $content);
        $mail->send();
        return true;
    } catch (Throwable $exception) {
        error_log('Member status email failed: ' . $exception->getMessage());
        return false;
    }
}
