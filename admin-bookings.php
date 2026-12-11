<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Inspection.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Bookings';
$adminActive = 'admin-bookings.php';

$filters = [
    'status' => $_GET['status'] ?? '',
    'keyword' => trim((string)($_GET['q'] ?? '')),
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$inspections = Inspection::adminList($filters, $page, $perPage);
$total = Inspection::adminCount($filters);

$statuses = [INSPECTION_STATUS_REQUESTED, INSPECTION_STATUS_ACCEPTED, INSPECTION_STATUS_REJECTED, INSPECTION_STATUS_RESCHEDULED, INSPECTION_STATUS_COMPLETED, INSPECTION_STATUS_CANCELLED];

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Bookings</h1>
<p class="text-ex-muted small mb-4">All property inspection bookings across the platform.</p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-5">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Property or guest name" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <button class="btn btn-ex-green btn-sm w-100" type="submit"><i class="bi bi-search"></i> Filter</button>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead><tr><th>Property</th><th>Client</th><th>Agent</th><th>Date/Time</th><th>Status</th><th style="width:120px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($inspections as $i): ?>
        <tr>
          <td><a href="<?= url('property.php?id=' . (int)$i['property_id']) ?>" class="text-decoration-none fw-semibold small"><?= e($i['property_title']) ?></a></td>
          <td class="small"><?= e($i['buyer_name'] ?: $i['guest_name'] ?: 'Guest') ?></td>
          <td class="small"><?= e($i['agent_name'] ?: '—') ?></td>
          <td class="small"><?= e(date('M j, Y', strtotime($i['scheduled_date']))) ?> &middot; <?= e(date('g:i A', strtotime($i['scheduled_time']))) ?></td>
          <td><?php $variant = match($i['status']) { 'completed' => 'success', 'cancelled', 'rejected' => 'danger', 'accepted' => 'primary', default => 'secondary' }; ?>
            <span class="badge bg-<?= $variant ?>-subtle text-<?= $variant ?>"><?= e(ucwords(str_replace('_', ' ', $i['status']))) ?></span></td>
          <td>
            <?php if (!in_array($i['status'], ['completed', 'cancelled'], true)): ?>
            <form method="post" action="<?= url('admin-booking-action.php') ?>" class="d-inline" onsubmit="return confirm('Cancel this booking?');">
              <?= Security::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
              <input type="hidden" name="action" value="cancel">
              <button class="btn btn-outline-danger btn-sm" title="Cancel"><i class="bi bi-x-circle"></i></button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($inspections)): ?>
        <tr><td colspan="6" class="text-center text-ex-muted py-4">No bookings found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
