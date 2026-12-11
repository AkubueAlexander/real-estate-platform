<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/AgencyAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $return, string $key, string $value): never
{
    parse_str($return, $q);
    $q = array_intersect_key($q, array_flip(['q', 'status', 'page', 'from', 'to']));
    $q[$key] = $value;
    header('Location: agencies.php?' . http_build_query($q));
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

$target = $id > 0 ? AgencyAdmin::find($id) : null;
if ($target === null) {
    back($return, 'error', 'notfound');
}

switch ($action) {
    case 'suspend':
        $ok = AgencyAdmin::setStatus($id, 'suspended');
        $notice = 'suspended';
        break;
    case 'activate':
        $ok = AgencyAdmin::setStatus($id, 'active');
        $notice = 'activated';
        break;
    default:
        back($return, 'error', 'invalid');
}

if (!$ok) {
    back($return, 'error', 'failed');
}

AgencyAdmin::audit($myId, 'agency_' . $action, $id, ['status' => $target['status']], null);
back($return, 'notice', $notice);