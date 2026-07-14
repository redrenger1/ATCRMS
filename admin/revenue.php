<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireAdmin();

$pageTitle  = 'Revenue';
$activeMenu = 'revenue';
$pdo        = db();
$year       = intval($_GET['year'] ?? date('Y'));

$monthlyData = [];
$stmt = $pdo->prepare("SELECT pay_month, SUM(total_due) as due, SUM(total_paid) as paid FROM paye_records WHERE pay_month LIKE ? GROUP BY pay_month ORDER BY pay_month");
$stmt->execute(["$year-%"]);
foreach ($stmt->fetchAll() as $r) {
    $m = (int)explode('-', $r['pay_month'])[1];
    $monthlyData[$m] = ['due' => floatval($r['due']), 'paid' => floatval($r['paid'])];
}

$totalCollected = array_sum(array_column($monthlyData, 'paid'));
$totalDue       = array_sum(array_column($monthlyData, 'due'));
$gap            = max(0, $totalDue - $totalCollected);
$collectionRate = $totalDue > 0 ? ($totalCollected / $totalDue) * 100 : 0;

// Top payers
$topPayers = $pdo->query("
  SELECT e.company, COALESCE(SUM(p.total_paid),0) as paid, COALESCE(SUM(p.total_due),0) as due
  FROM employers e LEFT JOIN paye_records p ON p.employer_id=e.id
  GROUP BY e.id, e.company ORDER BY paid DESC LIMIT 10
")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div><h2>Revenue Analytics</h2><p>PAYE revenue collection overview — <?= $year ?></p></div>
  <div class="d-flex gap-2">
    <?php for ($y = date('Y'); $y >= date('Y')-3; $y--): ?>
      <a href="?year=<?= $y ?>" class="btn btn-sm <?= $y===$year?'btn-primary':'btn-outline-secondary' ?>"><?= $y ?></a>
    <?php endfor; ?>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="stat-card"><div class="stat-icon green"><i class="bi bi-graph-up-arrow"></i></div>
      <div><div class="stat-val" style="font-size:14px"><?= fmtNairaK($totalCollected) ?></div><div class="stat-lbl">Revenue Collected <?= $year ?></div></div></div>
  </div>
  <div class="col-md-4">
    <div class="stat-card"><div class="stat-icon red"><i class="bi bi-arrow-down-circle"></i></div>
      <div><div class="stat-val" style="font-size:14px"><?= fmtNairaK($gap) ?></div><div class="stat-lbl">Revenue Gap</div></div></div>
  </div>
  <div class="col-md-4">
    <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-percent"></i></div>
      <div><div class="stat-val"><?= number_format($collectionRate,1) ?>%</div><div class="stat-lbl">Collection Rate</div></div></div>
  </div>
</div>

<div class="atc-card mb-4">
  <div class="atc-card-head">📊 Monthly Collection vs Target — <?= $year ?></div>
  <div class="atc-card-body">
    <div class="chart-container" style="height:240px"><canvas id="revChart"></canvas></div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="atc-card">
      <div class="atc-card-head">📋 Monthly Revenue Breakdown</div>
      <table class="atc-table">
        <thead><tr><th>Month</th><th>Amount Due</th><th>Collected</th><th>Outstanding</th><th>Collection Rate</th></tr></thead>
        <tbody>
          <?php for ($m = 1; $m <= 12; $m++):
            $d = $monthlyData[$m]['due'] ?? 0;
            $c = $monthlyData[$m]['paid'] ?? 0;
            $g = max(0, $d - $c);
            $r = $d > 0 ? ($c/$d)*100 : 0;
          ?>
          <tr>
            <td class="fw-semibold"><?= monthFullName($m) ?></td>
            <td class="mono"><?= $d ? fmtNaira($d) : '—' ?></td>
            <td class="mono text-success"><?= fmtNaira($c) ?></td>
            <td class="mono <?= $g > 0 ? 'text-danger' : 'text-muted' ?>"><?= $g > 0 ? fmtNaira($g) : '—' ?></td>
            <td>
              <?php if ($d > 0): ?>
                <div class="d-flex align-items-center gap-2">
                  <div class="flex-fill" style="height:6px;background:#E2E8F0;border-radius:3px">
                    <div style="width:<?= $r ?>%;height:100%;background:#00B894;border-radius:3px"></div>
                  </div>
                  <span class="mono small"><?= number_format($r,1) ?>%</span>
                </div>
              <?php else: ?>—<?php endif; ?>
            </td>
          </tr>
          <?php endfor; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="atc-card">
      <div class="atc-card-head">🏆 Top Payers</div>
      <div class="atc-card-body p-0">
        <?php foreach ($topPayers as $i => $tp):
          $pct = $tp['due'] > 0 ? ($tp['paid']/$tp['due'])*100 : 0;
        ?>
        <div class="px-3 py-2 border-bottom">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="fw-semibold small"><?= sanitize($tp['company']) ?></span>
            <span class="mono small text-success"><?= fmtNairaK($tp['paid']) ?></span>
          </div>
          <div style="height:5px;background:#E2E8F0;border-radius:3px">
            <div style="width:<?= $pct ?>%;height:100%;background:#00B894;border-radius:3px"></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<script>
const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
const dueData  = <?= json_encode(array_map(fn($m) => $monthlyData[$m]['due'] ?? 0, range(1,12))) ?>;
const paidData = <?= json_encode(array_map(fn($m) => $monthlyData[$m]['paid'] ?? 0, range(1,12))) ?>;
new Chart(document.getElementById('revChart'), {
  type: 'bar',
  data: {
    labels: months,
    datasets: [
      { label: 'Collected', data: paidData, backgroundColor: 'rgba(0,184,148,.75)', borderColor: '#00B894', borderWidth: 1, borderRadius: 4 },
      { label: 'Target',    data: dueData,  backgroundColor: 'rgba(214,48,49,.15)', borderColor: '#D63031', borderWidth: 1.5, borderRadius: 4 }
    ]
  },
  options: { responsive: true, maintainAspectRatio: false,
    scales: { y: { ticks: { callback: v => '₦'+(v/1000000).toFixed(1)+'M' } } } }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
