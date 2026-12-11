<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/AgencyAdmin.php';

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
    $a = $id > 0 ? AgencyAdmin::find($id) : null;
    if ($a === null) {
        json_out(['ok' => false, 'message' => 'Agency not found.'], 404);
    }
    json_out([
        'ok' => true,
        'agency' => [
            'id' => $id,
            'name' => (string)($a['name'] ?? ''),
            'slug' => (string)($a['slug'] ?? ''),
            'office_address' => (string)($a['office_address'] ?? ''),
            'cac_number' => (string)($a['cac_number'] ?? ''),
            'status' => (string)$a['status'],
            'status_label' => $label((string)$a['status']),
            'owner_id' => (int)$a['owner_id'],
            'owner_name' => (string)($a['owner_name'] ?? ''),
            'owner_email' => (string)($a['owner_email'] ?? ''),
            'member_count' => (int)$a['member_count'],
            'listing_count' => (int)$a['listing_count'],
            'created_at' => $fmt($a['created_at'] ?? null, 'M j, Y'),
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
$target = $id > 0 ? AgencyAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'Agency not found.'], 404);
}

$data = [
    'name' => trim((string)($_POST['name'] ?? '')),
    'office_address' => trim((string)($_POST['office_address'] ?? '')),
    'cac_number' => trim((string)($_POST['cac_number'] ?? '')),
    'status' => (string)($_POST['status'] ?? ''),
];

$errors = [];
$len = mb_strlen($data['name']);
if ($len < 2 || $len > 150) {
    $errors['name'] = 'Enter a name between 2 and 150 characters.';
} elseif (AgencyAdmin::nameTaken($data['name'], $id)) {
    $errors['name'] = 'Another agency already uses this name.';
}
if (mb_strlen($data['office_address']) > 255) {
    $errors['office_address'] = 'Address must be 255 characters or fewer.';
}
if ($data['cac_number'] !== '' && !preg_match('/^[A-Za-z0-9\-\/\s]{3,30}$/', $data['cac_number'])) {
    $errors['cac_number'] = 'Enter a valid CAC number (letters, digits, - and / only).';
}
if (!in_array($data['status'], AgencyAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

$old = [
    'name' => $target['name'], 'office_address' => $target['office_address'],
    'cac_number' => $target['cac_number'], 'status' => $target['status'],
];

if (!AgencyAdmin::updateAgency($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}

AgencyAdmin::audit($myId, 'agency_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Agency updated successfully.']);