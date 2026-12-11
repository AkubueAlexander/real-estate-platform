<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PropertyTypeAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $key, string $value): never
{
    header('Location: property-types.php?' . http_build_query([$key => $value]));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    back('error', 'invalid');
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');

if ($action !== 'delete') {
    back('error', 'invalid');
}

$target = $id > 0 ? PropertyTypeAdmin::find($id) : null;
if ($target === null) {
    back('error', 'notfound');
}
if (PropertyTypeAdmin::usage($id) > 0) {
    back('error', 'inuse');
}
if (!PropertyTypeAdmin::delete($id)) {
    back('error', 'failed');
}

PropertyTypeAdmin::audit(
    $myId,
    'property_type_delete',
    $id,
    ['name' => $target['name'], 'slug' => $target['slug']],
    null
);
back('notice', 'deleted');