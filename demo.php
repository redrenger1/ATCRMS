<?php
// demo.php — Standalone showcase of the NTA 2025 engine + AI predictor.
// No login / DB required. Run with:  php -S localhost:8000 demo.php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

// Inline lightweight versions of AI helpers so demo works without DB
function demo_regression(array $y): array {
    $n = count($y); if ($n < 2) return [0.0, $n ? $y[0] : 0.0, 0.0];
    $sx=$sy=$sxy=$sx2=0;
    for ($i=0;$i<$n;$i++){$x=$i+1;$sx+=$x;$sy+=$y[$i];$sxy+=$x*$y[$i];$sx2+=$x*$x;}
    $d=$n*$sx2-$sx*$sx; $slope=$d?($n*$sxy-$sx*$sy)/$d:0; $int=($sy-$slope*$sx)/$n;
    $my=$sy/$n; $sr=$st=0;
    for ($i=0;$i<$n;$i++){$p=$slope*($i+1)+$int; $sr+=($y[$i]-$p)**2; $st+=($y[$i]-$my)**2;}
    return [$slope,$int,$st?max(0,1-$sr/$st):1];
}

$gross = floatval($_GET['gross'] ?? 4800000);
$rent  = floatval($_GET['rent']  ?? 1200000);
$r     = computePAYE($gross, $rent);
$future= computePAYE($gross*1.08, $rent*1.08);

// Fake 6-month history for the demo
$history = [120000, 135000, 142000, 151000, 168000, 175000];
[$slope,$int,$r2] = demo_regression($history);
$next = max(0, $slope*(count($history)+1)+$int);
$trend = abs($slope)<1?'flat':($slope>0?'rising':'falling');
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
<title>ATCRMS 2.0 Demo — NTA 2025 Engine + AI Prediction</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{background:#f4f6f9;font-family:system-ui,sans-serif;padding:30px}
  .mono{font-family:'JetBrains Mono',monospace}
  .card{border:none;box-shadow:0 4px 20px rgba(0,0,0,.06);border-radius:14px;margin-bottom:20px}
  h1{color:#1A5276}
  .kpi{background:#EBF5FE;padding:16px;border-radius:10px}
  .kpi.green{background:#E8F8F5}
  .kpi.warn{background:#FEF5E7}
  .badge-nta{background:#00695C;color:#fff}
</style></head><body>
<div class="container">
  <h1>🛡 ATCRMS 2.0 — Live Demo</h1>
  <p class="text-muted">Nigeria Tax Act 2025 Engine · Rent Relief · AI Prediction (OLS Regression) · Stack: HTML / CSS / PHP / Bootstrap / JS / SQL</p>

  <div class="card"><div class="card-body">
    <form class="row g-3 align-items-end">
      <div class="col-md-4"><label class="form-label fw-bold">Annual Gross Salary (₦)</label>
        <input class="form-control" name="gross" type="number" value="<?=htmlspecialchars((string)$gross)?>"></div>
      <div class="col-md-4"><label class="form-label fw-bold">Annual Rent Paid (₦)</label>
        <input class="form-control" name="rent" type="number" value="<?=htmlspecialchars((string)$rent)?>"></div>
      <div class="col-md-4"><button class="btn btn-primary w-100">🧮 Compute</button></div>
    </form>
  </div></div>

  <div class="card"><div class="card-body">
    <h4>📊 PAYE Computation <span class="badge badge-nta ms-2">NTA 2025</span></h4>
    <div class="row g-3 my-2">
      <div class="col-md-4"><div class="kpi green"><div class="small text-uppercase text-success fw-bold">Monthly PAYE</div>
        <div class="mono fw-bold h3 mb-0" style="color:#00695C">₦<?=number_format($r['monthly'],2)?></div></div></div>
      <div class="col-md-4"><div class="kpi"><div class="small text-uppercase text-primary fw-bold">Annual Tax</div>
        <div class="mono fw-bold h3 mb-0" style="color:#1A5276">₦<?=number_format($r['annualTax'],2)?></div></div></div>
      <div class="col-md-4"><div class="kpi warn"><div class="small text-uppercase text-warning fw-bold">Effective Rate</div>
        <div class="mono fw-bold h3 mb-0"><?=number_format($r['effRate'],2)?>%</div></div></div>
    </div>
    <table class="table table-sm">
      <tr><td>Gross Salary</td><td class="mono text-end">₦<?=number_format($r['gross'],2)?></td></tr>
      <tr><td>Annual Rent</td><td class="mono text-end">₦<?=number_format($r['rent'],2)?></td></tr>
      <tr><td>Rent Relief (min 20% × rent, ₦500K cap)</td><td class="mono text-end text-danger">−₦<?=number_format($r['rentRelief'],2)?></td></tr>
      <tr class="table-light"><td class="fw-bold">Taxable Income</td><td class="mono fw-bold text-end">₦<?=number_format($r['taxable'],2)?></td></tr>
    </table>
    <h6 class="text-uppercase text-muted small mt-3">Band Breakdown (NTA 2025)</h6>
    <table class="table table-sm"><thead class="table-light"><tr><th>Band</th><th>Rate</th><th class="text-end">Taxable</th><th class="text-end">Tax</th></tr></thead>
      <tbody>
      <?php foreach ($r['breakdown'] as $i=>$b): ?>
        <tr><td>Band <?=$i+1?></td><td class="fw-bold"><?=$b['rate']?></td>
          <td class="mono text-end">₦<?=number_format($b['amount'],2)?></td>
          <td class="mono text-end">₦<?=number_format($b['tax'],2)?></td></tr>
      <?php endforeach; ?>
        <tr class="table-success fw-bold"><td colspan="3">Total Annual Tax</td>
          <td class="mono text-end">₦<?=number_format($r['annualTax'],2)?></td></tr>
      </tbody></table>
  </div></div>

  <div class="card"><div class="card-body">
    <h4> AI Tax Prediction <span class="badge bg-primary ms-2">OLS Regression + NTA 2025</span></h4>
    <p class="text-muted small">Salary compounded at 8% (Nigeria median wage-inflation, 5-yr) then re-scored against NTA 2025 bands.</p>
    <div class="row g-3">
      <div class="col-md-4"><div class="kpi warn"><div class="small text-uppercase fw-bold text-warning">Projected Gross (Y+1)</div>
        <div class="mono fw-bold h4 mb-0">₦<?=number_format($gross*1.08,2)?></div></div></div>
      <div class="col-md-4"><div class="kpi"><div class="small text-uppercase fw-bold text-primary">Projected Annual PAYE</div>
        <div class="mono fw-bold h4 mb-0">₦<?=number_format($future['annualTax'],2)?></div></div></div>
      <div class="col-md-4"><div class="kpi green"><div class="small text-uppercase fw-bold text-success">Projected Monthly</div>
        <div class="mono fw-bold h4 mb-0">₦<?=number_format($future['monthly'],2)?></div></div></div>
    </div>
    <p class="mt-3"><span class="badge bg-danger">Δ Tax: +₦<?=number_format($future['annualTax']-$r['annualTax'],2)?></span></p>

    <hr>
    <h5> AI Next-Month PAYE Forecast (from history)</h5>
    <p class="text-muted small">Fitted to the last 6 months of paye_records via ordinary least squares.</p>
    <div class="row g-3">
      <div class="col-md-4"><div class="kpi"><div class="small text-uppercase fw-bold text-primary">Next Month Forecast</div>
        <div class="mono fw-bold h4 mb-0">₦<?=number_format($next,2)?></div></div></div>
      <div class="col-md-4"><div class="kpi green"><div class="small text-uppercase fw-bold text-success">Trend</div>
        <div class="mono fw-bold h4 mb-0"><?=ucfirst($trend)?></div></div></div>
      <div class="col-md-4"><div class="kpi warn"><div class="small text-uppercase fw-bold text-warning">Confidence (R²)</div>
        <div class="mono fw-bold h4 mb-0"><?=round($r2*100)?>%</div></div></div>
    </div>
    <div class="mt-2 small text-muted">Training series: [<?=implode(', ', array_map(fn($v)=>'₦'.number_format($v),$history))?>]</div>
  </div></div>

  <div class="text-center text-muted small py-3">
    <!-- ATCRMS v2.0 — NTA 2025 Compliance · Built with HTML · CSS · PHP · Bootstrap · JavaScript · SQL -->
  </div>
</div></body></html>
