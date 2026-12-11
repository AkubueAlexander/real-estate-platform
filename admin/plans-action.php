<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/PlanAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $key, string $value): never
{
    header('Location: plans.php?' . http_build_query([$key => $value]));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    back('error', 'invalid');
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$isSuper = ($me['role'] ?? '') === 'super_admin';
$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');

$target = $id > 0 ? PlanAdmin::find($id) : null;
if ($target === null) {
    back('error', 'notfound');
}

if ($action !== 'delete') {
    back('error', 'invalid');
}
if (!$isSuper) {
    back('error', 'forbidden');
}
if ((int)$target['total_subs'] > 0) {
    back('error', 'has_subs');
}
if (!PlanAdmin::delete($id)) {
    back('error', 'failed');
}

UserAdmin::audit(
    $myId,
    'plan_delete',
    $id,
    ['name' => $target['name'], 'price' => (int)$target['price'], 'billing_cycle' => $target['billing_cycle']],
    null
);
back('notice', 'deleted');