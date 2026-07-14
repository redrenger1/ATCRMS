<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireAdmin();

$pageTitle  = 'Employers';
$activeMenu = 'employers';
$pdo        = db();

$search  = trim($_GET['search'] ?? '');
$filter  = $_GET['filter'] ?? '';

$sql = "SELECT e.*, u.username, u.email, u.last_login,
    (SELECT COUNT(*) FROM employees em WHERE em.employer_id=e.id AND em.active=1) as emp_count,
    (SELECT COALESCE(SUM(total_paid),0) FROM paye_records p WHERE p.employer_id=e.id) as total_paid,
    (SELECT COALESCE(SUM(total_due),0)  FROM paye_records p WHERE p.employer_id=e.id) as total_due
  FROM employers e JOIN users u ON u.id=e.user_id WHERE 1=1";
$params = [];

if ($search) { $sql .= " AND (e.company LIKE ? OR e.tin LIKE ? OR u.email LIKE ?)"; $params = array_merge($params, ["%$search%","%$search%","%$search%"]); }
if ($filter) { $sql .= " AND e.compliance = ?"; $params[] = $filter; }
$sql .= " ORDER BY e.company";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employers = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div><h2>Employer Management</h2><p><?= count($employers) ?> employers found</p></div>
</div>

<div class="atc-card mb-4">
  <div class="atc-card-body">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-md-6">
        <label class="form-label">Search</label>
        <input type="text" name="search" class="form-control" placeholder="Company name, TIN or email..." value="<?= sanitize($search) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Compliance Status</label>
        <select name="filter" class="form-select">
          <option value="">All Status</option>
          <option value="compliant" <?= $filter==='compliant'?'selected':'' ?>>Compliant</option>
          <option value="non-compliant" <?= $filter==='non-compliant'?'selected':'' ?>>Non-Compliant</option>
          <option value="pending" <?= $filter==='pending'?'selected':'' ?>>Pending</option>
        </select>
      </div>
      <div class="col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-fill">🔍 Search</button>
        <a href="?" class="btn btn-outline-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="atc-card">
  <div class="atc-card-head">🏢 Employers (<?= count($employers) ?>)</div>
  <div class="table-responsive">
    <table class="atc-table">
      <thead><tr><th>#</th><th>Company</th><th>TIN</th><th>Industry / State</th><th>Employees</th><th>Total Due</th><th>Total Paid</th><th>Compliance</th><th>Last Login</th></tr></thead>
      <tbody>
        <?php if (empty($employers)): ?>
          <tr><td colspan="9" class="text-center text-muted p-5">No employers found.</td></tr>
        <?php else: foreach ($employers as $i => $e): ?>
        <tr style="background:<?= $i%2===0?'#fff':'#FAFBFD' ?>">
          <td class="text-muted"><?= $i+1 ?></td>
          <td><div class="fw-semibold"><?= sanitize($e['company']) ?></div><div class="text-muted small"><?= sanitize($e['email']) ?></div></td>
          <td class="mono small text-muted"><?= sanitize($e['tin']) ?></td>
          <td><div><?= sanitize($e['industry'] ?? '—') ?></div><div class="text-muted small"><?= sanitize($e['state'] ?? '') ?></div></td>
          <td class="text-center"><?= $e['emp_count'] ?></td>
          <td class="mono small"><?= fmtNairaK($e['total_due']) ?></td>
          <td class="mono small text-success"><?= fmtNairaK($e['total_paid']) ?></td>
          <td><?= badgeHtml($e['compliance']) ?></td>
          <td class="text-muted small"><?= $e['last_login'] ? date('d M Y', strtotime($e['last_login'])) : 'Never' ?></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
