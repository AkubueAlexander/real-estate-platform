<?php

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Payment.php';
require_once __DIR__ . '/models/Subscription.php';

header('Content-Type: application/json');

require 'config.php';



Auth::requireRole(['agent','agency_owner']);

$user   = Auth::user();
$userId = (int) $user['id'];


const POINTS_STEP     = 50;
const POINTS_RATE_NGN = 2000 / POINTS_STEP; // ₦40 per point

$input  = json_decode(file_get_contents('php://input'), true);
$points = (int) ($input['points'] ?? 0);

if ($points <= 0 || $points % POINTS_STEP !== 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Points must be a positive multiple of ' . POINTS_STEP]);
    exit;
}

$amount = round($points * POINTS_RATE_NGN, 2);

$customerEmail = $user['email'] ?? null;
$customerName  = $user['full_name'] ?? 'Guest';

if (!$customerEmail) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'You must be logged in to buy points']);
    exit;
}

if (!defined('FLW_SECRET_KEY') || FLW_SECRET_KEY === '') {
    error_log('FLW_SECRET_KEY is not configured');
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Payment gateway is not configured']);
    exit;
}

$caCertPath = __DIR__ . '/cacert.pem';
if (!is_file($caCertPath)) {
    error_log('cacert.pem not found at ' . $caCertPath);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Payment gateway misconfigured (missing CA bundle)']);
    exit;
}



$txRef = 'PTS-' . strtoupper(bin2hex(random_bytes(6))) . '-' . time();
 
$meta = json_encode(['points' => $points]);

Subscription::insertPayment($userId, $txRef, $amount, $points);



$payload = [
    'tx_ref'       => $txRef,
    'amount'       => $amount,
    'currency'     => 'NGN',    
    'redirect_url' => APP_URL . '/points-purchase-callback.php',
    'customer'     => [
        'email' => $customerEmail,
        'name'  => $customerName,
    ],
    'customizations' => [
        'title'       => 'Buy Points',
        'description' => $points . ' points',
    ],
  
    'meta' => [
        'user_id' => $userId,
        'points'  => $points,
        'type'    => 'points_purchase',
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
    CURLOPT_CAINFO         => $caCertPath,
    CURLOPT_TIMEOUT        => 15,
]);

$response = curl_exec($ch);
$curlErr  = curl_error($ch);
unset($ch); // curl_close() is deprecated as of PHP 8.5 and no longer needed

if ($curlErr) {
    error_log('Flutterwave cURL error (points purchase): ' . $curlErr);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Payment gateway unreachable']);
    exit;
}

$result = json_decode($response, true);

if (($result['status'] ?? '') === 'success') {
    echo json_encode([
        'status' => 'success',
        'link'   => $result['data']['link'],
    ]);
} else {
    error_log('Flutterwave error response (points purchase): ' . $response);
    http_response_code(502);
    echo json_encode([
        'status'  => 'error',
        'message' => $result['message'] ?? 'Could not initiate payment',
    ]);
}