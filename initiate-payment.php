<?php

require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Subscription.php';
header('Content-Type: application/json');

require 'config.php';

ini_set('display_errors', '0');
ini_set('log_errors', '1');

Auth::requireRole(['agent', 'agency_owner']);

$user = Auth::user();
$role = $user['role'];

$redirects = [
    'agent'        => 'dashboard-agent.php',
    'agency_owner' => 'dashboard-agency.php',
];

$input  = json_decode(file_get_contents('php://input'), true);
$planId = (int) ($input['plan_id'] ?? 0);
$months = (int) ($input['months']  ?? 1);



// Whitelisted billing cycles => discount. Must match BILLING_OPTIONS in the pricing page script.
$cycles = [
    1  => 0.00,
    3  => 0.05,
    6  => 0.10,
    12 => 0.15,
];

if ($planId <= 0 || !isset($cycles[$months])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid plan or billing period']);
    exit;
}

// Price comes from the database, never from the client
$plan = Subscription::getPlanById($planId);
if (!$plan) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Plan not found']);
    exit;
}

$planName = $plan['name'];
$amount   = round((float) $plan['price'] * $months * (1 - $cycles[$months]), 2);

$boostable      = (int) $plan['boosts'] * $months;
$boostRemaining = $boostable;

if ($amount <= 0) {
    echo json_encode([
        'status'   => 'free',
        'message'  => 'Free plan, no payment required',
        'redirect' => $redirects[$role] ?? 'dashboard-agent.php',
    ]);
    exit;
}

// Pull the customer's identity from the authenticated user, never trust the client
$customerEmail = $user['email'] ?? null;
$customerName  = $user['full_name'] ?? 'Guest';

if (!$customerEmail) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'You must be logged in to subscribe']);
    exit;
}

// Unique reference so this exact transaction can be traced and verified later
$txRef = 'PLAN-' . strtoupper(bin2hex(random_bytes(6))) . '-' . time();

// Record the pending payment (plan + months) BEFORE sending the user to Flutterwave
try {
    Subscription::insertPlanPayment((int) $user['id'], $txRef, $amount, $planId, $months);
} catch (Throwable $e) {
    error_log('Could not record pending plan payment: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Could not start payment, please try again']);
    exit;
}

$payload = [
    'tx_ref'       => $txRef,
    'amount'       => $amount,
    'currency'     => 'NGN',
    // Flutterwave redirects the user here after payment
    'redirect_url' => APP_URL . '/flutterwave-callback.php',
    'customer'     => [
        'email' => $customerEmail,
        'name'  => $customerName,
    ],
    'customizations' => [
        'title'       => 'Subscription — ' . $planName,
        'description' => $planName . ' plan for ' . $months . ' month' . ($months > 1 ? 's' : ''),
    ],
    'meta' => [
        'plan_id'   => $planId,
        'plan_name' => $planName,
        'months'    => $months,
        'boostable'       => $boostable,
        'boost_remaining' => $boostRemaining,
    ],
];

$ch = curl_init('https://api.flutterwave.com/v3/payments');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . FLW_SECRET_KEY,
        'Content-Type: application/json',
    ],
    CURLOPT_CAINFO         => __DIR__ . '/cacert.pem',
]);

$response = curl_exec($ch);
$curlErr  = curl_error($ch);
unset($ch); // curl_close() is deprecated as of PHP 8.5; the handle is freed automatically

if ($curlErr) {
    error_log('Flutterwave cURL error: ' . $curlErr);
    Subscription::markPaymentFailed($txRef);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Payment gateway unreachable']);
    exit;
}

$result = json_decode($response, true);

if (($result['status'] ?? '') === 'success' && !empty($result['data']['link'])) {
    echo json_encode([
        'status' => 'success',
        'link'   => $result['data']['link'],
    ]);
} else {
    Subscription::markPaymentFailed($txRef);
    http_response_code(502);
    echo json_encode([
        'status'  => 'error',
        'message' => $result['message'] ?? 'Could not initiate payment',
    ]);
}