<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Lead.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Enquiries';
$adminActive = 'admin-enquiries.php';

$filters = [
    'status' => $_GET['status'] ?? '',
    'keyword' => trim((string)($_GET['q'] ?? '')),
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$leads = Lead::adminList($filters, $page, $perPage);
$total = Lead::adminCount($filters);

$statuses = [LEAD_STATUS_NEW, LEAD_STATUS_CONTACTED, LEAD_STATUS_INSPECTION, LEAD_STATUS_NEGOTIATING, LEAD_STATUS_CLOSED, LEAD_STATUS_LOST];

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Enquiries</h1>
<p class="text-ex-muted small mb-4">All buyer/renter enquiries (leads) sent to agents.</p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-5">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Property, name or email" value="<?= e($filters['keyword']) ?>">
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
      <thead><tr><th>Property</th><th>From</th><th>Agent</th><th>Message</th><th>Status</th><th>Date</th><th style="width:180px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($leads as $l): ?>
        <tr>
          <td><a href="<?= url('property.php?id=' . (int)$l['property_id']) ?>" class="text-decoration-none fw-semibold small"><?= e($l['property_title']) ?></a></td>
          <td class="small"><?= e($l['buyer_name'] ?: $l['guest_name'] ?: 'Guest') ?><br><span class="text-ex-muted"><?= e($l['guest_email'] ?: '') ?></span></td>
          <td class="small"><?= e($l['agent_name'] ?: '—') ?></td>
          <td class="small text-truncate" style="max-width:200px;display:table-cell;"><?= e($l['message'] ?: '—') ?></td>
          <td>
            <form method="post" action="<?= url('admin-enquiry-action.php') ?>" class="d-inline">
              <?= Security::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
              <input type="hidden" name="action" value="set_status">
              <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($statuses as $s): ?>
                  <option value="<?= e($s) ?>" <?= $l['status'] === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
                <?php endforeach; ?>
              </select>
            </form>
          </td>
          <td class="small text-ex-muted"><?= e(time_ago($l['created_at'])) ?></td>
          <td>
            <form method="post" action="<?= url('admin-enquiry-action.php') ?>" class="d-inline" onsubmit="return confirm('Delete this enquiry?');">
              <?= Security::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
              <input type="hidden" name="action" value="delete">
              <button class="btn btn-outline-danger btn-sm" title="Delete"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($leads)): ?>
        <tr><td colspan="7" class="text-center text-ex-muted py-4">No enquiries found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
