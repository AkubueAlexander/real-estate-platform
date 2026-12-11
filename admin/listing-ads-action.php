<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/ListingAdAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $return, string $key, string $value): never
{
    parse_str($return, $q);
    $q = array_intersect_key($q, array_flip(['q', 'status', 'from', 'to', 'page']));
    $q[$key] = $value;
    header('Location: listing-ads.php?' . http_build_query($q));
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

$target = $id > 0 ? ListingAdAdmin::find($id) : null;
if ($target === null) {
    back($return, 'error', 'notfound');
}

switch ($action) {
    case 'activate':
        $result = ListingAdAdmin::activate($id);
        if ($result === 'property_live') {
            back($return, 'error', 'property_live');
        }
        if ($result === 'state') {
            back($return, 'error', 'state');
        }
        $ok = $result === 'ok';
        $notice = 'activated';
        break;
    case 'end':
        $ok = ListingAdAdmin::endNow($id);
        $notice = 'ended';
        break;
    default:
        back($return, 'error', 'invalid');
}

if (!$ok) {
    back($return, 'error', 'failed');
}

ListingAdAdmin::audit(
    $myId,
    'listing_ad_' . $action,
    $id,
    ['status' => $target['status'], 'starts_at' => $target['starts_at'], 'ends_at' => $target['ends_at']],
    null
);
back($return, 'notice', $notice);