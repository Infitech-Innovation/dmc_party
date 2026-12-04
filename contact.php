<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include PHPMailer classes
require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$success = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = htmlspecialchars(trim($_POST['name'] ?? ''));
    $email   = htmlspecialchars(trim($_POST['email'] ?? ''));
    $phone   = htmlspecialchars(trim($_POST['phone'] ?? ''));
    $subject = htmlspecialchars(trim($_POST['subject'] ?? '')) ?: 'New Website Message';
    $message = htmlspecialchars(trim($_POST['message'] ?? ''));

    // 1. Store in database
    try {
        $pdo = new PDO("mysql:host=localhost;dbname=smollipl_dmc;charset=utf8mb4", 'smollipl_dmc', '@Root_root642');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $stmt = $pdo->prepare("INSERT INTO messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$name, $email, $phone, $subject, $message]);
    } catch (Exception $e) {
        $error = "Database error: " . $e->getMessage();
    }

    // 2. Send email
    if (!$error) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'dmcparty.co.ke';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'info@dmcparty.co.ke';
            $mail->Password   = '@Root_root642';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port       = 465;

            $mail->setFrom('info@dmcparty.co.ke', 'DMC Website');
            $mail->addReplyTo($email, $name);
            $mail->addAddress('dmcparty@gmail.com', 'DMC Party');

            $mail->isHTML(false);
            $mail->Subject = $subject;
            $mail->Body    = "Name: $name\nEmail: $email\nPhone: $phone\n\nMessage:\n$message";

            $mail->send();
            $success = true;
        } catch (Exception $e) {
            $error = "Mailer error: " . $mail->ErrorInfo;
        }
    }
}
?>

<?php if ($success): ?>
    <script>
        alert('Your message has been sent to the DMC Party email!');
        window.location.href = 'index.html';
    </script>
<?php elseif ($error): ?>
    <script>
        alert('Error: <?= addslashes($error) ?>');
        window.history.back();
    </script>
<?php endif; ?>


<!DOCTYPE html>
<html lang="en">
    <meta charset="utf-8">
    <title>DMC Party</title>
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <meta content="" name="keywords">
    <meta content="" name="description">

    <!-- Favicon -->
    <link href="img/favicon.ico" rel="icon">

    <!-- Google Web Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&family=Roboto:wght@700;800&display=swap"
        rel="stylesheet">

    <!-- Icon Font Stylesheet -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.10.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.4/font/bootstrap-icons.css">

    <!-- Libraries Stylesheet -->
    <link href="lib/animate/animate.min.css" rel="stylesheet">
    <link href="lib/owlcarousel/assets/owl.carousel.min.css" rel="stylesheet">

    <!-- Customized Bootstrap Stylesheet -->
    <link href="css/bootstrap.min.css" rel="stylesheet">

    <!-- Template Stylesheet -->
    <link href="css/style.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/wow/1.1.2/wow.min.js"></script>

<script>
  new WOW().init();
</script>
</head>
<body>
    <!-- Spinner Start -->
    <div id="spinner"
        class="show bg-white position-fixed translate-middle w-100 vh-100 top-50 start-50 d-flex align-items-center justify-content-center">
        <div class="spinner-border " role="status" style="width: 3rem; height: 3rem; color: #033298;"></div>
    </div>
    <!-- Spinner End -->


    <!-- Topbar Start -->
    <div class="container-fluid d-none d-lg-flex wow fadeIn" data-wow-delay="0.1s"
        style="background-color: #033298; color: #fff;">
        <div class="container py-3">
            <div class="d-flex align-items-center">
                <a href="index.html" class="navbar-brand me-4"
                    style="display: flex; align-items: center; height: 50%; padding: 0;">
                    <img src="img/DMC LOGO.jpg" alt="WELDORK Logo"
                        style="height: 120px; object-fit: contain; display: block;">
                </a>

                <div class="ms-auto d-flex align-items-center">
                    <small class="ms-4"><i class="fa fa-map-marker-alt me-3"></i>Oleander Road, Nyali, Mombasa,
                        Kenya</small>
                    <small class="ms-4"><i class="fa fa-envelope me-3"></i>dmcparty@gmail.com</small>
                    <small class="ms-4"><i class="fa fa-phone-alt me-3"></i>+254 712 345 678</small>
                    <div class="ms-3 d-flex">
                        <a class="btn btn-sm-square btn-light  ms-2" style="color:#633534 ;" href="#"><i
                                class="fab fa-facebook-f"></i></a>
                        <a class="btn btn-sm-square btn-light ms-2" style="color:#633534 ; " href="#"><i
                                class="fab fa-twitter"></i></a>
                        <a class="btn btn-sm-square btn-light  ms-2" style="color:#633534 ;" href="#"><i
                                class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Topbar End -->

    <!-- Navbar Start -->
    <div class="container-fluid bg-white sticky-top wow fadeIn" data-wow-delay="0.1s">
        <div class="container">
            <nav class="navbar navbar-expand-lg bg-white navbar-light p-lg-0">
                <a href="index.html" class="navbar-brand d-lg-none">
                    <h1 class="fw-bold m-0"></h1>
                </a>
                <button type="button" class="navbar-toggler me-0" data-bs-toggle="collapse"
                    data-bs-target="#navbarCollapse">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarCollapse">
                    <div class="navbar-nav">
                        <a href="index.html" class="nav-item nav-link active">Home</a>
                        <a href="about.html" class="nav-item nav-link">About</a>
                        <a href="service.html" class="nav-item nav-link">Membership</a>
                        <a href="contact.php" class="nav-item nav-link">Contact</a>
                        
                    </div>

                </div>
                <div class="ms-auto d-none d-lg-block">
                    <a href="#" class="btn py-2 px-3"
                        style="background-color: #033298; color: #fff; border: none; transition: all 0.3s ease; display: inline-block;">
                        Donate
                    </a>
                </div>


        </div>
        </nav>
    </div>
    </div>
    <!-- Navbar End -->
    
    <!-- Contact Page Header Start -->
    <div class="container-fluid" style="background: linear-gradient(to right, #033298, #001f4d); padding: 80px 0;">
        <div class="container">
            <div class="row align-items-center justify-content-center text-white">
                <!-- Text Column -->
                <div class="col-md-7 text-center text-md-start wow zoomIn" data-wow-delay="0.2s" style="animation-delay: 0.2s; animation-duration: 1.2s;">
                    <h1 class="display-4 fw-bold mb-3" style="text-transform: uppercase;">Get in Touch</h1>
                    <p class="lead mb-0" style="font-size: 1.2rem;">
                        We believe in conversations that spark change. Reach out to DMC to share your ideas, ask questions, or collaborate to shape a better Kenya.
                    </p>
                </div>
    
                <!-- Icon Column -->
                <div class="col-md-5 text-center mt-4 mt-md-0 wow bounceIn" data-wow-delay="0.6s" style="animation-delay: 0.6s; animation-duration: 1.5s;">
                    <div style="background: #ffffff; border-radius: 50%; width: 150px; height: 150px; display: flex; align-items: center; justify-content: center; margin: auto;">
                        <i class="bi bi-chat-dots-fill" style="font-size: 60px; color: #033298;"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Contact Page Header End -->
    
<div class="pt-6 pb-6">
    <div class="container-fluid appoinment py-5 wow fadeIn" data-wow-delay="0.1s" style="background-color: #033298;">
        <div class="container pt-5">
            <div class="row gy-5 gx-0">

                <!-- Contact Info -->
                <div class="col-lg-6 pe-lg-5 wow fadeIn" data-wow-delay="0.3s">
                    <h1 class="display-6 text-uppercase text-white mb-4">Get in Touch with the Democratic Movement for Change (DMC)</h1>
                    <p class="text-white mb-5 wow fadeIn" data-wow-delay="0.4s">
                        Whether you have questions, suggestions, or want to get involved — we’d love to hear from you. Your voice matters. Let’s build a just, united, and people-first Kenya together.
                    </p>
                    <div class="d-flex align-items-start wow fadeIn" data-wow-delay="0.5s">
                        <div class="btn-lg-square bg-white">
                            <i class="bi bi-envelope-at text-dark fs-3"></i>
                        </div>
                        <div class="ms-3">
                            <h6 class="text-white text-uppercase">Mail Us</h6>
                            <span class="text-white">dmcparty@gmail.com</span>
                        </div>
                    </div>
                    <hr class="bg-white">
                    <div class="d-flex align-items-start wow fadeIn" data-wow-delay="0.6s">
                        <div class="btn-lg-square bg-white">
                            <i class="bi bi-telephone text-dark fs-3"></i>
                        </div>
                        <div class="ms-3">
                            <h6 class="text-white text-uppercase">Call Us</h6>
                            <span class="text-white">+254 712 345 678</span>
                        </div>
                    </div>
                    <hr class="bg-white">
                    <div class="d-flex align-items-start wow fadeIn" data-wow-delay="0.7s">
                        <div class="btn-lg-square bg-white">
                            <i class="bi bi-geo-alt text-dark fs-3"></i>
                        </div>
                        <div class="ms-3">
                            <h6 class="text-white text-uppercase">Visit Us</h6>
                            <span class="text-white">Oleander Road, Nyali, Mombasa, Kenya</span>
                        </div>
                    </div>
                </div>

                <!-- Contact Form (Updated with functional fields) -->
                <div class="col-lg-6 mb-n5 wow fadeIn" data-wow-delay="0.8s">
                    <div class="bg-white p-5 rounded shadow">
                        <h2 class="text-uppercase mb-4" style="color:#033298;">Send Us a Message</h2>
                        <form method="POST" action="" class="row g-3">
                            <!-- CSRF token if using Laravel -->
                            <!--{{-- @csrf --}}-->
                            <div class="col-sm-6">
                                <div class="form-floating">
                                    <input type="text" name="name" class="form-control border-0 bg-light" id="name" placeholder="Your Name" required>
                                    <label for="name">Your Name</label>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-floating">
                                    <input type="email" name="email" class="form-control border-0 bg-light" id="mail" placeholder="Your Email" required>
                                    <label for="mail">Your Email</label>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-floating">
                                    <input type="text" name="phone" class="form-control border-0 bg-light" id="mobile" placeholder="Your Phone">
                                    <label for="mobile">Your Phone</label>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-floating">
                                    <input type="text" name="subject" class="form-control border-0 bg-light" id="subject" placeholder="Subject" required>
                                    <label for="subject">Subject</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="form-floating">
                                    <textarea name="message" class="form-control border-0 bg-light" placeholder="Your Message" id="message" style="height: 130px" required></textarea>
                                    <label for="message">Message</label>
                                </div>
                            </div>
                            <div class="col-12 text-center">
                                <button class="btn w-100 py-3 text-white" type="submit" style="background-color:#033298;">Submit Now</button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Google Map Embed -->
    <div class="container-fluid px-0 wow fadeInUp" data-wow-delay="0.5s">
        <iframe class="w-100" height="500"
            src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3988.731360974193!2d39.70859731463925!3d-4.042642346110004!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x1840137339d1823b%3A0x8b0f51a27632f4a6!2sNyali%2C%20Mombasa!5e0!3m2!1sen!2ske!4v1663153505746!5m2!1sen!2ske"
            frameborder="0" style="border:0;" allowfullscreen="" aria-hidden="false" tabindex="0"></iframe>
    </div>
</div>
<!-- Contact End -->

<!-- Scripts -->
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.1/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="lib/wow/wow.min.js"></script>
<script src="lib/easing/easing.min.js"></script>
<script src="lib/waypoints/waypoints.min.js"></script>
<script src="lib/counterup/counterup.min.js"></script>
<script src="lib/owlcarousel/owl.carousel.min.js"></script>
<script src="js/main.js"></script>
</body>
</html>
