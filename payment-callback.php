<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Plan.php';
require_once __DIR__ . '/models/Payment.php';
require_once __DIR__ . '/models/PointWallet.php';
require_once __DIR__ . '/models/Subscription.php';
require_once __DIR__ . '/core/Flutterwave.php';

Auth::requireRole(['agent']);

$txRef = $_GET['tx_ref'] ?? '';
$transactionId = $_GET['transaction_id'] ?? '';
$status = $_GET['status'] ?? '';

$payment = $txRef ? Payment::findByReference((string)$txRef) : null;

if (!$payment || (int)$payment['user_id'] !== (int)Auth::id()) {
    Session::flash('error', 'Payment record not found.');
    redirect('billing.php');
}

if ($payment['status'] === 'successful') {
    Session::flash('success', 'Payment already confirmed. Your points and plan are active.');
    redirect('billing.php');
}

if ($status === 'cancelled' || !$transactionId) {
    Payment::markFailed((int)$payment['id'], ['reason' => 'cancelled_or_missing_transaction_id']);
    Session::flash('error', 'Payment was not completed.');
    redirect('billing.php');
}

$verification = Flutterwave::verify((string)$transactionId);
$data = $verification['data'] ?? null;

$valid = ($verification['status'] ?? '') === 'success'
    && $data
    && ($data['status'] ?? '') === 'successful'
    && ($data['tx_ref'] ?? '') === $payment['reference']
    && (string)($data['currency'] ?? '') === 'NGN'
    && (float)($data['amount'] ?? 0) >= (float)$payment['amount'];

if (!$valid) {
    Payment::markFailed((int)$payment['id'], ['gateway_response' => $verification]);
    Session::flash('error', $verification['message'] ?? 'Payment verification failed.');
    redirect('billing.php');
}

$meta = json_decode((string)$payment['metadata'], true) ?: [];
$planId = (int)($meta['plan_id'] ?? 0);
$months = (int)($meta['months'] ?? 1);
$points = (int)($meta['points'] ?? 0);

Payment::markSuccessful((int)$payment['id'], (string)($data['id'] ?? $transactionId));
if ($planId) {
    Subscription::startOrExtend((int)$payment['user_id'], $planId, $months, (int)$payment['id']);
}
if ($points > 0) {
    PointWallet::credit((int)$payment['user_id'], $points, 'credit_purchase', (int)$payment['id'], 'Plan purchase: ' . ($meta['plan_id'] ?? ''));
}

Session::flash('success', 'Payment confirmed! Your points and plan have been activated.');
redirect('billing.php');
