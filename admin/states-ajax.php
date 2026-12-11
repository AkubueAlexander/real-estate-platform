<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/LocationAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

/* ---------- LOAD ONE (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $s = $id > 0 ? LocationAdmin::state($id) : null;
    if ($s === null) {
        json_out(['ok' => false, 'message' => 'State not found.'], 404);
    }
    json_out([
        'ok' => true,
        'state' => ['id' => (int)$s['id'], 'name' => (string)$s['name'], 'slug' => (string)$s['slug']],
    ]);
}

/* ---------- CREATE / UPDATE (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}

$id = (int)($_POST['id'] ?? 0);
$target = null;
if ($id > 0) {
    $target = LocationAdmin::state($id);
    if ($target === null) {
        json_out(['ok' => false, 'message' => 'State not found.'], 404);
    }
}

$name = trim((string)($_POST['name'] ?? ''));
$slugInput = trim((string)($_POST['slug'] ?? ''));
$slug = LocationAdmin::slugify($slugInput !== '' ? $slugInput : $name);

$errors = LocationAdmin::stateErrors($name, $slug, $id, $target['slug'] ?? null);
if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

$new = ['name' => $name, 'slug' => $slug];

if ($target === null) {
    $newId = LocationAdmin::saveState(0, $name, $slug);
    LocationAdmin::audit($myId, 'state_create', 'state', $newId, null, $new);
    json_out(['ok' => true, 'message' => 'State added.']);
}

LocationAdmin::saveState($id, $name, $slug);
LocationAdmin::audit($myId, 'state_update', 'state', $id, ['name' => $target['name'], 'slug' => $target['slug']], $new);
json_out(['ok' => true, 'message' => 'State updated.']);