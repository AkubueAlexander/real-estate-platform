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

/** Loads the area only if it belongs to the given LGA. */
function load_area(int $id, int $lgaId): ?array
{
    if ($id <= 0 || $lgaId <= 0) {
        return null;
    }
    $a = LocationAdmin::area($id);
    return ($a && (int)$a['lga_id'] === $lgaId) ? $a : null;
}

/* ---------- LOAD ONE (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $a = load_area((int)($_GET['id'] ?? 0), (int)($_GET['lga'] ?? 0));
    if ($a === null) {
        json_out(['ok' => false, 'message' => 'Area not found.'], 404);
    }
    json_out([
        'ok' => true,
        'area' => ['id' => (int)$a['id'], 'name' => (string)$a['name'], 'slug' => (string)$a['slug']],
    ]);
}

/* ---------- CREATE / UPDATE (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}

$lgaId = (int)($_POST['lga'] ?? 0);
if ($lgaId <= 0 || LocationAdmin::lga($lgaId) === null) {
    json_out(['ok' => false, 'message' => 'LGA not found.'], 404);
}

$id = (int)($_POST['id'] ?? 0);
$target = null;
if ($id > 0) {
    $target = load_area($id, $lgaId);
    if ($target === null) {
        json_out(['ok' => false, 'message' => 'Area not found.'], 404);
    }
}

$name = trim((string)($_POST['name'] ?? ''));
$slugInput = trim((string)($_POST['slug'] ?? ''));
$slug = LocationAdmin::slugify($slugInput !== '' ? $slugInput : $name);

$errors = LocationAdmin::areaErrors($lgaId, $name, $slug, $id, $target['slug'] ?? null);
if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

if ($target === null) {
    $newId = LocationAdmin::saveArea(0, $lgaId, $name, $slug);
    LocationAdmin::audit($myId, 'area_create', 'area', $newId, null, ['lga_id' => $lgaId, 'name' => $name, 'slug' => $slug]);
    json_out(['ok' => true, 'message' => 'Area added.']);
}

LocationAdmin::saveArea($id, $lgaId, $name, $slug);
LocationAdmin::audit(
    $myId, 'area_update', 'area', $id,
    ['name' => $target['name'], 'slug' => $target['slug']],
    ['name' => $name, 'slug' => $slug]
);
json_out(['ok' => true, 'message' => 'Area updated.']);