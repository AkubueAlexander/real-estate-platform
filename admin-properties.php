<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Properties';
$adminActive = 'admin-properties.php';

$filters = [
    'status' => $_GET['status'] ?? '',
    'keyword' => trim((string)($_GET['q'] ?? '')),
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$properties = Property::adminList($filters, $page, $perPage);
$total = Property::adminCount($filters);

$statuses = [
    PROPERTY_STATUS_DRAFT, PROPERTY_STATUS_PENDING, PROPERTY_STATUS_VERIFIED, PROPERTY_STATUS_PUBLISHED,
    PROPERTY_STATUS_RESERVED, PROPERTY_STATUS_SOLD, PROPERTY_STATUS_RENTED, PROPERTY_STATUS_ARCHIVED, PROPERTY_STATUS_REJECTED,
];

include __DIR__ . '/includes/admin-header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-1">
  <h1 class="h4 fw-bold text-ex-navy mb-1">Properties</h1>
</div>
<p class="text-ex-muted small mb-4">Approve, reject, verify, feature, or remove property listings.</p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Title or owner name" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $s))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <button class="btn btn-ex-green btn-sm w-100" type="submit"><i class="bi bi-search"></i> Filter</button>
    </div>
    <div class="col-md-3 text-md-end">
      <a href="<?= url('property-form.php') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-plus-lg"></i> Add Property</a>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead><tr><th>Property</th><th>Type</th><th>Price</th><th>Location</th><th>Owner</th><th>Status</th><th>Verification</th><th>Featured</th><th style="width:210px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($properties as $p): ?>
        <tr>
          <td>
            <div class="d-flex align-items-center gap-2">
              <img src="<?= e($p['image'] ? asset('uploads/' . $p['image']) : 'https://placehold.co/60x60?text=No+Img') ?>" alt="">
              <span class="fw-semibold text-truncate" style="max-width:160px;display:inline-block;"><?= e($p['title']) ?></span>
            </div>
          </td>
          <td><?= e($p['type_name']) ?></td>
          <td><?= money((float)$p['price']) ?></td>
          <td><?= e($p['area_name'] ?: $p['state_name']) ?></td>
          <td><?= e($p['owner_name']) ?></td>
          <td><?php [$label, $variant] = property_status_badge($p['status']); ?><span class="badge bg-<?= $variant ?>-subtle text-<?= $variant ?>"><?= e($label) ?></span></td>
          <td><span class="small text-ex-muted"><?= e(ucwords(str_replace('_', ' ', $p['verification_level']))) ?></span></td>
          <td><?= $p['is_featured'] ? '<i class="bi bi-star-fill text-warning"></i>' : '<i class="bi bi-star text-ex-muted"></i>' ?></td>
          <td>
            <div class="d-flex flex-wrap gap-1">
              <a href="<?= url('property.php?id=' . $p['id']) ?>" class="btn btn-outline-secondary btn-sm" title="View"><i class="bi bi-eye"></i></a>
              <?php if (in_array($p['status'], [PROPERTY_STATUS_PENDING, PROPERTY_STATUS_DRAFT], true)): ?>
              <form method="post" action="<?= url('admin-property-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="action" value="approve">
                <button class="btn btn-success btn-sm" title="Approve"><i class="bi bi-check-lg"></i></button>
              </form>
              <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal<?= (int)$p['id'] ?>" title="Reject"><i class="bi bi-x-lg"></i></button>
              <?php endif; ?>
              <?php if ($p['verification_level'] !== VERIFY_LEVEL_FULL): ?>
              <form method="post" action="<?= url('admin-property-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="action" value="verify">
                <button class="btn btn-primary btn-sm" title="Verify"><i class="bi bi-patch-check"></i></button>
              </form>
              <?php endif; ?>
              <form method="post" action="<?= url('admin-property-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="action" value="toggle_feature">
                <button class="btn btn-outline-warning btn-sm" title="<?= $p['is_featured'] ? 'Unfeature' : 'Feature' ?>"><i class="bi bi-star"></i></button>
              </form>
              <form method="post" action="<?= url('admin-property-action.php') ?>" class="d-inline" onsubmit="return confirm('Archive this property?');">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="action" value="archive">
                <button class="btn btn-outline-secondary btn-sm" title="Archive"><i class="bi bi-archive"></i></button>
              </form>
              <form method="post" action="<?= url('admin-property-action.php') ?>" class="d-inline" onsubmit="return confirm('Delete this property? This can be reversed by an admin later.');">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="action" value="delete">
                <button class="btn btn-outline-danger btn-sm" title="Delete"><i class="bi bi-trash"></i></button>
              </form>
            </div>

            <div class="modal fade" id="rejectModal<?= (int)$p['id'] ?>" tabindex="-1">
              <div class="modal-dialog">
                <div class="modal-content">
                  <form method="post" action="<?= url('admin-property-action.php') ?>">
                    <?= Security::csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <input type="hidden" name="action" value="reject">
                    <div class="modal-header"><h6 class="modal-title">Reject "<?= e($p['title']) ?>"</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                      <label class="form-label small">Reason for rejection</label>
                      <textarea name="rejection_reason" class="form-control" rows="3" required></textarea>
                    </div>
                    <div class="modal-footer">
                      <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                      <button class="btn btn-danger btn-sm">Reject Property</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($properties)): ?>
        <tr><td colspan="9" class="text-center text-ex-muted py-4">No properties found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
