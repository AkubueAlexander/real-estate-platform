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

/** Loads the LGA only if it belongs to the given state. */
function load_lga(int $id, int $stateId): ?array
{
    if ($id <= 0 || $stateId <= 0) {
        return null;
    }
    $l = LocationAdmin::lga($id);
    return ($l && (int)$l['state_id'] === $stateId) ? $l : null;
}

/* ---------- LOAD ONE (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $l = load_lga((int)($_GET['id'] ?? 0), (int)($_GET['state'] ?? 0));
    if ($l === null) {
        json_out(['ok' => false, 'message' => 'LGA not found.'], 404);
    }
    json_out([
        'ok' => true,
        'lga' => ['id' => (int)$l['id'], 'name' => (string)$l['name'], 'slug' => (string)$l['slug']],
    ]);
}

/* ---------- CREATE / UPDATE (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}

$stateId = (int)($_POST['state'] ?? 0);
if ($stateId <= 0 || LocationAdmin::state($stateId) === null) {
    json_out(['ok' => false, 'message' => 'State not found.'], 404);
}

$id = (int)($_POST['id'] ?? 0);
$target = null;
if ($id > 0) {
    $target = load_lga($id, $stateId);
    if ($target === null) {
        json_out(['ok' => false, 'message' => 'LGA not found.'], 404);
    }
}

$name = trim((string)($_POST['name'] ?? ''));
$slugInput = trim((string)($_POST['slug'] ?? ''));
$slug = LocationAdmin::slugify($slugInput !== '' ? $slugInput : $name);

$errors = LocationAdmin::lgaErrors($stateId, $name, $slug, $id, $target['slug'] ?? null);
if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

if ($target === null) {
    $newId = LocationAdmin::saveLga(0, $stateId, $name, $slug);
    LocationAdmin::audit($myId, 'lga_create', 'lga', $newId, null, ['state_id' => $stateId, 'name' => $name, 'slug' => $slug]);
    json_out(['ok' => true, 'message' => 'LGA added.']);
}

LocationAdmin::saveLga($id, $stateId, $name, $slug);
LocationAdmin::audit(
    $myId, 'lga_update', 'lga', $id,
    ['name' => $target['name'], 'slug' => $target['slug']],
    ['name' => $name, 'slug' => $slug]
);
json_out(['ok' => true, 'message' => 'LGA updated.']);