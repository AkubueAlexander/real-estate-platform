<?php

require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Payment.php';
require_once __DIR__ . '/models/Subscription.php';
require 'config.php';



ini_set('display_errors', '0');
ini_set('log_errors', '1');

Auth::requireRole(['agent', 'agency_owner']);

$txRef         = $_GET['tx_ref'] ?? null;
$transactionId = $_GET['transaction_id'] ?? null;

if (!$txRef || !$transactionId) {
    header('Location: billing.php?points_purchase=error');
    exit;
}

$caCertPath = __DIR__ . '/cacert.pem';

$ch = curl_init('https://api.flutterwave.com/v3/transactions/' . urlencode($transactionId) . '/verify');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . FLW_SECRET_KEY,
    ],
    CURLOPT_CAINFO  => $caCertPath,
    CURLOPT_TIMEOUT => 15,
]);
$response = curl_exec($ch);
$curlErr  = curl_error($ch);
unset($ch);


if ($curlErr) {
    error_log('Flutterwave verify cURL error (points purchase): ' . $curlErr);
    header('Location: billing.php?points_purchase=error');
    exit;
}

// ↓↓↓ THIS is the block that replaces your old one ↓↓↓

$result = json_decode($response, true);
$tx     = $result['data'] ?? null;

$verified = $tx
    && ($result['status'] ?? '') === 'success'
    && ($tx['status'] ?? '') === 'successful'
    && ($tx['tx_ref'] ?? '') === $txRef
    && ($tx['currency'] ?? '') === 'NGN';

if (!$verified) {
    error_log('Points purchase verification failed for tx_ref ' . $txRef . ': ' . $response);
    Subscription::markPaymentFailed($txRef);
    header('Location: billing.php?points_purchase=failed');
    exit;
}

$paid_amount = (float) $tx['amount'];

Subscription::buyPoints($txRef, $paid_amount);



