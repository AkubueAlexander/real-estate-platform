<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Transaction.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Transactions';
$adminActive = 'admin-transactions.php';

$filters = [
    'status' => $_GET['status'] ?? '',
    'type' => $_GET['type'] ?? '',
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$transactions = Transaction::adminList($filters, $page, $perPage);
$total = Transaction::adminCount($filters);
$totalValue = Transaction::totalValue();

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Transactions</h1>
<p class="text-ex-muted small mb-1">All completed property sales, rentals, and leases.</p>
<p class="small fw-semibold text-ex-green mb-4">Total Completed Value: <?= money($totalValue) ?></p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Type</label>
      <select name="type" class="form-select form-select-sm">
        <option value="">All Types</option>
        <option value="sale" <?= $filters['type'] === 'sale' ? 'selected' : '' ?>>Sale</option>
        <option value="rental" <?= $filters['type'] === 'rental' ? 'selected' : '' ?>>Rental</option>
        <option value="lease" <?= $filters['type'] === 'lease' ? 'selected' : '' ?>>Lease</option>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <option value="pending" <?= $filters['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="completed" <?= $filters['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
        <option value="cancelled" <?= $filters['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
        <option value="disputed" <?= $filters['status'] === 'disputed' ? 'selected' : '' ?>>Disputed</option>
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
      <thead><tr><th>Property</th><th>Type</th><th>Value</th><th>Buyer</th><th>Agent</th><th>Status</th><th>Date</th><th style="width:150px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($transactions as $t): ?>
        <tr>
          <td><a href="<?= url('property.php?id=' . (int)$t['property_id']) ?>" class="text-decoration-none fw-semibold small"><?= e($t['property_title']) ?></a></td>
          <td class="small"><?= e(ucfirst($t['transaction_type'])) ?></td>
          <td><?= money((float)$t['value']) ?></td>
          <td class="small"><?= e($t['buyer_name'] ?: '—') ?></td>
          <td class="small"><?= e($t['agent_name']) ?></td>
          <td><?php $variant = match($t['status']) { 'completed' => 'success', 'cancelled' => 'secondary', 'disputed' => 'danger', default => 'warning' }; ?>
            <span class="badge bg-<?= $variant ?>-subtle text-<?= $variant ?>"><?= e(ucfirst($t['status'])) ?></span></td>
          <td class="small text-ex-muted"><?= e(date('M j, Y', strtotime($t['created_at']))) ?></td>
          <td>
            <?php if ($t['status'] === 'pending'): ?>
            <div class="d-flex flex-wrap gap-1">
              <form method="post" action="<?= url('admin-transaction-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                <input type="hidden" name="action" value="completed">
                <button class="btn btn-outline-success btn-sm" title="Mark Completed"><i class="bi bi-check-lg"></i></button>
              </form>
              <form method="post" action="<?= url('admin-transaction-action.php') ?>" class="d-inline" onsubmit="return confirm('Cancel this transaction?');">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                <input type="hidden" name="action" value="cancelled">
                <button class="btn btn-outline-danger btn-sm" title="Cancel"><i class="bi bi-x-lg"></i></button>
              </form>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($transactions)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No transactions found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
