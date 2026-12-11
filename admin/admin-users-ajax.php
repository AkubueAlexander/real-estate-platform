<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/StaffAdmin.php';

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
$isSuper = ($me['role'] ?? '') === 'super_admin';

/* ---------- VIEW (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $a = $id > 0 ? StaffAdmin::find($id) : null;
    if ($a === null) {
        json_out(['ok' => false, 'message' => 'Admin user not found.'], 404);
    }
    $isSelf = $id === $myId;
    json_out([
        'ok' => true,
        'user' => [
            'id' => $id,
            'full_name' => (string)($a['full_name'] ?? ''),
            'email' => (string)($a['email'] ?? ''),
            'phone' => (string)($a['phone'] ?? ''),
            'role' => (string)$a['role'],
            'role_label' => $label((string)$a['role']),
            'status' => (string)$a['status'],
            'status_label' => $label((string)$a['status']),
            'email_verified' => !empty($a['email_verified']),
            'is_demo' => !empty($a['is_demo']),
            'is_self' => $isSelf,
            'in_trash' => !empty($a['deleted_at']),
            'created_at' => $fmt($a['created_at'] ?? null, 'M j, Y'),
            'last_login_at' => $fmt($a['last_login_at'] ?? null, 'M j, Y g:i A'),
            'can_manage' => $isSuper && !$isSelf && empty($a['deleted_at']),
        ],
    ]);
}

/* ---------- CREATE / UPDATE (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}
if (!$isSuper) {
    json_out(['ok' => false, 'message' => 'Only a super admin can manage admin users.'], 403);
}

$mode = ($_POST['_mode'] ?? '') === 'create' ? 'create' : 'update';
$id = (int)($_POST['id'] ?? 0);

if ($mode === 'update') {
    $target = $id > 0 ? StaffAdmin::find($id) : null;
    if ($target === null) {
        json_out(['ok' => false, 'message' => 'Admin user not found.'], 404);
    }
    if ($id === $myId) {
        json_out(['ok' => false, 'message' => 'You cannot edit your own account here.'], 403);
    }
    if (!empty($target['deleted_at'])) {
        json_out(['ok' => false, 'message' => 'Restore this account before editing.'], 422);
    }
}

$data = [
    'full_name' => trim((string)($_POST['full_name'] ?? '')),
    'email' => strtolower(trim((string)($_POST['email'] ?? ''))),
    'phone' => trim((string)($_POST['phone'] ?? '')),
    'role' => (string)($_POST['role'] ?? ''),
    'status' => (string)($_POST['status'] ?? ''),
];

$errors = [];
$len = mb_strlen($data['full_name']);
if ($len < 2 || $len > 120) {
    $errors['full_name'] = 'Enter a name between 2 and 120 characters.';
}
if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || strlen($data['email']) > 190) {
    $errors['email'] = 'Enter a valid email address.';
} elseif (UserAdmin::emailTaken($data['email'], $mode === 'update' ? $id : 0)) {
    $errors['email'] = 'This email is already used by another account.';
}
if ($data['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $data['phone'])) {
    $errors['phone'] = 'Enter a valid phone number.';
}
if (!in_array($data['role'], StaffAdmin::ROLES, true)) {
    $errors['role'] = 'Choose a valid role.';
}
if (!in_array($data['status'], StaffAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}

$password = (string)($_POST['password'] ?? '');
if ($mode === 'create') {
    if (strlen($password) < 8 || strlen($password) > 72) {
        $errors['password'] = 'Use a password of 8 to 72 characters.';
    }
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

/* ---- create ---- */
if ($mode === 'create') {
    $newId = StaffAdmin::create($data + ['password' => $password]);
    if ($newId === null) {
        json_out(['ok' => false, 'message' => 'Could not create the account.'], 500);
    }
    UserAdmin::audit($myId, 'admin_user_create', $newId, [], $data);
    json_out(['ok' => true, 'message' => 'Admin user created successfully.']);
}

/* ---- update ---- */
$old = [
    'full_name' => $target['full_name'], 'email' => $target['email'], 'phone' => $target['phone'],
    'role' => $target['role'], 'status' => $target['status'],
];

if (!StaffAdmin::updateStaff($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}

UserAdmin::audit($myId, 'admin_user_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Admin user updated successfully.']);