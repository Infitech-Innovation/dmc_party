<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/email_template.php';

// Include PHPMailer
require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

// Only accept POST requests
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(405, [
        'ok' => false,
        'error' => 'Method not allowed.'
    ]);
}

// Safely collect form values
function contact_field(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_scalar($value)
        ? trim((string) $value)
        : '';
}

$name = contact_field('name');
$email = contact_field('email');
$phone = contact_field('phone');
$subject = contact_field('subject') ?: 'New Website Message';
$message = contact_field('message');

// Validate form data
$errors = [];

if ($name === '') {
    $errors['name'] = 'Please enter your name.';
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Please enter a valid email address.';
}

if ($subject === '') {
    $errors['subject'] = 'Please enter a subject.';
}

if ($message === '') {
    $errors['message'] = 'Please enter your message.';
}

if ($errors) {
    json_out(422, [
        'ok' => false,
        'error' => 'Please correct the errors and try again.',
        'errors' => $errors
    ]);
}

// SMTP configuration
$smtpHost = env('SMTP_HOST');
$smtpUsername = env('SMTP_USER');
$smtpPassword = env('SMTP_PASS');
$smtpPort = (int) env('SMTP_PORT', '465');
$smtpAddress = env('SMTP_ADDRESS', 'dmcparty@gmail.com');

// Check SMTP configuration
if (!$smtpHost || !$smtpUsername || !$smtpPassword) {
    json_out(500, [
        'ok' => false,
        'error' => 'Email service is temporarily unavailable. Please try again later.'
    ]);
}

// Save message to database
try {
    $pdo = db();

    $stmt = $pdo->prepare(
        'INSERT INTO messages (name, email, phone, subject, message)
         VALUES (?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        $name,
        $email,
        $phone !== '' ? $phone : null,
        $subject,
        $message
    ]);

} catch (PDOException $e) {
    error_log('Contact database error: ' . $e->getMessage());

    json_out(500, [
        'ok' => false,
        'error' => 'We could not save your message. Please try again later.'
    ]);
}

// Send email notification
try {
    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->SMTPDebug = 0;

    $mail->Host = $smtpHost;
    $mail->SMTPAuth = true;
    $mail->Username = $smtpUsername;
    $mail->Password = $smtpPassword;

    $mail->SMTPSecure = ($smtpPort === 587)
        ? PHPMailer::ENCRYPTION_STARTTLS
        : PHPMailer::ENCRYPTION_SMTPS;

    $mail->Port = $smtpPort;
    $mail->Timeout = 30;
    $mail->CharSet = 'UTF-8';

    $mail->setFrom($smtpUsername, 'DMC Website');
    $mail->addReplyTo($email, $name);
    $mail->addAddress($smtpAddress, 'DMC Party');

    $mail->isHTML(true);
    $mail->Subject = $subject;

    $mail->AltBody =
        "Name: {$name}\n" .
        "Email: {$email}\n" .
        "Phone: {$phone}\n\n" .
        "Message:\n{$message}";

    $content = '<p style="margin:0 0 20px;line-height:1.7;">'
        . '<strong>Name:</strong> ' . dmc_email_escape($name)
        . '<br><strong>Email:</strong> ' . dmc_email_escape($email)
        . '<br><strong>Phone:</strong> ' . dmc_email_escape($phone !== '' ? $phone : 'Not provided')
        . '</p><p style="margin:0 0 8px;line-height:1.6;"><strong>Message:</strong></p>'
        . '<p style="margin:0;line-height:1.6;">' . nl2br(dmc_email_escape($message), false) . '</p>';
    $mail->Body = dmc_email_template($mail, 'Contact form', $subject, $content);

    $mail->send();

    json_out(200, [
        'ok' => true,
        'message' => 'Thank you! Your message has been sent successfully.'
    ]);

} catch (PHPMailerException $e) {
    error_log('Contact email error: ' . $e->getMessage());

    json_out(502, [
        'ok' => false,
        'error' => 'Your message was saved, but we could not send the email notification. Please try again later.'
    ]);
}
