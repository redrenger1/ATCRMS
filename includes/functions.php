<?php
// ── Nigeria Tax Act (NTA) 2025 — PAYE Engine ─────────────────
//
// The NTA 2025 abolishes the Consolidated Relief Allowance (CRA)
// used under PITA. The only statutory relief that flows into the
// PAYE computation is Rent Relief: the LESSER of 20% of annual
// rent paid or ₦500,000 per year. Individuals earning ≤ ₦800,000
// (post-relief) pay 0% tax.

function ensureEmployeeTaxColumns(): void {
    $pdo = db();
    $columns = $pdo->query('SHOW COLUMNS FROM employees')->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('annual_rent_paid', $columns, true)) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN annual_rent_paid DECIMAL(15,2) NOT NULL DEFAULT 0.00");
    }
    if (!in_array('rra_eligible', $columns, true)) {
        $pdo->exec("ALTER TABLE employees ADD COLUMN rra_eligible TINYINT(1) NOT NULL DEFAULT 0");
    }
}

function fetchActiveEmployeePayeRows(int $employerId): array {
    $pdo = db();
    $columns = $pdo->query('SHOW COLUMNS FROM employees')->fetchAll(PDO::FETCH_COLUMN);
    $selectFields = ['id', 'first_name', 'last_name', 'annual_salary', 'active'];
    if (in_array('rra_eligible', $columns, true)) {
        $selectFields[] = 'rra_eligible';
    }
    if (in_array('annual_rent_paid', $columns, true)) {
        $selectFields[] = 'annual_rent_paid';
    }

    $stmt = $pdo->prepare('SELECT ' . implode(', ', $selectFields) . ' FROM employees WHERE employer_id = ? AND active = 1 ORDER BY first_name');
    $stmt->execute([$employerId]);

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        if (!array_key_exists('rra_eligible', $row)) {
            $row['rra_eligible'] = false;
        }
        if (!array_key_exists('annual_rent_paid', $row)) {
            $row['annual_rent_paid'] = 0.0;
        }
    }
    return $rows;
}

// Signature accepts both the legacy two-argument form and the newer
// three-argument employer payroll form.
function computePAYE(float $gross, $annualRentOrRraFlag = 0.0, float $annualRent = 0.0): array {
    $bands = json_decode(TAX_BANDS, true);
    $rentAmount = is_bool($annualRentOrRraFlag) ? $annualRent : (float) $annualRentOrRraFlag;

    // Rent relief (NTA 2025 §28)
    $rentRelief = min(RENT_RELIEF_RATE * max(0, $rentAmount), RENT_RELIEF_CAP);

    $taxable    = max(0, $gross - $rentRelief);
    $annualTax  = 0;
    $remaining  = $taxable;
    $breakdown  = [];

    foreach ($bands as $band) {
        if ($remaining <= 0) break;
        $amt = min($remaining, $band['limit']);
        $tax = $amt * $band['rate'];
        $annualTax += $tax;
        $remaining -= $amt;
        if ($amt > 0) {
            $breakdown[] = [
                'rate'   => ($band['rate'] * 100) . '%',
                'amount' => $amt,
                'tax'    => $tax,
            ];
        }
    }

    return [
        'gross'      => $gross,
        'rent'       => $annualRent,
        'rentRelief' => $rentRelief,
        'cra'        => $rentRelief, // legacy alias for older templates
        'taxable'    => $taxable,
        'annualTax'  => $annualTax,
        'monthly'    => $annualTax / 12,
        'effRate'    => $gross > 0 ? ($annualTax / $gross) * 100 : 0,
        'breakdown'  => $breakdown,
    ];
}

function fmtNaira(float $n): string {
    return '₦' . number_format($n, 2);
}

function fmtNairaK(float $n): string {
    if ($n >= 1_000_000) return '₦' . number_format($n / 1_000_000, 1) . 'M';
    if ($n >= 1_000)     return '₦' . number_format($n / 1_000, 0) . 'K';
    return fmtNaira($n);
}

// ── Session Helpers ──────────────────────────────────────────

function startSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_only_cookies', 1);
        session_start();
    }
}

function requireLogin(): void {
    startSecureSession();
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }
    // Session timeout
    if (isset($_SESSION['last_active']) && (time() - $_SESSION['last_active']) > SESSION_TIMEOUT) {
        session_destroy();
        header('Location: ' . BASE_URL . '/index.php?timeout=1');
        exit;
    }
    $_SESSION['last_active'] = time();
}

function requireAdmin(): void {
    requireLogin();
    if ($_SESSION['role'] !== 'admin') {
        header('Location: ' . BASE_URL . '/employer/dashboard.php');
        exit;
    }
}

function requireEmployer(): void {
    requireLogin();
    if ($_SESSION['role'] !== 'employer') {
        header('Location: ' . BASE_URL . '/admin/dashboard.php');
        exit;
    }
}

function isLoggedIn(): bool {
    startSecureSession();
    return !empty($_SESSION['user_id']);
}

function currentUser(): array {
    return [
        'id'       => $_SESSION['user_id']    ?? 0,
        'username' => $_SESSION['username']   ?? '',
        'role'     => $_SESSION['role']        ?? '',
        'employer_id' => $_SESSION['employer_id'] ?? null,
    ];
}

// ── Security ─────────────────────────────────────────────────

function sanitize(string $str): string {
    return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8');
}

function csrfToken(): string {
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
}

// ── Flash Messages ────────────────────────────────────────────

function setFlash(string $type, string $msg): void {
    startSecureSession();
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function showFlash(): void {
    $f = getFlash();
    if ($f) {
        $cls  = $f['type'] === 'success' ? 'alert-success' : ($f['type'] === 'danger' ? 'alert-danger' : 'alert-warning');
        $icon = $f['type'] === 'success' ? '✅' : ($f['type'] === 'danger' ? '❌' : '⚠️');
        echo '<div class="alert ' . $cls . ' alert-dismissible fade show" role="alert">'
            . $icon . ' ' . sanitize($f['msg'])
            . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}

// ── Compliance Recalculation ─────────────────────────────────

function recalcCompliance(int $employerId): void {
    $pdo = db();
    $stmt = $pdo->prepare("SELECT status FROM paye_records WHERE employer_id = ?");
    $stmt->execute([$employerId]);
    $records = $stmt->fetchAll();

    $hasUnpaid = false;
    foreach ($records as $r) {
        if (in_array($r['status'], ['unpaid','overdue','partial'])) {
            $hasUnpaid = true;
            break;
        }
    }
    $compliance = $hasUnpaid ? 'non-compliant' : (count($records) > 0 ? 'compliant' : 'pending');
    $pdo->prepare("UPDATE employers SET compliance = ? WHERE id = ?")->execute([$compliance, $employerId]);
}

// ── Activity Logger ──────────────────────────────────────────

function logActivity(string $action, string $details = ''): void {
    try {
        $userId = $_SESSION['user_id'] ?? null;
        $ip     = $_SERVER['REMOTE_ADDR'] ?? '';
        db()->prepare("INSERT INTO activity_log (user_id,action,details,ip_address) VALUES (?,?,?,?)")
            ->execute([$userId, $action, $details, $ip]);
    } catch (Exception $e) { /* silent */ }
}

// ── Month Helpers ─────────────────────────────────────────────

function monthFullName(int $m): string {
    return ['January','February','March','April','May','June',
            'July','August','September','October','November','December'][$m - 1] ?? '';
}

function monthShortName(int $m): string {
    return ['Jan','Feb','Mar','Apr','May','Jun',
            'Jul','Aug','Sep','Oct','Nov','Dec'][$m - 1] ?? '';
}

function badgeHtml(string $status): string {
    $map = [
        'compliant'     => ['bg-success-subtle text-success',    '✅'],
        'non-compliant' => ['bg-danger-subtle text-danger',      '⚠️'],
        'pending'       => ['bg-warning-subtle text-warning',    '🕐'],
        'paid'          => ['bg-success-subtle text-success',    '✅'],
        'unpaid'        => ['bg-danger-subtle text-danger',      '❌'],
        'overdue'       => ['bg-orange-subtle text-orange',      '🔴'],
        'partial'       => ['bg-info-subtle text-info',          '⚠️'],
    ];
    [$cls, $icon] = $map[$status] ?? ['bg-secondary-subtle text-secondary', '–'];
    return '<span class="badge-status ' . $cls . '">' . $icon . ' ' . ucfirst($status) . '</span>';
}
