<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/SubscriptionAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $return, string $key, string $value): never
{
    parse_str($return, $q);
    $q = array_intersect_key($q, array_flip(['q', 'status', 'plan', 'page', 'from', 'to']));
    $q[$key] = $value;
    header('Location: subscriptions.php?' . http_build_query($q));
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

$target = $id > 0 ? SubscriptionAdmin::find($id) : null;
if ($target === null) {
    back($return, 'error', 'notfound');
}

switch ($action) {
    case 'cancel':
        $ok = SubscriptionAdmin::cancel($id);
        $notice = 'cancelled';
        $newVal = ['status' => 'cancelled'];
        break;
    case 'activate':
        if (empty($target['is_future'])) {
            back($return, 'error', 'ended'); // extend the end date via Edit first
        }
        $ok = SubscriptionAdmin::activate($id);
        $notice = 'activated';
        $newVal = ['status' => 'active'];
        break;
    case 'delete':
        if (!$isSuper) {
            back($return, 'error', 'forbidden');
        }
        $ok = SubscriptionAdmin::delete($id);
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
    'subscription_' . $action,
    $id,
    ['status' => $target['status'], 'user_id' => (int)$target['user_id'], 'plan_id' => (int)$target['plan_id'], 'ends_at' => $target['ends_at']],
    $newVal
);
back($return, 'notice', $notice);