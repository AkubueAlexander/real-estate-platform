<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/HomeAdAdmin.php';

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

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

/* ---------- VIEW (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $a = $id > 0 ? HomeAdAdmin::find($id) : null;
    if ($a === null) {
        json_out(['ok' => false, 'message' => 'Ad not found.'], 404);
    }

    $isLive = !empty($a['is_live']);
    $isLapsed = $a['status'] === 'active' && !$isLive;
    $daysLeft = null;
    if ($isLive) {
        $daysLeft = (int)ceil((strtotime((string)$a['ends_at']) - time()) / 86400);
    }

    json_out([
        'ok' => true,
        'ad' => [
            'id' => $id,
            'property_title' => (string)($a['property_title'] ?? 'Listing removed'),
            'property_status_label' => $a['property_status'] ? $label((string)$a['property_status']) : '—',
            'advertiser_name' => (string)$a['advertiser_name'],
            'advertiser_email' => (string)$a['advertiser_email'],
            'spot' => (string)$a['spot'],
            'spot_label' => 'Spot ' . strtoupper((string)$a['spot']),
            'amount' => '₦' . number_format((float)$a['amount'], 2),
            'duration_days' => (int)$a['duration_days'],
            'status' => (string)$a['status'],
            'status_label' => $label((string)$a['status']),
            'is_live' => $isLive,
            'is_lapsed' => $isLapsed,
            'days_left' => $daysLeft,
            'tx_ref' => (string)$a['tx_ref'],
            'flw_transaction_id' => (string)($a['flw_transaction_id'] ?? ''),
            'paid' => !empty($a['paid_at']),
            'paid_at' => $fmt($a['paid_at'] ?? null, 'M j, Y g:i A'),
            'starts_at' => $fmt($a['starts_at'] ?? null, 'M j, Y g:i A'),
            'ends_at' => $fmt($a['ends_at'] ?? null, 'M j, Y g:i A'),
            'starts_input' => $fmt($a['starts_at'] ?? null, 'Y-m-d\TH:i'),
            'ends_input' => $fmt($a['ends_at'] ?? null, 'Y-m-d\TH:i'),
            'created_at' => $fmt($a['created_at'] ?? null, 'M j, Y g:i A'),
            'can_activate' => in_array($a['status'], HomeAdAdmin::ACTIVATABLE, true),
            'can_expire' => $a['status'] === 'active',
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
$target = $id > 0 ? HomeAdAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'Ad not found.'], 404);
}

/** datetime-local value -> 'Y-m-d H:i:s', null when blank, false when invalid. */
$parseDt = static function (string $v): string|false|null {
    $v = trim($v);
    if ($v === '') {
        return null;
    }
    $d = DateTime::createFromFormat('Y-m-d\TH:i', $v) ?: DateTime::createFromFormat('Y-m-d\TH:i:s', $v);
    return $d ? $d->format('Y-m-d H:i:s') : false;
};

$daysRaw = trim((string)($_POST['duration_days'] ?? ''));
$data = [
    'spot' => (string)($_POST['spot'] ?? ''),
    'status' => (string)($_POST['status'] ?? ''),
    'duration_days' => $daysRaw,
    'starts_at' => $parseDt((string)($_POST['starts_at'] ?? '')),
    'ends_at' => $parseDt((string)($_POST['ends_at'] ?? '')),
];

$errors = [];
if (!in_array($data['spot'], HomeAdAdmin::SPOTS, true)) {
    $errors['spot'] = 'Choose a valid spot.';
}
if (!in_array($data['status'], HomeAdAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}
if (filter_var($data['duration_days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => HomeAdAdmin::MIN_DAYS, 'max_range' => HomeAdAdmin::MAX_DAYS]]) === false) {
    $errors['duration_days'] = 'Enter a whole number between ' . HomeAdAdmin::MIN_DAYS . ' and ' . HomeAdAdmin::MAX_DAYS . '.';
}
if ($data['starts_at'] === false) {
    $errors['starts_at'] = 'Enter a valid date and time.';
}
if ($data['ends_at'] === false) {
    $errors['ends_at'] = 'Enter a valid date and time.';
}

if (!$errors) {
    if ($data['starts_at'] && $data['ends_at'] && strtotime($data['ends_at']) <= strtotime($data['starts_at'])) {
        $errors['ends_at'] = 'End must be after the start.';
    }
    if (in_array($data['status'], ['active', 'queued'], true)) {
        if ($data['starts_at'] === null) {
            $errors['starts_at'] = 'An active ad needs a start date.';
        }
        if ($data['ends_at'] === null) {
            $errors['ends_at'] = 'An active ad needs an end date.';
        } elseif (!isset($errors['ends_at']) && strtotime($data['ends_at']) <= time()) {
            $errors['ends_at'] = 'End date is in the past. Set the status to Expired instead.';
        }
    }
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}
$data['duration_days'] = (int)$data['duration_days'];

$old = [
    'spot' => $target['spot'],
    'status' => $target['status'],
    'duration_days' => (int)$target['duration_days'],
    'starts_at' => $target['starts_at'],
    'ends_at' => $target['ends_at'],
];

$res = HomeAdAdmin::updateAd($id, $data);
if (!$res['ok']) {
    if (!empty($res['field'])) {
        json_out(['ok' => false, 'message' => $res['message'], 'errors' => [$res['field'] => $res['message']]], 422);
    }
    json_out(['ok' => false, 'message' => $res['message'] ?? 'Nothing was changed.'], 500);
}

HomeAdAdmin::audit($myId, 'home_ad_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Ad updated successfully.']);
