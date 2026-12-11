<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

/** Redirect back to the list, keeping the filters it was opened with. */
function users_back(string $returnQuery, string $key, string $value): never
{
    parse_str($returnQuery, $q);
    unset($q['notice'], $q['error']);
    $q[$key] = $value;
    header('Location: users.php?' . http_build_query($q));
    exit;
}

$returnQuery = (string)($_POST['return'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: users.php');
    exit;
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    users_back($returnQuery, 'error', 'invalid');
}

$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
if ($id <= 0 || !in_array($action, ['suspend', 'activate', 'delete', 'restore'], true)) {
    users_back($returnQuery, 'error', 'invalid');
}

$me = Auth::user(); // expects an array with 'id' and 'role'
$myId = (int)($me['id'] ?? 0);
$iAmSuper = ($me['role'] ?? '') === 'super_admin';

$target = UserAdmin::find($id);
if ($target === null) {
    users_back($returnQuery, 'error', 'notfound');
}

// Guards (enforced here, not only by hiding buttons).
if ($id === $myId) {
    users_back($returnQuery, 'error', 'self');
}
if ($target['role'] === 'super_admin' && !$iAmSuper) {
    users_back($returnQuery, 'error', 'forbidden');
}

$old = ['status' => $target['status'], 'deleted_at' => $target['deleted_at']];

switch ($action) {
    case 'suspend':
        $ok = UserAdmin::setStatus($id, 'suspended');
        $new = ['status' => 'suspended'];
        $notice = 'suspended';
        break;
    case 'activate':
        $ok = UserAdmin::setStatus($id, 'active');
        $new = ['status' => 'active'];
        $notice = 'activated';
        break;
    case 'delete':
        $ok = UserAdmin::softDelete($id);
        $new = ['status' => 'deactivated', 'deleted_at' => 'now'];
        $notice = 'deleted';
        break;
    default: // restore
        $ok = UserAdmin::restore($id);
        $new = ['status' => 'active', 'deleted_at' => null];
        $notice = 'restored';
}

if (!$ok) {
    users_back($returnQuery, 'error', 'failed');
}

UserAdmin::audit($myId, 'user_' . $action, $id, $old, $new);
users_back($returnQuery, 'notice', $notice);