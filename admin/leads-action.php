<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/LeadAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $return, string $key, string $value): never
{
    parse_str($return, $q);
    $q = array_intersect_key($q, array_flip(['q', 'status', 'source', 'page', 'from', 'to']));
    $q[$key] = $value;
    header('Location: leads.php?' . http_build_query($q));
    exit;
}

$return = (string)($_POST['return'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    back($return, 'error', 'invalid');
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$isSuper = ($me['role'] ?? '') === 'super_admin';
$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');

$target = $id > 0 ? LeadAdmin::find($id) : null;
if ($target === null) {
    back($return, 'error', 'notfound');
}

switch ($action) {
    case 'status':
        $new = (string)($_POST['status'] ?? '');
        if (!in_array($new, LeadAdmin::STATUSES, true)) {
            back($return, 'error', 'invalid');
        }
        $ok = LeadAdmin::setStatus($id, $new);
        $notice = 'status';
        $newVal = ['status' => $new];
        break;
    case 'delete':
        if (!$isSuper) {
            back($return, 'error', 'forbidden');
        }
        $ok = LeadAdmin::delete($id);
        $notice = 'deleted';
        $newVal = null;
        break;
    default:
        back($return, 'error', 'invalid');
}

if (!$ok) {
    back($return, 'error', 'failed');
}

UserAdmin::audit(
    $myId,
    'lead_' . $action,
    $id,
    ['status' => $target['status'], 'property_id' => $target['property_id'], 'agent_user_id' => $target['agent_user_id']],
    $newVal
);
back($return, 'notice', $notice);