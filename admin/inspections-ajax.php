<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/InspectionAdmin.php';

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
    $i = $id > 0 ? InspectionAdmin::find($id) : null;
    if ($i === null) {
        json_out(['ok' => false, 'message' => 'Inspection not found.'], 404);
    }
    $n = (int)$i['attendee_count'];
    json_out([
        'ok' => true,
        'inspection' => [
            'id' => $id,
            'visitor' => (string)($i['visitor_name'] ?? ''),
            'phone' => (string)($i['visitor_phone'] ?? ''),
            'email' => (string)($i['visitor_email'] ?? ''),
            'is_guest' => empty($i['buyer_user_id']),
            'guest_name' => (string)($i['guest_name'] ?? ''),
            'guest_phone' => (string)($i['guest_phone'] ?? ''),
            'property' => (string)($i['property_title'] ?? ''),
            'agent' => (string)($i['agent_name'] ?? ''),
            'lead_id' => $i['lead_id'] !== null ? (int)$i['lead_id'] : null,
            'status' => (string)$i['status'],
            'status_label' => $label((string)$i['status']),
            'date' => (string)$i['scheduled_date'],
            'time' => substr((string)$i['scheduled_time'], 0, 5),
            'date_label' => $fmt($i['scheduled_date'], 'D, M j, Y'),
            'time_label' => $fmt($i['scheduled_time'], 'g:i A'),
            'attendee_count' => $n,
            'attendee_label' => $n . ' ' . ($n === 1 ? 'person' : 'people'),
            'agent_notes' => (string)($i['agent_notes'] ?? ''),
            'created_at' => $fmt($i['created_at'] ?? null, 'M j, Y g:i A'),
            'updated_at' => $fmt($i['updated_at'] ?? null, 'M j, Y g:i A'),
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
$target = $id > 0 ? InspectionAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'Inspection not found.'], 404);
}
$isGuest = empty($target['buyer_user_id']);

$time = trim((string)($_POST['scheduled_time'] ?? ''));
if (preg_match('/^\d{2}:\d{2}$/', $time)) {
    $time .= ':00';
}
$attRaw = trim((string)($_POST['attendee_count'] ?? ''));

$data = [
    'status' => (string)($_POST['status'] ?? ''),
    'scheduled_date' => trim((string)($_POST['scheduled_date'] ?? '')),
    'scheduled_time' => $time,
    'attendee_count' => $attRaw === '' ? 1 : $attRaw,
    'agent_notes' => trim((string)($_POST['agent_notes'] ?? '')),
    'guest_name' => $isGuest ? trim((string)($_POST['guest_name'] ?? '')) : (string)($target['guest_name'] ?? ''),
    'guest_phone' => $isGuest ? trim((string)($_POST['guest_phone'] ?? '')) : (string)($target['guest_phone'] ?? ''),
];

$errors = [];
if (!in_array($data['status'], InspectionAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}
if (!InspectionAdmin::validDate($data['scheduled_date'])) {
    $errors['scheduled_date'] = 'Choose a valid date.';
}
if (!InspectionAdmin::validTime($data['scheduled_time'])) {
    $errors['scheduled_time'] = 'Choose a valid time.';
}
if (filter_var($data['attendee_count'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]) === false) {
    $errors['attendee_count'] = 'Enter a whole number between 1 and 50.';
}
if (mb_strlen($data['agent_notes']) > 255) {
    $errors['agent_notes'] = 'Notes can be at most 255 characters.';
}
if ($isGuest) {
    $len = mb_strlen($data['guest_name']);
    if ($len < 2 || $len > 150) {
        $errors['guest_name'] = 'Enter a name between 2 and 150 characters.';
    }
    if ($data['guest_phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $data['guest_phone'])) {
        $errors['guest_phone'] = 'Enter a valid phone number.';
    }
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}
$data['attendee_count'] = (int)$data['attendee_count'];

$old = [
    'status' => $target['status'], 'scheduled_date' => $target['scheduled_date'], 'scheduled_time' => $target['scheduled_time'],
    'attendee_count' => (int)$target['attendee_count'], 'agent_notes' => $target['agent_notes'],
    'guest_name' => $target['guest_name'], 'guest_phone' => $target['guest_phone'],
];

if (!InspectionAdmin::updateInspection($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}

UserAdmin::audit($myId, 'inspection_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Inspection updated successfully.']);