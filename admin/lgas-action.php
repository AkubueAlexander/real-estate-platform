<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/LocationAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(int $stateId, string $key, string $value): never
{
    if ($stateId <= 0) {
        header('Location: states.php');
        exit;
    }
    header('Location: lgas.php?' . http_build_query(['state' => $stateId, $key => $value]));
    exit;
}

$stateId = (int)($_POST['state'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    back($stateId, 'error', 'invalid');
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$id = (int)($_POST['id'] ?? 0);

if ((string)($_POST['action'] ?? '') !== 'delete') {
    back($stateId, 'error', 'invalid');
}

$target = $id > 0 ? LocationAdmin::lga($id) : null;
if ($target === null || (int)$target['state_id'] !== $stateId) {
    back($stateId, 'error', 'notfound');
}
if (LocationAdmin::lgaUsage($id) > 0) {
    back($stateId, 'error', 'inuse');
}
if (!LocationAdmin::deleteLga($id)) {
    back($stateId, 'error', 'failed');
}

LocationAdmin::audit(
    $myId, 'lga_delete', 'lga', $id,
    ['state_id' => $stateId, 'name' => $target['name'], 'slug' => $target['slug']],
    null
);
back($stateId, 'notice', 'deleted');