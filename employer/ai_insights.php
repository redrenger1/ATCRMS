<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai_engine.php';
requireEmployer();

$pageTitle  = 'AI Insights';
$activeMenu = 'ai_insights';
$pdo        = db();
$user       = currentUser();
$employerId = $user['employer_id'];

$stmt = $pdo->prepare("SELECT * FROM employers WHERE id=?");
$stmt->execute([$employerId]);
$employer = $stmt->fetch();

$stmt = $pdo->prepare("SELECT * FROM paye_records WHERE employer_id=? ORDER BY pay_month ASC");
$stmt->execute([$employerId]);
$records = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(annual_salary),0) FROM employees WHERE employer_id=? AND active=1");
$stmt->execute([$employerId]);
$grossAnnual = (float)$stmt->fetchColumn();
$expectedMonthly = $grossAnnual > 0 ? computePAYE($grossAnnual)['monthly'] : 0;

$lastPaid = null;
foreach (array_reverse($records) as $r) {
    if ($r['status'] === 'paid' && $r['pay_date']) { $lastPaid = $r['pay_date']; break; }
}

$series = [];
foreach ($records as $r) $series[$r['pay_month']] = (float)$r['total_paid'];

$risk      = computeComplianceRisk($records, $expectedMonthly, $lastPaid);
$forecast  = forecastRevenue($series, 3);
$anomalies = detectAnomalies($records, $expectedMonthly);
$narrative = generateInsightNarrative($employer['company'], $risk, $forecast, $anomalies);

logAiPrediction($employerId, 'compliance_risk', $risk);
logAiPrediction($employerId, 'revenue_forecast', $forecast);

$histLabels = array_map(fn($m) => date('M Y', strtotime($m.'-01')), array_keys($series));
$histValues = array_values($series);
$lastMonth  = array_key_last($series) ?: date('Y-m');
$projLabels = [];
$cursor = $lastMonth;
for ($i = 0; $i < 3; $i++) { $cursor = date('Y-m', strtotime($cursor.'-01 +1 month')); $projLabels[] = date('M Y', strtotime($cursor.'-01')); }

$tierCls = $risk['tier']==='High' ? 'bg-danger-subtle text-danger' : ($risk['tier']==='Medium' ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success');

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h2> AI Insights</h2>
    <p>Predictive compliance & remittance outlook for <?= sanitize($employer['company']) ?></p>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-4">
    <div class="atc-card h-100">
      <div class="atc-card-head"> Compliance Risk Score</div>
      <div class="atc-card-body text-center">
        <div class="fw-bold" style="font-size:40px;color:<?= $risk['tier']==='High'?'#D63031':($risk['tier']==='Medium'?'#E17055':'#00B894') ?>"><?= $risk['score'] ?></div>
        <div class="text-muted small mb-2">out of 100</div>
        <span class="badge-status <?= $tierCls ?>"><?= $risk['tier'] ?> Risk</span>
        <hr>
        <div class="text-start">
          <?php foreach ($risk['factors'] ?? [] as $f): ?>
            <div class="d-flex justify-content-between small mb-1">
              <span class="text-muted"><?= sanitize($f['label']) ?></span>
              <span class="mono"><?= $f['points'] ?>/<?= $f['max'] ?></span>
            </div>
            <div class="progress mb-2" style="height:5px">
              <div class="progress-bar bg-secondary" style="width:<?= ($f['points']/$f['max'])*100 ?>%"></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="atc-card h-100">
      <div class="atc-card-head">📈 Remittance Forecast — Next 3 Months</div>
      <div class="atc-card-body">
        <div class="chart-container"><canvas id="empForecastChart"></canvas></div>
      </div>
    </div>
  </div>
</div>

<div class="atc-card mb-4">
  <div class="atc-card-head">💬 AI Insight Summary</div>
  <div class="atc-card-body">
    <p class="mb-0"><?= sanitize($narrative) ?></p>
  </div>
</div>

<?php if (!empty($anomalies)): ?>
<div class="atc-card mb-4">
  <div class="atc-card-head">🔎 Payment Status Summary</div>
  <div class="table-responsive">
    <table class="atc-table">
      <thead><tr><th>Month</th><th>Status</th><th>Amount Due</th><th>Amount Paid</th><th>Shortfall</th></tr></thead>
      <tbody>
        <?php foreach ($anomalies as $a): 
          $statusBadge = $a['direction'] === 'unpaid' 
            ? '<span class="badge bg-danger-subtle text-danger">❌ Unpaid</span>'
            : '<span class="badge bg-warning-subtle text-warning">⚠️ Partial</span>';
          $shortfall = $a['direction'] === 'unpaid' ? $a['declared'] : ($a['declared'] - $a['paid']);
        ?>
        <tr>
          <td><?= sanitize($a['pay_month']) ?></td>
          <td><?= $statusBadge ?></td>
          <td class="mono"><?= fmtNairaK($a['declared']) ?></td>
          <td class="mono"><?= fmtNairaK($a['paid']) ?></td>
          <td class="mono text-danger"><?= fmtNairaK($shortfall) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="atc-card">
  <div class="atc-card-head">✅ How to Improve Your Score</div>
  <div class="atc-card-body">
    <ul class="mb-0 small">
      <li>Remit PAYE on or before the due date each month to reduce the "bad-payment streak" factor.</li>
      <li>Keep employee payroll records current so declared PAYE matches expected PAYE (reduces flagged anomalies).</li>
      <li>Clear any outstanding balances — the risk model weights unresolved arrears most heavily.</li>
      <li>Consistent on-time payments over 3–4 consecutive months meaningfully lowers your score.</li>
    </ul>
  </div>
</div>

<script>
const histLabels = <?= json_encode($histLabels) ?>;
const projLabels = <?= json_encode($projLabels) ?>;
const histValues = <?= json_encode($histValues) ?>;
const projValues = <?= json_encode($forecast['projections']) ?>;

const allLabels = [...histLabels, ...projLabels];
const actualData = [...histValues, ...Array(projValues.length).fill(null)];
const forecastData = [...Array(Math.max(histValues.length - 1, 0)).fill(null), histValues[histValues.length-1] ?? 0, ...projValues];

new Chart(document.getElementById('empForecastChart'), {
  type: 'line',
  data: {
    labels: allLabels,
    datasets: [
      { label: 'Actual', data: actualData, borderColor: '#00B894', backgroundColor: 'rgba(0,184,148,.1)', borderWidth: 2, tension: 0.3, spanGaps: false },
      { label: 'AI Forecast', data: forecastData, borderColor: '#6C5CE7', borderDash: [6,4], borderWidth: 2, tension: 0.3, spanGaps: false },
    ]
  },
  options: {
    responsive: true, maintainAspectRatio: false,
    scales: { y: { ticks: { callback: v => '₦' + (v/1000).toFixed(0) + 'K' } } }
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
