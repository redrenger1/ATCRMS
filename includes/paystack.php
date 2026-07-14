<?php
/**
 * ─────────────────────────────────────────────────────────────
 *  PAYSTACK PAYMENT GATEWAY INTEGRATION
 * ─────────────────────────────────────────────────────────────
 *  Thin wrapper around Paystack's REST API using cURL. No SDK
 *  dependency required. Requires PAYSTACK_SECRET_KEY to be set
 *  in config/config.php.
 *
 *  Docs: https://paystack.com/docs/api/transaction/
 * ─────────────────────────────────────────────────────────────
 */

/**
 * Generate a unique, traceable payment reference.
 * Format: ATCRMS-{employerId}-{YYYYMM}-{random}
 */
function generatePaymentReference(int $employerId, string $payMonth): string {
    $monthKey = str_replace('-', '', $payMonth);
    return 'ATCRMS-' . $employerId . '-' . $monthKey . '-' . strtoupper(bin2hex(random_bytes(3)));
}

/**
 * Low-level cURL helper for Paystack API calls.
 */
function paystackRequest(string $method, string $endpoint, array $body = []): array {
    if (PAYSTACK_SECRET_KEY === 'sk_test_PASTE_YOUR_PAYSTACK_SECRET_KEY_HERE' || empty(PAYSTACK_SECRET_KEY)) {
        return ['status' => false, 'message' => 'Paystack secret key has not been configured. Add your key in config/config.php.'];
    }

    $ch = curl_init("https://api.paystack.co{$endpoint}");
    $headers = [
        'Authorization: Bearer ' . PAYSTACK_SECRET_KEY,
        'Content-Type: application/json',
        'Cache-Control: no-cache',
    ];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        return ['status' => false, 'message' => 'Connection to Paystack failed: ' . $curlErr];
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return ['status' => false, 'message' => 'Unexpected response from Paystack (HTTP ' . $httpCode . ').'];
    }

    return $decoded;
}

/**
 * Initialize a Paystack transaction. Returns the decoded API response.
 * On success, $response['data']['authorization_url'] is where the
 * employer should be redirected to complete payment.
 */
function paystackInitializeTransaction(string $email, float $amountNaira, string $reference, string $callbackUrl, array $metadata = []): array {
    return paystackRequest('POST', '/transaction/initialize', [
        'email'        => $email,
        'amount'       => (int) round($amountNaira * 100), // Paystack expects kobo
        'reference'    => $reference,
        'callback_url' => $callbackUrl,
        'currency'     => 'NGN',
        'metadata'     => $metadata,
    ]);
}

/**
 * Verify a Paystack transaction by its reference.
 * Returns the decoded API response; check $response['data']['status'] === 'success'.
 */
function paystackVerifyTransaction(string $reference): array {
    return paystackRequest('GET', '/transaction/verify/' . rawurlencode($reference));
}
