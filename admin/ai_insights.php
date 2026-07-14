<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai_engine.php';
requireAdmin();

$pageTitle  = 'AI Insights';
$activeMenu = 'ai_insights';
$pdo        = db();

// ── System-wide revenue series (chronological, by month) ─────────
// Use total_paid (actual revenue collected) to forecast next month's expected payments
$stmt = $pdo->query("SELECT pay_month, SUM(total_paid) as revenue FROM paye_records GROUP BY pay_month ORDER BY pay_month ASC");
$revRows = $stmt->fetchAll();
$series = [];
foreach ($revRows as $r) $series[$r['pay_month']] = (float)$r['revenue'];

$forecast = forecastRevenue($series, 3);
logAiPrediction(0, 'revenue_forecast', $forecast);

// Build chart labels: historical months + 3 projected months
$histLabels = array_keys($series);
$histValues = array_values($series);
$lastMonth  = end($histLabels) ?: date('Y-m');
$projLabels = [];
$cursor = $lastMonth;
for ($i = 0; $i < 3; $i++) {
    $cursor = date('Y-m', strtotime($cursor . '-01 +1 month'));
    $projLabels[] = $cursor;
}

// ── Per-employer risk scoring ──────────────────────────────────
$employers = $pdo->query("SELECT * FROM employers")->fetchAll();
$riskRows = [];
$anomalyFeed = [];

foreach ($employers as $emp) {
    $stmt = $pdo->prepare("SELECT * FROM paye_records WHERE employer_id=? ORDER BY pay_month ASC");
    $stmt->execute([$emp['id']]);
    $records = $stmt->fetchAll();

    // Expected monthly PAYE from current active payroll
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(annual_salary),0) as gross FROM employees WHERE employer_id=? AND active=1");
    $stmt->execute([$emp['id']]);
    $grossAnnual = (float)$stmt->fetchColumn();
    $expectedMonthly = $grossAnnual > 0 ? computePAYE($grossAnnual)['monthly'] : 0;

    $lastPaid = null;
    foreach (array_reverse($records) as $r) {
        if ($r['status'] === 'paid' && $r['pay_date']) { $lastPaid = $r['pay_date']; break; }
    }

    $risk = computeComplianceRisk($records, $expectedMonthly, $lastPaid);
    $empSeries = [];
    foreach ($records as $r) $empSeries[$r['pay_month']] = (float)$r['total_paid'];
    $empForecast = forecastRevenue($empSeries, 1);
    $anomalies = detectAnomalies($records, $expectedMonthly);

    logAiPrediction($emp['id'], 'compliance_risk', $risk);
    if (!empty($anomalies)) logAiPrediction($emp['id'], 'anomaly_scan', $anomalies);

    $riskRows[] = [
        'employer' => $emp,
        'risk'     => $risk,
        'forecast' => $empForecast,
        'narrative'=> generateInsightNarrative($emp['company'], $risk, $empForecast, $anomalies),
    ];

    foreach ($anomalies as $a) {
        $anomalyFeed[] = array_merge($a, ['company' => $emp['company'], 'employer_id' => $emp['id']]);
    }
}

// Rank highest risk first
usort($riskRows, fn($a, $b) => $b['risk']['score'] <=> $a['risk']['score']);
$highRiskCount   = count(array_filter($riskRows, fn($r) => $r['risk']['tier'] === 'High'));
$mediumRiskCount = count(array_filter($riskRows, fn($r) => $r['risk']['tier'] === 'Medium'));

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h2> AI Insights</h2>
    <p>Predictive revenue forecasting & compliance risk scoring — <?= date('l, F j, Y') ?></p>
  </div>
  <span class="badge bg-light text-secondary border">Model: OLS Regression + Weighted Risk Scoring</span>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon purple"><i class="bi bi-graph-up-arrow"></i></div>
      <div><div class="stat-val" style="font-size:14px"><?= fmtNairaK($forecast['projections'][0] ?? 0) ?></div><div class="stat-lbl">Next Month Forecast</div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-octagon"></i></div>
      <div><div class="stat-val"><?= $highRiskCount ?></div><div class="stat-lbl">High-Risk Employers</div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon orange"><i class="bi bi-exclamation-triangle"></i></div>
      <div><div class="stat-val"><?= $mediumRiskCount ?></div><div class="stat-lbl">Medium-Risk Employers</div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-radar"></i></div>
      <div><div class="stat-val"><?= count($anomalyFeed) ?></div><div class="stat-lbl">Anomalies Detected</div></div></div>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="atc-card">
      <div class="atc-card-head"> Revenue Forecast — Next 3 Months</div>
      <div class="atc-card-body">
        <div class="chart-container"><canvas id="forecastChart"></canvas></div>
        <p class="text-muted small mt-2 mb-0">
          Method: <strong><?= $forecast['method'] === 'linear_regression' ? 'Least-squares linear regression' : 'Weighted moving average (limited history)' ?></strong>
          — trend is currently <strong><?= $forecast['trend'] ?></strong>.
          Shaded band reflects historical volatility (±<?= fmtNairaK($forecast['band']) ?>).
        </p>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="atc-card h-100">
      <div class="atc-card-head"> Payment Anomalies</div>
      <div class="atc-card-body" style="max-height:320px;overflow-y:auto">
        <?php if (empty($anomalyFeed)): ?>
          <p class="text-muted small mb-0">All payment records align with declared obligations.</p>
        <?php else: foreach ($anomalyFeed as $a): 
          $badgeColor = $a['direction'] === 'unpaid' ? 'bg-danger-subtle text-danger' : ($a['direction'] === 'overpaid' ? 'bg-info-subtle text-info' : 'bg-warning-subtle text-warning');
          $icon = $a['direction'] === 'unpaid' ? '❌' : ($a['direction'] === 'overpaid' ? '⬆️' : '⚠️');
          $label = $a['direction'] === 'unpaid' ? 'Unpaid' : ($a['direction'] === 'overpaid' ? 'Overpaid' : 'Partial');
        ?>
          <div class="mb-3 pb-2 border-bottom">
            <div class="fw-semibold small"><?= sanitize($a['company']) ?> — <?= sanitize($a['pay_month']) ?></div>
            <div class="text-muted small">
              <span class="badge <?= $badgeColor ?>"><?= $icon ?> <?= $label ?></span>
              Due: <?= fmtNairaK($a['declared']) ?>, Paid: <?= fmtNairaK($a['paid']) ?> (<?= $a['deviation'] ?>%)
            </div>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="atc-card">
  <div class="atc-card-head"> Compliance Risk Ranking</div>
  <div class="table-responsive">
    <table class="atc-table">
      <thead><tr><th>Company</th><th>Risk Score</th><th>Tier</th><th>Next-Month Forecast</th><th>AI Insight</th></tr></thead>
      <tbody>
        <?php foreach ($riskRows as $i => $row): $r = $row['risk']; ?>
        <tr style="background:<?= $i%2===0?'#fff':'#FAFBFD' ?>">
          <td><div class="fw-semibold"><?= sanitize($row['employer']['company']) ?></div><div class="text-muted small mono"><?= sanitize($row['employer']['tin']) ?></div></td>
          <td>
            <div class="d-flex align-items-center gap-2">
              <div class="progress" style="width:80px;height:8px">
                <div class="progress-bar <?= $r['tier']==='High'?'bg-danger':($r['tier']==='Medium'?'bg-warning':'bg-success') ?>" style="width:<?= $r['score'] ?>%"></div>
              </div>
              <span class="mono small"><?= $r['score'] ?></span>
            </div>
          </td>
          <td>
            <?php $tierCls = $r['tier']==='High'?'bg-danger-subtle text-danger':($r['tier']==='Medium'?'bg-warning-subtle text-warning':'bg-success-subtle text-success'); ?>
            <span class="badge-status <?= $tierCls ?>"><?= $r['tier'] ?></span>
          </td>
          <td class="mono"><?= fmtNairaK($row['forecast']['projections'][0] ?? 0) ?></td>
          <td class="small text-muted" style="max-width:340px"><?= sanitize($row['narrative']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
const histLabels = <?= json_encode(array_map(fn($m) => date('M Y', strtotime($m.'-01')), $histLabels)) ?>;
const projLabels = <?= json_encode(array_map(fn($m) => date('M Y', strtotime($m.'-01')), $projLabels)) ?>;
const histValues = <?= json_encode($histValues) ?>;
const projValues = <?= json_encode($forecast['projections']) ?>;
const band = <?= json_encode($forecast['band']) ?>;

const allLabels = [...histLabels, ...projLabels];
const actualData = [...histValues, ...Array(projValues.length).fill(null)];
const forecastData = [...Array(histValues.length - 1).fill(null), histValues[histValues.length-1] ?? 0, ...projValues];
const upperBand = allLabels.map((_, i) => i >= histValues.length - 1 ? (forecastData[i] ?? 0) + band : null);
const lowerBand = allLabels.map((_, i) => i >= histValues.length - 1 ? Math.max(0, (forecastData[i] ?? 0) - band) : null);

new Chart(document.getElementById('forecastChart'), {
  type: 'line',
  data: {
    labels: allLabels,
    datasets: [
      { label: 'Confidence band', data: upperBand, borderWidth: 0, backgroundColor: 'rgba(108,92,231,.08)', fill: '+1', pointRadius: 0 },
      { label: 'Confidence band (lower)', data: lowerBand, borderWidth: 0, backgroundColor: 'rgba(108,92,231,.08)', fill: false, pointRadius: 0 },
      { label: 'Actual Revenue', data: actualData, borderColor: '#00B894', backgroundColor: 'rgba(0,184,148,.1)', borderWidth: 2, tension: 0.3, spanGaps: false },
      { label: 'AI Forecast', data: forecastData, borderColor: '#6C5CE7', borderDash: [6,4], borderWidth: 2, tension: 0.3, spanGaps: false },
    ]
  },
  options: {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { labels: { filter: (item) => !item.text.includes('lower') } } },
    scales: { y: { ticks: { callback: v => '₦' + (v/1000000).toFixed(1) + 'M' } } }
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
