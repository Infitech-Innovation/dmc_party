<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

echo json_encode([
    'ok'            => true,
    'authenticated' => is_admin_logged_in(),
    'user'          => $_SESSION['dmc_admin_user'] ?? null,
]);