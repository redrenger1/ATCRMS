<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireAdmin();

$pageTitle  = 'Compliance';
$activeMenu = 'compliance';
$pdo        = db();
$year       = intval($_GET['year'] ?? date('Y'));
$filterC    = $_GET['compliance'] ?? '';
$curMonth   = (int)date('m');

$sql = "SELECT e.id, e.company, e.tin, e.compliance FROM employers e WHERE 1=1";
if ($filterC) { $sql .= " AND e.compliance=?"; }
$sql .= " ORDER BY e.company";
$stmt = $pdo->prepare($sql);
$stmt->execute($filterC ? [$filterC] : []);
$employers = $stmt->fetchAll();

// Build payment map: employer_id => [month => status]
$pmapStmt = $pdo->prepare("SELECT employer_id, pay_month, status FROM paye_records WHERE pay_month LIKE ?");
$pmapStmt->execute(["$year-%"]);
$pmap = [];
foreach ($pmapStmt->fetchAll() as $r) {
    $m = (int)explode('-', $r['pay_month'])[1];
    $pmap[$r['employer_id']][$m] = $r['status'];
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div><h2>Compliance Monitoring</h2><p>All employers — monthly PAYE status for <?= $year ?></p></div>
  <div class="d-flex gap-2 flex-wrap">
    <?php for ($y = date('Y'); $y >= date('Y')-3; $y--): ?>
      <a href="?year=<?= $y ?>&compliance=<?= $filterC ?>" class="btn btn-sm <?= $y===$year?'btn-primary':'btn-outline-secondary' ?>"><?= $y ?></a>
    <?php endfor; ?>
  </div>
</div>

<!-- Filter -->
<div class="atc-card mb-4">
  <div class="atc-card-body py-2">
    <form method="GET" class="d-flex gap-2 align-items-center">
      <input type="hidden" name="year" value="<?= $year ?>">
      <select name="compliance" class="form-select form-select-sm" style="max-width:200px">
        <option value="">All Compliance</option>
        <option value="compliant" <?= $filterC==='compliant'?'selected':'' ?>>Compliant</option>
        <option value="non-compliant" <?= $filterC==='non-compliant'?'selected':'' ?>>Non-Compliant</option>
        <option value="pending" <?= $filterC==='pending'?'selected':'' ?>>Pending</option>
      </select>
      <button type="submit" class="btn btn-sm btn-primary">Filter</button>
      <a href="?year=<?= $year ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
    </form>
  </div>
</div>

<div class="atc-card">
  <div class="atc-card-head">📋 Employer Compliance Grid — <?= $year ?></div>
  <div class="table-responsive">
    <table class="atc-table" style="min-width:900px">
      <thead>
        <tr>
          <th>Company</th>
          <th>Status</th>
          <?php for ($m=1;$m<=12;$m++): ?>
            <th class="text-center" style="min-width:42px"><?= monthShortName($m) ?></th>
          <?php endfor; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($employers)): ?>
          <tr><td colspan="14" class="text-center text-muted p-5">No employers found.</td></tr>
        <?php else: foreach ($employers as $i => $e): ?>
        <tr style="background:<?= $i%2===0?'#fff':'#FAFBFD' ?>">
          <td><div class="fw-semibold"><?= sanitize($e['company']) ?></div><div class="text-muted small mono"><?= sanitize($e['tin']) ?></div></td>
          <td><?= badgeHtml($e['compliance']) ?></td>
          <?php for ($m=1;$m<=12;$m++):
            $isFuture = ($year===(int)date('Y')) && $m > $curMonth;
            $s = $pmap[$e['id']][$m] ?? ($isFuture ? 'future' : ($m < $curMonth ? 'overdue' : 'unpaid'));
            $icons = ['paid'=>'✅','future'=>'⬜','overdue'=>'🔴','unpaid'=>'❌','partial'=>'⚠️'];
          ?>
          <td class="text-center fs-5" title="<?= monthFullName($m).': '.$s ?>"><?= $icons[$s] ?? '❌' ?></td>
          <?php endfor; ?>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <div class="p-2 small text-muted" style="background:#F8FAFD;border-top:1px solid var(--border)">
    ✅ Paid &nbsp;&nbsp; ⚠️ Partial &nbsp;&nbsp; ❌ Unpaid &nbsp;&nbsp; 🔴 Overdue &nbsp;&nbsp; ⬜ Future
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
