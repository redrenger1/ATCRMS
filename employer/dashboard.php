<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai_predictor.php';
requireEmployer();

$pageTitle  = 'Dashboard';
$activeMenu = 'dashboard';
$user       = currentUser();
$empId      = $user['employer_id'];
$pdo        = db();

$employer = $pdo->prepare("SELECT * FROM employers WHERE id = ?");
$employer->execute([$empId]);
$employer = $employer->fetch();

$employees = $pdo->prepare("SELECT * FROM employees WHERE employer_id = ? AND active = 1 ORDER BY first_name");
$employees->execute([$empId]);
$employees = $employees->fetchAll();

$totalPayroll   = array_sum(array_column($employees, 'annual_salary'));
$totalAnnualPAYE = 0;
foreach ($employees as $e) {
  $rentRelief = !empty($e['rra_eligible']) ? (float)($e['annual_rent_paid'] ?? 0) : 0.0;
  $totalAnnualPAYE += computePAYE((float)$e['annual_salary'], $rentRelief)['annualTax'];
}
$monthlyPAYE = $totalAnnualPAYE / 12;

$payments = $pdo->prepare("SELECT * FROM paye_records WHERE employer_id = ? ORDER BY pay_month DESC LIMIT 6");
$payments->execute([$empId]);
$payments = $payments->fetchAll();

$aiInsights = ai_employerInsights($empId);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-start">
  <div>
    <h2>Welcome back, <?= sanitize($employer['company']) ?></h2>
    <p>TIN: <?= sanitize($employer['tin']) ?> &nbsp;|&nbsp; <?= date('l, F j, Y') ?></p>
  </div>
  <?= badgeHtml($employer['compliance']) ?>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-people-fill"></i></div>
      <div><div class="stat-val"><?= count($employees) ?></div><div class="stat-lbl">Active Employees</div></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card">
      <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
      <div><div class="stat-val" style="font-size:15px"><?= fmtNairaK($totalPayroll) ?></div><div class="stat-lbl">Annual Payroll</div></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card">
      <div class="stat-icon orange"><i class="bi bi-receipt"></i></div>
      <div><div class="stat-val" style="font-size:15px"><?= fmtNairaK($totalAnnualPAYE) ?></div><div class="stat-lbl">Annual PAYE</div></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card">
      <div class="stat-icon purple"><i class="bi bi-calendar-event"></i></div>
      <div><div class="stat-val" style="font-size:15px"><?= fmtNairaK($monthlyPAYE) ?></div><div class="stat-lbl">Monthly PAYE Due</div></div>
    </div>
  </div>
</div>


<!-- ── AI Insights ─────────────────────────────────────── -->
<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="atc-card">
      <div class="atc-card-head d-flex align-items-center">
         AI Next-Month PAYE Forecast
        <span class="ms-auto badge bg-primary">OLS Regression</span>
      </div>
      <div class="atc-card-body">
        <div class="mono fw-bold" style="font-size:26px;color:#1A5276">
          <?= fmtNaira($aiInsights['next_month']['forecast']) ?>
        </div>
        <div class="small text-muted mt-1">
          Trend: <strong><?= ucfirst($aiInsights['next_month']['trend']) ?></strong>
          &nbsp;|&nbsp; Confidence (R²): <strong><?= $aiInsights['next_month']['confidence'] ?>%</strong>
          &nbsp;|&nbsp; <?= $aiInsights['next_month']['basis'] ?>
        </div>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <?php
      $risk = $aiInsights['risk'];
      $riskCls = $risk['score'] < 20 ? 'success' : ($risk['score'] < 50 ? 'warning' : ($risk['score'] < 75 ? 'orange' : 'danger'));
    ?>
    <div class="atc-card">
      <div class="atc-card-head d-flex align-items-center">
         AI Compliance Risk Score
        <span class="ms-auto badge bg-<?= $riskCls === 'orange' ? 'warning' : $riskCls ?>"><?= $risk['label'] ?></span>
      </div>
      <div class="atc-card-body">
        <div class="d-flex align-items-baseline gap-2">
          <div class="mono fw-bold" style="font-size:26px;color:#1A5276"><?= $risk['score'] ?></div>
          <div class="text-muted small">/ 100</div>
        </div>
        <div class="progress mt-2" style="height:8px">
          <div class="progress-bar bg-<?= $riskCls === 'orange' ? 'warning' : $riskCls ?>" style="width: <?= $risk['score'] ?>%"></div>
        </div>
        <ul class="small text-muted mt-2 mb-0 ps-3">
          <?php foreach ($risk['reasons'] as $r): ?><li><?= sanitize($r) ?></li><?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <!-- Recent Payments -->
  <div class="col-lg-8">
    <div class="atc-card">
      <div class="atc-card-head"> Recent Payment History</div>
      <div class="table-responsive">
        <table class="atc-table">
          <thead><tr><th>Month</th><th>Amount Due</th><th>Amount Paid</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (empty($payments)): ?>
              <tr><td colspan="4" class="text-center text-muted p-4">No payments recorded yet.</td></tr>
            <?php else: foreach ($payments as $p):
              [$yr,$mn] = explode('-', $p['pay_month']);
            ?>
            <tr>
              <td><strong><?= monthFullName((int)$mn) . ' ' . $yr ?></strong></td>
              <td class="mono"><?= fmtNaira($p['total_due']) ?></td>
              <td class="mono"><?= fmtNaira($p['total_paid']) ?></td>
              <td><?= badgeHtml($p['status']) ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <!-- Quick Actions -->
  <div class="col-lg-4">
    <div class="atc-card">
      <div class="atc-card-head"> Quick Actions</div>
      <div class="atc-card-body d-flex flex-column gap-2">
        <a href="<?= BASE_URL ?>/employer/employees.php?action=add" class="btn btn-primary w-100 text-start"> Add New Employee</a>
        <a href="<?= BASE_URL ?>/employer/payments.php?action=record" class="btn btn-accent w-100 text-start"> Record PAYE Payment</a>
        <a href="<?= BASE_URL ?>/employer/paye.php" class="btn btn-outline-secondary w-100 text-start"> PAYE Calculator</a>
        <a href="<?= BASE_URL ?>/employer/compliance.php" class="btn btn-outline-secondary w-100 text-start"> View Compliance</a>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
