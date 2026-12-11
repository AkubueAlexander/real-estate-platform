<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';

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
$iAmSuper = ($me['role'] ?? '') === 'super_admin';

/* ---------- VIEW (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $u = $id > 0 ? UserAdmin::find($id) : null;
    if ($u === null) {
        json_out(['ok' => false, 'message' => 'User not found.'], 404);
    }
    $isSelf = $id === $myId;
    // Whitelist: never expose password hashes, tokens, etc.
    json_out([
        'ok' => true,
        'user' => [
            'id' => $id,
            'full_name' => (string)($u['full_name'] ?? ''),
            'email' => (string)($u['email'] ?? ''),
            'phone' => (string)($u['phone'] ?? ''),
            'role' => (string)$u['role'],
            'role_label' => $label((string)$u['role']),
            'status' => (string)$u['status'],
            'status_label' => $label((string)$u['status']),
            'email_verified' => !empty($u['email_verified']),
            'is_demo' => !empty($u['is_demo']),
            'is_self' => $isSelf,
            'in_trash' => !empty($u['deleted_at']),
            'created_at' => $fmt($u['created_at'] ?? null, 'M j, Y'),
            'last_login_at' => $fmt($u['last_login_at'] ?? null, 'M j, Y g:i A'),
            'can_manage' => !$isSelf && empty($u['deleted_at']) && ($iAmSuper || $u['role'] !== 'super_admin'),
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
$target = $id > 0 ? UserAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'User not found.'], 404);
}
if ($id === $myId) {
    json_out(['ok' => false, 'message' => 'You cannot edit your own account here.'], 403);
}
if ($target['role'] === 'super_admin' && !$iAmSuper) {
    json_out(['ok' => false, 'message' => 'You do not have permission to do that.'], 403);
}
if (!empty($target['deleted_at'])) {
    json_out(['ok' => false, 'message' => 'Restore this user before editing.'], 422);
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
} elseif (UserAdmin::emailTaken($data['email'], $id)) {
    $errors['email'] = 'This email is already used by another account.';
}
if ($data['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $data['phone'])) {
    $errors['phone'] = 'Enter a valid phone number.';
}
if (!in_array($data['role'], UserAdmin::ROLES, true)) {
    $errors['role'] = 'Choose a valid role.';
} elseif ($data['role'] === 'super_admin' && !$iAmSuper && $target['role'] !== 'super_admin') {
    $errors['role'] = 'Only a super admin can assign this role.';
}
if (!in_array($data['status'], UserAdmin::STATUSES, true)) {
    $errors['status'] = 'Choose a valid status.';
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

$old = [
    'full_name' => $target['full_name'], 'email' => $target['email'], 'phone' => $target['phone'],
    'role' => $target['role'], 'status' => $target['status'],
];

if (!UserAdmin::updateProfile($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}

UserAdmin::audit($myId, 'user_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'User updated successfully.']);