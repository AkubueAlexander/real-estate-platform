<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/LeadAdmin.php';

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
    $l = $id > 0 ? LeadAdmin::find($id) : null;
    if ($l === null) {
        json_out(['ok' => false, 'message' => 'Lead not found.'], 404);
    }
    $isGuest = empty($l['buyer_user_id']);
    json_out([
        'ok' => true,
        'lead' => [
            'id' => $id,
            'name' => (string)($l['lead_name'] ?? ''),
            'email' => (string)($l['lead_email'] ?? ''),
            'phone' => (string)($l['lead_phone'] ?? ''),
            'is_guest' => $isGuest,
            'guest_name' => (string)($l['guest_name'] ?? ''),
            'guest_email' => (string)($l['guest_email'] ?? ''),
            'guest_phone' => (string)($l['guest_phone'] ?? ''),
            'message' => (string)($l['message'] ?? ''),
            'property' => (string)($l['property_title'] ?? ''),
            'agent' => (string)($l['agent_name'] ?? ''),
            'source' => (string)$l['source'],
            'source_label' => $label((string)$l['source']),
            'status' => (string)$l['status'],
            'status_label' => $label((string)$l['status']),
            'assigned_to' => $l['assigned_to'] !== null ? (int)$l['assigned_to'] : '',
            'assignee' => (string)($l['assignee_name'] ?? ''),
            'created_at' => $fmt($l['created_at'] ?? null, 'M j, Y g:i A'),
            'updated_at' => $fmt($l['updated_at'] ?? null, 'M j, Y g:i A'),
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
$target = $id > 0 ? LeadAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'Lead not found.'], 404);
}
$isGuest = empty($target['buyer_user_id']);

$staffIds = array_map('intval', array_column(LeadAdmin::staff(), 'id'));
$assignRaw = trim((string)($_POST['assigned_to'] ?? ''));

$data = [
    'status' => (string)($_POST['status'] ?? ''),
    'assigned_to' => $assignRaw === '' ? null : (int)$assignRaw,
    // Guest contact fields only apply to guest leads; registered buyers keep their own profile data.
    'guest_name' => $isGuest ? trim((string)($_POST['guest_name'] ?? '')) : (string)($target['guest_name'] ?? ''),
    'guest_phone' => $isGuest ? trim((string)($_POST['guest_phone'] ?? '')) : (string)($target['guest_phone'] ?? ''),
    'guest_email' => $isGuest ? strtolower(trim((string)($_POST['guest_email'] ?? ''))) : (string)($target['guest_email'] ?? ''),
];

$errors = [];
if (!in_array($data['status'], LeadAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}
// Keep the current assignee valid even if they were deactivated since; otherwise must be active staff.
if ($data['assigned_to'] !== null
    && !in_array($data['assigned_to'], $staffIds, true)
    && $data['assigned_to'] !== (int)($target['assigned_to'] ?? 0)) {
    $errors['assigned_to'] = 'Choose a valid staff member.';
}
if ($isGuest) {
    $len = mb_strlen($data['guest_name']);
    if ($len < 2 || $len > 150) {
        $errors['guest_name'] = 'Enter a name between 2 and 150 characters.';
    }
    if ($data['guest_email'] !== '' && (!filter_var($data['guest_email'], FILTER_VALIDATE_EMAIL) || strlen($data['guest_email']) > 190)) {
        $errors['guest_email'] = 'Enter a valid email address.';
    }
    if ($data['guest_phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $data['guest_phone'])) {
        $errors['guest_phone'] = 'Enter a valid phone number.';
    }
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

$old = [
    'status' => $target['status'], 'assigned_to' => $target['assigned_to'],
    'guest_name' => $target['guest_name'], 'guest_phone' => $target['guest_phone'], 'guest_email' => $target['guest_email'],
];

if (!LeadAdmin::updateLead($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}

UserAdmin::audit($myId, 'lead_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Lead updated successfully.']);