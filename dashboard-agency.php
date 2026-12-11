<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/Lead.php';
require_once __DIR__ . '/models/Inspection.php';
require_once __DIR__ . '/models/Subscription.php';

Auth::requireRole(['agency_owner', 'agency_manager']);

$user   = Auth::user();
$userId = (int)$user['id'];
Subscription::ensureFreePlan($userId);

$pdo = Database::connection();

/* ---------- Agency lookup ---------- */
$agencyStmt = $pdo->prepare('SELECT * FROM agencies WHERE owner_user_id = ? LIMIT 1');
$agencyStmt->execute([$userId]);
$agency = $agencyStmt->fetch() ?: null;

if (!$agency && Auth::role() === 'agency_manager') {
  $memberStmt = $pdo->prepare('SELECT a.* FROM agencies a JOIN agency_members am ON am.agency_id = a.id WHERE am.user_id = ? LIMIT 1');
  $memberStmt->execute([$userId]);
  $agency = $memberStmt->fetch() ?: null;
}

/* ---------- Create agency ---------- */
$errors = [];
if (!$agency && Auth::role() === 'agency_owner' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_agency'])) {
  $v = Validator::make($_POST)->required('name')->max('name', 150);
  if ($v->fails()) {
    $errors = $v->errors();
  } else {
    $name = trim((string)$_POST['name']);
    $slug = slugify($name) . '-' . bin2hex(random_bytes(3));
    $stmt = $pdo->prepare('INSERT INTO agencies (owner_user_id, name, slug, office_address, description) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $name, $slug, trim((string)($_POST['office_address'] ?? '')) ?: null, trim((string)($_POST['description'] ?? '')) ?: null]);
    $agencyId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO agency_members (agency_id, user_id, member_role) VALUES (?, ?, "manager")')->execute([$agencyId, $userId]);
    redirect('dashboard-agency.php');
  }
}

$pageTitle    = 'Agency Dashboard';
$adminActive  = 'dashboard-agency.php';
$allowedRoles = ['agency_owner', 'agency_manager'];

$navItems = [
  ['dashboard-agency.php', 'bi-speedometer2', 'Dashboard'],
  ['property-agency-form.php', 'bi-plus-circle', 'Add Property'],
  ['inspections.php', 'bi-calendar-check', 'Inspections'],
  ['home-ads.php', 'bi-megaphone', 'Homepage Ads'],
  ['listing-ads.php', 'bi-badge-ad', 'Listing Page Ads'],
  ['billing.php', 'bi-coin', 'Billing & Points'],
  ['messages.php', 'bi-chat-dots', 'Messages'],
  ['settings.php', 'bi-gear', 'Settings'],
];

include __DIR__ . '/includes/admin-header.php';
require_once 'toaster.php';

if (!$agency): ?>

  <div class="admin-card p-4 mx-auto" style="max-width:560px">
    <h5 class="fw-bold mb-2">Set up your agency</h5>
    <p class="text-ex-muted small">Create your agency to manage your team, listings, leads and inspections in one place.</p>
    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger small">
        <ul class="mb-0"><?php foreach ($errors as $fieldErrors): foreach ((array)$fieldErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; endforeach; ?></ul>
      </div>
    <?php endif; ?>
    <form method="post" action="<?= url('dashboard-agency.php') ?>">
      <?= Security::csrfField() ?>
      <input type="hidden" name="create_agency" value="1">
      <div class="mb-3"><label class="form-label small fw-semibold">Agency name</label><input type="text" name="name" class="form-control" required></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Office address</label><input type="text" name="office_address" class="form-control"></div>
      <div class="mb-3"><label class="form-label small fw-semibold">Description</label><textarea name="description" class="form-control" rows="3"></textarea></div>
      <button type="submit" class="btn btn-ex-green">Create agency</button>
    </form>
  </div>

<?php else:

  /* ---------- Team, listings, leads, inspections ---------- */
  $membersStmt = $pdo->prepare('SELECT u.id, u.full_name, u.email, am.member_role, am.joined_at FROM agency_members am JOIN users u ON u.id = am.user_id WHERE am.agency_id = ? ORDER BY am.joined_at');
  $membersStmt->execute([$agency['id']]);
  $members   = $membersStmt->fetchAll();
  $memberIds = array_map('intval', array_column($members, 'id'));
  if (!in_array($userId, $memberIds, true)) $memberIds[] = $userId;
  $memberNames = array_column($members, 'full_name', 'id');

  $properties  = Property::forOwners($memberIds);
  $leads       = Lead::forAgencyAgents($memberIds);
  $inspections = Inspection::forAgents($memberIds);

  $boostRemaining     = Property::boostableRemaining($userId);
  $published          = count(array_filter($properties, fn($p) => $p['status'] === 'published'));
  $pendingInspections = count(array_filter($inspections, fn($i) => $i['status'] === 'requested'));

  /* ---------- Month-over-month stats (whole team) ---------- */
  $in = implode(',', array_fill(0, count($memberIds), '?'));
  $monthStart     = date('Y-m-01 00:00:00');
  $nextMonthStart = date('Y-m-01 00:00:00', strtotime('+1 month'));
  $prevMonthStart = date('Y-m-01 00:00:00', strtotime('-1 month'));

  function pctChange(int $current, int $previous): float
  {
    if ($previous <= 0) return $current > 0 ? 100.0 : 0.0;
    return round((($current - $previous) / $previous) * 100, 1);
  }

  function countBetween(PDO $pdo, string $sql, array $ids, string $from, string $to): int
  {
    $st = $pdo->prepare($sql);
    $st->execute(array_merge($ids, [$from, $to]));
    return (int)$st->fetchColumn();
  }

  $sqlProps = "SELECT COUNT(*) FROM properties WHERE owner_user_id IN ($in) AND deleted_at IS NULL AND created_at >= ? AND created_at < ?";
  $sqlPub   = "SELECT COUNT(*) FROM properties WHERE owner_user_id IN ($in) AND status = 'published' AND deleted_at IS NULL AND updated_at >= ? AND updated_at < ?";
  $sqlLeads = "SELECT COUNT(*) FROM leads WHERE agent_user_id IN ($in) AND created_at >= ? AND created_at < ?";
  $sqlInsp  = "SELECT COUNT(*) FROM inspections WHERE agent_user_id IN ($in) AND created_at >= ? AND created_at < ?";

  $stats = [
    ['Total Listings', count($properties), 'bi-buildings', pctChange(countBetween($pdo, $sqlProps, $memberIds, $monthStart, $nextMonthStart), countBetween($pdo, $sqlProps, $memberIds, $prevMonthStart, $monthStart))],
    ['Published', $published, 'bi-check-circle', pctChange(countBetween($pdo, $sqlPub, $memberIds, $monthStart, $nextMonthStart), countBetween($pdo, $sqlPub, $memberIds, $prevMonthStart, $monthStart))],
    ['Leads Received', count($leads), 'bi-chat-square-text', pctChange(countBetween($pdo, $sqlLeads, $memberIds, $monthStart, $nextMonthStart), countBetween($pdo, $sqlLeads, $memberIds, $prevMonthStart, $monthStart))],
    ['Pending Inspections', $pendingInspections, 'bi-calendar-check', pctChange(countBetween($pdo, $sqlInsp, $memberIds, $monthStart, $nextMonthStart), countBetween($pdo, $sqlInsp, $memberIds, $prevMonthStart, $monthStart))],
  ];

  /* ---------- Status breakdown ---------- */
  $statusColors = [
    'published' => '#12805C', 'verified' => '#1e88e5', 'pending_review' => '#42a5f5', 'draft' => '#f5b942',
    'reserved' => '#8e24aa', 'sold' => '#0e1b2c', 'rented' => '#00897b', 'rejected' => '#e53935',
    'closed' => '#495057', 'archived' => '#6b7785',
  ];
  $statusCounts = [];
  foreach ($properties as $p) $statusCounts[$p['status']] = ($statusCounts[$p['status']] ?? 0) + 1;
  $totalProps  = count($properties);
  $statusItems = [];
  foreach ($statusCounts as $status => $cnt) {
    $statusItems[] = [
      'label' => ucwords(str_replace('_', ' ', $status)),
      'count' => $cnt,
      'pct'   => $totalProps > 0 ? round(($cnt / $totalProps) * 100, 1) : 0,
      'color' => $statusColors[$status] ?? '#adb5bd',
    ];
  }
  usort($statusItems, fn($a, $b) => $b['count'] <=> $a['count']);

  /* ---------- 31-day trend ---------- */
  $days = 31;
  $seriesStart = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
  $ps = $pdo->prepare("SELECT DATE(created_at) d, COUNT(*) c FROM properties WHERE owner_user_id IN ($in) AND deleted_at IS NULL AND created_at >= ? GROUP BY DATE(created_at)");
  $ps->execute(array_merge($memberIds, [$seriesStart]));
  $propMap = array_column($ps->fetchAll(), 'c', 'd');
  $ls = $pdo->prepare("SELECT DATE(created_at) d, COUNT(*) c FROM leads WHERE agent_user_id IN ($in) AND created_at >= ? GROUP BY DATE(created_at)");
  $ls->execute(array_merge($memberIds, [$seriesStart]));
  $leadMap = array_column($ls->fetchAll(), 'c', 'd');
  $labels = $propSeriesArr = $leadSeriesArr = [];
  for ($i = 0; $i < $days; $i++) {
    $d = date('Y-m-d', strtotime($seriesStart . " +{$i} days"));
    $labels[]         = date('M j', strtotime($d));
    $propSeriesArr[]  = (int)($propMap[$d] ?? 0);
    $leadSeriesArr[]  = (int)($leadMap[$d] ?? 0);
  }

  /* ---------- Per-member performance ---------- */
  $perMember = [];
  foreach ($members as $m) $perMember[(int)$m['id']] = ['listings' => 0, 'leads' => 0];
  foreach ($properties as $p) { $o = (int)($p['owner_user_id'] ?? 0); if (isset($perMember[$o])) $perMember[$o]['listings']++; }
  foreach ($leads as $l)      { $o = (int)($l['agent_user_id'] ?? 0); if (isset($perMember[$o])) $perMember[$o]['leads']++; }

  /* ---------- Activity feed ---------- */
  $activities = [];
  foreach (array_slice($leads, 0, 5) as $l) {
    $activities[] = ['icon' => 'bi-chat-dots', 'color' => 'success', 'text' => 'New lead on "' . $l['property_title'] . '"', 'time' => $l['created_at']];
  }
  foreach (array_slice($inspections, 0, 5) as $i) {
    $activities[] = ['icon' => 'bi-calendar-check', 'color' => 'primary', 'text' => 'Inspection ' . $i['status'] . ' for "' . $i['property_title'] . '"', 'time' => $i['created_at']];
  }
  usort($activities, fn($a, $b) => strtotime($b['time']) <=> strtotime($a['time']));
  $activities = array_slice($activities, 0, 6);
?>

  <style>
    .ag-hero { background: linear-gradient(120deg, #0e1b2c 0%, #12805C 130%); color: #fff; border-radius: 14px; padding: 1.4rem 1.6rem; }
    .ag-hero .ag-sub { color: rgba(255, 255, 255, .72); font-size: .85rem; }
    .ag-hero .btn-light { font-weight: 600; font-size: .85rem; }
    .ag-avatar { width: 34px; height: 34px; border-radius: 50%; background: #e7f4ee; color: #12805C; font-weight: 700; font-size: .8rem; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .ag-pill { font-size: .72rem; padding: .25rem .6rem; border-radius: 999px; background: #eef2f6; color: #0e1b2c; font-weight: 600; }
    .ag-table-actions a, .ag-table-actions button { font-size: 1rem; }
  </style>

  <!-- Hero -->
  <div class="ag-hero mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h1 class="h4 fw-bold mb-1"><?= e($agency['name']) ?></h1>
      <div class="ag-sub">Welcome back, <?= e($user['full_name']) ?>. Here's how your team's listings are performing.</div>
    </div>
    <div class="d-flex gap-2 align-items-center">
      <span class="ag-pill"><i class="bi bi-people"></i> <?= count($members) ?> team member<?= count($members) === 1 ? '' : 's' ?></span>
      <a href="<?= url('property-agency-form.php') ?>" class="btn btn-light btn-sm"><i class="bi bi-plus-circle"></i> Add Property</a>
    </div>
  </div>

  <!-- Stat cards -->
  <div class="row g-3 mb-3">
    <?php foreach ($stats as [$label, $value, $icon, $chg]): ?>
      <div class="col-6 col-lg-3">
        <div class="admin-card admin-stat-card">
          <div class="admin-stat-icon"><i class="bi <?= $icon ?>"></i></div>
          <div>
            <div class="admin-stat-value"><?= number_format($value) ?></div>
            <div class="admin-stat-label"><?= e($label) ?></div>
            <div class="admin-stat-change <?= $chg >= 0 ? 'up' : 'down' ?>">
              <i class="bi bi-arrow-<?= $chg >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs($chg) ?>% <span class="text-ex-muted">vs last month</span>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Charts -->
  <div class="row g-3 mb-3">
    <div class="col-lg-8">
      <div class="admin-card p-3 h-100">
        <h6 class="fw-bold mb-2">Listings & Leads Trend</h6>
        <canvas id="overviewChart" height="110"></canvas>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="admin-card p-3 h-100">
        <h6 class="fw-bold mb-2">Listings by Status</h6>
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
          <?php if (empty($statusItems)): ?><p class="small text-ex-muted mb-0">No listings yet.</p><?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Listings + Activity -->
  <div class="row g-3 mb-3">
    <div class="col-lg-8">
      <div class="admin-card p-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h6 class="fw-bold mb-0">Agency Listings</h6>
          <a href="<?= url('property-agency-form.php') ?>" class="small fw-semibold text-decoration-none"><i class="bi bi-plus-circle"></i> Add Property</a>
        </div>
        <?php if (empty($properties)): ?>
          <p class="text-ex-muted mb-0 py-3">Your agency hasn't listed any properties yet.</p>
        <?php else: ?>
          <div class="table-responsive" style="max-height:420px; overflow-y:auto;">
            <table class="table admin-table align-middle mb-2">
              <thead>
                <tr><th>Property</th><th>Agent</th><th>Price</th><th>Status</th><th>Views</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($properties as $p): ?>
                  <?php
                  $isBoosted = !empty($p['boosted_until']) && strtotime($p['boosted_until']) > time();
                  $canClose  = in_array($p['status'], ['published', 'verified', 'reserved'], true);
                  $canBoost  = in_array($p['status'], ['published', 'verified'], true) && !$isBoosted;
                  $ownerName = $memberNames[(int)($p['owner_user_id'] ?? 0)] ?? '—';
                  ?>
                  <tr>
                    <td>
                      <span class="fw-semibold"><?= e($p['title']) ?></span>
                      <?php if ($isBoosted): ?>
                        <span class="badge bg-info text-dark" title="Until <?= e(date('M j, Y', strtotime($p['boosted_until']))) ?>">Boosted</span>
                      <?php endif; ?>
                      <?php if (!empty($p['type_name'])): ?><div class="small text-ex-muted"><?= e($p['type_name']) ?></div><?php endif; ?>
                    </td>
                    <td class="small"><?= e($ownerName) ?></td>
                    <td>&#8358;<?= number_format((float)$p['price']) ?></td>
                    <td>
                      <span class="badge <?= match ($p['status']) {
                                            'published'      => 'bg-success-subtle text-success',
                                            'pending_review' => 'bg-warning text-light',
                                            'closed'         => 'bg-dark-subtle text-dark',
                                            default          => 'bg-secondary-subtle text-secondary',
                                          } ?>"><?= e(ucwords(str_replace('_', ' ', $p['status']))) ?></span>
                    </td>
                    <td><?= (int)$p['views_count'] ?></td>
                    <td class="text-nowrap ag-table-actions">
                      <a href="<?= url('property-agency-form.php?id=' . (int)$p['id']) ?>" class="text-ex-muted" title="Edit"><i class="bi bi-pencil"></i></a>

                      <?php if (!empty($p['slug'])): ?>
                        <button type="button" class="btn btn-link btn-sm p-0 ms-2 text-ex-muted js-copy-link"
                          data-link="<?= e(url('property?slug=' . urlencode($p['slug']))) ?>" title="Copy listing link">
                          <i class="bi bi-clipboard"></i>
                        </button>
                      <?php endif; ?>

                      <?php if ($canBoost): ?>
                        <form method="post" action="<?= url('property-promote.php') ?>" class="d-inline">
                          <?= Security::csrfField() ?>
                          <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                          <input type="hidden" name="action" value="boost">
                          <button type="submit" class="btn btn-link btn-sm p-0 ms-2 text-info" title="<?= empty($p['boosted_until']) ? 'Boost (10 pts)' : 'Reboost (10 pts)' ?>"><i class="bi bi-rocket-takeoff"></i></button>
                        </form>
                      <?php endif; ?>

                      <?php if ($canClose): ?>
                        <form method="post" action="<?= url('property-close.php') ?>" class="d-inline"
                          onsubmit="return confirm('Mark this listing as closed? It will no longer appear in public search.');">
                          <?= Security::csrfField() ?>
                          <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                          <button type="submit" class="btn btn-link btn-sm p-0 ms-2 text-secondary" title="Mark as Closed"><i class="bi bi-check2-circle"></i></button>
                        </form>
                      <?php endif; ?>

                      <form method="post" action="<?= url('property-delete.php') ?>" class="d-inline" onsubmit="return confirm('Delete this listing?');">
                        <?= Security::csrfField() ?>
                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                        <button type="submit" class="btn btn-link btn-sm p-0 ms-2 text-danger" title="Delete"><i class="bi bi-trash"></i></button>
                      </form>

                      <a href="<?= url('property-images-zip.php?id=' . (int)$p['id']) ?>" class="text-ex-muted ms-2" title="Download Images"><i class="bi bi-download"></i></a>
                    </td>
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
        <h6 class="fw-bold mb-2">Recent Activities</h6>
        <?php foreach ($activities as $a): ?>
          <div class="admin-activity-item">
            <div class="admin-activity-icon <?= $a['color'] === 'primary' ? 'primary' : '' ?>"><i class="bi <?= $a['icon'] ?>"></i></div>
            <div>
              <div class="small"><?= e($a['text']) ?></div>
              <div class="text-ex-muted" style="font-size:.72rem;"><?= e(time_ago($a['time'])) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (empty($activities)): ?><p class="small text-ex-muted mb-0">No recent activity yet.</p><?php endif; ?>
      </div>

      <div class="admin-card p-3">
        <h6 class="fw-bold mb-1">Boost your listings</h6>
        <p class="small text-ex-muted mb-2">Boosting a published listing costs 10 points and puts it in front of more buyers.</p>
        <a href="<?= url('billing.php') ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-coin"></i> Buy points</a>
      </div>
    </div>
  </div>

  <!-- Quick actions -->
  <div class="admin-card p-3 mb-3">
    <h6 class="fw-bold mb-3">Quick Actions</h6>
    <div class="row g-2">
      <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('property-agency-form.php') ?>" class="admin-quick-action"><i class="bi bi-house-add"></i> Add Property</a></div>
      <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('billing.php') ?>" class="admin-quick-action"><i class="bi bi-coin"></i> Buy Points</a></div>
      <div class="col-4 col-md-3 col-lg-2"><a href="<?= url('messages.php') ?>" class="admin-quick-action"><i class="bi bi-chat-left-text"></i> Messages</a></div>
      <div class="col-4 col-md-3 col-lg-2"><a href="#team" class="admin-quick-action"><i class="bi bi-people-fill"></i> Team</a></div>
      <div class="col-4 col-md-3 col-lg-2"><a href="#inspections" class="admin-quick-action"><i class="bi bi-calendar-check"></i> Inspections</a></div>
      <div class="col-4 col-md-3 col-lg-2"><a href="#leads" class="admin-quick-action"><i class="bi bi-people"></i> View Leads</a></div>
    </div>
  </div>

  <!-- Team (agency-only) -->
  <div class="admin-card p-3 mb-3" id="team">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h6 class="fw-bold mb-0">Team Performance</h6>
      <a href="<?= url('property?agency=' . urlencode($agency['slug'] ?? '')) ?>" class="small fw-semibold text-decoration-none"><i class="bi bi-box-arrow-up-right"></i> View agency page</a>
    </div>
    <?php if (empty($members)): ?>
      <p class="text-ex-muted mb-0">No team members yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table admin-table align-middle mb-0">
          <thead><tr><th>Member</th><th>Role</th><th>Listings</th><th>Leads</th><th>Joined</th></tr></thead>
          <tbody>
            <?php foreach ($members as $m):
              $initials = strtoupper(mb_substr((string)$m['full_name'], 0, 1) . (mb_substr((string)(explode(' ', trim((string)$m['full_name']))[1] ?? ''), 0, 1)));
              $mid = (int)$m['id'];
            ?>
              <tr>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <span class="ag-avatar"><?= e($initials) ?></span>
                    <div><div class="fw-semibold"><?= e($m['full_name']) ?><?= $mid === $userId ? ' <span class="small text-ex-muted">(you)</span>' : '' ?></div><div class="small text-ex-muted"><?= e($m['email']) ?></div></div>
                  </div>
                </td>
                <td><span class="ag-pill"><?= e(ucfirst($m['member_role'])) ?></span></td>
                <td><?= (int)($perMember[$mid]['listings'] ?? 0) ?></td>
                <td><?= (int)($perMember[$mid]['leads'] ?? 0) ?></td>
                <td class="small"><?= e(date('M j, Y', strtotime((string)$m['joined_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Inspections -->
  <div class="admin-card p-3 mb-3" id="inspections">
    <h6 class="fw-bold mb-3">Recent Inspections</h6>
    <?php if (empty($inspections)): ?>
      <p class="text-ex-muted mb-0">No inspection requests yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table admin-table align-middle mb-0">
          <thead><tr><th>Property</th><th>Requester</th><th>Agent</th><th>Date/Time</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($inspections as $i): $mine = (int)$i['agent_user_id'] === $userId; ?>
              <tr>
                <td><a href="<?= url('property.php?slug=' . urlencode($i['property_slug'])) ?>"><?= e($i['property_title']) ?></a></td>
                <td><?= e($i['guest_name'] ?? 'Registered user') ?><br><span class="small text-ex-muted"><?= e($i['guest_phone'] ?? '') ?></span></td>
                <td class="small"><?= e($memberNames[(int)$i['agent_user_id']] ?? '—') ?></td>
                <td class="small"><?= e(date('M j, Y', strtotime($i['scheduled_date']))) ?> at <?= e(date('g:i A', strtotime($i['scheduled_time']))) ?></td>
                <td><span class="badge bg-<?= $i['status'] === 'accepted' ? 'success' : ($i['status'] === 'requested' ? 'warning text-dark' : ($i['status'] === 'rejected' || $i['status'] === 'cancelled' ? 'secondary' : 'info')) ?>"><?= e(ucwords(str_replace('_', ' ', $i['status']))) ?></span></td>
                <td class="text-nowrap">
                  <?php if ($mine && $i['status'] === 'requested'): ?>
                    <form method="post" action="<?= url('inspection-action.php') ?>" class="d-inline">
                      <?= Security::csrfField() ?>
                      <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                      <input type="hidden" name="action" value="accepted">
                      <button type="submit" class="btn btn-sm btn-outline-success">Accept</button>
                    </form>
                    <form method="post" action="<?= url('inspection-action.php') ?>" class="d-inline">
                      <?= Security::csrfField() ?>
                      <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                      <input type="hidden" name="action" value="rejected">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                    </form>
                  <?php elseif ($mine && $i['status'] === 'accepted'): ?>
                    <form method="post" action="<?= url('inspection-action.php') ?>" class="d-inline">
                      <?= Security::csrfField() ?>
                      <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                      <input type="hidden" name="action" value="completed">
                      <button type="submit" class="btn btn-sm btn-outline-dark">Mark Completed</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Leads -->
  <div class="admin-card p-3 mb-3" id="leads">
    <h6 class="fw-bold mb-3">Recent Leads</h6>
    <?php if (empty($leads)): ?>
      <p class="text-ex-muted mb-0">No leads yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table admin-table align-middle mb-0">
          <thead><tr><th>Property</th><th>From</th><th>Message</th><th>Agent</th><th>Status</th><th>Date</th></tr></thead>
          <tbody>
            <?php foreach ($leads as $l): ?>
              <tr>
                <td><a href="<?= url('property.php?slug=' . urlencode($l['property_slug'])) ?>"><?= e($l['property_title']) ?></a></td>
                <td><?= e($l['guest_name'] ?? 'Registered user') ?><br><span class="small text-ex-muted"><?= e($l['guest_phone'] ?? '') ?></span></td>
                <td class="small text-ex-muted"><?= e(mb_strimwidth((string)($l['message'] ?? ''), 0, 50, '...')) ?></td>
                <td class="small"><?= e($memberNames[(int)($l['agent_user_id'] ?? 0)] ?? '—') ?></td>
                <td><span class="badge bg-info text-dark"><?= e(ucfirst($l['status'])) ?></span></td>
                <td class="small"><?= e(date('M j, Y', strtotime((string)$l['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <script>
    new Chart(document.getElementById('overviewChart'), {
      type: 'line',
      data: {
        labels: <?= json_encode($labels) ?>,
        datasets: [{
            label: 'Listings',
            data: <?= json_encode($propSeriesArr) ?>,
            borderColor: '#12805C',
            backgroundColor: 'rgba(18,128,92,.1)',
            tension: .35,
            fill: true,
            pointRadius: 0
          },
          {
            label: 'Leads',
            data: <?= json_encode($leadSeriesArr) ?>,
            borderColor: '#1e88e5',
            backgroundColor: 'rgba(30,136,229,.05)',
            tension: .35,
            fill: true,
            pointRadius: 0
          }
        ]
      },
      options: {
        responsive: true,
        plugins: { legend: { position: 'top', labels: { boxWidth: 10, font: { size: 11 } } } },
        scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: '#eee' } } }
      }
    });

    new Chart(document.getElementById('statusDonut'), {
      type: 'doughnut',
      data: {
        labels: <?= json_encode(array_column($statusItems, 'label')) ?>,
        datasets: [{
          data: <?= json_encode(array_column($statusItems, 'count')) ?>,
          backgroundColor: <?= json_encode(array_column($statusItems, 'color')) ?>,
          borderWidth: 0
        }]
      },
      options: { cutout: '68%', plugins: { legend: { display: false } } }
    });

    document.querySelectorAll('.js-copy-link').forEach(btn => {
      btn.addEventListener('click', async () => {
        const link = new URL(btn.dataset.link, window.location.origin).href;
        const icon = btn.querySelector('i');
        try {
          if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(link);
          } else {
            const ta = document.createElement('textarea');
            ta.value = link;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
          }
          icon.className = 'bi bi-clipboard-check text-success';
          btn.title = 'Copied!';
        } catch (e) {
          icon.className = 'bi bi-clipboard-x text-danger';
          btn.title = 'Copy failed';
        }
        setTimeout(() => {
          icon.className = 'bi bi-clipboard';
          btn.title = 'Copy listing link';
        }, 1500);
      });
    });
  </script>

<?php endif; ?>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>