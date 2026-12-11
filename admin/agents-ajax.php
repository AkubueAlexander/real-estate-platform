<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/AgentAdmin.php';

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
    $a = $id > 0 ? AgentAdmin::find($id) : null;
    if ($a === null) {
        json_out(['ok' => false, 'message' => 'Agent not found.'], 404);
    }
    $isSelf = $id === $myId;
    $years = (int)($a['years_experience'] ?? 0);
    json_out([
        'ok' => true,
        'agent' => [
            'id' => $id,
            'full_name' => (string)($a['full_name'] ?? ''),
            'email' => (string)($a['email'] ?? ''),
            'phone' => (string)($a['phone'] ?? ''),
            'status' => (string)$a['status'],
            'status_label' => $label((string)$a['status']),
            'verification_level' => (string)$a['verification_level'],
            'verification_label' => $label((string)$a['verification_level']),
            'years_experience' => $years,
            'experience_label' => $years > 0 ? $years . ' yr' . ($years === 1 ? '' : 's') : '—',
            'company' => (string)($a['company'] ?? ''),
            'rating_avg' => number_format((float)($a['rating_avg'] ?? 0), 1),
            'rating_count' => (int)($a['rating_count'] ?? 0),
            'email_verified' => !empty($a['email_verified']),
            'is_demo' => !empty($a['is_demo']),
            'is_self' => $isSelf,
            'in_trash' => !empty($a['deleted_at']),
            'created_at' => $fmt($a['created_at'] ?? null, 'M j, Y'),
            'last_login_at' => $fmt($a['last_login_at'] ?? null, 'M j, Y g:i A'),
            'can_manage' => !$isSelf && empty($a['deleted_at']),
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
$target = $id > 0 ? AgentAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'Agent not found.'], 404);
}
if ($id === $myId) {
    json_out(['ok' => false, 'message' => 'You cannot edit your own account here.'], 403);
}
if (!empty($target['deleted_at'])) {
    json_out(['ok' => false, 'message' => 'Restore this agent before editing.'], 422);
}

$yearsRaw = trim((string)($_POST['years_experience'] ?? ''));
$data = [
    'full_name' => trim((string)($_POST['full_name'] ?? '')),
    'email' => strtolower(trim((string)($_POST['email'] ?? ''))),
    'phone' => trim((string)($_POST['phone'] ?? '')),
    'status' => (string)($_POST['status'] ?? ''),
    'verification_level' => (string)($_POST['verification_level'] ?? ''),
    'years_experience' => $yearsRaw === '' ? 0 : $yearsRaw,
];

$errors = [];
$len = mb_strlen($data['full_name']);
if ($len < 2 || $len > 120) {
    $errors['full_name'] = 'Enter a name between 2 and 120 characters.';
}
if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || strlen($data['email']) > 190) {
    $errors['email'] = 'Enter a valid email address.';
} elseif (UserAdmin::emailTaken($data['email'], $id)) {
    $errors['email'] = 'This email is already used by another account.';
}
if ($data['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $data['phone'])) {
    $errors['phone'] = 'Enter a valid phone number.';
}
if (!in_array($data['status'], AgentAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}
if (!in_array($data['verification_level'], AgentAdmin::LEVELS, true)) {
    $errors['verification_level'] = 'Choose a valid verification level.';
}
if (filter_var($data['years_experience'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 80]]) === false) {
    $errors['years_experience'] = 'Enter a whole number between 0 and 80.';
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}
$data['years_experience'] = (int)$data['years_experience'];

$old = [
    'full_name' => $target['full_name'], 'email' => $target['email'], 'phone' => $target['phone'],
    'status' => $target['status'], 'verification_level' => $target['verification_level'],
    'years_experience' => (int)($target['years_experience'] ?? 0),
];

if (!AgentAdmin::updateAgent($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}

UserAdmin::audit($myId, 'agent_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Agent updated successfully.']);