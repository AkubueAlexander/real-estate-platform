<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/Admin.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Dashboard';
$adminActive = 'admin-dashboard.php';

$overview = Admin::overview();
$statusBreakdown = Admin::propertiesByStatus();
$activities = Admin::recentActivities(6);
$page = max(1, (int)($_GET['page'] ?? 1));
$recentProperties = Admin::recentProperties($page, 5);
$series = Admin::salesSeries(31);
$salesSummary = Admin::salesSummaryThisMonth();

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Dashboard</h1>
<p class="text-ex-muted small mb-4">Welcome back! Here's what's happening with EstateXchange today.</p>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-buildings"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format($overview['total_properties']) ?></div>
        <div class="admin-stat-label">Total Properties</div>
        <div class="admin-stat-change <?= $overview['total_properties_change'] >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= $overview['total_properties_change'] >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs($overview['total_properties_change']) ?>%
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-person-check"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format($overview['active_agents']) ?></div>
        <div class="admin-stat-label">Active Agents</div>
        <div class="admin-stat-change <?= $overview['active_agents_change'] >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= $overview['active_agents_change'] >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs($overview['active_agents_change']) ?>%
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-people"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format($overview['total_users']) ?></div>
        <div class="admin-stat-label">Total Users</div>
        <div class="admin-stat-change <?= $overview['total_users_change'] >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= $overview['total_users_change'] >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs($overview['total_users_change']) ?>%
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-chat-square-text"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format($overview['total_enquiries']) ?></div>
        <div class="admin-stat-label">Total Enquiries</div>
        <div class="admin-stat-change <?= $overview['total_enquiries_change'] >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= $overview['total_enquiries_change'] >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs($overview['total_enquiries_change']) ?>%
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="admin-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Overview Analytics</h6>
      </div>
      <canvas id="overviewChart" height="110"></canvas>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="admin-card p-3 h-100">
      <h6 class="fw-bold mb-2">Properties by Status</h6>
      <div class="d-flex justify-content-center">
        <canvas id="statusDonut" width="170" height="170" style="max-width:170px;max-height:170px;"></canvas>
      </div>
      <div class="mt-2">
        <?php foreach ($statusBreakdown['items'] as $item): ?>
        <div class="admin-donut-legend">
          <span><span class="admin-donut-dot" style="background:<?= e($item['color']) ?>"></span><?= e($item['label']) ?></span>
          <span class="text-ex-muted"><?= number_format($item['count']) ?> (<?= $item['pct'] ?>%)</span>
        </div>
        <?php endforeach; ?>
        <?php if (empty($statusBreakdown['items'])): ?>
          <p class="small text-ex-muted mb-0">No properties yet.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="admin-card p-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Recent Properties</h6>
        <a href="<?= url('admin-properties.php') ?>" class="small fw-semibold text-decoration-none">View All</a>
      </div>
      <div class="table-responsive">
        <table class="table admin-table mb-2">
          <thead><tr><th>Property</th><th>Type</th><th>Price</th><th>Location</th><th>Added By</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($recentProperties['items'] as $p): ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <img src="<?= e($p['image'] ? asset('uploads/' . $p['image']) : 'https://placehold.co/60x60?text=No+Img') ?>" alt="">
                  <span class="fw-semibold text-truncate" style="max-width:160px;display:inline-block;"><?= e($p['title']) ?></span>
                </div>
              </td>
              <td><?= $p['listing_purpose'] === 'sale' ? 'For Sale' : 'For Rent' ?></td>
              <td><?= money((float)$p['price']) ?><?= $p['price_period'] === 'per_year' ? ' / year' : ($p['price_period'] === 'per_month' ? ' / month' : '') ?></td>
              <td><?= e($p['area_name'] ?: $p['state_name']) ?><?= $p['area_name'] ? ', ' . e($p['state_name']) : '' ?></td>
              <td><?= e($p['owner_name']) ?></td>
              <td><?php [$label, $variant] = property_status_badge($p['status']); ?><span class="badge bg-<?= $variant ?>-subtle text-<?= $variant ?>"><?= e($label) ?></span></td>
              <td><a href="<?= url('property.php?id=' . $p['id']) ?>" class="text-ex-muted"><i class="bi bi-eye"></i></a></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($recentProperties['items'])): ?>
            <tr><td colspan="7" class="text-center text-ex-muted py-4">No properties yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?= render_pagination($page, $recentProperties['total'], 5) ?>
    </div>
  </div>
  <div class="col-lg-4 d-flex flex-column gap-3">
    <div class="admin-card p-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Recent Activities</h6>
      </div>
      <?php foreach ($activities as $a): ?>
      <div class="admin-activity-item">
        <div class="admin-activity-icon <?= $a['color'] === 'primary' ? 'primary' : '' ?>"><i class="bi <?= $a['icon'] ?>"></i></div>
        <div>
          <div class="small"><?= e($a['text']) ?></div>
          <div class="text-ex-muted" style="font-size:.72rem;"><?= e(time_ago($a['time'])) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (empty($activities)): ?>
        <p class="small text-ex-muted mb-0">No recent activity yet.</p>
      <?php endif; ?>
    </div>
    <div class="admin-sales-panel">
      <div class="small text-white-50">Total Sales This Month</div>
      <div class="h4 fw-bold mb-1"><?= money($overview['sales_this_month']) ?></div>
      <div class="small <?= $overview['sales_change'] >= 0 ? 'text-ex-green' : 'text-danger' ?>">
        <i class="bi bi-arrow-<?= $overview['sales_change'] >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs($overview['sales_change']) ?>% from last month
      </div>
      <div class="row mt-3 pt-3 border-top border-secondary text-center">
        <div class="col-4">
          <div class="fw-bold"><?= number_format($salesSummary['sold']) ?></div>
          <div class="text-white-50" style="font-size:.7rem;">Properties Sold</div>
        </div>
        <div class="col-4">
          <div class="fw-bold"><?= number_format($salesSummary['closed']) ?></div>
          <div class="text-white-50" style="font-size:.7rem;">Deals Closed</div>
        </div>
        <div class="col-4">
          <div class="fw-bold"><?= money($salesSummary['avg_deal_value']) ?></div>
          <div class="text-white-50" style="font-size:.7rem;">Avg Deal Value</div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="admin-card p-3 mb-3">
  <h6 class="fw-bold mb-3">Quick Actions</h6>
  <div class="row g-2">
    <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('property-form.php') ?>" class="admin-quick-action"><i class="bi bi-house-add"></i> Add Property</a></div>
    <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('admin-agents.php') ?>" class="admin-quick-action"><i class="bi bi-person-plus"></i> Add Agent</a></div>
    <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('admin-users.php') ?>" class="admin-quick-action"><i class="bi bi-person-plus-fill"></i> Add User</a></div>
    <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('admin-enquiries.php') ?>" class="admin-quick-action"><i class="bi bi-chat-left-text"></i> Manage Enquiries</a></div>
    <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('admin-bookings.php') ?>" class="admin-quick-action"><i class="bi bi-calendar-check"></i> View Bookings</a></div>
    <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('admin-reports.php') ?>" class="admin-quick-action"><i class="bi bi-bar-chart-line"></i> Generate Report</a></div>
    <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('admin-payments.php') ?>" class="admin-quick-action"><i class="bi bi-wallet2"></i> Manage Payments</a></div>
    <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('admin-settings.php') ?>" class="admin-quick-action"><i class="bi bi-three-dots"></i> More</a></div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
const overviewCtx = document.getElementById('overviewChart');
new Chart(overviewCtx, {
  type: 'line',
  data: {
    labels: <?= json_encode($series['labels']) ?>,
    datasets: [
      { label: 'Properties', data: <?= json_encode($series['properties']) ?>, borderColor: '#12805C', backgroundColor: 'rgba(18,128,92,.1)', tension: .35, fill: true, pointRadius: 0 },
      { label: 'Enquiries', data: <?= json_encode($series['enquiries']) ?>, borderColor: '#1e88e5', backgroundColor: 'rgba(30,136,229,.05)', tension: .35, fill: true, pointRadius: 0 },
    ]
  },
  options: {
    responsive: true,
    plugins: { legend: { position: 'top', labels: { boxWidth: 10, font: { size: 11 } } } },
    scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: '#eee' } } }
  }
});

const statusCtx = document.getElementById('statusDonut');
new Chart(statusCtx, {
  type: 'doughnut',
  data: {
    labels: <?= json_encode(array_column($statusBreakdown['items'], 'label')) ?>,
    datasets: [{
      data: <?= json_encode(array_column($statusBreakdown['items'], 'count')) ?>,
      backgroundColor: <?= json_encode(array_column($statusBreakdown['items'], 'color')) ?>,
      borderWidth: 0,
    }]
  },
  options: {
    cutout: '68%',
    plugins: { legend: { display: false } }
  }
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
