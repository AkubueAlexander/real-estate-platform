<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/AgentAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $return, string $key, string $value): never
{
    parse_str($return, $q);
    $q = array_intersect_key($q, array_flip(['q', 'level', 'status', 'deleted', 'page', 'from', 'to']));
    $q[$key] = $value;
    header('Location: agents.php?' . http_build_query($q));
    exit;
}

$return = (string)($_POST['return'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    back($return, 'error', 'invalid');
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');

$target = $id > 0 ? AgentAdmin::find($id) : null;
if ($target === null) {
    back($return, 'error', 'notfound');
}
if ($id === $myId) {
    back($return, 'error', 'self');
}

switch ($action) {
    case 'suspend':
        $ok = UserAdmin::setStatus($id, 'suspended');
        $notice = 'suspended';
        break;
    case 'activate':
        $ok = UserAdmin::setStatus($id, 'active');
        $notice = 'activated';
        break;
    case 'delete':
        $ok = UserAdmin::softDelete($id);
        $notice = 'deleted';
        break;
    case 'restore':
        $ok = UserAdmin::restore($id);
        $notice = 'restored';
        break;
    default:
        back($return, 'error', 'invalid');
}

if (!$ok) {
    back($return, 'error', 'failed');
}

UserAdmin::audit(
    $myId,
    'agent_' . $action,
    $id,
    ['status' => $target['status'], 'deleted_at' => $target['deleted_at']],
    null
);
back($return, 'notice', $notice);