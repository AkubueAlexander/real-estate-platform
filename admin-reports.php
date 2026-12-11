<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/PropertyReport.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Reports';
$adminActive = 'admin-reports.php';

$filters = ['status' => $_GET['status'] ?? ''];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$reports = PropertyReport::adminList($filters, $page, $perPage);
$total = PropertyReport::adminCount($filters);

$statuses = ['open', 'reviewing', 'resolved', 'dismissed'];

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Reports</h1>
<p class="text-ex-muted small mb-4">Fake listing and property reports flagged by users. Owners with 3+ resolved reports are auto-suspended.</p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <button class="btn btn-ex-green btn-sm w-100" type="submit"><i class="bi bi-search"></i> Filter</button>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead><tr><th>Property</th><th>Reason</th><th>Reported By</th><th>Date</th><th>Status</th><th style="width:240px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($reports as $r): ?>
        <tr>
          <td><a href="<?= url('property.php?id=' . (int)$r['property_id']) ?>" class="text-decoration-none fw-semibold small"><?= e($r['property_title']) ?></a></td>
          <td class="small"><?= e(ucwords(str_replace('_', ' ', $r['reason']))) ?><?php if ($r['details']): ?><br><span class="text-ex-muted"><?= e($r['details']) ?></span><?php endif; ?></td>
          <td class="small"><?= e($r['reporter_name'] ?: 'Anonymous') ?></td>
          <td class="small text-ex-muted"><?= e(time_ago($r['created_at'])) ?></td>
          <td><?php $variant = match($r['status']) { 'resolved' => 'success', 'dismissed' => 'secondary', 'reviewing' => 'primary', default => 'warning' }; ?>
            <span class="badge bg-<?= $variant ?>-subtle text-<?= $variant ?>"><?= e(ucfirst($r['status'])) ?></span></td>
          <td>
            <?php if (in_array($r['status'], ['open', 'reviewing'], true)): ?>
            <div class="d-flex flex-wrap gap-1">
              <?php if ($r['status'] === 'open'): ?>
              <form method="post" action="<?= url('admin-report-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="action" value="reviewing">
                <button class="btn btn-outline-primary btn-sm">Review</button>
              </form>
              <?php endif; ?>
              <form method="post" action="<?= url('admin-report-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="action" value="resolved">
                <button class="btn btn-outline-success btn-sm">Resolve</button>
              </form>
              <form method="post" action="<?= url('admin-report-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="action" value="dismissed">
                <button class="btn btn-outline-secondary btn-sm">Dismiss</button>
              </form>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($reports)): ?>
        <tr><td colspan="6" class="text-center text-ex-muted py-4">No reports found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
