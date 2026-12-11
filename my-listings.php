<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/Subscription.php';

Auth::requireRole(['agent', 'agency_owner']);

$user = Auth::user();
$userId = (int)$user['id'];
Subscription::ensureFreePlan($userId);

$pdo = Database::connection();
$boostRemaining = Property::boostableRemaining($userId);

/* ---------- Stat cards (always across ALL of this user's listings, ignoring filters) ---------- */
if (!function_exists('pctChange')) {
  function pctChange(int $current, int $previous): float
  {
    if ($previous <= 0) return $current > 0 ? 100.0 : 0.0;
    return round((($current - $previous) / $previous) * 100, 1);
  }
}
$monthStart     = date('Y-m-01 00:00:00');
$nextMonthStart = date('Y-m-01 00:00:00', strtotime('+1 month'));
$prevMonthStart = date('Y-m-01 00:00:00', strtotime('-1 month'));

$st = $pdo->prepare("SELECT COUNT(*) AS total,
                            COALESCE(SUM(status = 'published'), 0) AS published,
                            COALESCE(SUM(status = 'scheduled'), 0) AS scheduled,
                            COALESCE(SUM(views_count), 0) AS views
                     FROM properties WHERE owner_user_id = ? AND deleted_at IS NULL");
$st->execute([$userId]);
$totals = $st->fetch() ?: [];
$statTotal     = (int)($totals['total'] ?? 0);
$statPublished = (int)($totals['published'] ?? 0);
$statScheduled = (int)($totals['scheduled'] ?? 0);
$statViews     = (int)($totals['views'] ?? 0);

// Month-over-month (same definitions as the dashboard)
$st = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE owner_user_id = ? AND deleted_at IS NULL AND created_at >= ? AND created_at < ?");
$st->execute([$userId, $monthStart, $nextMonthStart]);
$addedThisMonth = (int)$st->fetchColumn();
$st->execute([$userId, $prevMonthStart, $monthStart]);
$addedLastMonth = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE owner_user_id = ? AND status = 'published' AND deleted_at IS NULL AND updated_at >= ? AND updated_at < ?");
$st->execute([$userId, $monthStart, $nextMonthStart]);
$pubThisMonth = (int)$st->fetchColumn();
$st->execute([$userId, $prevMonthStart, $monthStart]);
$pubLastMonth = (int)$st->fetchColumn();

$totalChange = pctChange($addedThisMonth, $addedLastMonth);
$pubChange   = pctChange($pubThisMonth, $pubLastMonth);

/* ---------- Request params (whitelisted) ---------- */
$perPage = 15;
$purposes = [
  'sale'     => 'Sale',
  'rent'     => 'Rent',
  'lease'    => 'Lease',
  'shortlet' => 'Shortlet',
];
$sortable = [
  'title'   => 'p.title',
  'price'   => 'p.price',
  'status'  => 'p.status',
  'views'   => 'p.views_count',
  'created' => 'p.created_at',
];

$q       = trim((string)($_GET['q'] ?? ''));
$purpose = (string)($_GET['purpose'] ?? '');
if (!isset($purposes[$purpose])) $purpose = '';

$sort = (string)($_GET['sort'] ?? 'created');
if (!isset($sortable[$sort])) $sort = 'created';
$dir  = strtolower((string)($_GET['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
$page = max(1, (int)($_GET['page'] ?? 1));

/* ---------- Query ---------- */
$where  = ['p.owner_user_id = ?', 'p.deleted_at IS NULL'];
$params = [$userId];

if ($q !== '') {
  $like = '%' . addcslashes($q, '%_\\') . '%';
  $where[] = '(p.title LIKE ? OR p.address_line LIKE ?)';
  array_push($params, $like, $like);
}
if ($purpose !== '') {
  $where[] = 'p.listing_purpose = ?';
  $params[] = $purpose;
}
$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM properties p WHERE $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$orderSql = $sortable[$sort] . ' ' . strtoupper($dir) . ', p.id DESC';

$sql = "SELECT p.id, p.title, p.slug, p.price, p.price_period, p.listing_purpose, p.status,
               p.views_count, p.boosted_until, p.address_line, p.other_area, p.created_at,
               pt.name AS type_name, a.name AS area_name, l.name AS lga_name, s.name AS state_name
        FROM properties p
        LEFT JOIN property_types pt ON pt.id = p.property_type_id
        LEFT JOIN areas a ON a.id = p.area_id
        LEFT JOIN lgas l ON l.id = p.lga_id
        LEFT JOIN states s ON s.id = p.state_id
        WHERE $whereSql
        ORDER BY $orderSql
        LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

/* ---------- Helpers ---------- */
if (!function_exists('ml_url')) {
  function ml_url(array $override = []): string
  {
    global $q, $purpose, $sort, $dir, $page;
    $args = array_merge(['q' => $q, 'purpose' => $purpose, 'sort' => $sort, 'dir' => $dir, 'page' => $page], $override);
    $args = array_filter($args, fn($v) => $v !== '' && $v !== null);
    if (($args['sort'] ?? '') === 'created' && ($args['dir'] ?? '') === 'desc') {
      unset($args['sort'], $args['dir']);
    }
    if (($args['page'] ?? 1) == 1) unset($args['page']);
    return url('my-listings.php' . ($args ? '?' . http_build_query($args) : ''));
  }
}
function ml_sort_link(string $key, string $label): string
{
  global $sort, $dir;
  $isActive = $sort === $key;
  $nextDir = ($isActive && $dir === 'asc') ? 'desc' : 'asc';
  $icon = $isActive ? ($dir === 'asc' ? 'bi-caret-up-fill' : 'bi-caret-down-fill') : 'bi-caret-down';
  $cls = $isActive ? 'text-ex-navy' : 'text-ex-muted';
  return '<a href="' . e(ml_url(['sort' => $key, 'dir' => $nextDir, 'page' => 1])) . '" class="text-decoration-none ' . $cls . '">'
    . e($label) . ' <i class="bi ' . $icon . '" style="font-size:.7rem"></i></a>';
}
function ml_period(string $period): string
{
  return match ($period) {
    'per_year'  => '/yr',
    'per_month' => '/mo',
    'per_night' => '/night',
    default     => '',
  };
}
function ml_location(array $r): string
{
  $area = $r['area_name'] ?: ($r['other_area'] ?? '');
  $parts = array_filter([$area, $r['lga_name'] ?? '', $r['state_name'] ?? ''], fn($v) => $v !== '' && $v !== null);
  // Keep it short: area (or LGA) + state
  $parts = array_values($parts);
  return count($parts) > 2 ? $parts[0] . ', ' . end($parts) : implode(', ', $parts);
}

/* ---------- Page chrome ---------- */
$pageTitle = 'My Listings';
$adminActive = 'my-listings.php';
$allowedRoles = ['agent', 'agency_owner'];

$dashboard = $user['role'] == 'agent' ? 'dashboard-agent' : 'dashboard-agency';

$navItems = [
  [$dashboard, 'bi-speedometer2', 'Dashboard'],
  ['my-listings.php', 'bi-buildings', 'My Listings'],
  ['property-form.php', 'bi-plus-circle', 'Add Property'],
  ['inspections.php', 'bi-calendar-check', 'Inspections'],
  ['home-ads.php', 'bi-megaphone', 'Homepage Ads'],
  ['listing-ads.php', 'bi-badge-ad', 'Listing Page Ads'],
  ['billing.php', 'bi-coin', 'Billing & Points'],
  ['messages.php', 'bi-chat-dots', 'Messages'],
  ['settings.php', 'bi-gear', 'Settings'],
];

include __DIR__ . '/includes/admin-header.php';
?>

<?php require_once 'toaster.php' ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-1" style="color:#00B390;">My Listings</h1>
    <p class="text-ex-muted small mb-0">
      <?= number_format($total) ?> listing<?= $total === 1 ? '' : 's' ?><?= ($q !== '' || $purpose !== '') ? ' match your filters' : '' ?>
      &middot; <?= number_format($boostRemaining) ?> boost<?= $boostRemaining === 1 ? '' : 's' ?> remaining
    </p>
  </div>
  <a href="<?= url('property-form.php') ?>" class="btn btn-sm btn-success"><i class="bi bi-plus-circle"></i> Add Property</a>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-buildings"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format($statTotal) ?></div>
        <div class="admin-stat-label">Total Listings</div>
        <div class="admin-stat-change <?= $totalChange >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= $totalChange >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs($totalChange) ?>%
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-check-circle"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format($statPublished) ?></div>
        <div class="admin-stat-label">Published</div>
        <div class="admin-stat-change <?= $pubChange >= 0 ? 'up' : 'down' ?>">
          <i class="bi bi-arrow-<?= $pubChange >= 0 ? 'up' : 'down' ?>-short"></i> <?= abs($pubChange) ?>%
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-calendar-event"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format($statScheduled) ?></div>
        <div class="admin-stat-label">Scheduled</div>
        <div class="small text-ex-muted">Going live later</div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="admin-card admin-stat-card">
      <div class="admin-stat-icon"><i class="bi bi-eye"></i></div>
      <div>
        <div class="admin-stat-value"><?= number_format($statViews) ?></div>
        <div class="admin-stat-label">Total Views</div>
        <div class="small text-ex-muted">All listings</div>
      </div>
    </div>
  </div>
</div>

<div class="admin-card p-3">
  <form method="get" action="<?= url('my-listings.php') ?>" class="row g-2 align-items-end mb-3">
    <div class="col-12 col-md-6 col-lg-5">
      <label for="ml-q" class="form-label small text-ex-muted mb-1">Search</label>
      <input type="search" id="ml-q" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="Title or address">
    </div>
    <div class="col-8 col-md-4 col-lg-3">
      <label for="ml-purpose" class="form-label small text-ex-muted mb-1">Purpose</label>
      <select id="ml-purpose" name="purpose" class="form-select form-select-sm">
        <option value="">All purposes</option>
        <?php foreach ($purposes as $val => $label): ?>
          <option value="<?= e($val) ?>" <?= $purpose === $val ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-4 col-md-2 col-lg-auto d-flex gap-2">
      <?php if ($sort !== 'created' || $dir !== 'desc'): ?>
        <input type="hidden" name="sort" value="<?= e($sort) ?>">
        <input type="hidden" name="dir" value="<?= e($dir) ?>">
      <?php endif; ?>
      <button type="submit" class="btn btn-sm btn-success">Apply</button>
      <?php if ($q !== '' || $purpose !== ''): ?>
        <a href="<?= url('my-listings.php') ?>" class="btn btn-sm btn-outline-secondary">Clear</a>
      <?php endif; ?>
    </div>
  </form>

  <?php if (empty($rows)): ?>
    <p class="text-ex-muted py-4 text-center mb-0">
      <?= ($q !== '' || $purpose !== '') ? 'No listings match your filters.' : "You haven't listed any properties yet." ?>
    </p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table admin-table align-middle mb-2">
        <thead>
          <tr>
            <th><?= ml_sort_link('title', 'Property') ?></th>
            <th>Purpose &middot; Type &middot; Location</th>
            <th><?= ml_sort_link('price', 'Price') ?></th>
            <th><?= ml_sort_link('status', 'Status') ?></th>
            <th><?= ml_sort_link('views', 'Views') ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $p): ?>
            <?php
            $status    = (string)$p['status'];
            $isClosed  = $status === 'closed';
            $isBoosted = !empty($p['boosted_until']) && strtotime($p['boosted_until']) > time();
            $isLive    = in_array($status, ['published', 'verified'], true);
            $canBoost  = $isLive && !$isBoosted && $boostRemaining > 0;
            $canClose  = in_array($status, ['published', 'verified', 'reserved'], true);
            $canEdit   = !$isClosed;
            $metaParts = array_filter([
              $purposes[$p['listing_purpose']] ?? ucfirst((string)$p['listing_purpose']),
              $p['type_name'] ?? '',
              ml_location($p),
            ], fn($v) => $v !== '' && $v !== null);
            ?>
            <tr>
              <td style="min-width:200px;">
                <?php if (!empty($p['slug']) && $isLive): ?>
                  <a href="<?= url('property?slug=' . urlencode($p['slug'])) ?>" class="fw-semibold text-decoration-none text-ex-navy"><?= e($p['title']) ?></a>
                <?php else: ?>
                  <span class="fw-semibold"><?= e($p['title']) ?></span>
                <?php endif; ?>
                <?php if ($isBoosted): ?>
                  <span class="badge bg-info text-dark" title="Until <?= e(date('M j, Y', strtotime($p['boosted_until']))) ?>">Boosted</span>
                <?php endif; ?>
              </td>
              <td class="small text-ex-muted" style="min-width:200px;"><?= e(implode(' · ', $metaParts)) ?></td>
              <td class="text-nowrap">&#8358;<?= number_format((float)$p['price']) ?><span class="small text-ex-muted"><?= e(ml_period((string)$p['price_period'])) ?></span></td>
              <td>
                <span class="badge <?= match ($status) {
                                      'published'      => 'bg-success-subtle text-success',
                                      'pending_review' => 'bg-warning text-light',
                                      'closed'         => 'bg-dark-subtle text-dark',
                                      default          => 'bg-secondary-subtle text-secondary',
                                    } ?>">
                  <?= e(ucwords(str_replace('_', ' ', $status))) ?>
                </span>
              </td>
              <td><?= number_format((int)$p['views_count']) ?></td>
              <td class="text-nowrap">
                <?php if ($canEdit): ?>
                  <a href="<?= url('property-form.php?id=' . (int)$p['id']) ?>" class="text-ex-muted" title="Edit"><i class="bi bi-pencil"></i></a>
                <?php endif; ?>

                <?php if (!empty($p['slug'])): ?>
                  <button type="button"
                    class="btn btn-link btn-sm p-0 ms-2 text-ex-muted js-copy-link"
                    data-link="<?= e(url('property?slug=' . urlencode($p['slug']))) ?>"
                    title="Copy listing link">
                    <i class="bi bi-clipboard"></i>
                  </button>
                <?php endif; ?>

                <?php if ($canBoost): ?>
                  <form method="post" action="<?= url('property-promote.php') ?>" class="d-inline">
                    <?= Security::csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <input type="hidden" name="action" value="boost">
                    <button type="submit" class="btn btn-link btn-sm p-0 ms-2 text-info" title="Boost (10 pts)">
                      <i class="bi bi-rocket-takeoff"></i>
                    </button>
                  </form>
                <?php endif; ?>

                <?php if ($canClose): ?>
                  <form method="post" action="<?= url('property-close.php') ?>" class="d-inline"
                    onsubmit="return confirm('Mark this listing as closed? It will no longer appear in public search and can no longer be edited.');">
                    <?= Security::csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <button type="submit" class="btn btn-link btn-sm p-0 ms-2 text-secondary" title="Mark as Closed">
                      <i class="bi bi-check2-circle"></i>
                    </button>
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

    <?php if ($totalPages > 1): ?>
      <?php
      $from = $offset + 1;
      $to = min($offset + $perPage, $total);
      $window = 2;
      $start = max(1, $page - $window);
      $end = min($totalPages, $page + $window);
      ?>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
        <div class="small text-ex-muted">Showing <?= $from ?>&ndash;<?= $to ?> of <?= number_format($total) ?></div>
        <nav aria-label="Listings pages">
          <ul class="pagination pagination-sm mb-0">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= e(ml_url(['page' => $page - 1])) ?>" aria-label="Previous">&laquo;</a>
            </li>
            <?php if ($start > 1): ?>
              <li class="page-item"><a class="page-link" href="<?= e(ml_url(['page' => 1])) ?>">1</a></li>
              <?php if ($start > 2): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
            <?php endif; ?>
            <?php for ($i = $start; $i <= $end; $i++): ?>
              <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= e(ml_url(['page' => $i])) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
            <?php if ($end < $totalPages): ?>
              <?php if ($end < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
              <li class="page-item"><a class="page-link" href="<?= e(ml_url(['page' => $totalPages])) ?>"><?= $totalPages ?></a></li>
            <?php endif; ?>
            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= e(ml_url(['page' => $page + 1])) ?>" aria-label="Next">&raquo;</a>
            </li>
          </ul>
        </nav>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<script>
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
<?php include __DIR__ . '/includes/admin-footer.php'; ?>