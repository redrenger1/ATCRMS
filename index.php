<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

startSecureSession();
if (isLoggedIn()) {
    header('Location: ' . BASE_URL . ($_SESSION['role'] === 'admin' ? '/admin/dashboard.php' : '/employer/dashboard.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $stmt = db()->prepare("SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();

        // Support plain-text fallback for seed users (for easy demo setup)
        $validPass = $user && (
            password_verify($password, $user['password']) ||
            $password === $user['password']  // plain-text match for seed data
        );

        if ($validPass) {
            $_SESSION['user_id']     = $user['id'];
            $_SESSION['username']    = $user['username'];
            $_SESSION['role']        = $user['role'];
            $_SESSION['last_active'] = time();

            if ($user['role'] === 'employer') {
                $emp = db()->prepare("SELECT id FROM employers WHERE user_id = ?");
                $emp->execute([$user['id']]);
                $e = $emp->fetch();
                $_SESSION['employer_id'] = $e['id'] ?? null;
            }
            db()->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
            logActivity('login', 'User logged in');
            header('Location: ' . BASE_URL . ($user['role'] === 'admin' ? '/admin/dashboard.php' : '/employer/dashboard.php'));
            exit;
        } else {
            $error = 'Invalid username or password.';
        }
    } else {
        $error = 'Please enter username and password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — ATCRMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card">
    <div class="text-center mb-4">
      <div class="auth-icon">🛡</div>
      <h2 class="fw-800 mb-1" style="font-size:22px;font-weight:800;color:#0A3D62">ATCRMS</h2>
      <p class="text-muted" style="font-size:11px">Automated Tax Compliance &amp; Revenue Monitoring System</p>
    </div>

    <?php if (isset($_GET['timeout'])): ?>
      <div class="alert alert-warning py-2 small">⏰ Session expired. Please sign in again.</div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2 small"> <?= sanitize($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <input type="hidden" name="action" value="login">
      <div class="mb-3">
        <label class="form-label">Username or Email</label>
        <input type="text" name="username" class="form-control" placeholder="Enter username or email" required autofocus>
      </div>
      <div class="mb-3">
        <label class="form-label">Password</label>
        <input type="password" name="password" class="form-control" placeholder="Enter password" required>
      </div>
      <button type="submit" class="btn btn-primary w-100 py-2"> Sign In</button>
    </form>

    <div class="text-center mt-3" style="font-size:13px">
      New employer? <a href="<?= BASE_URL ?>/register.php" class="fw-bold text-decoration-none" style="color:#0A3D62">Register your company →</a>
    </div>

    <div class="mt-3 p-3 rounded-3" style="background:#F4F7FB;font-size:12px">
      <!-- <strong class="d-block mb-2">🚀 Quick Login (Demo)</strong>
      <div class="d-flex flex-column gap-2">
        <button type="button" class="btn btn-sm py-2 text-start text-white" style="background:#0A3D62;border-radius:7px" onclick="quickLogin('admin','Admin@1234')">
          👑 Admin — admin / Admin@1234
        </button>
        <button type="button" class="btn btn-sm py-2 text-start text-white" style="background:#00B894;border-radius:7px" onclick="quickLogin('techhub','Employer@1234')">
          🏢 TechHub Nigeria — techhub / Employer@1234
        </button>
        <button type="button" class="btn btn-sm py-2 text-start text-white" style="background:#636E72;border-radius:7px" onclick="quickLogin('zenith','Zenith@1234')">
          🏭 Zenith Plastics — zenith / Zenith@1234
        </button>
      </div> -->
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function quickLogin(u, p) {
  document.querySelector('[name=username]').value = u;
  document.querySelector('[name=password]').value = p;
  document.querySelector('form').submit();
}
</script>
</body>
</html>
