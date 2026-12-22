<?php
declare(strict_types=1);

require_once __DIR__ . '/email_template.php';

function dmc_send_registration_email(string $email, string $name, string $membershipNumber, string $idNumber): bool
{
    $host = env('SMTP_HOST') ?: env('DMC_SMTP_HOST');
    $port = (int) (env('SMTP_PORT') ?: env('DMC_SMTP_PORT') ?: 465);
    $user = env('SMTP_USER') ?: env('DMC_SMTP_USERNAME');
    $password = env('SMTP_PASS') ?: env('DMC_SMTP_PASSWORD');
    if (!$host || !$user || !$password) {
        error_log('DMC registration email: SMTP is not configured');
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
        $mail->SMTPSecure = $port === 587
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = $port;
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(env('MAIL_FROM') ?: $user, env('MAIL_FROM_NAME') ?: 'DMC Party');
        $mail->addAddress($email, $name);
        $mail->Subject = 'Your DMC membership application';
        $mail->AltBody = "Hello {$name},\n\nThank you for applying to join DMC. Your application has been received and is pending review.\n\nMembership number: {$membershipNumber}\nID / Passport number: {$idNumber}\n\nDMC Party";
        $mail->isHTML(true);
        $content = '<p style="margin:0 0 16px;line-height:1.6;">Hello ' . dmc_email_escape($name) . ',</p>'
            . '<p style="margin:0 0 20px;line-height:1.6;">Your application has been received and is pending review. We will contact you after the review.</p>'
            . '<p style="margin:0 0 20px;line-height:1.7;"><strong>Membership number:</strong> ' . dmc_email_escape($membershipNumber)
            . '<br><strong>ID / Passport number:</strong> ' . dmc_email_escape($idNumber) . '</p>'
            . '<p style="margin:24px 0 0;line-height:1.6;">Thank you,<br><strong style="color:#003297;">DMC Party</strong></p>';
        $mail->Body = dmc_email_template($mail, 'Membership application', 'Thank you for applying to join DMC', $content);
        $mail->send();
        return true;
    } catch (\Throwable $exception) {
        error_log('DMC registration email failed: ' . $exception->getMessage());
        return false;
    }
}
