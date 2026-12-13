<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Load our environment and database configuration
require_once __DIR__ . '/config.php';

// Include PHPMailer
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

// Pull SMTP variables from .env
$smtpHost = env('SMTP_HOST');
$smtpUsername = env('SMTP_USER');
$smtpPassword = env('SMTP_PASS');
$smtpPort = (int) env('SMTP_PORT', '465');

if (!$smtpHost || !$smtpUsername || !$smtpPassword) {
    error_log('Contact form is missing SMTP environment variables.');
    header('Location: contact.html?status=error');
    exit;
}

$error = '';

try {
    // Use the db() function from config.php instead of creating a new PDO
    $pdo = db(); 
    $stmt = $pdo->prepare(
        'INSERT INTO messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$name, $email, $phone, $subject, $message]);
} catch (PDOException $e) {
    error_log('Database error in contact form: ' . $e->getMessage());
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
        
        // Use SMTPS (SSL) for port 465, or STARTTLS (TLS) for port 587
        $mail->SMTPSecure = ($smtpPort == 587) ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = $smtpPort;

        $mail->setFrom('info@dmcparty.co.ke', 'DMC Website');
        $mail->addReplyTo(htmlspecialchars_decode($email), $name);
        $mail->addAddress('dmcparty@gmail.com', 'DMC Party');

        $mail->isHTML(false);
        $mail->Subject = htmlspecialchars_decode($subject);
        $mail->Body = "Name: $name\nEmail: $email\nPhone: $phone\n\nMessage:\n$message";
        
        $mail->send();
    } catch (PHPMailerException $e) {
        error_log('PHPMailer Error: ' . $mail->ErrorInfo);
        $error = 'Mailer error';
    }
}

header('Location: contact.html?status=' . ($error === '' ? 'success' : 'error'));
exit;