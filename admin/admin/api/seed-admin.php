<?php
declare(strict_types=1);

// Change this to a long random string before uploading.
const SEED_KEY = 'poiuytrewqasdfghjklmnbvcxz';

$providedKey = $_POST['key'] ?? $_GET['key'] ?? '';
if (!is_string($providedKey) || !hash_equals(SEED_KEY, $providedKey)) {
    http_response_code(403);
    exit('Forbidden — edit SEED_KEY in this file and pass ?key=...');
}

require_once __DIR__ . '/../../config.php';

$message = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $fullName = trim((string) ($_POST['full_name'] ?? 'Administrator'));
    $password = (string) ($_POST['password'] ?? '');
    $role     = (string) ($_POST['role'] ?? 'super_admin');

    $roles = ['super_admin', 'admin', 'reviewer'];

    if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $username)) {
        $error = 'Username must be 3–64 characters: letters, numbers, dot, underscore or hyphen.';
    } elseif (mb_strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif (!in_array($role, $roles, true)) {
        $error = 'Invalid role.';
    } elseif ($fullName === '' || mb_strlen($fullName) > 150) {
        $error = 'Full name is required (max 150 chars).';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $sql = "INSERT INTO admins (username, full_name, password_hash, role, status)
                    VALUES (?, ?, ?, ?, 'active')
                    ON DUPLICATE KEY UPDATE
                      full_name = VALUES(full_name),
                      password_hash = VALUES(password_hash),
                      role = VALUES(role),
                      status = 'active',
                      failed_attempts = 0,
                      locked_until = NULL";
            $stmt = db()->prepare($sql);
            $stmt->execute([$username, $fullName, $hash, $role]);
            $message = "Admin '$username' is ready. Log in at /admin/login.html. DELETE seed-admin.php now.";
        } catch (Throwable $e) {
            error_log('DMC seed-admin failed: ' . $e->getMessage());
            $error = 'Database error — make sure the admins table exists and .env DB credentials are correct.';
        }
    }
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Seed DMC Admin</title>
  <style>
    body { font-family: system-ui, sans-serif; background:#f4f6fb; margin:0; padding:40px; }
    .card { max-width:460px; margin:0 auto; background:#fff; border:1px solid #e6e9f0; border-radius:12px; padding:24px; }
    h1 { font-size:22px; margin:0 0 16px; }
    label { display:block; font-size:13px; font-weight:700; margin:12px 0 6px; }
    input, select { width:100%; padding:10px; border:1px solid #d0d5dd; border-radius:8px; box-sizing:border-box; }
    button { margin-top:18px; width:100%; padding:11px; border:0; border-radius:8px; background:#003297; color:#fff; font-weight:800; cursor:pointer; }
    .msg { padding:10px 12px; border-radius:8px; margin-bottom:14px; font-size:13px; }
    .ok { background:#eaf8f1; color:#0f6b2a; border:1px solid #b7e4c7; }
    .err { background:#fff3f3; color:#a33a3a; border:1px solid #f7c8c8; }
  </style>
</head>
<body>
  <div class="card">
    <h1>DMC Admin Seeder</h1>
    <?php if ($message !== ''): ?><div class="msg ok"><?= h($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="key" value="<?= h((string) $providedKey) ?>" />
      <label for="username">Username</label>
      <input id="username" name="username" required value="admin" />
      <label for="full_name">Full name</label>
      <input id="full_name" name="full_name" required value="Administrator" />
      <label for="password">Password (min 8 chars)</label>
      <input id="password" name="password" type="password" required />
      <label for="role">Role</label>
      <select id="role" name="role">
        <option value="super_admin">Super Admin</option>
        <option value="admin">Admin</option>
        <option value="reviewer">Reviewer</option>
      </select>
      <button type="submit">Create / Reset Admin</button>
    </form>
  </div>
</body>
</html>