<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/ReviewAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $return, string $key, string $value): never
{
    parse_str($return, $q);
    $q = array_intersect_key($q, array_flip(['q', 'status', 'rating', 'page', 'from', 'to']));
    $q[$key] = $value;
    header('Location: reviews.php?' . http_build_query($q));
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

$target = $id > 0 ? ReviewAdmin::find($id) : null;
if ($target === null) {
    back($return, 'error', 'notfound');
}
$agentId = (int)$target['agent_user_id'];

switch ($action) {
    case 'hide':
        $ok = ReviewAdmin::setStatus($id, $agentId, 'hidden');
        $notice = 'hidden';
        $newVal = ['status' => 'hidden'];
        break;
    case 'show':
        $ok = ReviewAdmin::setStatus($id, $agentId, 'visible');
        $notice = 'shown';
        $newVal = ['status' => 'visible'];
        break;
    case 'delete':
        if (!$isSuper) {
            back($return, 'error', 'forbidden');
        }
        $ok = ReviewAdmin::delete($id, $agentId);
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
    'review_' . $action,
    $id,
    ['status' => $target['status'], 'agent_user_id' => $agentId, 'rating' => (int)$target['rating']],
    $newVal
);
back($return, 'notice', $notice);