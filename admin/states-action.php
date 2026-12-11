<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/LocationAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $key, string $value): never
{
    header('Location: states.php?' . http_build_query([$key => $value]));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    back('error', 'invalid');
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$id = (int)($_POST['id'] ?? 0);

if ((string)($_POST['action'] ?? '') !== 'delete') {
    back('error', 'invalid');
}

$target = $id > 0 ? LocationAdmin::state($id) : null;
if ($target === null) {
    back('error', 'notfound');
}
if (LocationAdmin::stateUsage($id) > 0) {
    back('error', 'inuse');
}
if (!LocationAdmin::deleteState($id)) {
    back('error', 'failed');
}

LocationAdmin::audit($myId, 'state_delete', 'state', $id, ['name' => $target['name'], 'slug' => $target['slug']], null);
back('notice', 'deleted');