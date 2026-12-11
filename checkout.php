<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Plan.php';
require_once __DIR__ . '/models/Payment.php';
require_once __DIR__ . '/core/Flutterwave.php';

Auth::requireRole(['agent']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('billing.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('billing.php');
}

$user = Auth::user();
$userId = (int)$user['id'];

$planId = (int)($_POST['plan_id'] ?? 0);
$months = (int)($_POST['months'] ?? 1);
$discounts = [1 => 0, 3 => 5, 6 => 10, 12 => 15];

$plan = Plan::find($planId);
if (!$plan || (float)$plan['price'] <= 0 || !isset($discounts[$months])) {
    Session::flash('error', 'Invalid plan or duration selected.');
    redirect('billing.php');
}

$pct = $discounts[$months];
$amount = round((float)$plan['price'] * $months * (1 - $pct / 100), 2);

$payment = Payment::create($userId, 'subscription', $amount, 'flutterwave', 'subscription_plan', $planId, [
    'plan_id' => $planId,
    'months' => $months,
    'points' => (int)$plan['points'],
]);

$result = Flutterwave::initialize(
    (string)$user['email'],
    (string)$user['full_name'],
    $amount,
    $payment['reference'],
    url('payment-callback.php'),
    ['payment_id' => $payment['id']]
);

if (($result['status'] ?? '') === 'success' && !empty($result['data']['link'])) {
    header('Location: ' . $result['data']['link']);
    exit;
}

Payment::markFailed((int)$payment['id'], ['gateway_response' => $result]);
Session::flash('error', $result['message'] ?? 'Unable to start checkout. Please try again later.');
redirect('billing.php');
