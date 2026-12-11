<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/InfluencerLink.php';
require_once __DIR__ . '/models/Property.php';

Auth::requireRole(['influencer']);

$user = Auth::user();
$userId = (int)$user['id'];
$pdo = Database::connection();

$infStmt = $pdo->prepare('SELECT * FROM influencer_profiles WHERE user_id = ? LIMIT 1');
$infStmt->execute([$userId]);
$influencer = $infStmt->fetch() ?: null;

$errors = [];
if ($influencer && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_link'])) {
    $v = Validator::make($_POST)->required('target_url')->max('target_url', 255);
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $propertyId = !empty($_POST['property_id']) ? (int)$_POST['property_id'] : null;
        InfluencerLink::create((int)$influencer['id'], $propertyId, trim((string)$_POST['target_url']));
        Session::flash('success', 'Referral link created.');
        redirect('dashboard-influencer.php');
    }
}

$links = $influencer ? InfluencerLink::forInfluencer((int)$influencer['id']) : [];
$totalClicks = array_sum(array_column($links, 'clicks'));
$totalEnquiries = array_sum(array_column($links, 'enquiries'));
$conversionRate = $totalClicks > 0 ? round(($totalEnquiries / $totalClicks) * 100, 1) : 0.0;

function pctChangeInf(int $current, int $previous): float
{
    if ($previous <= 0) return $current > 0 ? 100.0 : 0.0;
    return round((($current - $previous) / $previous) * 100, 1);
}

$monthStart = date('Y-m-01 00:00:00');
$nextMonthStart = date('Y-m-01 00:00:00', strtotime('+1 month'));
$prevMonthStart = date('Y-m-01 00:00:00', strtotime('-1 month'));

$linksThisMonth = $linksLastMonth = 0;
$clicksThisMonth = $clicksLastMonth = 0;
$enqThisMonth = $enqLastMonth = 0;
$statusItems = [];
$labels = $clickSeriesArr = $enqSeriesArr = [];
$activities = [];

if ($influencer) {
    $infId = (int)$influencer['id'];

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM influencer_links WHERE influencer_id = ? AND created_at >= ? AND created_at < ?");
    $stmt->execute([$infId, $monthStart, $nextMonthStart]);
    $linksThisMonth = (int)$stmt->fetchColumn();
    $stmt->execute([$infId, $prevMonthStart, $monthStart]);
    $linksLastMonth = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM influencer_link_events e
         JOIN influencer_links il ON il.id = e.influencer_link_id
         WHERE il.influencer_id = ? AND e.event_type = 'click' AND e.created_at >= ? AND e.created_at < ?"
    );
    $stmt->execute([$infId, $monthStart, $nextMonthStart]);
    $clicksThisMonth = (int)$stmt->fetchColumn();
    $stmt->execute([$infId, $prevMonthStart, $monthStart]);
    $clicksLastMonth = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM influencer_link_events e
         JOIN influencer_links il ON il.id = e.influencer_link_id
         WHERE il.influencer_id = ? AND e.event_type = 'enquiry' AND e.created_at >= ? AND e.created_at < ?"
    );
    $stmt->execute([$infId, $monthStart, $nextMonthStart]);
    $enqThisMonth = (int)$stmt->fetchColumn();
    $stmt->execute([$infId, $prevMonthStart, $monthStart]);
    $enqLastMonth = (int)$stmt->fetchColumn();

    // Links grouped by target (property vs general) for the donut.
    $generalCount = 0;
    $propertyCount = 0;
    foreach ($links as $l) {
        if ($l['property_id']) $propertyCount++; else $generalCount++;
    }
    if ($propertyCount > 0) $statusItems[] = ['label' => 'Property Links', 'count' => $propertyCount, 'color' => '#12805C'];
    if ($generalCount > 0) $statusItems[] = ['label' => 'General Links', 'count' => $generalCount, 'color' => '#1e88e5'];
    $totalLinksForPct = $propertyCount + $generalCount;
    foreach ($statusItems as &$si) {
        $si['pct'] = $totalLinksForPct > 0 ? round(($si['count'] / $totalLinksForPct) * 100, 1) : 0;
    }
    unset($si);

    $days = 31;
    $seriesStart = date('Y-m-d 00:00:00', strtotime("-" . ($days - 1) . " days"));
    $clickSeries = $pdo->prepare(
        "SELECT DATE(e.created_at) d, COUNT(*) c FROM influencer_link_events e
         JOIN influencer_links il ON il.id = e.influencer_link_id
         WHERE il.influencer_id = ? AND e.event_type = 'click' AND e.created_at >= ? GROUP BY DATE(e.created_at)"
    );
    $clickSeries->execute([$infId, $seriesStart]);
    $clickMap = array_column($clickSeries->fetchAll(), 'c', 'd');

    $enqSeries = $pdo->prepare(
        "SELECT DATE(e.created_at) d, COUNT(*) c FROM influencer_link_events e
         JOIN influencer_links il ON il.id = e.influencer_link_id
         WHERE il.influencer_id = ? AND e.event_type = 'enquiry' AND e.created_at >= ? GROUP BY DATE(e.created_at)"
    );
    $enqSeries->execute([$infId, $seriesStart]);
    $enqMap = array_column($enqSeries->fetchAll(), 'c', 'd');

    for ($i = 0; $i < $days; $i++) {
        $d = date('Y-m-d', strtotime($seriesStart . " +{$i} days"));
        $labels[] = date('M j', strtotime($d));
        $clickSeriesArr[] = (int)($clickMap[$d] ?? 0);
        $enqSeriesArr[] = (int)($enqMap[$d] ?? 0);
    }

    $stmt = $pdo->prepare(
        "SELECT e.event_type, e.created_at, il.ref_code, p.title AS property_title
         FROM influencer_link_events e
         JOIN influencer_links il ON il.id = e.influencer_link_id
         LEFT JOIN properties p ON p.id = il.property_id
         WHERE il.influencer_id = ? ORDER BY e.created_at DESC LIMIT 6"
    );
    $stmt->execute([$infId]);
    foreach ($stmt->fetchAll() as $e) {
        $target = $e['property_title'] ?: 'a general link';
        $activities[] = [
            'icon' => $e['event_type'] === 'click' ? 'bi-cursor' : 'bi-chat-dots',
            'color' => $e['event_type'] === 'click' ? '' : 'primary',
            'text' => ($e['event_type'] === 'click' ? 'Click' : 'Enquiry') . ' on ' . $target . ' (' . $e['ref_code'] . ')',
            'time' => $e['created_at'],
        ];
    }
}

$propStmt = $pdo->query("SELECT id, title, slug FROM properties WHERE status = 'published' AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 100");
$publishedProperties = $propStmt->fetchAll();

$pageTitle = 'Influencer Dashboard';
$adminActive = 'dashboard-influencer.php';
$allowedRoles = ['influencer'];
$navItems = [
    ['dashboard-influencer.php', 'bi-speedometer2', 'Dashboard'],
    ['messages.php', 'bi-chat-dots', 'Messages'],
];
include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1"><?= e($user['full_name']) ?></h1>
<p class="text-ex-muted small mb-4">Track your referral links and their performance.</p>

<?php if (!$influencer): ?>
  <div class="alert alert-warning">Your influencer profile is not set up yet. Please contact support.</div>
<?php else: ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-link-45deg"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format(count($links)) ?></div>
        <div class="admin-stat-label">Referral Links</div>
        <div class="admin-stat-change <?= pctChangeInf($linksThisMonth, $linksLastMonth) >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= pctChangeInf($linksThisMonth, $linksLastMonth) >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs(pctChangeInf($linksThisMonth, $linksLastMonth)) ?>%
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-cursor"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format((int)$totalClicks) ?></div>
        <div class="admin-stat-label">Total Clicks</div>
        <div class="admin-stat-change <?= pctChangeInf($clicksThisMonth, $clicksLastMonth) >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= pctChangeInf($clicksThisMonth, $clicksLastMonth) >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs(pctChangeInf($clicksThisMonth, $clicksLastMonth)) ?>%
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-chat-square-text"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format((int)$totalEnquiries) ?></div>
        <div class="admin-stat-label">Enquiries Generated</div>
        <div class="admin-stat-change <?= pctChangeInf($enqThisMonth, $enqLastMonth) >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= pctChangeInf($enqThisMonth, $enqLastMonth) >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs(pctChangeInf($enqThisMonth, $enqLastMonth)) ?>%
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-graph-up-arrow"></i></div>
      <div>
        <div class="admin-stat-value"><?= $conversionRate ?>%</div>
        <div class="admin-stat-label">Conversion Rate</div>
      </div>
    </div>
  </div>
</div>

<div class="alert alert-info small">Earnings and payout tracking are not available yet — this feature is coming in a later phase.</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="admin-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Clicks & Enquiries Trend</h6>
      </div>
      <canvas id="overviewChart" height="110"></canvas>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="admin-card p-3 h-100">
      <h6 class="fw-bold mb-2">Links by Type</h6>
      <div class="d-flex justify-content-center">
        <canvas id="statusDonut" width="170" height="170" style="max-width:170px;max-height:170px;"></canvas>
      </div>
      <div class="mt-2">
        <?php foreach ($statusItems as $item): ?>
        <div class="admin-donut-legend">
          <span><span class="admin-donut-dot" style="background:<?= e($item['color']) ?>"></span><?= e($item['label']) ?></span>
          <span class="text-ex-muted"><?= number_format($item['count']) ?> (<?= $item['pct'] ?>%)</span>
        </div>
        <?php endforeach; ?>
        <?php if (empty($statusItems)): ?>
          <p class="small text-ex-muted mb-0">No links yet.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="admin-card p-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">My Referral Links</h6>
      </div>
      <?php if (empty($links)): ?>
        <p class="text-ex-muted mb-0 py-3">You haven't created any referral links yet.</p>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table admin-table mb-0">
          <thead><tr><th>Property</th><th>Ref Code</th><th>Target URL</th><th>Clicks</th><th>Enquiries</th><th>Created</th></tr></thead>
          <tbody>
          <?php foreach ($links as $l): ?>
            <tr>
              <td><?= $l['property_title'] ? e($l['property_title']) : '<span class="text-ex-muted">General</span>' ?></td>
              <td><code><?= e($l['ref_code']) ?></code></td>
              <td class="text-truncate" style="max-width:200px;"><?= e($l['target_url']) ?></td>
              <td><?= (int)$l['clicks'] ?></td>
              <td><?= (int)$l['enquiries'] ?></td>
              <td class="small"><?= e(date('M j, Y', strtotime($l['created_at']))) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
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
  </div>
</div>

<div class="admin-card p-3 mb-3">
  <h6 class="fw-bold mb-3">Create Referral Link</h6>
  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger small">
      <ul class="mb-0"><?php foreach ($errors as $fieldErrors): foreach ((array)$fieldErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; endforeach; ?></ul>
    </div>
  <?php endif; ?>
  <form method="post" action="<?= url('dashboard-influencer.php') ?>" class="row g-3">
    <?= Security::csrfField() ?>
    <input type="hidden" name="create_link" value="1">
    <div class="col-md-5">
      <label class="form-label small fw-semibold">Property (optional)</label>
      <select name="property_id" class="form-select">
        <option value="">General link</option>
        <?php foreach ($publishedProperties as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= e($p['title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-5">
      <label class="form-label small fw-semibold">Target URL</label>
      <input type="text" name="target_url" class="form-control" placeholder="https://estatexchange.test/property.php?slug=..." required>
    </div>
    <div class="col-md-2 d-flex align-items-end">
      <button type="submit" class="btn btn-ex-green w-100">Create</button>
    </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
const overviewCtx = document.getElementById('overviewChart');
new Chart(overviewCtx, {
  type: 'line',
  data: {
    labels: <?= json_encode($labels) ?>,
    datasets: [
      { label: 'Clicks', data: <?= json_encode($clickSeriesArr) ?>, borderColor: '#12805C', backgroundColor: 'rgba(18,128,92,.1)', tension: .35, fill: true, pointRadius: 0 },
      { label: 'Enquiries', data: <?= json_encode($enqSeriesArr) ?>, borderColor: '#1e88e5', backgroundColor: 'rgba(30,136,229,.05)', tension: .35, fill: true, pointRadius: 0 },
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
    labels: <?= json_encode(array_column($statusItems, 'label')) ?>,
    datasets: [{
      data: <?= json_encode(array_column($statusItems, 'count')) ?>,
      backgroundColor: <?= json_encode(array_column($statusItems, 'color')) ?>,
      borderWidth: 0,
    }]
  },
  options: {
    cutout: '68%',
    plugins: { legend: { display: false } }
  }
});
</script>

<?php endif; ?>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
