<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PropertyAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'All Listings';
$adminActive = 'properties.php';

$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';

$filters = [
    'keyword'   => trim((string)($_GET['q'] ?? '')),
    'status'    => (string)($_GET['status'] ?? ''),
    'purpose'   => (string)($_GET['purpose'] ?? ''),
    'kind'      => (string)($_GET['kind'] ?? ''),
    'type'      => (int)($_GET['type'] ?? 0),
    'state'     => (int)($_GET['state'] ?? 0),
    'date_from' => $validDate((string)($_GET['from'] ?? '')),
    'date_to'   => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] && $filters['date_to'] && $filters['date_from'] > $filters['date_to']) {
    [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}

$perPage    = 20;
$total      = PropertyAdmin::adminCount($filters);
$pages      = max(1, (int)ceil($total / $perPage));
$page       = min($pages, max(1, (int)($_GET['page'] ?? 1)));   // clamp to a real page
$properties = PropertyAdmin::adminList($filters, $page, $perPage);
$stats      = PropertyAdmin::stats($filters);
$types      = PropertyAdmin::propertyTypes();
$states     = PropertyAdmin::states();

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));

$statusVariant = static fn(string $s): string => match ($s) {
    'published', 'verified' => 'success',
    'pending_review', 'scheduled' => 'warning',
    'rejected' => 'danger',
    'sold', 'rented', 'reserved' => 'info',
    default => 'secondary', // draft, archived
};
$periodSuffix = ['one_time' => '', 'per_year' => '/yr', 'per_month' => '/mo', 'per_night' => '/night'];

$boostRate = rtrim(rtrim(number_format((float)$stats['boost_rate'], 1), '0'), '.');

include __DIR__ . '/includes/admin-header.php';
?>
<style>
  .stat-card{padding:.9rem 1rem;height:100%}
  .stat-card .n{font-size:1.6rem;font-weight:700;line-height:1.1;color:#1d2939}
  .stat-card .l{font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin-top:.2rem}
  .stat-card .i{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;background:color-mix(in srgb,var(--c) 14%,#fff);color:var(--c)}
  .stat-card .meter{height:4px;border-radius:99px;background:color-mix(in srgb,var(--c) 15%,#fff);overflow:hidden;margin-top:.55rem}
  .stat-card .meter span{display:block;height:100%;background:var(--c);border-radius:99px}
</style>

<div class="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1">All Listings</h1>
    <p class="text-ex-muted small mb-0">Every property on the platform. <?= number_format($total) ?> found.</p>
  </div>
  <?php if (is_file(__DIR__ . '/property-create.php')): ?>
    <a href="property-create.php" class="btn btn-ex-green btn-sm"><i class="bi bi-plus-lg"></i> Add Listing</a>
  <?php endif; ?>
</div>

<!-- ================= STATS ================= -->
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3" id="statsRow">
  <div class="col">
    <div class="admin-card stat-card d-flex align-items-center justify-content-between" style="--c:#0f766e">
      <div>
        <div class="n"><?= number_format($stats['total']) ?></div>
        <div class="l">Total listings</div>
      </div>
      <span class="i"><i class="bi bi-houses"></i></span>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card d-flex align-items-center justify-content-between" style="--c:#2e90fa">
      <div>
        <div class="n"><?= number_format($stats['boosted']) ?></div>
        <div class="l">Boosted</div>
      </div>
      <span class="i"><i class="bi bi-rocket-takeoff"></i></span>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card d-flex align-items-center justify-content-between" style="--c:#98a2b3">
      <div>
        <div class="n"><?= number_format($stats['unboosted']) ?></div>
        <div class="l">Not boosted</div>
      </div>
      <span class="i"><i class="bi bi-dash-circle"></i></span>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#7a5af8">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="n"><?= e($boostRate) ?>%</div>
          <div class="l">Boost rate</div>
        </div>
        <span class="i"><i class="bi bi-percent"></i></span>
      </div>
      <div class="meter"><span style="width:<?= (float)$stats['boost_rate'] ?>%"></span></div>
    </div>
  </div>
</div>

<!-- ================= FILTERS ================= -->
<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Title, address, owner name or email" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <?php foreach (PropertyAdmin::STATUSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
        <?php endforeach; ?>
      </select>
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

    <div class="col-md-3">
      <label class="form-label small mb-1">State</label>
      <select name="state" class="form-select form-select-sm">
        <option value="0">All States</option>
        <?php foreach ($states as $st): ?>
          <option value="<?= (int)$st['id'] ?>" <?= $filters['state'] === (int)$st['id'] ? 'selected' : '' ?>><?= e($st['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1" for="fFrom">Start date</label>
      <input type="date" name="from" id="fFrom" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1" for="fTo">End date</label>
      <input type="date" name="to" id="fTo" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button class="btn btn-ex-green btn-sm flex-grow-1" type="submit"><i class="bi bi-search"></i> Filter</button>
      <a class="btn btn-light btn-sm" href="properties.php">Reset</a>
    </div>
  </form>
</div>

<!-- ================= TABLE ================= -->
<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Listing</th><th>Location</th><th>Price</th><th>Owner</th><th>Status</th><th>Views</th><th>Created</th></tr>
      </thead>
      <tbody>
        <?php foreach ($properties as $p): ?>
        <?php
          $sv = $statusVariant($p['status']);
          $loc = array_filter([$p['area_name'], $p['lga_name'], $p['state_name']]);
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
                  <?php if ($p['is_featured']): ?><span class="badge bg-warning-subtle text-warning ms-1">Featured</span><?php endif; ?>
                  <?php if ($p['is_boosted']): ?><span class="badge bg-info-subtle text-info ms-1">Boosted</span><?php endif; ?>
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
          <td><span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e($label($p['status'])) ?></span></td>
          <td class="small"><?= number_format((int)$p['views_count']) ?></td>
          <td class="small"><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td>
         
        </tr>
        <?php endforeach; ?>
        <?php if (empty($properties)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No listings found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'listings') ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>