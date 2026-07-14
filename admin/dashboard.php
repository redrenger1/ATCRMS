<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireAdmin();

$pageTitle  = 'Admin Dashboard';
$activeMenu = 'dashboard';
$pdo        = db();

$totalEmployers  = $pdo->query("SELECT COUNT(*) FROM employers")->fetchColumn();
$compliant       = $pdo->query("SELECT COUNT(*) FROM employers WHERE compliance='compliant'")->fetchColumn();
$nonCompliant    = $pdo->query("SELECT COUNT(*) FROM employers WHERE compliance='non-compliant'")->fetchColumn();
$totalEmployees  = $pdo->query("SELECT COUNT(*) FROM employees WHERE active=1")->fetchColumn();
$totalRevenue    = $pdo->query("SELECT COALESCE(SUM(total_paid),0) FROM paye_records")->fetchColumn();
$totalDue        = $pdo->query("SELECT COALESCE(SUM(total_due),0) FROM paye_records")->fetchColumn();
$outstanding     = max(0, $totalDue - $totalRevenue);
$complianceRate  = $totalEmployers > 0 ? ($compliant / $totalEmployers) * 100 : 0;

// Monthly revenue 2026
$year = date('Y');
$monthlyRevData = [];
$stmt = $pdo->prepare("SELECT pay_month, SUM(total_paid) as revenue FROM paye_records WHERE pay_month LIKE ? GROUP BY pay_month ORDER BY pay_month");
$stmt->execute(["$year-%"]);
foreach ($stmt->fetchAll() as $r) {
    $m = (int)explode('-', $r['pay_month'])[1];
    $monthlyRevData[$m] = floatval($r['revenue']);
}

$employers = $pdo->query("
  SELECT e.*, u.email, u.last_login,
    (SELECT COUNT(*) FROM employees em WHERE em.employer_id=e.id AND em.active=1) as emp_count,
    (SELECT COALESCE(SUM(total_paid),0) FROM paye_records p WHERE p.employer_id=e.id) as total_paid
  FROM employers e JOIN users u ON u.id=e.user_id
  ORDER BY e.created_at DESC
")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h2>Revenue Monitoring Dashboard</h2>
    <p><?= date('l, F j, Y') ?></p>
  </div>
  <a href="<?= BASE_URL ?>/admin/reports.php" class="btn btn-primary"><i class="bi bi-file-earmark-bar-graph"></i> Generate Report</a>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-4">
    <div class="stat-card"><div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
      <div><div class="stat-val" style="font-size:14px"><?= fmtNairaK($totalRevenue) ?></div><div class="stat-lbl">Revenue Collected</div></div></div>
  </div>
  <div class="col-6 col-lg-4">
    <div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-triangle"></i></div>
      <div><div class="stat-val" style="font-size:14px"><?= fmtNairaK($outstanding) ?></div><div class="stat-lbl">Outstanding Balance</div></div></div>
  </div>
  <div class="col-6 col-lg-4">
    <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-building"></i></div>
      <div><div class="stat-val"><?= $totalEmployers ?></div><div class="stat-lbl">Registered Employers</div></div></div>
  </div>
</div>
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-4">
    <div class="stat-card"><div class="stat-icon green"><i class="bi bi-shield-check"></i></div>
      <div><div class="stat-val"><?= $compliant ?></div><div class="stat-lbl">Compliant Employers</div></div></div>
  </div>
  <div class="col-6 col-lg-4">
    <div class="stat-card"><div class="stat-icon orange"><i class="bi bi-shield-x"></i></div>
      <div><div class="stat-val"><?= $nonCompliant ?></div><div class="stat-lbl">Non-Compliant</div></div></div>
  </div>
  <div class="col-6 col-lg-4">
    <div class="stat-card"><div class="stat-icon purple"><i class="bi bi-people"></i></div>
      <div><div class="stat-val"><?= $totalEmployees ?></div><div class="stat-lbl">Total Employees</div></div></div>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="atc-card">
      <div class="atc-card-head"> Monthly Revenue — <?= $year ?></div>
      <div class="atc-card-body">
        <div class="chart-container"><canvas id="revenueChart"></canvas></div>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="atc-card h-100">
      <div class="atc-card-head"> Compliance Rate</div>
      <div class="atc-card-body d-flex flex-column align-items-center justify-content-center">
        <div class="chart-container" style="height:160px;width:160px"><canvas id="donutChart"></canvas></div>
        <div class="text-center mt-2">
          <div class="fw-bold" style="font-size:26px;color:#00B894"><?= number_format($complianceRate, 1) ?>%</div>
          <div class="text-muted small">Compliance Rate</div>
        </div>
        <div class="d-flex gap-2 mt-2 flex-wrap justify-content-center" style="font-size:11px">
          <span class="badge-status bg-success-subtle text-success">✅ <?= $compliant ?> Compliant</span>
          <span class="badge-status bg-danger-subtle text-danger">⚠️ <?= $nonCompliant ?> Non-Compliant</span>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="atc-card">
  <div class="atc-card-head d-flex justify-content-between align-items-center">
    🏢 All Employers
    <a href="<?= BASE_URL ?>/admin/employers.php" class="btn btn-sm btn-outline-secondary">View All</a>
  </div>
  <div class="table-responsive">
    <table class="atc-table">
      <thead><tr><th>Company</th><th>TIN</th><th>Industry</th><th>Employees</th><th>Revenue</th><th>Compliance</th><th>Last Login</th></tr></thead>
      <tbody>
        <?php foreach ($employers as $i => $e): ?>
        <tr style="background:<?= $i%2===0?'#fff':'#FAFBFD' ?>">
          <td><div class="fw-semibold"><?= sanitize($e['company']) ?></div><div class="text-muted small"><?= sanitize($e['email']) ?></div></td>
          <td class="mono text-muted small"><?= sanitize($e['tin']) ?></td>
          <td><?= sanitize($e['industry'] ?? '—') ?></td>
          <td class="text-center"><?= $e['emp_count'] ?></td>
          <td class="mono"><?= fmtNairaK($e['total_paid']) ?></td>
          <td><?= badgeHtml($e['compliance']) ?></td>
          <td class="text-muted small"><?= $e['last_login'] ? date('d M Y', strtotime($e['last_login'])) : 'Never' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
new Chart(document.getElementById('donutChart'), {
  type: 'doughnut',
  data: {
    datasets: [{ data: [<?= $compliant ?>, <?= $nonCompliant ?>, <?= max(0,$totalEmployers-$compliant-$nonCompliant) ?>],
      backgroundColor: ['#00B894','#D63031','#E2E8F0'],
      borderWidth: 0 }]
  },
  options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, cutout: '72%' }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
