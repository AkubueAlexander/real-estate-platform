<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Subscription.php';
require 'config.php';

Auth::requireRole(['agent', 'agency_owner']);
$user = Auth::user();
$role = $user['role'];

$dashboard = $role === 'agency_owner' ? 'dashboard-agency.php' : 'dashboard-agent.php';

$txRef         = $_GET['tx_ref']         ?? null;
$transactionId = $_GET['transaction_id'] ?? null;

if (!$transactionId || !$txRef) {
    header("Location: {$dashboard}?payment=invalid");
    exit;
}

// Always verify server-side, never trust the query string alone
$ch = curl_init('https://api.flutterwave.com/v3/transactions/' . rawurlencode((string) $transactionId) . '/verify');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . FLW_SECRET_KEY,
    ],
    CURLOPT_CAINFO         => __DIR__ . '/cacert.pem',
]);
$response = curl_exec($ch);
unset($ch);

$result = json_decode((string) $response, true);
$data   = $result['data'] ?? null;

if (
    ($result['status'] ?? '') === 'success'
    && $data
    && ($data['status'] ?? '') === 'successful'
    && ($data['tx_ref'] ?? '') === $txRef
    && ($data['currency'] ?? '') === 'NGN'
) {
    $ok = Subscription::completePlanPayment($txRef, (int) $user['id'], (float) $data['amount']);

    if (!$ok) {
        header("Location: {$dashboard}?payment=activation_failed");
        exit;
    }

    $_SESSION['success'] = 'Plan activated successfully';
    header("Location: {$dashboard}");
    exit;
}

// Payment not successful: mark the pending record as failed
Subscription::markPaymentFailed($txRef);
header("Location: {$dashboard}?payment=failed");
exit;