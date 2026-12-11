<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/SubscriptionAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$fmt = static fn(?string $d, string $f): ?string => $d ? date($f, strtotime($d)) : null;
$endLabel = static fn(string $d): string => (int)date('Y', strtotime($d)) >= 2100 ? 'No expiry' : date('M j, Y g:i A', strtotime($d));
$dtLocal = static fn(string $d): string => date('Y-m-d\TH:i', strtotime($d));

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

/* ---------- LOAD (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $s = $id > 0 ? SubscriptionAdmin::find($id) : null;
    if ($s === null) {
        json_out(['ok' => false, 'message' => 'Subscription not found.'], 404);
    }
    $daysLeft = null;
    if ($s['effective_status'] === 'active' && (int)date('Y', strtotime($s['ends_at'])) < 2100) {
        $daysLeft = (int)ceil((strtotime($s['ends_at']) - time()) / 86400);
    }
    $hasPay = $s['payment_id'] !== null;
    json_out([
        'ok' => true,
        'subscription' => [
            'id' => $id,
            'user_name' => (string)($s['user_name'] ?? ''),
            'user_email' => (string)($s['user_email'] ?? ''),
            'user_phone' => (string)($s['user_phone'] ?? ''),
            'plan_id' => (int)$s['plan_id'],
            'plan_name' => trim((string)($s['plan_name'] ?? '')),
            'billing_cycle' => (string)($s['billing_cycle'] ?? ''),
            'plan_price' => (int)($s['plan_price'] ?? 0),
            'status' => (string)$s['status'],
            'effective_status' => (string)$s['effective_status'],
            'effective_label' => $label((string)$s['effective_status']),
            'starts_label' => $fmt($s['starts_at'], 'M j, Y g:i A'),
            'ends_label' => $endLabel((string)$s['ends_at']),
            'starts_local' => $dtLocal((string)$s['starts_at']),
            'ends_local' => $dtLocal((string)$s['ends_at']),
            'days_left' => $daysLeft,
            'boostable' => (int)$s['boostable'],
            'boost_remaining' => (int)$s['boost_remaining'],
            'payment' => $hasPay ? [
                'reference' => (string)$s['pay_reference'],
                'amount' => number_format((float)$s['pay_amount'], 2),
                'status' => $label((string)$s['pay_status']),
                'gateway' => $label((string)$s['pay_gateway']),
            ] : null,
            'created_at' => $fmt($s['created_at'], 'M j, Y g:i A'),
        ],
    ]);
}

/* ---------- UPDATE (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}

$id = (int)($_POST['id'] ?? 0);
$target = $id > 0 ? SubscriptionAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'Subscription not found.'], 404);
}

$validPlanIds = array_map('intval', array_column(SubscriptionAdmin::plans(), 'id'));
$parse = static function (string $v): ?DateTime {
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $v);
    return ($dt !== false && $dt->format('Y-m-d\TH:i') === $v) ? $dt : null;
};

$startsIn = trim((string)($_POST['starts_at'] ?? ''));
$endsIn = trim((string)($_POST['ends_at'] ?? ''));
$boostRaw = trim((string)($_POST['boost_remaining'] ?? ''));

$data = [
    'plan_id' => (int)($_POST['plan_id'] ?? 0),
    'status' => (string)($_POST['status'] ?? ''),
    'starts_at' => $startsIn,
    'ends_at' => $endsIn,
    'boost_remaining' => $boostRaw === '' ? '0' : $boostRaw,
];

$errors = [];
if (!in_array($data['plan_id'], $validPlanIds, true)) {
    $errors['plan_id'] = 'Choose a valid plan.';
}
if (!in_array($data['status'], SubscriptionAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}
$startDt = $parse($startsIn);
$endDt = $parse($endsIn);
if ($startDt === null) {
    $errors['starts_at'] = 'Enter a valid start date and time.';
}
if ($endDt === null) {
    $errors['ends_at'] = 'Enter a valid end date and time.';
}
if ($startDt && $endDt && $endDt <= $startDt) {
    $errors['ends_at'] = 'The end must be after the start.';
}
if ($endDt && $data['status'] === 'active' && $endDt <= new DateTime('now')) {
    $errors['ends_at'] = 'An active subscription needs an end date in the future.';
}
if (filter_var($data['boost_remaining'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]) === false) {
    $errors['boost_remaining'] = 'Enter a whole number from 0 to 100000.';
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

// Keep the stored value (with its seconds) when the admin did not actually change the minute-level date.
$data['starts_at'] = ($startsIn === $dtLocal((string)$target['starts_at'])) ? $target['starts_at'] : $startDt->format('Y-m-d H:i:s');
$data['ends_at'] = ($endsIn === $dtLocal((string)$target['ends_at'])) ? $target['ends_at'] : $endDt->format('Y-m-d H:i:s');
$data['boost_remaining'] = (int)$data['boost_remaining'];

$old = [
    'plan_id' => (int)$target['plan_id'], 'status' => $target['status'],
    'starts_at' => $target['starts_at'], 'ends_at' => $target['ends_at'],
    'boost_remaining' => (int)$target['boost_remaining'],
];

if (!SubscriptionAdmin::updateSubscription($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}

UserAdmin::audit($myId, 'subscription_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Subscription updated successfully.']);