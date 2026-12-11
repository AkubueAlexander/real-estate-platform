<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/CommercialCatalogAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(int $catId, string $key, string $value): never
{
    if ($catId <= 0) {
        header('Location: commercial-categories.php');
        exit;
    }
    header('Location: commercial-subcategories.php?' . http_build_query(['category' => $catId, $key => $value]));
    exit;
}

$catId = (int)($_POST['category'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    back($catId, 'error', 'invalid');
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');

$target = $id > 0 ? CommercialCatalogAdmin::subcategory($id) : null;
if ($target === null || (int)$target['category_id'] !== $catId) {
    back($catId, 'error', 'notfound');
}

switch ($action) {
    case 'toggle':
        $newActive = !empty($target['is_active']) ? 0 : 1;
        if (!CommercialCatalogAdmin::setSubActive($id, $catId, $newActive)) {
            back($catId, 'error', 'failed');
        }
        CommercialCatalogAdmin::auditSub(
            $myId,
            $newActive ? 'commercial_subcategory_activate' : 'commercial_subcategory_deactivate',
            $id,
            ['is_active' => (int)$target['is_active']],
            ['is_active' => $newActive]
        );
        back($catId, 'notice', $newActive ? 'activated' : 'deactivated');

    case 'delete':
        if (CommercialCatalogAdmin::subListings($id) > 0) {
            back($catId, 'error', 'inuse');
        }
        if (!CommercialCatalogAdmin::deleteSub($id)) {
            back($catId, 'error', 'failed');
        }
        CommercialCatalogAdmin::auditSub(
            $myId,
            'commercial_subcategory_delete',
            $id,
            ['category_id' => $catId, 'name' => $target['name'], 'slug' => $target['slug']],
            null
        );
        back($catId, 'notice', 'deleted');

    default:
        back($catId, 'error', 'invalid');
}