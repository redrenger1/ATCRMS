<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/paystack.php';
requireEmployer();

$user  = currentUser();
$empId = $user['employer_id'];
$pdo   = db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/employer/payments.php');
    exit;
}

$month = $_POST['pay_month'] ?? '';
$amountRaw = trim($_POST['amount'] ?? '');

if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    setFlash('danger', 'Please select a valid payment month.');
    header('Location: ' . BASE_URL . '/employer/payments.php');
    exit;
}

$amountRaw = str_replace([',', ' '], '', $amountRaw);
if (!is_numeric($amountRaw) || (float)$amountRaw <= 0) {
    setFlash('danger', 'Please enter a valid amount greater than zero.');
    header('Location: ' . BASE_URL . '/employer/payments.php');
    exit;
}

$due = round((float)$amountRaw, 2);


// Block double payment for a month already marked as paid.
$existing = $pdo->prepare("SELECT * FROM paye_records WHERE employer_id = ? AND pay_month = ?");
$existing->execute([$empId, $month]);
$rec = $existing->fetch();

if ($rec && $rec['status'] === 'paid') {
    setFlash('info', "$month has already been paid in full.");
    header('Location: ' . BASE_URL . '/employer/payments.php');
    exit;
}

$reference = generatePaymentReference($empId, $month);

// Fetch employer's email (users table holds login email)
$emailStmt = $pdo->prepare("SELECT u.email, e.company FROM employers e JOIN users u ON u.id = e.user_id WHERE e.id = ?");
$emailStmt->execute([$empId]);
$emp = $emailStmt->fetch();

// Record a 'pending' row now so we have something to reconcile against on callback / webhook.
if ($rec) {
    $pdo->prepare("UPDATE paye_records SET total_due=?, reference=?, status='pending', updated_at=NOW() WHERE id=?")
        ->execute([$due, $reference, $rec['id']]);
} else {
    $pdo->prepare("INSERT INTO paye_records (employer_id, pay_month, total_due, total_paid, reference, status) VALUES (?,?,?,0,?,'pending')")
        ->execute([$empId, $month, $due, $reference]);
}

$response = paystackInitializeTransaction(
    $emp['email'],
    $due,
    $reference,
    PAYSTACK_CALLBACK_URL,
    ['employer_id' => $empId, 'pay_month' => $month, 'company' => $emp['company']]
);

if (!empty($response['status']) && !empty($response['data']['authorization_url'])) {
    logActivity('paystack_initiate', "Month: $month, Amount: $due, Ref: $reference");
    header('Location: ' . $response['data']['authorization_url']);
    exit;
}

// Initialization failed — revert the pending row back to unpaid and inform the employer.
$pdo->prepare("UPDATE paye_records SET status='unpaid' WHERE employer_id=? AND pay_month=? AND status='pending'")
    ->execute([$empId, $month]);

$errMsg = $response['message'] ?? 'Could not connect to Paystack. Please try again.';
setFlash('danger', 'Payment could not be started: ' . $errMsg);
header('Location: ' . BASE_URL . '/employer/payments.php');
exit;
