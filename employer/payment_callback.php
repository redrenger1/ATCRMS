<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/paystack.php';
requireEmployer();

$user  = currentUser();
$empId = $user['employer_id'];
$pdo   = db();

$reference = $_GET['reference'] ?? $_GET['trxref'] ?? '';

if (!$reference) {
    setFlash('danger', 'No payment reference was returned by Paystack.');
    header('Location: ' . BASE_URL . '/employer/payments.php');
    exit;
}

// Make sure this reference actually belongs to this employer before trusting it.
$stmt = $pdo->prepare("SELECT * FROM paye_records WHERE reference = ? AND employer_id = ?");
$stmt->execute([$reference, $empId]);
$rec = $stmt->fetch();

if (!$rec) {
    setFlash('danger', 'This payment reference could not be matched to your account.');
    header('Location: ' . BASE_URL . '/employer/payments.php');
    exit;
}

$response = paystackVerifyTransaction($reference);
$data = $response['data'] ?? null;
$recordColumns = getTableColumnPresence('paye_records', ['payment_channel', 'gateway_response']);

if (!empty($response['status']) && $data && $data['status'] === 'success') {
    $amountPaid = $data['amount'] / 100; // kobo → naira
    $channel    = $data['channel'] ?? null;

    $status = $amountPaid >= (float)$rec['total_due'] ? 'paid' : 'partial';

    $updateFields = [
        'total_paid = ?',
        'pay_date = ?',
        'status = ?',
    ];
    $params = [
        $amountPaid,
        date('Y-m-d', strtotime($data['paid_at'] ?? 'now')),
        $status,
    ];

    if ($recordColumns['payment_channel']) {
        $updateFields[] = 'payment_channel = ?';
        $params[] = $channel;
    }
    if ($recordColumns['gateway_response']) {
        $updateFields[] = 'gateway_response = ?';
        $params[] = json_encode($data);
    }

    $updateFields[] = 'updated_at = NOW()';
    $params[] = $rec['id'];

    $pdo->prepare('UPDATE paye_records SET ' . implode(', ', $updateFields) . ' WHERE id = ?')
        ->execute($params);

    recalcCompliance($empId);
    logActivity('paystack_payment_success', "Month: {$rec['pay_month']}, Amount: $amountPaid, Ref: $reference, Channel: $channel");

    setFlash('success', "Payment of " . fmtNaira($amountPaid) . " for {$rec['pay_month']} was successful via Paystack ({$channel}). Reference: $reference");
} else {
    $gwMessage = $data['gateway_response'] ?? ($response['message'] ?? 'Transaction was not completed.');

    if ($recordColumns['gateway_response']) {
        $pdo->prepare("UPDATE paye_records SET status = 'failed', gateway_response = ?, updated_at = NOW() WHERE id = ?")
            ->execute([json_encode($response), $rec['id']]);
    } else {
        $pdo->prepare("UPDATE paye_records SET status = 'failed', updated_at = NOW() WHERE id = ?")
            ->execute([$rec['id']]);
    }

    logActivity('paystack_payment_failed', "Month: {$rec['pay_month']}, Ref: $reference, Reason: $gwMessage");
    setFlash('danger', "Payment was not successful: $gwMessage. You can try again from the Payments page.");
}

header('Location: ' . BASE_URL . '/employer/payments.php');
exit;
