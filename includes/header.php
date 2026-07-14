<?php
// includes/header.php — call after setting $pageTitle and $activeMenu
$user = currentUser();
$isAdmin = $user['role'] === 'admin';

// Get employer info if needed
$employer = null;
if (!$isAdmin && !empty($user['employer_id'])) {
    $stmt = db()->prepare("SELECT * FROM employers WHERE id = ?");
    $stmt->execute([$user['employer_id']]);
    $employer = $stmt->fetch();
}

$navItems = $isAdmin
    ? [
        ['url' => BASE_URL.'/admin/dashboard.php',   'icon' => 'bi-speedometer2',   'label' => 'Dashboard',   'key' => 'dashboard'],
        ['url' => BASE_URL.'/admin/employers.php',    'icon' => 'bi-building',        'label' => 'Employers',   'key' => 'employers'],
        ['url' => BASE_URL.'/admin/revenue.php',      'icon' => 'bi-graph-up-arrow',  'label' => 'Revenue',     'key' => 'revenue'],
        ['url' => BASE_URL.'/admin/compliance.php',   'icon' => 'bi-shield-check',    'label' => 'Compliance',  'key' => 'compliance'],
        ['url' => BASE_URL.'/admin/reports.php',      'icon' => 'bi-file-earmark-bar-graph', 'label' => 'Reports', 'key' => 'reports'],
        ['url' => BASE_URL.'/admin/ai_insights.php',  'icon' => 'bi-stars',           'label' => 'AI Insights ', 'key' => 'ai_insights'],

      ]
    : [
        ['url' => BASE_URL.'/employer/dashboard.php',  'icon' => 'bi-speedometer2', 'label' => 'Dashboard',   'key' => 'dashboard'],
        ['url' => BASE_URL.'/employer/employees.php',  'icon' => 'bi-people',        'label' => 'Employees',   'key' => 'employees'],
        ['url' => BASE_URL.'/employer/paye.php',       'icon' => 'bi-calculator',    'label' => 'PAYE Calc',   'key' => 'paye'],
        ['url' => BASE_URL.'/employer/payments.php',   'icon' => 'bi-credit-card',   'label' => 'Payments',    'key' => 'payments'],
        ['url' => BASE_URL.'/employer/compliance.php', 'icon' => 'bi-check-circle',  'label' => 'Compliance',  'key' => 'compliance'],
        ['url' => BASE_URL.'/employer/ai_insights.php','icon' => 'bi-stars',         'label' => 'AI Insights ', 'key' => 'ai_insights'],

      ];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= sanitize($pageTitle ?? 'ATCRMS') ?> — ATCRMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
</head>
<body>
<div class="app-wrapper">

  <!-- ── SIDEBAR ─────────────────────────────────────────── -->
  <aside class="sidebar" id="sidebar">
    <div class="sb-brand">
      <div class="sb-icon">🛡</div>
      <div>
        <div class="sb-name">ATCRMS</div>
        <div class="sb-sub">Tax Compliance System</div>
      </div>
    </div>

    <div class="sb-user">
      <div class="sb-avatar"><?= strtoupper(substr($user['username'],0,1)) ?></div>
      <div>
        <div class="sb-uname"><?= sanitize($user['username']) ?></div>
        <div class="sb-role"><?= sanitize($user['role']) ?></div>
      </div>
    </div>

    <nav class="sb-nav">
      <?php foreach ($navItems as $item): ?>
      <a href="<?= $item['url'] ?>" class="sb-item <?= ($activeMenu ?? '') === $item['key'] ? 'active' : '' ?>">
        <i class="bi <?= $item['icon'] ?>"></i>
        <span><?= $item['label'] ?></span>
      </a>
      <?php endforeach; ?>
    </nav>

    <div class="sb-footer">
      <a href="<?= BASE_URL ?>/logout.php" class="sb-item sb-logout">
        <i class="bi bi-box-arrow-left"></i> <span>Logout</span>
      </a>
    </div>
  </aside>

  <!-- ── MAIN ─────────────────────────────────────────────── -->
  <div class="main-wrapper">
    <header class="topbar">
      <div class="d-flex align-items-center gap-3">
        <button class="btn btn-sm d-lg-none" id="sidebarToggle"><i class="bi bi-list fs-5"></i></button>
        <span class="topbar-title"><?= sanitize($employer['company'] ?? ($isAdmin ? 'Admin Panel' : 'Dashboard')) ?></span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <?php if ($employer): ?>
          <?= badgeHtml($employer['compliance']) ?>
        <?php endif; ?>
        <span class="badge bg-light text-secondary border">NTA 2025</span>
      </div>
    </header>

    <div class="main-content">
      <?php showFlash(); ?>
