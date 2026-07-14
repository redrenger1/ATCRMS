<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireEmployer();

$pageTitle  = 'Employees';
$activeMenu = 'employees';
$user       = currentUser();
$empId      = $user['employer_id'];
$pdo        = db();

// ── HANDLE POST ACTIONS ──────────────────────────────────────
ensureEmployeeTaxColumns();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name']  ?? '');
        $email     = trim($_POST['email']      ?? '');
        $nin       = trim($_POST['nin']        ?? '');
        $dept      = trim($_POST['department'] ?? '');
        $title     = trim($_POST['job_title']  ?? '');
        $salary    = floatval(str_replace(',', '', $_POST['annual_salary'] ?? 0));
        $rentPaid  = floatval(str_replace(',', '', $_POST['annual_rent_paid'] ?? 0));
        $rraEligible = !empty($_POST['rra_eligible']) ? 1 : 0;
        $doh       = $_POST['date_of_hire'] ?? null;

        if (!$firstName || !$lastName || $salary <= 0) {
            setFlash('danger', 'First name, last name and salary are required.');
        } else {
            if ($action === 'add') {
                $pdo->prepare("INSERT INTO employees (employer_id,first_name,last_name,email,nin,department,job_title,annual_salary,annual_rent_paid,rra_eligible,date_of_hire) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$empId,$firstName,$lastName,$email,$nin,$dept,$title,$salary,$rentPaid,$rraEligible,$doh ?: null]);
                $paye = computePAYE($salary, $rraEligible ? $rentPaid : 0);
                setFlash('success', "$firstName $lastName added. Monthly PAYE: " . fmtNaira($paye['monthly']));
                logActivity('add_employee', "$firstName $lastName");
            } else {
                $eid = intval($_POST['employee_id']);
                $pdo->prepare("UPDATE employees SET first_name=?,last_name=?,email=?,nin=?,department=?,job_title=?,annual_salary=?,annual_rent_paid=?,rra_eligible=?,date_of_hire=? WHERE id=? AND employer_id=?")
                    ->execute([$firstName,$lastName,$email,$nin,$dept,$title,$salary,$rentPaid,$rraEligible,$doh ?: null,$eid,$empId]);
                setFlash('success', "$firstName $lastName updated successfully.");
                logActivity('edit_employee', "$firstName $lastName");
            }
        }
    }

    if ($action === 'delete') {
        $eid = intval($_POST['employee_id']);
        $pdo->prepare("UPDATE employees SET active=0 WHERE id=? AND employer_id=?")->execute([$eid,$empId]);
        setFlash('success', 'Employee removed.');
        logActivity('delete_employee', "ID $eid");
    }

    header('Location: ' . BASE_URL . '/employer/employees.php');
    exit;
}

// Fetch employees
$employees = $pdo->prepare("SELECT * FROM employees WHERE employer_id = ? AND active = 1 ORDER BY first_name");
$employees->execute([$empId]);
$employees = $employees->fetchAll();

// Pre-load edit employee
$editEmp = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM employees WHERE id=? AND employer_id=?");
    $stmt->execute([intval($_GET['edit']), $empId]);
    $editEmp = $stmt->fetch();
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h2>Employee Management</h2>
    <p>Manage employees — PAYE auto-computed on every save</p>
  </div>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#empModal" onclick="openAdd()">
    <i class="bi bi-plus-lg"></i> Add Employee
  </button>
</div>

<!-- Employee Table -->
<div class="atc-card">
  <div class="atc-card-head"> Active Employees (<?= count($employees) ?>)</div>
  <div class="table-responsive">
    <table class="atc-table">
      <thead>
        <tr><th>#</th><th>Employee</th><th>Department</th><th>Annual Gross</th><th>Monthly PAYE</th><th>Eff. Rate</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($employees)): ?>
          <tr><td colspan="7" class="text-center text-muted p-5">No employees yet. Add your first employee.</td></tr>
        <?php else: foreach ($employees as $i => $e):
          $rentRelief = !empty($e['rra_eligible']) ? (float)($e['annual_rent_paid'] ?? 0) : 0.0;
          $paye = computePAYE((float)$e['annual_salary'], $rentRelief);
        ?>
        <tr>
          <td class="text-muted"><?= $i + 1 ?></td>
          <td>
            <div class="fw-semibold"><?= sanitize($e['first_name'] . ' ' . $e['last_name']) ?></div>
            <div class="text-muted small"><?= sanitize($e['job_title'] ?? '') ?></div>
          </td>
          <td><?= sanitize($e['department'] ?? '—') ?></td>
          <td class="mono">₦<?= number_format($e['annual_salary'], 2) ?></td>
          <td class="mono fw-bold text-success"><?= fmtNaira($paye['monthly']) ?></td>
          <td><?= number_format($paye['effRate'], 2) ?>%</td>
          <td>
            <button class="btn btn-sm btn-outline-primary me-1"
              onclick="openEdit(<?= htmlspecialchars(json_encode($e)) ?>)" data-bs-toggle="modal" data-bs-target="#empModal">
              <i class="bi bi-pencil"></i>
            </button>
            <form method="POST" class="d-inline" onsubmit="return confirm('Remove this employee?')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="employee_id" value="<?= $e['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Employee Modal -->
<div class="modal fade" id="empModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header" style="background:#0A3D62;color:#fff">
        <h5 class="modal-title" id="modalTitle">👤 Add Employee</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" id="formAction" value="add">
        <input type="hidden" name="employee_id" id="employeeId" value="">
        <div class="modal-body">
          <div class="row g-3 mb-3">
            <div class="col-6">
              <label class="form-label">First Name <span class="text-danger">*</span></label>
              <input type="text" name="first_name" id="f_first" class="form-control" required>
            </div>
            <div class="col-6">
              <label class="form-label">Last Name <span class="text-danger">*</span></label>
              <input type="text" name="last_name" id="f_last" class="form-control" required>
            </div>
            <div class="col-6">
              <label class="form-label">Email</label>
              <input type="email" name="email" id="f_email" class="form-control">
            </div>
            <div class="col-6">
              <label class="form-label">NIN</label>
              <input type="text" name="nin" id="f_nin" class="form-control">
            </div>
            <div class="col-6">
              <label class="form-label">Department</label>
              <input type="text" name="department" id="f_dept" class="form-control">
            </div>
            <div class="col-6">
              <label class="form-label">Job Title</label>
              <input type="text" name="job_title" id="f_title" class="form-control">
            </div>
            <div class="col-6">
              <label class="form-label">Date of Hire</label>
              <input type="date" name="date_of_hire" id="f_doh" class="form-control">
            </div>
            <div class="col-6">
              <label class="form-label">Annual Gross Salary (₦) <span class="text-danger">*</span></label>
              <input type="number" name="annual_salary" id="salary-input" class="form-control" placeholder="e.g. 4800000" min="1" required>
            </div>
            <div class="col-6">
              <label class="form-label">Annual Rent Paid (₦)</label>
              <input type="number" name="annual_rent_paid" id="rent-input" class="form-control" placeholder="e.g. 1200000" min="0" step="0.01">
            </div>
            <div class="col-6">
              <label class="form-label">RRA / Rent Relief</label>
              <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="rra_eligible" id="rra-input" value="1">
                <label class="form-check-label" for="rra-input">Apply rent relief for this employee</label>
              </div>
            </div>
          </div>

          <!-- Live PAYE Preview -->
          <div id="paye-preview" style="display:none">
            <div class="paye-box mb-3">
              <div class="row g-3 mb-2">
                <div class="col-4">
                  <div class="label">Monthly PAYE</div>
                  <div class="value" id="prev-monthly">—</div>
                </div>
                <div class="col-4">
                  <div class="label">Annual Tax</div>
                  <div class="value" style="font-size:20px" id="prev-annual">—</div>
                </div>
                <div class="col-4">
                  <div class="label">Effective Rate</div>
                  <div class="value" style="font-size:20px" id="prev-effrate">—</div>
                </div>
              </div>
              <div class="sub mb-2">Rent Relief: <span id="prev-cra">—</span> &nbsp;|&nbsp; Taxable: <span id="prev-taxable">—</span></div>
              <div class="table-responsive">
                <table class="w-100" style="font-size:11px;color:rgba(255,255,255,.85)">
                  <thead><tr><td>Band</td><td>Rate</td><td>Amount</td><td>Tax</td></tr></thead>
                  <tbody id="prev-bands"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">💾 Save Employee</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function formatMoney(value) {
  return '₦' + Number(value || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function updatePayePreview(salary, rentPaid = 0, rraEligible = false) {
  const preview = document.getElementById('paye-preview');
  const salaryValue = parseFloat(salary || 0);
  if (!preview || salaryValue <= 0) {
    preview && (preview.style.display = 'none');
    return;
  }

  const rentRelief = rraEligible ? Math.min((parseFloat(rentPaid || 0) || 0) * 0.20, 500000) : 0;
  const taxable = Math.max(0, salaryValue - rentRelief);
  const bands = [
    {limit: 800000, rate: 0.00},
    {limit: 2200000, rate: 0.15},
    {limit: 9000000, rate: 0.18},
    {limit: 13000000, rate: 0.21},
    {limit: 25000000, rate: 0.23},
    {limit: Number.MAX_SAFE_INTEGER, rate: 0.25}
  ];

  let annualTax = 0;
  let remaining = taxable;
  const rows = [];
  bands.forEach((band, index) => {
    if (remaining <= 0) return;
    const amt = Math.min(remaining, band.limit);
    const tax = amt * band.rate;
    annualTax += tax;
    remaining -= amt;
    if (amt > 0) rows.push(`<tr><td>${index + 1}</td><td>${(band.rate * 100).toFixed(0)}%</td><td>${formatMoney(amt)}</td><td>${formatMoney(tax)}</td></tr>`);
  });

  const monthly = annualTax / 12;
  document.getElementById('prev-monthly').textContent = formatMoney(monthly);
  document.getElementById('prev-annual').textContent = formatMoney(annualTax);
  document.getElementById('prev-effrate').textContent = (salaryValue > 0 ? (annualTax / salaryValue) * 100 : 0).toFixed(2) + '%';
  document.getElementById('prev-cra').textContent = formatMoney(rentRelief);
  document.getElementById('prev-taxable').textContent = formatMoney(taxable);
  document.getElementById('prev-bands').innerHTML = rows.join('');
  preview.style.display = 'block';
}

function openAdd() {
  document.getElementById('modalTitle').textContent = '👤 Add New Employee';
  document.getElementById('formAction').value = 'add';
  document.getElementById('employeeId').value = '';
  ['f_first','f_last','f_email','f_nin','f_dept','f_title','f_doh','salary-input','rent-input'].forEach(id => {
    document.getElementById(id).value = '';
  });
  document.getElementById('rra-input').checked = false;
  document.getElementById('paye-preview').style.display = 'none';
}

function openEdit(emp) {
  document.getElementById('modalTitle').textContent = '✏️ Edit Employee';
  document.getElementById('formAction').value = 'edit';
  document.getElementById('employeeId').value = emp.id;
  document.getElementById('f_first').value  = emp.first_name  || '';
  document.getElementById('f_last').value   = emp.last_name   || '';
  document.getElementById('f_email').value  = emp.email       || '';
  document.getElementById('f_nin').value    = emp.nin         || '';
  document.getElementById('f_dept').value   = emp.department  || '';
  document.getElementById('f_title').value  = emp.job_title   || '';
  document.getElementById('f_doh').value    = emp.date_of_hire || '';
  document.getElementById('salary-input').value = emp.annual_salary || '';
  document.getElementById('rent-input').value = emp.annual_rent_paid || '';
  document.getElementById('rra-input').checked = !!emp.rra_eligible;
  updatePayePreview(emp.annual_salary, emp.annual_rent_paid, !!emp.rra_eligible);
}

document.addEventListener('DOMContentLoaded', function () {
  ['salary-input','rent-input'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('input', () => {
        updatePayePreview(document.getElementById('salary-input').value, document.getElementById('rent-input').value, document.getElementById('rra-input').checked);
      });
    }
  });
  const rraEl = document.getElementById('rra-input');
  if (rraEl) {
    rraEl.addEventListener('change', () => {
      updatePayePreview(document.getElementById('salary-input').value, document.getElementById('rent-input').value, rraEl.checked);
    });
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
