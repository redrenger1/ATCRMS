<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireEmployer();

$pageTitle  = 'Compliance';
$activeMenu = 'compliance';
$user       = currentUser();
$empId      = $user['employer_id'];
$pdo        = db();

$employer = $pdo->prepare("SELECT * FROM employers WHERE id = ?");
$employer->execute([$empId]);
$employer = $employer->fetch();

$year = intval($_GET['year'] ?? date('Y'));
$curMonth = (int)date('m');

$records = $pdo->prepare("SELECT * FROM paye_records WHERE employer_id = ? AND pay_month LIKE ?");
$records->execute([$empId, "$year-%"]);
$monthMap = [];
foreach ($records->fetchAll() as $r) {
    $m = (int)explode('-', $r['pay_month'])[1];
    $monthMap[$m] = $r;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h2>Compliance Monitoring</h2>
    <p>PAYE payment compliance status for <?= $year ?></p>
  </div>
  <?= badgeHtml($employer['compliance']) ?>
</div>

<!-- Year picker -->
<div class="d-flex gap-2 mb-4">
  <?php for ($y = date('Y'); $y >= date('Y') - 3; $y--): ?>
    <a href="?year=<?= $y ?>" class="btn btn-sm <?= $y === $year ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= $y ?></a>
  <?php endfor; ?>
</div>

<!-- 12-Month Grid -->
<div class="atc-card">
  <div class="atc-card-head"> <?= $year ?> Monthly Compliance Overview</div>
  <div class="atc-card-body">
    <div class="comp-grid">
      <?php for ($m = 1; $m <= 12; $m++):
        $isFuture = ($year === (int)date('Y')) && $m > $curMonth;
        $rec    = $monthMap[$m] ?? null;
        $status = $isFuture ? 'future' : ($rec ? $rec['status'] : ($m < $curMonth ? 'overdue' : 'unpaid'));
        $icons  = ['paid'=>'✅','future'=>'🕐','overdue'=>'🔴','unpaid'=>'❌','partial'=>'⚠️'];
      ?>
      <div class="comp-cell <?= $status ?>">
        <div class="month-name"><?= monthShortName($m) ?></div>
        <div class="month-icon"><?= $icons[$status] ?? '❌' ?></div>
        <div class="month-st"><?= $status ?></div>
        <?php if ($rec && $rec['total_paid'] > 0): ?>
          <div style="font-size:9px;font-family:'JetBrains Mono',monospace;margin-top:2px">₦<?= number_format($rec['total_paid']/1000,0) ?>K</div>
        <?php endif; ?>
      </div>
      <?php endfor; ?>
    </div>
  </div>
</div>

<!-- Detailed Table -->
<div class="atc-card">
  <div class="atc-card-head"> Detailed Payment Status — <?= $year ?></div>
  <div class="table-responsive">
    <table class="atc-table">
      <thead><tr><th>Month</th><th>Amount Due</th><th>Amount Paid</th><th>Balance</th><th>Status</th><th>Reference</th></tr></thead>
      <tbody>
        <?php for ($m = 1; $m <= 12; $m++):
          $isFuture = ($year === (int)date('Y')) && $m > $curMonth;
          $rec    = $monthMap[$m] ?? null;
          $status = $isFuture ? 'pending' : ($rec ? $rec['status'] : ($m < $curMonth ? 'overdue' : 'unpaid'));
          $due    = $rec['total_due']  ?? 0;
          $paid   = $rec['total_paid'] ?? 0;
          $bal    = max(0, $due - $paid);
        ?>
        <tr>
          <td class="fw-semibold"><?= monthFullName($m) . ' ' . $year ?></td>
          <td class="mono"><?= $due ? fmtNaira($due) : '—' ?></td>
          <td class="mono"><?= $paid ? fmtNaira($paid) : '—' ?></td>
          <td class="mono <?= $bal > 0 ? 'text-danger' : 'text-success' ?>"><?= $bal > 0 ? fmtNaira($bal) : ($paid > 0 ? 'Nil' : '—') ?></td>
          <td><?= badgeHtml($status) ?></td>
          <td class="text-muted small"><?= sanitize($rec['reference'] ?? '—') ?></td>
        </tr>
        <?php endfor; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
