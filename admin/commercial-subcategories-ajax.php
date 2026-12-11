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

/** Loads the subcategory only if it belongs to the given category. */
function load_sub(int $id, int $catId): ?array
{
    if ($id <= 0 || $catId <= 0) {
        return null;
    }
    $s = CommercialCatalogAdmin::subcategory($id);
    return ($s && (int)$s['category_id'] === $catId) ? $s : null;
}

/* ---------- LOAD ONE (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = load_sub((int)($_GET['id'] ?? 0), (int)($_GET['category'] ?? 0));
    if ($s === null) {
        json_out(['ok' => false, 'message' => 'Subcategory not found.'], 404);
    }
    json_out([
        'ok' => true,
        'subcategory' => [
            'id' => (int)$s['id'],
            'name' => (string)$s['name'],
            'slug' => (string)$s['slug'],
            'sort_order' => (int)$s['sort_order'],
            'is_active' => !empty($s['is_active']),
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

$catId = (int)($_POST['category'] ?? 0);
if ($catId <= 0 || CommercialCatalogAdmin::category($catId) === null) {
    json_out(['ok' => false, 'message' => 'Category not found.'], 404);
}

$id = (int)($_POST['id'] ?? 0);
$target = null;
if ($id > 0) {
    $target = load_sub($id, $catId);
    if ($target === null) {
        json_out(['ok' => false, 'message' => 'Subcategory not found.'], 404);
    }
}

$name = trim((string)($_POST['name'] ?? ''));
$sortRaw = trim((string)($_POST['sort_order'] ?? '0'));
$active = isset($_POST['is_active']) ? 1 : 0;

$errors = CommercialCatalogAdmin::subErrors($catId, $name, $sortRaw, $id);
if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}
$sort = $sortRaw === '' ? 0 : (int)$sortRaw;

if ($target === null) {
    $slug = CommercialCatalogAdmin::slugify($name);
    $newId = CommercialCatalogAdmin::saveSub(0, $catId, $name, $slug, $sort, $active);
    CommercialCatalogAdmin::auditSub(
        $myId, 'commercial_subcategory_create', $newId, null,
        ['category_id' => $catId, 'name' => $name, 'slug' => $slug, 'sort_order' => $sort, 'is_active' => $active]
    );
    json_out(['ok' => true, 'message' => 'Subcategory added.']);
}

// Keep the existing slug on edit so URLs don't change.
CommercialCatalogAdmin::saveSub($id, $catId, $name, (string)$target['slug'], $sort, $active);
CommercialCatalogAdmin::auditSub(
    $myId,
    'commercial_subcategory_update',
    $id,
    ['name' => $target['name'], 'sort_order' => (int)$target['sort_order'], 'is_active' => (int)$target['is_active']],
    ['name' => $name, 'sort_order' => $sort, 'is_active' => $active]
);
json_out(['ok' => true, 'message' => 'Subcategory updated.']);