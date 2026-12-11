<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/Dashboard.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Dashboard';
$adminActive = 'dashboard.php';

$kpi = Dashboard::kpis();
$revenue = Dashboard::revenueByMonth(6);
$byStatus = Dashboard::listingsByStatus();
$pendingListings = Dashboard::pendingListings(5);
$openReports = Dashboard::openReports(5);

$money = static fn(float $n): string => '₦' . number_format($n, 2);

$cards = [
    ['label' => 'Total Users',        'value' => number_format($kpi['users_total']),
     'sub' => '+' . number_format($kpi['users_new_7d']) . ' in the last 7 days',
     'icon' => 'bi-people',           'variant' => 'primary', 'href' => 'users.php'],
    ['label' => 'Active Listings',    'value' => number_format($kpi['listings_active']),
     'sub' => 'Published and live',
     'icon' => 'bi-house-check',      'variant' => 'success', 'href' => 'properties.php?status=published'],
    ['label' => 'Pending Review',     'value' => number_format($kpi['listings_pending']),
     'sub' => 'Listings awaiting approval',
     'icon' => 'bi-hourglass-split',  'variant' => 'warning', 'href' => 'properties-pending.php'],
    ['label' => 'Open Reports',       'value' => number_format($kpi['reports_open']),
     'sub' => 'Open or under review',
     'icon' => 'bi-flag',             'variant' => 'danger',  'href' => 'reports.php?status=open'],
    ['label' => 'Revenue (This Month)', 'value' => $money($kpi['revenue_month']),
     'sub' => 'All time: ' . $money($kpi['revenue_total']),
     'icon' => 'bi-cash-stack',       'variant' => 'success', 'href' => 'payments.php?status=successful'],
    ['label' => 'Pending Commissions', 'value' => number_format($kpi['commissions_pending_count']),
     'sub' => $money($kpi['commissions_pending_amount']) . ' to approve',
     'icon' => 'bi-receipt',          'variant' => 'secondary', 'href' => 'commissions.php?status=pending'],
    ['label' => 'Ads Expiring Soon',  'value' => number_format($kpi['ads_expiring']),
     'sub' => 'Ending within 7 days',
     'icon' => 'bi-megaphone',        'variant' => 'warning', 'href' => 'home-ads.php'],
];

$statusColors = [
    'draft' => '#adb5bd', 'pending_review' => '#ffc107', 'scheduled' => '#0dcaf0',
    'verified' => '#20c997', 'published' => '#198754', 'reserved' => '#6f42c1',
    'sold' => '#0d6efd', 'rented' => '#0a58ca', 'archived' => '#6c757d', 'rejected' => '#dc3545',
];
$statusLabels = [];
$statusValues = [];
$statusBg = [];
foreach ($byStatus as $status => $count) {
    $statusLabels[] = ucwords(str_replace('_', ' ', $status));
    $statusValues[] = $count;
    $statusBg[] = $statusColors[$status] ?? '#6c757d';
}

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

include __DIR__ . '/includes/admin-header.php'
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Dashboard</h1>
<p class="text-ex-muted small mb-4">Platform overview and items that need your attention.</p>

<div class="row g-3 mb-4">
  <?php foreach ($cards as $c): ?>
  <div class="col-sm-6 col-xl-3">
    <a href="<?= e($c['href']) ?>" class="text-decoration-none">
      <div class="admin-card p-3 h-100">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-ex-muted small"><?= e($c['label']) ?></div>
            <div class="h4 fw-bold text-ex-navy mb-0"><?= e($c['value']) ?></div>
            <div class="text-ex-muted small mt-1"><?= e($c['sub']) ?></div>
          </div>
          <span class="badge bg-<?= e($c['variant']) ?>-subtle text-<?= e($c['variant']) ?> fs-5 rounded-3">
            <i class="bi <?= e($c['icon']) ?>"></i>
          </span>
        </div>
      </div>
    </a>
  </div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="admin-card p-3 h-100">
      <h2 class="h6 fw-bold text-ex-navy mb-3">Revenue, last 6 months</h2>
      <div style="position:relative;height:280px;"><canvas id="revenueChart"></canvas></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="admin-card p-3 h-100">
      <h2 class="h6 fw-bold text-ex-navy mb-3">Listings by status</h2>
      <?php if (empty($statusValues)): ?>
        <div class="text-center text-ex-muted py-5 small">No listings yet.</div>
      <?php else: ?>
        <div style="position:relative;height:280px;"><canvas id="statusChart"></canvas></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="admin-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 fw-bold text-ex-navy mb-0">Waiting for review</h2>
        <a href="properties-pending.php" class="small text-decoration-none">View all</a>
      </div>
      <div class="table-responsive">
        <table class="table admin-table mb-0">
          <thead><tr><th>Listing</th><th>Owner</th><th>Submitted</th><th style="width:60px;"></th></tr></thead>
          <tbody>
            <?php foreach ($pendingListings as $p): ?>
            <tr>
              <td>
                <div class="fw-semibold small"><?= e($p['title']) ?></div>
                <div class="text-ex-muted small"><?= e(ucfirst($p['listing_purpose'])) ?> &middot; <?= e($money((float)$p['price'])) ?></div>
              </td>
              <td class="small"><?= e($p['owner_name'] ?: '—') ?></td>
              <td class="small"><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td>
              <td><a href="property-view.php?id=<?= (int)$p['id'] ?>" class="btn btn-outline-secondary btn-sm" title="Review"><i class="bi bi-eye"></i></a></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($pendingListings)): ?>
            <tr><td colspan="4" class="text-center text-ex-muted py-4">Nothing waiting for review.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="admin-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 fw-bold text-ex-navy mb-0">Open reports</h2>
        <a href="reports.php" class="small text-decoration-none">View all</a>
      </div>
      <div class="table-responsive">
        <table class="table admin-table mb-0">
          <thead><tr><th>Listing</th><th>Reason</th><th>Status</th><th style="width:60px;"></th></tr></thead>
          <tbody>
            <?php foreach ($openReports as $r): ?>
            <tr>
              <td class="small"><?= e($r['property_title'] ?: 'Listing #' . (int)$r['property_id']) ?></td>
              <td class="small"><?= e(ucwords(str_replace('_', ' ', $r['reason']))) ?></td>
              <td><?php $variant = $r['status'] === 'open' ? 'danger' : 'warning'; ?>
                <span class="badge bg-<?= $variant ?>-subtle text-<?= $variant ?>"><?= e(ucfirst($r['status'])) ?></span></td>
              <td><a href="report-view.php?id=<?= (int)$r['id'] ?>" class="btn btn-outline-secondary btn-sm" title="Open"><i class="bi bi-eye"></i></a></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($openReports)): ?>
            <tr><td colspan="4" class="text-center text-ex-muted py-4">No open reports.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
  var revenueEl = document.getElementById('revenueChart');
  if (revenueEl) {
    new Chart(revenueEl, {
      type: 'bar',
      data: {
        labels: <?= json_encode($revenue['labels'], $jsonFlags) ?>,
        datasets: [{
          label: 'Revenue (₦)',
          data: <?= json_encode($revenue['values'], $jsonFlags) ?>,
          backgroundColor: '#198754',
          borderRadius: 4
        }]
      },
      options: {
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return '₦' + Number(v).toLocaleString(); } } } }
      }
    });
  }

  var statusEl = document.getElementById('statusChart');
  if (statusEl) {
    new Chart(statusEl, {
      type: 'doughnut',
      data: {
        labels: <?= json_encode($statusLabels, $jsonFlags) ?>,
        datasets: [{ data: <?= json_encode($statusValues, $jsonFlags) ?>, backgroundColor: <?= json_encode($statusBg, $jsonFlags) ?> }]
      },
      options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } } }
    });
  }
})();
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>