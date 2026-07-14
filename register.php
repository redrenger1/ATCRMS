<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

startSecureSession();
if (isLoggedIn()) { header('Location: ' . BASE_URL . '/employer/dashboard.php'); exit; }

$states = ['Abia','Adamawa','Akwa Ibom','Anambra','Bauchi','Bayelsa','Benue','Borno','Cross River','Delta','Ebonyi','Edo','Ekiti','Enugu','FCT - Abuja','Gombe','Imo','Jigawa','Kaduna','Kano','Katsina','Kebbi','Kogi','Kwara','Lagos','Nasarawa','Niger','Ogun','Ondo','Osun','Oyo','Plateau','Rivers','Sokoto','Taraba','Yobe','Zamfara'];
$industries = ['Information Technology','Manufacturing','Finance & Banking','Healthcare','Education','Oil & Gas','Agriculture','Retail & Commerce','Construction','Telecommunications','Media & Entertainment','Transportation','Hospitality','Legal Services','Other'];

$error = $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $company  = trim($_POST['company'] ?? '');
    $tin      = trim($_POST['tin'] ?? '');
    $rc       = trim($_POST['rc'] ?? '');
    $industry = trim($_POST['industry'] ?? '');
    $state    = trim($_POST['state'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';

    // Validate
    if (!$company || !$tin || !$username || !$email || !$password)
        $error = 'Please fill all required fields.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))
        $error = 'Please enter a valid email address.';
    elseif (strlen($password) < 8)
        $error = 'Password must be at least 8 characters.';
    elseif ($password !== $confirm)
        $error = 'Passwords do not match.';
    else {
        $pdo = db();
        // Duplicate checks
        $check = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
        $check->execute([$username, $email]);
        if ($check->fetch()) {
            $error = 'Username or email already registered.';
        } else {
            $checkTin = $pdo->prepare("SELECT id FROM employers WHERE tin = ? LIMIT 1");
            $checkTin->execute([$tin]);
            if ($checkTin->fetch()) {
                $error = 'TIN already registered in the system.';
            } else {
                // Create user
                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $pdo->prepare("INSERT INTO users (username,email,password,role) VALUES (?,?,?,'employer')")
                    ->execute([$username, $email, $hash]);
                $userId = $pdo->lastInsertId();
                // Create employer
                $pdo->prepare("INSERT INTO employers (user_id,company,tin,rc_number,industry,state,phone,compliance) VALUES (?,?,?,?,?,?,?,'pending')")
                    ->execute([$userId, $company, $tin, $rc, $industry, $state, $phone]);
                logActivity('register', "New employer registered: $company");
                $success = 'Registration successful! You can now log in.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register — ATCRMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
</head>
<body>
<div class="auth-wrapper" style="align-items:flex-start;padding-top:40px;padding-bottom:40px">
  <div class="auth-card" style="max-width:560px">
    <div class="text-center mb-4">
      <div class="auth-icon">🏢</div>
      <h2 style="font-size:20px;font-weight:800;color:#0A3D62">Register Your Company</h2>
      <p class="text-muted" style="font-size:11px">Create an ATCRMS employer account</p>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2 small"> <?= sanitize($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div class="alert alert-success py-2 small">
        ✅ <?= sanitize($success) ?>
        <a href="<?= BASE_URL ?>/index.php" class="fw-bold ms-1">Login now →</a>
      </div>
    <?php endif; ?>

    <?php if (!$success): ?>
    <form method="POST" action="">
      <p class="fw-bold mb-2" style="font-size:11px;text-transform:uppercase;color:#0A3D62;letter-spacing:.6px;border-bottom:2px solid #E2E8F0;padding-bottom:6px"> Company Information</p>
      <div class="mb-3">
        <label class="form-label">Company Name <span class="text-danger">*</span></label>
        <input type="text" name="company" class="form-control" placeholder="e.g. TechHub Nigeria Ltd" required value="<?= sanitize($_POST['company'] ?? '') ?>">
      </div>
      <div class="row g-3 mb-3">
        <div class="col-6">
          <label class="form-label">TIN (Tax ID) <span class="text-danger">*</span></label>
          <input type="text" name="tin" class="form-control" placeholder="e.g. TIN-001-234567" required value="<?= sanitize($_POST['tin'] ?? '') ?>">
        </div>
        <div class="col-6">
          <label class="form-label">RC Number</label>
          <input type="text" name="rc" class="form-control" placeholder="e.g. RC-456789" value="<?= sanitize($_POST['rc'] ?? '') ?>">
        </div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-6">
          <label class="form-label">Industry</label>
          <select name="industry" class="form-select">
            <option value="">Select industry</option>
            <?php foreach ($industries as $ind): ?>
              <option value="<?= $ind ?>" <?= ($_POST['industry'] ?? '') === $ind ? 'selected' : '' ?>><?= $ind ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6">
          <label class="form-label">State</label>
          <select name="state" class="form-select">
            <option value="">Select state</option>
            <?php foreach ($states as $s): ?>
              <option value="<?= $s ?>" <?= ($_POST['state'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label">Phone Number</label>
        <input type="text" name="phone" class="form-control" placeholder="e.g. 08012345678" value="<?= sanitize($_POST['phone'] ?? '') ?>">
      </div>

      <p class="fw-bold mb-2 mt-4" style="font-size:11px;text-transform:uppercase;color:#0A3D62;letter-spacing:.6px;border-bottom:2px solid #E2E8F0;padding-bottom:6px"> Account Credentials</p>
      <div class="row g-3 mb-3">
        <div class="col-6">
          <label class="form-label">Username <span class="text-danger">*</span></label>
          <input type="text" name="username" class="form-control" placeholder="Choose a username" required value="<?= sanitize($_POST['username'] ?? '') ?>">
        </div>
        <div class="col-6">
          <label class="form-label">Email Address <span class="text-danger">*</span></label>
          <input type="email" name="email" class="form-control" placeholder="company@email.com" required value="<?= sanitize($_POST['email'] ?? '') ?>">
        </div>
      </div>
      <div class="row g-3 mb-4">
        <div class="col-6">
          <label class="form-label">Password <span class="text-danger">*</span></label>
          <input type="password" name="password" id="pw" class="form-control" placeholder="Min. 8 characters" required minlength="8" oninput="pwStrength(this.value)">
          <div class="d-flex gap-1 mt-1" id="pw-bars">
            <div class="flex-fill" style="height:4px;border-radius:2px;background:#E2E8F0" id="bar1"></div>
            <div class="flex-fill" style="height:4px;border-radius:2px;background:#E2E8F0" id="bar2"></div>
            <div class="flex-fill" style="height:4px;border-radius:2px;background:#E2E8F0" id="bar3"></div>
          </div>
          <small id="pw-label" class="text-muted" style="font-size:10px"></small>
        </div>
        <div class="col-6">
          <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
          <input type="password" name="confirm" class="form-control" placeholder="Repeat password" required>
        </div>
      </div>
      <button type="submit" class="btn btn-primary w-100 py-2"> Register Company</button>
    </form>
    <?php endif; ?>

    <div class="text-center mt-3" style="font-size:13px">
      Already have an account? <a href="<?= BASE_URL ?>/index.php" class="fw-bold text-decoration-none" style="color:#0A3D62">Sign in →</a>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function pwStrength(v) {
  const colors = ['#E17055','#F39C12','#00B894'];
  const labels = ['Weak','Medium','Strong'];
  const lvl = v.length >= 16 ? 2 : v.length >= 12 ? 1 : v.length >= 8 ? 0 : -1;
  ['bar1','bar2','bar3'].forEach((id,i) => {
    document.getElementById(id).style.background = i <= lvl ? colors[lvl] : '#E2E8F0';
  });
  document.getElementById('pw-label').textContent = lvl >= 0 ? 'Strength: ' + labels[lvl] : '';
}
</script>
</body>
</html>
