<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/CommercialCatalogAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function back(string $key, string $value): never
{
    header('Location: commercial-categories.php?' . http_build_query([$key => $value]));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    back('error', 'invalid');
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');

$target = $id > 0 ? CommercialCatalogAdmin::category($id) : null;
if ($target === null) {
    back('error', 'notfound');
}

switch ($action) {
    case 'toggle':
        $newActive = !empty($target['is_active']) ? 0 : 1;
        if (!CommercialCatalogAdmin::setActive($id, $newActive)) {
            back('error', 'failed');
        }
        CommercialCatalogAdmin::audit(
            $myId,
            $newActive ? 'commercial_category_activate' : 'commercial_category_deactivate',
            $id,
            ['is_active' => (int)$target['is_active']],
            ['is_active' => $newActive]
        );
        back('notice', $newActive ? 'activated' : 'deactivated');

    case 'delete':
        if (CommercialCatalogAdmin::categoryListings($id) > 0) {
            back('error', 'inuse');
        }
        if (!CommercialCatalogAdmin::deleteCategory($id)) {
            back('error', 'failed');
        }
        CommercialCatalogAdmin::audit(
            $myId,
            'commercial_category_delete',
            $id,
            ['name' => $target['name'], 'slug' => $target['slug']],
            null
        );
        back('notice', 'deleted');

    default:
        back('error', 'invalid');
}