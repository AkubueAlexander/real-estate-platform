<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/CommercialCatalogAdmin.php';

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
    $c = $id > 0 ? CommercialCatalogAdmin::category($id) : null;
    if ($c === null) {
        json_out(['ok' => false, 'message' => 'Category not found.'], 404);
    }
    json_out([
        'ok' => true,
        'category' => [
            'id' => (int)$c['id'],
            'name' => (string)$c['name'],
            'slug' => (string)$c['slug'],
            'sort_order' => (int)$c['sort_order'],
            'is_active' => !empty($c['is_active']),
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
    $target = CommercialCatalogAdmin::category($id);
    if ($target === null) {
        json_out(['ok' => false, 'message' => 'Category not found.'], 404);
    }
}

$name = trim((string)($_POST['name'] ?? ''));
$slugInput = trim((string)($_POST['slug'] ?? ''));
$slug = CommercialCatalogAdmin::slugify($slugInput !== '' ? $slugInput : $name);
$sortRaw = trim((string)($_POST['sort_order'] ?? '0'));
$active = isset($_POST['is_active']) ? 1 : 0;

$errors = CommercialCatalogAdmin::categoryErrors($name, $slug, $sortRaw, $id);
if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}
$sort = $sortRaw === '' ? 0 : (int)$sortRaw;

$new = ['name' => $name, 'slug' => $slug, 'sort_order' => $sort, 'is_active' => $active];

if ($target === null) {
    $newId = CommercialCatalogAdmin::saveCategory(0, $name, $slug, $sort, $active);
    CommercialCatalogAdmin::audit($myId, 'commercial_category_create', $newId, null, $new);
    json_out(['ok' => true, 'message' => 'Category added.']);
}

CommercialCatalogAdmin::saveCategory($id, $name, $slug, $sort, $active);
CommercialCatalogAdmin::audit(
    $myId,
    'commercial_category_update',
    $id,
    [
        'name' => $target['name'], 'slug' => $target['slug'],
        'sort_order' => (int)$target['sort_order'], 'is_active' => (int)$target['is_active'],
    ],
    $new
);
json_out(['ok' => true, 'message' => 'Category updated.']);