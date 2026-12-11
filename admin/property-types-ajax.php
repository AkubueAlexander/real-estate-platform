<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PropertyTypeAdmin.php';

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
    $t = $id > 0 ? PropertyTypeAdmin::find($id) : null;
    if ($t === null) {
        json_out(['ok' => false, 'message' => 'Property type not found.'], 404);
    }
    json_out([
        'ok' => true,
        'type' => [
            'id' => (int)$t['id'],
            'name' => (string)$t['name'],
            'slug' => (string)$t['slug'],
        ],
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
    $target = PropertyTypeAdmin::find($id);
    if ($target === null) {
        json_out(['ok' => false, 'message' => 'Property type not found.'], 404);
    }
}

$name = trim((string)($_POST['name'] ?? ''));
$slugInput = trim((string)($_POST['slug'] ?? ''));
$slug = PropertyTypeAdmin::slugify($slugInput !== '' ? $slugInput : $name);

$errors = PropertyTypeAdmin::validate($name, $slug, $id);
if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

if ($target === null) {
    $newId = PropertyTypeAdmin::create($name, $slug);
    PropertyTypeAdmin::audit($myId, 'property_type_create', $newId, null, ['name' => $name, 'slug' => $slug]);
    json_out(['ok' => true, 'message' => 'Property type added.']);
}

if (!PropertyTypeAdmin::update($id, $name, $slug)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}
PropertyTypeAdmin::audit(
    $myId,
    'property_type_update',
    $id,
    ['name' => $target['name'], 'slug' => $target['slug']],
    ['name' => $name, 'slug' => $slug]
);
json_out(['ok' => true, 'message' => 'Property type updated.']);