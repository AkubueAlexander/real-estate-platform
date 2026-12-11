<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/PromotionAdmin.php';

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

/** Accepts "Y-m-d\TH:i" (datetime-local) or "Y-m-d H:i[:s]"; returns "Y-m-d H:i:s" or null. */
$parseDate = static function (string $v): ?string {
    $v = trim($v);
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $f) {
        $dt = DateTime::createFromFormat($f, $v);
        if ($dt && $dt->format($f) === $v) {
            return $dt->format('Y-m-d H:i:s');
        }
    }
    return null;
};

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

/* ---------- VIEW (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $r = $id > 0 ? PromotionAdmin::find($id) : null;
    if ($r === null) {
        json_out(['ok' => false, 'message' => 'Promotion not found.'], 404);
    }

    $endTs = strtotime((string)$r['ends_at']);
    $daysLeft = $r['effective_status'] === 'active' ? max(0, (int)ceil(($endTs - time()) / 86400)) : null;

    json_out([
        'ok' => true,
        'promotion' => [
            'id' => $id,
            'property_id' => (int)$r['property_id'],
            'property_title' => (string)($r['property_title'] ?? ''),
            'owner_name' => (string)($r['owner_name'] ?? ''),
            'owner_email' => (string)($r['owner_email'] ?? ''),
            'promotion_type' => (string)$r['promotion_type'],
            'type_label' => $label((string)$r['promotion_type']),
            'status' => (string)$r['status'],
            'effective_status' => (string)$r['effective_status'],
            'status_label' => $label((string)$r['effective_status']),
            'starts_at' => $fmt($r['starts_at'], 'M j, Y g:i A'),
            'ends_at' => $fmt($r['ends_at'], 'M j, Y g:i A'),
            'starts_input' => $fmt($r['starts_at'], 'Y-m-d\TH:i'),
            'ends_input' => $fmt($r['ends_at'], 'Y-m-d\TH:i'),
            'days_left' => $daysLeft,
            'price_paid' => $r['price_paid'] !== null ? (string)$r['price_paid'] : '',
            'price_label' => $r['price_paid'] !== null ? '₦' . number_format((float)$r['price_paid'], 2) : '—',
            'payment_reference' => (string)($r['payment_reference'] ?? ''),
            'payment_status' => (string)($r['payment_status'] ?? ''),
            'payment_status_label' => $r['payment_status'] ? $label((string)$r['payment_status']) : '',
            'created_at' => $fmt($r['created_at'], 'M j, Y'),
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
$target = $id > 0 ? PromotionAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'Promotion not found.'], 404);
}

$priceRaw = trim((string)($_POST['price_paid'] ?? ''));
$startsAt = $parseDate((string)($_POST['starts_at'] ?? ''));
$endsAt = $parseDate((string)($_POST['ends_at'] ?? ''));

$data = [
    'promotion_type' => (string)($_POST['promotion_type'] ?? ''),
    'starts_at' => $startsAt,
    'ends_at' => $endsAt,
    'price_paid' => $priceRaw === '' ? null : $priceRaw,
    'status' => (string)($_POST['status'] ?? ''),
];

$errors = [];
if (!in_array($data['promotion_type'], PromotionAdmin::TYPES, true)) {
    $errors['promotion_type'] = 'Choose a valid promotion type.';
}
if ($startsAt === null) {
    $errors['starts_at'] = 'Enter a valid start date and time.';
}
if ($endsAt === null) {
    $errors['ends_at'] = 'Enter a valid end date and time.';
}
if ($startsAt !== null && $endsAt !== null && strtotime($endsAt) <= strtotime($startsAt)) {
    $errors['ends_at'] = 'End date must be after the start date.';
}
if (!in_array($data['status'], PromotionAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}
if ($data['status'] === 'active' && $endsAt !== null && strtotime($endsAt) <= time() && !isset($errors['ends_at'])) {
    $errors['ends_at'] = 'An active promotion must end in the future. Extend the end date or set the status to Expired.';
}
if ($data['price_paid'] !== null) {
    if (!is_numeric($data['price_paid']) || (float)$data['price_paid'] < 0 || (float)$data['price_paid'] > 9999999999.99) {
        $errors['price_paid'] = 'Enter a valid amount (0 or more).';
    } else {
        $data['price_paid'] = number_format((float)$data['price_paid'], 2, '.', '');
    }
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

$old = [
    'promotion_type' => $target['promotion_type'],
    'starts_at' => $target['starts_at'],
    'ends_at' => $target['ends_at'],
    'price_paid' => $target['price_paid'],
    'status' => $target['status'],
];

if (!PromotionAdmin::updatePromotion($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}

UserAdmin::audit($myId, 'promotion_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Promotion updated successfully.']);