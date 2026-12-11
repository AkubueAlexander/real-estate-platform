<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/PromotionAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $return, string $key, string $value): never
{
    parse_str($return, $q);
    $q = array_intersect_key($q, array_flip(['q', 'type', 'status', 'page']));
    $q[$key] = $value;
    header('Location: promotions.php?' . http_build_query($q));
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

$target = $id > 0 ? PromotionAdmin::find($id) : null;
if ($target === null) {
    back($return, 'error', 'notfound');
}

switch ($action) {
    case 'cancel':
        if ($target['status'] === 'cancelled') {
            back($return, 'error', 'failed');
        }
        $ok = PromotionAdmin::setStatus($id, 'cancelled');
        $notice = 'cancelled';
        break;

    case 'activate':
        if ($target['status'] !== 'cancelled') {
            back($return, 'error', 'failed');
        }
        if (strtotime((string)$target['ends_at']) <= time()) {
            back($return, 'error', 'ended'); // extend the end date via Edit first
        }
        $ok = PromotionAdmin::setStatus($id, 'active');
        $notice = 'activated';
        break;

    default:
        back($return, 'error', 'invalid');
}

if (!$ok) {
    back($return, 'error', 'failed');
}

UserAdmin::audit(
    $myId,
    'promotion_' . $action,
    $id,
    ['status' => $target['status'], 'property_id' => (int)$target['property_id']],
    ['status' => $action === 'cancel' ? 'cancelled' : 'active']
);
back($return, 'notice', $notice);