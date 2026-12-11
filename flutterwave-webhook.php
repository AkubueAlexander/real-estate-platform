<?php
declare(strict_types=1);

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/core/Database.php';
require_once __DIR__ . '/core/Security.php';
require_once __DIR__ . '/core/Helpers.php';
require_once __DIR__ . '/core/Flutterwave.php';
require_once __DIR__ . '/models/Payment.php';
require_once __DIR__ . '/models/PointWallet.php';
require_once __DIR__ . '/models/Subscription.php';

$signature = $_SERVER['HTTP_VERIF_HASH'] ?? '';
$expected = Flutterwave::secretHash();

if ($expected === '' || !hash_equals($expected, $signature)) {
    http_response_code(401);
    echo 'Invalid signature';
    exit;
}

$payload = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo 'Invalid payload';
    exit;
}

$data = $payload['data'] ?? [];
$txRef = (string)($data['tx_ref'] ?? '');
$transactionId = (string)($data['id'] ?? '');

$payment = $txRef ? Payment::findByReference($txRef) : null;
if (!$payment) {
    http_response_code(404);
    echo 'Unknown payment reference';
    exit;
}

if ($payment['status'] !== 'pending') {
    http_response_code(200);
    echo 'Already processed';
    exit;
}

$verification = Flutterwave::verify($transactionId);
$verified = $verification['data'] ?? null;

$valid = ($verification['status'] ?? '') === 'success'
    && $verified
    && ($verified['status'] ?? '') === 'successful'
    && ($verified['tx_ref'] ?? '') === $payment['reference']
    && (string)($verified['currency'] ?? '') === 'NGN'
    && (float)($verified['amount'] ?? 0) >= (float)$payment['amount'];

if (!$valid) {
    http_response_code(200);
    echo 'Not confirmed';
    exit;
}

$meta = json_decode((string)$payment['metadata'], true) ?: [];
$planId = (int)($meta['plan_id'] ?? 0);
$months = (int)($meta['months'] ?? 1);
$points = (int)($meta['points'] ?? 0);

Payment::markSuccessful((int)$payment['id'], (string)($verified['id'] ?? $transactionId));

if ($planId) {
    // Same transactional path as the redirect callback: subscription, boosts, plan points, payment link
    $ok = Subscription::completePlanPayment(
        $txRef,
        (int)$payment['user_id'],
        (float)($verified['amount'] ?? 0)
    );
    if (!$ok) {
        http_response_code(500);   // non-200 makes Flutterwave retry
        echo 'Activation failed';
        exit;
    }
} else {
    Payment::markSuccessful((int)$payment['id'], (string)($verified['id'] ?? $transactionId));
    if ($points > 0) {
        PointWallet::credit((int)$payment['user_id'], $points, 'credit_purchase', (int)$payment['id'], 'Purchase (webhook)');
    }
}

http_response_code(200);
echo 'OK';
