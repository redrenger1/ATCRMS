<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireAdmin();

$pageTitle  = 'Reports';
$activeMenu = 'reports';
$pdo        = db();
$year       = intval($_GET['year'] ?? date('Y'));

$employers = $pdo->query("
  SELECT e.*, u.email,
    (SELECT COUNT(*) FROM employees em WHERE em.employer_id=e.id AND em.active=1) as emp_count,
    (SELECT COALESCE(SUM(total_due),0)  FROM paye_records p WHERE p.employer_id=e.id AND p.pay_month LIKE '$year-%') as total_due,
    (SELECT COALESCE(SUM(total_paid),0) FROM paye_records p WHERE p.employer_id=e.id AND p.pay_month LIKE '$year-%') as total_paid,
    (SELECT COUNT(*) FROM paye_records p WHERE p.employer_id=e.id AND p.status='paid' AND p.pay_month LIKE '$year-%') as paid_months
  FROM employers e JOIN users u ON u.id=e.user_id
  ORDER BY total_paid DESC
")->fetchAll();

$grandDue    = array_sum(array_column($employers, 'total_due'));
$grandPaid   = array_sum(array_column($employers, 'total_paid'));
$compliant   = count(array_filter($employers, fn($e) => $e['compliance'] === 'compliant'));
$nonComp     = count(array_filter($employers, fn($e) => $e['compliance'] === 'non-compliant'));
$totalEmps   = array_sum(array_column($employers, 'emp_count'));

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div><h2>Revenue Reports</h2><p>Generate and print PAYE compliance reports</p></div>
  <div class="d-flex gap-2">
    <div class="d-flex gap-1">
      <?php for ($y = date('Y'); $y >= date('Y')-3; $y--): ?>
        <a href="?year=<?= $y ?>" class="btn btn-sm <?= $y===$year?'btn-primary':'btn-outline-secondary' ?>"><?= $y ?></a>
      <?php endfor; ?>
    </div>
    <button class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print / PDF</button>
  </div>
</div>

<!-- KPI Row -->
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
      <div><div class="stat-val" style="font-size:14px"><?= fmtNairaK($grandPaid) ?></div><div class="stat-lbl">Collected <?= $year ?></div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-triangle"></i></div>
      <div><div class="stat-val" style="font-size:14px"><?= fmtNairaK(max(0,$grandDue-$grandPaid)) ?></div><div class="stat-lbl">Outstanding</div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-building"></i></div>
      <div><div class="stat-val"><?= count($employers) ?></div><div class="stat-lbl">Employers</div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon green"><i class="bi bi-shield-check"></i></div>
      <div><div class="stat-val"><?= $compliant ?></div><div class="stat-lbl">Compliant</div></div></div>
  </div>
</div>

<!-- Print Header (only visible when printing) -->
<div style="display:none" class="print-header">
  <h3>ATCRMS — Annual PAYE Revenue Report <?= $year ?></h3>
  <p>Generated: <?= date('d F Y H:i') ?> &nbsp;|&nbsp; Compliant: <?= $compliant ?>/<?= count($employers) ?> employers</p>
  <hr>
</div>

<div class="atc-card">
  <div class="atc-card-head">📊 Employer Compliance Summary — <?= $year ?></div>
  <div class="table-responsive">
    <table class="atc-table">
      <thead>
        <tr><th>#</th><th>Company</th><th>TIN</th><th>Employees</th><th>Amount Due</th><th>Amount Paid</th><th>Months Paid</th><th>Collection Rate</th><th>Status</th></tr>
      </thead>
      <tbody>
        <?php foreach ($employers as $i => $e):
          $rate = $e['total_due'] > 0 ? ($e['total_paid']/$e['total_due'])*100 : 0;
        ?>
        <tr style="background:<?= $i%2===0?'#fff':'#FAFBFD' ?>">
          <td class="text-muted"><?= $i+1 ?></td>
          <td class="fw-semibold"><?= sanitize($e['company']) ?></td>
          <td class="mono small text-muted"><?= sanitize($e['tin']) ?></td>
          <td class="text-center"><?= $e['emp_count'] ?></td>
          <td class="mono"><?= fmtNaira($e['total_due']) ?></td>
          <td class="mono text-success"><?= fmtNaira($e['total_paid']) ?></td>
          <td class="text-center"><?= $e['paid_months'] ?>/12</td>
          <td>
            <div class="d-flex align-items-center gap-2">
              <div class="flex-fill" style="height:5px;background:#E2E8F0;border-radius:3px">
                <div style="width:<?= $rate ?>%;height:100%;background:#00B894;border-radius:3px"></div>
              </div>
              <span class="small mono"><?= number_format($rate,1) ?>%</span>
            </div>
          </td>
          <td><?= badgeHtml($e['compliance']) ?></td>
        </tr>
        <?php endforeach; ?>
        <tr style="background:#F8FAFD;font-weight:700">
          <td colspan="4" class="fw-bold">GRAND TOTAL</td>
          <td class="mono"><?= fmtNaira($grandDue) ?></td>
          <td class="mono text-success"><?= fmtNaira($grandPaid) ?></td>
          <td colspan="3"></td>
        </tr>
      </tbody>
    </table>
  </div>
</div>

<style>
@media print {
  .print-header { display: block !important; margin-bottom: 20px; }
  .page-header .btn, .d-flex.gap-2 { display: none !important; }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
