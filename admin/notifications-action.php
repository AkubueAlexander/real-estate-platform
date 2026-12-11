<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/NotificationAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $return, string $key, string $value): never
{
    parse_str($return, $q);
    $q = array_intersect_key($q, array_flip(['q', 'type', 'read', 'channel', 'page']));
    $q[$key] = $value;
    header('Location: notifications.php?' . http_build_query($q));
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

$target = $id > 0 ? NotificationAdmin::find($id) : null;
if ($target === null) {
    back($return, 'error', 'notfound');
}

switch ($action) {
    case 'delete':
        $ok = NotificationAdmin::delete($id);
        $notice = 'deleted';
        break;
    default:
        back($return, 'error', 'invalid');
}

if (!$ok) {
    back($return, 'error', 'failed');
}

NotificationAdmin::audit(
    $myId,
    'notification_' . $action,
    $id,
    ['user_id' => (int)$target['user_id'], 'type' => $target['type'], 'title' => $target['title'], 'body' => $target['body']],
    null
);
back($return, 'notice', $notice);