<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireEmployer();

$pageTitle  = 'Payments';
$activeMenu = 'payments';
$user       = currentUser();
$empId      = $user['employer_id'];
$pdo        = db();

// Compute monthly PAYE due (RRA-aware)
$employees = fetchActiveEmployeePayeRows($empId);
$monthlyDue = 0;
foreach ($employees as $e) {
    $monthlyDue += computePAYE((float)$e['annual_salary'], (bool)$e['rra_eligible'], (float)$e['annual_rent_paid'])['monthly'];
}

$payments = $pdo->prepare("SELECT * FROM paye_records WHERE employer_id = ? ORDER BY pay_month DESC");
$payments->execute([$empId]);
$payments = $payments->fetchAll();

$totalPaid    = array_sum(array_column($payments, 'total_paid'));
$totalDue     = array_sum(array_column($payments, 'total_due'));
$paidMonths   = count(array_filter($payments, fn($p) => $p['status'] === 'paid'));
$outstanding  = max(0, $totalDue - $totalPaid);
$gatewayReady = PAYSTACK_SECRET_KEY !== 'sk_test_PASTE_YOUR_PAYSTACK_SECRET_KEY_HERE' && !empty(PAYSTACK_SECRET_KEY);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h2>Payment Management</h2>
    <p>Pay your monthly PAYE remittance securely via Paystack</p>
  </div>
  <button class="btn btn-accent" data-bs-toggle="modal" data-bs-target="#payModal">
    <i class="bi bi-credit-card"></i> Make Payment
  </button>
</div>

<?php if (!$gatewayReady): ?>
<div class="alert alert-warning d-flex align-items-center gap-2">
  <i class="bi bi-exclamation-triangle-fill"></i>
  <div>Paystack has not been configured yet. Add your secret and public keys in <code>config/config.php</code> (look for <code>PAYSTACK_SECRET_KEY</code>) before accepting live payments.</div>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon green"><i class="bi bi-check-circle-fill"></i></div>
      <div><div class="stat-val" style="font-size:15px"><?= fmtNairaK($totalPaid) ?></div><div class="stat-lbl">Total Paid</div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon red"><i class="bi bi-exclamation-triangle-fill"></i></div>
      <div><div class="stat-val" style="font-size:15px"><?= fmtNairaK($outstanding) ?></div><div class="stat-lbl">Outstanding</div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon blue"><i class="bi bi-calendar-check"></i></div>
      <div><div class="stat-val"><?= $paidMonths ?></div><div class="stat-lbl">Months Paid</div></div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="stat-card"><div class="stat-icon orange"><i class="bi bi-cash"></i></div>
      <div><div class="stat-val" style="font-size:15px"><?= fmtNairaK($monthlyDue) ?></div><div class="stat-lbl">Monthly Due</div></div></div>
  </div>
</div>

<div class="atc-card">
  <div class="atc-card-head">📋 Payment History</div>
  <div class="table-responsive">
    <table class="atc-table">
      <thead>
        <tr><th>Month</th><th>Amount Due</th><th>Amount Paid</th><th>Balance</th><th>Date</th><th>Channel</th><th>Reference</th><th>Status</th></tr>
      </thead>
      <tbody>
        <?php if (empty($payments)): ?>
          <tr><td colspan="8" class="text-center text-muted p-5">No payments yet. Click "Make Payment" to pay your first month via Paystack.</td></tr>
        <?php else: foreach ($payments as $p):
          [$yr,$mn] = explode('-', $p['pay_month']);
          $bal = max(0, $p['total_due'] - $p['total_paid']);
        ?>
        <tr>
          <td class="fw-semibold"><?= monthFullName((int)$mn) . ' ' . $yr ?></td>
          <td class="mono"><?= fmtNaira($p['total_due']) ?></td>
          <td class="mono"><?= fmtNaira($p['total_paid']) ?></td>
          <td class="mono <?= $bal > 0 ? 'text-danger' : 'text-success' ?>"><?= $bal > 0 ? fmtNaira($bal) : '—' ?></td>
          <td class="text-muted small"><?= $p['pay_date'] ?? '—' ?></td>
          <td class="text-muted small text-capitalize"><?= sanitize($p['payment_channel'] ?? '—') ?></td>
          <td class="text-muted small mono" style="font-size:11px"><?= sanitize($p['reference'] ?? '—') ?></td>
          <td>
            <?= badgeHtml($p['status'] ?? '') ?>
            <?php if (in_array($p['status'], ['unpaid','failed','partial'])): ?>
              <form method="POST" action="<?= BASE_URL ?>/employer/payment_initiate.php" class="d-inline">
                <input type="hidden" name="pay_month" value="<?= $p['pay_month'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-success ms-1" <?= !$gatewayReady ? 'disabled' : '' ?>>
                  <i class="bi bi-credit-card"></i> Pay Now
                </button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Make Payment Modal -->
<div class="modal fade" id="payModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header" style="background:#00B894;color:#fff">
        <h5 class="modal-title"> Pay PAYE via Paystack</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" action="<?= BASE_URL ?>/employer/payment_initiate.php">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Payment Month <span class="text-danger">*</span></label>
            <input type="month" name="pay_month" class="form-control" value="<?= date('Y-m') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Amount to Pay (NGN) <span class="text-danger">*</span></label>
            <input type="number" name="amount" class="form-control" min="1" step="0.01" value="<?= number_format($monthlyDue, 2, '.', '') ?>" required>
            <div class="form-text">Enter the exact amount you want to pay now. This amount will be sent to Paystack.</div>
          </div>
          <div class="p-3 rounded" style="background:#F8FAFD;border:1px solid var(--border)">
            <div class="d-flex justify-content-between small text-muted mb-1"><span>Suggested Monthly PAYE Due</span><span class="mono fw-bold text-dark"><?= fmtNaira($monthlyDue) ?></span></div>
            <div class="small text-muted">The suggested value is based on your active payroll, but you can enter any amount you want to pay today.</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-accent" <?= !$gatewayReady ? 'disabled' : '' ?>>
            <i class="bi bi-lock-fill"></i> Proceed to Paystack
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
if (isset($_GET['action']) && $_GET['action'] === 'record') {
    echo '<script>document.addEventListener("DOMContentLoaded",()=>new bootstrap.Modal(document.getElementById("payModal")).show())</script>';
}
require_once __DIR__ . '/../includes/footer.php';
?>
