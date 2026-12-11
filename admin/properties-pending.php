<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PropertyAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Pending Review';
$adminActive = 'properties-pending.php';

$filters = [
    'keyword'      => trim((string)($_GET['q'] ?? '')),
    'status'       => 'pending_review', // locked: this page is only the review queue
    'purpose'      => (string)($_GET['purpose'] ?? ''),
    'kind'         => (string)($_GET['kind'] ?? ''),
    'type'         => (int)($_GET['type'] ?? 0),
    'state'        => (int)($_GET['state'] ?? 0),
    'oldest_first' => true, // longest-waiting first
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$properties = PropertyAdmin::adminList($filters, $page, $perPage);
$total = PropertyAdmin::adminCount($filters);
$types = PropertyAdmin::propertyTypes();
$states = PropertyAdmin::states();

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$periodSuffix = ['one_time' => '', 'per_year' => '/yr', 'per_month' => '/mo', 'per_night' => '/night'];

/** "Waiting" label and colour: amber after 2 days, red after 5. */
$waiting = static function (string $createdAt): array {
    $days = (int)floor((time() - strtotime($createdAt)) / 86400);
    $text = $days < 1 ? 'Today' : $days . ' day' . ($days === 1 ? '' : 's');
    $variant = $days >= 5 ? 'danger' : ($days >= 2 ? 'warning' : 'secondary');
    return [$text, $variant];
};

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Pending Review</h1>
<p class="text-ex-muted small mb-4">Listings waiting for approval, longest-waiting first. <?= number_format($total) ?> in the queue.</p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Title, address, owner name or email" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Purpose</label>
      <select name="purpose" class="form-select form-select-sm">
        <option value="">All Purposes</option>
        <?php foreach (PropertyAdmin::PURPOSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['purpose'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Kind</label>
      <select name="kind" class="form-select form-select-sm">
        <option value="">All Kinds</option>
        <?php foreach (PropertyAdmin::KINDS as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['kind'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Type</label>
      <select name="type" class="form-select form-select-sm">
        <option value="0">All Types</option>
        <?php foreach ($types as $t): ?>
          <option value="<?= (int)$t['id'] ?>" <?= $filters['type'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">State</label>
      <select name="state" class="form-select form-select-sm">
        <option value="0">All States</option>
        <?php foreach ($states as $st): ?>
          <option value="<?= (int)$st['id'] ?>" <?= $filters['state'] === (int)$st['id'] ? 'selected' : '' ?>><?= e($st['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 ms-md-auto">
      <button class="btn btn-ex-green btn-sm w-100" type="submit"><i class="bi bi-search"></i> Filter</button>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Listing</th><th>Location</th><th>Price</th><th>Owner</th><th>Waiting</th><th>Submitted</th><th style="width:70px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($properties as $p): ?>
        <?php
          $loc = array_filter([$p['area_name'], $p['lga_name'], $p['state_name']]);
          [$waitText, $waitVariant] = $waiting($p['created_at']);
        ?>
        <tr>
          <td>
            <div class="d-flex align-items-center gap-2">
              <?php if ($p['thumb']): ?>
                <img src="<?= e(url($p['thumb'])) ?>" alt="" style="width:56px;height:42px;object-fit:cover;border-radius:6px;flex-shrink:0;">
              <?php else: ?>
                <div class="d-flex align-items-center justify-content-center bg-light text-ex-muted" style="width:56px;height:42px;border-radius:6px;flex-shrink:0;"><i class="bi bi-image"></i></div>
              <?php endif; ?>
              <div style="min-width:0;">
                <div class="fw-semibold small"><?= e(mb_strimwidth($p['title'], 0, 48, '…')) ?></div>
                <div class="text-ex-muted small">
                  <?= e($p['type_name']) ?> · <?= e($label($p['listing_purpose'])) ?><?php if ($p['listing_kind'] === 'commercial'): ?> · Commercial<?php endif; ?>
                </div>
              </div>
            </div>
          </td>
          <td class="small"><?= e(implode(', ', $loc) ?: '—') ?></td>
          <td class="small text-nowrap">₦<?= number_format((float)$p['price']) ?><span class="text-ex-muted"><?= e($periodSuffix[$p['price_period']] ?? '') ?></span></td>
          <td>
            <div class="small"><a href="user-view.php?id=<?= (int)$p['owner_id'] ?>" class="text-decoration-none"><?= e($p['owner_name']) ?></a></div>
            <?php if ($p['agency_name']): ?><div class="text-ex-muted small"><?= e($p['agency_name']) ?></div><?php endif; ?>
          </td>
          <td><span class="badge bg-<?= $waitVariant ?>-subtle text-<?= $waitVariant ?>"><?= e($waitText) ?></span></td>
          <td class="small"><?= e(date('M j, Y g:i A', strtotime($p['created_at']))) ?></td>
          <td>
            <?php if (is_file(__DIR__ . '/property-view.php')): ?>
              <a href="property-view.php?id=<?= (int)$p['id'] ?>" class="btn btn-outline-primary btn-sm" title="Review"><i class="bi bi-eye"></i></a>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($properties)): ?>
        <tr><td colspan="7" class="text-center text-ex-muted py-4"><i class="bi bi-check2-circle"></i> Nothing waiting for review.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>