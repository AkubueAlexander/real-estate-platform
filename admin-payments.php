<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Payment.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Payments';
$adminActive = 'admin-payments.php';

$filters = [
    'status' => $_GET['status'] ?? '',
    'purpose' => $_GET['purpose'] ?? '',
    'keyword' => trim((string)($_GET['q'] ?? '')),
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$payments = Payment::adminList($filters, $page, $perPage);
$total = Payment::adminCount($filters);

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Payments</h1>
<p class="text-ex-muted small mb-4">All payments across subscriptions, listing fees, promotions, and more.</p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Reference, name or email" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Purpose</label>
      <select name="purpose" class="form-select form-select-sm">
        <option value="">All Purposes</option>
        <?php foreach (['subscription', 'listing_fee', 'featured_promotion', 'verification_fee', 'campaign_funding', 'other'] as $p): ?>
          <option value="<?= e($p) ?>" <?= $filters['purpose'] === $p ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $p))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <?php foreach (['pending', 'successful', 'failed', 'refunded'] as $s): ?>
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
      <thead><tr><th>Reference</th><th>User</th><th>Purpose</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Date</th><th style="width:100px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
        <tr>
          <td class="small font-monospace"><?= e($p['reference']) ?></td>
          <td class="small"><?= e($p['user_name']) ?></td>
          <td class="small"><?= e(ucwords(str_replace('_', ' ', $p['purpose']))) ?></td>
          <td><?= money((float)$p['amount']) ?></td>
          <td class="small"><?= e(ucfirst($p['gateway'])) ?></td>
          <td><?php $variant = match($p['status']) { 'successful' => 'success', 'failed' => 'danger', 'refunded' => 'secondary', default => 'warning' }; ?>
            <span class="badge bg-<?= $variant ?>-subtle text-<?= $variant ?>"><?= e(ucfirst($p['status'])) ?></span></td>
          <td class="small text-ex-muted"><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td>
          <td>
            <?php if ($p['status'] === 'pending' && $p['gateway'] === 'manual'): ?>
            <form method="post" action="<?= url('admin-payment-action.php') ?>" class="d-inline">
              <?= Security::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <input type="hidden" name="action" value="approve">
              <button class="btn btn-outline-success btn-sm" title="Approve"><i class="bi bi-check-lg"></i></button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($payments)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No payments found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
