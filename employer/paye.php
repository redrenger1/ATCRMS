<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai_predictor.php';
requireEmployer();

$pageTitle  = 'PAYE Calculator';
$activeMenu = 'paye';
$result = null;
$aiForecast = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $gross = floatval(str_replace(',', '', $_POST['gross'] ?? 0));
    $rent  = floatval(str_replace(',', '', $_POST['rent']  ?? 0));
    if ($gross > 0) {
        $result     = computePAYE($gross, $rent);
        $aiForecast = ai_predictNextYearPAYE($gross, $rent, 0.08);
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <h2> PAYE Calculator</h2>
  <p>Compute PAYE under the <strong>Nigeria Tax Act (NTA) 2025</strong> — effective 1 January 2026</p>
</div>

<div class="row g-4">
  <!-- Input + Live Preview -->
  <div class="col-lg-5">
    <div class="atc-card">
      <div class="atc-card-head">Enter Salary</div>
      <div class="atc-card-body">
        <form method="POST">
          <label class="form-label">Annual Gross Salary (₦) <span class="text-danger">*</span></label>
          <input type="number" name="gross" id="salary-input" class="form-control form-control-lg mb-3"
            placeholder="e.g. 4800000" min="1"
            value="<?= htmlspecialchars($_POST['gross'] ?? '') ?>" required>

          <label class="form-label">Annual Rent Paid (₦) <span class="text-muted small">— optional, for Rent Relief</span></label>
          <input type="number" name="rent" id="rent-input" class="form-control mb-3"
            placeholder="e.g. 1200000" min="0"
            value="<?= htmlspecialchars($_POST['rent'] ?? '') ?>">

          <button type="submit" class="btn btn-primary w-100 py-2"> Compute PAYE</button>
        </form>

        <!-- Live preview -->
        <div id="paye-preview" style="display:none;margin-top:16px">
          <div class="paye-box">
            <div class="label">Live Monthly PAYE</div>
            <div class="value" id="prev-monthly">—</div>
            <div class="sub">Annual: <span id="prev-annual">—</span> &nbsp;|&nbsp; Rate: <span id="prev-effrate">—</span></div>
            <hr style="border-color:rgba(255,255,255,.2);margin:10px 0">
            <div class="sub">Rent Relief: <span id="prev-cra">—</span> &nbsp;|&nbsp; Taxable: <span id="prev-taxable">—</span></div>
            <hr style="border-color:rgba(255,255,255,.2);margin:10px 0">
            <div class="sub"><strong>🤖 AI Next-Year Forecast (8% growth)</strong></div>
            <div class="sub">Annual: <span id="ai-next-annual">—</span> &nbsp;|&nbsp; Monthly: <span id="ai-next-monthly">—</span></div>
            <div class="sub">Δ vs current: <span id="ai-next-delta">—</span></div>
            <div style="margin-top:10px">
              <div id="prev-bands"></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Tax Band Reference -->
    <div class="atc-card">
      <div class="atc-card-head">📋 NTA 2025 Tax Bands</div>
      <table class="atc-table">
        <thead><tr><th>Band</th><th>Income Range</th><th>Rate</th></tr></thead>
        <tbody>
          <tr><td>1</td><td>First ₦800,000</td><td class="fw-bold text-success">0%</td></tr>
          <tr><td>2</td><td>Next ₦2,200,000</td><td class="fw-bold">15%</td></tr>
          <tr><td>3</td><td>Next ₦9,000,000</td><td class="fw-bold">18%</td></tr>
          <tr><td>4</td><td>Next ₦13,000,000</td><td class="fw-bold">21%</td></tr>
          <tr><td>5</td><td>Next ₦25,000,000</td><td class="fw-bold">23%</td></tr>
          <tr><td>6</td><td>Above ₦50,000,000</td><td class="fw-bold text-danger">25%</td></tr>
        </tbody>
      </table>
      <div class="p-3 small text-muted">
        Rent Relief = lesser of 20% of annual rent or ₦500,000 (NTA 2025 §28).<br>
        CRA has been abolished under the new Act.
      </div>
    </div>
  </div>

  <!-- Results -->
  <div class="col-lg-7">
    <?php if ($result): ?>
    <div class="atc-card">
      <div class="atc-card-head d-flex align-items-center">
        📊 PAYE Computation
        <span class="ms-auto badge bg-success">NTA 2025</span>
      </div>
      <div class="atc-card-body">
        <div class="row g-3 mb-4">
          <div class="col-6">
            <div class="p-3 rounded-3" style="background:#E8F8F5">
              <div class="small fw-bold text-success text-uppercase" style="font-size:10px;letter-spacing:.5px">Monthly PAYE</div>
              <div class="mono fw-bold" style="font-size:26px;color:#00695C"><?= fmtNaira($result['monthly']) ?></div>
            </div>
          </div>
          <div class="col-6">
            <div class="p-3 rounded-3" style="background:#EBF5FE">
              <div class="small fw-bold text-primary text-uppercase" style="font-size:10px;letter-spacing:.5px">Annual Tax</div>
              <div class="mono fw-bold" style="font-size:26px;color:#1A5276"><?= fmtNaira($result['annualTax']) ?></div>
            </div>
          </div>
        </div>
        <table class="atc-table mb-3">
          <tbody>
            <tr><td class="text-muted">Annual Gross Salary</td><td class="mono fw-semibold"><?= fmtNaira($result['gross']) ?></td></tr>
            <tr><td class="text-muted">Annual Rent Paid</td><td class="mono"><?= fmtNaira($result['rent']) ?></td></tr>
            <tr><td class="text-muted">Rent Relief (min 20% × rent, ₦500K cap)</td><td class="mono text-danger">−<?= fmtNaira($result['rentRelief']) ?></td></tr>
            <tr class="table-light"><td class="fw-bold">Taxable Income</td><td class="mono fw-bold"><?= fmtNaira($result['taxable']) ?></td></tr>
          </tbody>
        </table>
        <div class="small fw-bold text-muted text-uppercase mb-2" style="letter-spacing:.5px">Band Breakdown</div>
        <table class="atc-table">
          <thead><tr><th>Band</th><th>Rate</th><th>Taxable Amount</th><th>Tax</th></tr></thead>
          <tbody>
            <?php foreach ($result['breakdown'] as $i => $b): ?>
            <tr>
              <td>Band <?= $i + 1 ?></td>
              <td class="fw-bold"><?= $b['rate'] ?></td>
              <td class="mono"><?= fmtNaira($b['amount']) ?></td>
              <td class="mono"><?= fmtNaira($b['tax']) ?></td>
            </tr>
            <?php endforeach; ?>
            <tr class="table-success fw-bold"><td colspan="3">Total Annual Tax</td><td class="mono"><?= fmtNaira($result['annualTax']) ?></td></tr>
            <tr class="table-info fw-bold"><td colspan="3">Monthly PAYE (÷ 12)</td><td class="mono"><?= fmtNaira($result['monthly']) ?></td></tr>
          </tbody>
        </table>
        <div class="mt-3 d-flex align-items-center gap-2">
          <span class="badge bg-secondary">Effective Rate: <?= number_format($result['effRate'], 2) ?>%</span>
          <span class="text-muted small">Nigeria Tax Act 2025 Framework</span>
        </div>
      </div>
    </div>

    <?php if ($aiForecast): ?>
    <div class="atc-card mt-3">
      <div class="atc-card-head d-flex align-items-center">
        🤖 AI Tax Prediction
        <span class="ms-auto badge bg-primary">Regression Model</span>
      </div>
      <div class="atc-card-body">
        <p class="text-muted small mb-3">
          Forecast based on projected <strong><?= number_format($aiForecast['growth_assumption']*100,0) ?>% salary growth</strong>
          (Nigeria's ~5-yr median wage inflation) applied to NTA 2025 bands.
        </p>
        <div class="row g-3">
          <div class="col-md-4">
            <div class="p-3 rounded-3" style="background:#FEF5E7">
              <div class="small fw-bold text-warning text-uppercase" style="font-size:10px">Projected Gross</div>
              <div class="mono fw-bold" style="font-size:20px"><?= fmtNaira($aiForecast['projected_gross']) ?></div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="p-3 rounded-3" style="background:#EBF5FE">
              <div class="small fw-bold text-primary text-uppercase" style="font-size:10px">Projected Annual PAYE</div>
              <div class="mono fw-bold" style="font-size:20px"><?= fmtNaira($aiForecast['projected_annual']) ?></div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="p-3 rounded-3" style="background:#E8F8F5">
              <div class="small fw-bold text-success text-uppercase" style="font-size:10px">Projected Monthly</div>
              <div class="mono fw-bold" style="font-size:20px"><?= fmtNaira($aiForecast['projected_monthly']) ?></div>
            </div>
          </div>
        </div>
        <div class="mt-3">
          <span class="badge bg-<?= $aiForecast['delta'] >= 0 ? 'danger' : 'success' ?>">
            Δ Tax: <?= ($aiForecast['delta'] >= 0 ? '+' : '') . fmtNaira($aiForecast['delta']) ?>
            (<?= number_format($aiForecast['delta_pct'], 1) ?>%)
          </span>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <div class="atc-card d-flex align-items-center justify-content-center" style="min-height:300px">
      <div class="text-center text-muted">
        <div style="font-size:56px">🧮</div>
        <div class="fw-semibold mt-2">Enter a salary to compute PAYE</div>
        <div class="small mt-1">Results will appear here</div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
