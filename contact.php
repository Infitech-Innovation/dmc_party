<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: contact.html');
    exit;
}

$name = htmlspecialchars(trim($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8');
$email = htmlspecialchars(trim($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8');
$phone = htmlspecialchars(trim($_POST['phone'] ?? ''), ENT_QUOTES, 'UTF-8');
$subject = htmlspecialchars(trim($_POST['subject'] ?? ''), ENT_QUOTES, 'UTF-8') ?: 'New Website Message';
$message = htmlspecialchars(trim($_POST['message'] ?? ''), ENT_QUOTES, 'UTF-8');

if ($name === '' || $email === '' || $subject === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: contact.html?status=invalid');
    exit;
}

$dbDsn = getenv('DMC_DB_DSN');
$dbUser = getenv('DMC_DB_USER');
$dbPassword = getenv('DMC_DB_PASSWORD');
$smtpHost = getenv('DMC_SMTP_HOST');
$smtpUsername = getenv('DMC_SMTP_USERNAME');
$smtpPassword = getenv('DMC_SMTP_PASSWORD');
$smtpPort = filter_var(getenv('DMC_SMTP_PORT'), FILTER_VALIDATE_INT);

if (
    $dbDsn === false || $dbDsn === '' ||
    $dbUser === false || $dbUser === '' ||
    $dbPassword === false || $dbPassword === '' ||
    $smtpHost === false || $smtpHost === '' ||
    $smtpUsername === false || $smtpUsername === '' ||
    $smtpPassword === false || $smtpPassword === '' ||
    $smtpPort === false || $smtpPort < 1 || $smtpPort > 65535
) {
    error_log('Contact form is missing required database or SMTP environment variables.');
    header('Location: contact.html?status=error');
    exit;
}

$error = '';

try {
    $pdo = new PDO($dbDsn, $dbUser, $dbPassword);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt = $pdo->prepare(
        'INSERT INTO messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$name, $email, $phone, $subject, $message]);
} catch (PDOException $e) {
    $error = 'Database error';
}

if ($error === '') {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $smtpHost;
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUsername;
        $mail->Password = $smtpPassword;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = $smtpPort;

        $mail->setFrom('info@dmcparty.co.ke', 'DMC Website');
        $mail->addReplyTo(htmlspecialchars_decode($email), $name);
        $mail->addAddress('dmcparty@gmail.com', 'DMC Party');

        $mail->isHTML(false);
        $mail->Subject = htmlspecialchars_decode($subject);
        $mail->Body = "Name: $name\nEmail: $email\nPhone: $phone\n\nMessage:\n$message";
        $mail->send();
    } catch (PHPMailerException $e) {
        $error = 'Mailer error';
    }
}

header('Location: contact.html?status=' . ($error === '' ? 'success' : 'error'));
exit;
