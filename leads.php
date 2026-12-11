<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Lead.php';   // adjust if your Lead model lives elsewhere

Auth::requireRole(['agent', 'agency_owner']);

$user = Auth::user();
$userId = (int)$user['id'];

// ---------- Search / pagination input ----------
$q       = trim((string)($_GET['q'] ?? ''));
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$result = Lead::searchForAgent($userId, $q, $page, $perPage);
$leads  = $result['rows'];
$total  = $result['total'];
$page   = $result['page'];   // clamped to a valid page by the model
$pages  = $result['pages'];

$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = min($page * $perPage, $total);

// Builds a link to this page that keeps the current search
$pageUrl = function (int $p) use ($q): string {
  $params = [];
  if ($q !== '') $params['q'] = $q;
  if ($p > 1)    $params['page'] = $p;
  return url('leads.php' . ($params ? '?' . http_build_query($params) : ''));
};

$isFiltered = ($q !== '');

$pageTitle = 'Leads';
$adminActive = 'leads.php';
$allowedRoles = ['agent', 'agency_owner', 'agency_manager', 'developer'];
$navItems = [
  ['dashboard-agent.php', 'bi-speedometer2', 'Dashboard'],
  ['property-form.php', 'bi-plus-circle', 'Add Property'],
  ['leads.php', 'bi-people', 'Leads'],
  ['inspections.php', 'bi-calendar-check', 'Inspections'],
  ['billing.php', 'bi-coin', 'Billing & Points'],
  ['messages.php', 'bi-chat-dots', 'Messages'],
  ['settings.php', 'bi-gear', 'Settings'],
];
include __DIR__ . '/includes/admin-header.php';
?>

<?php include_once 'toaster.php' ?>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
  <div>
    <h4 class="fw-bold mb-1">Leads</h4>
    <p class="text-ex-muted mb-0">All enquiries for your properties.</p>
  </div>
  <a href="<?= url('dashboard-agent.php') ?>" class="btn btn-outline-secondary">Back to Dashboard</a>
</div>

<div class="card-ex p-4">

  <!-- Search -->
  <form method="get" action="<?= url('leads.php') ?>" class="row g-2 mb-3">
    <div class="col-md-9">
      <input type="search" name="q" value="<?= e($q) ?>" class="form-control"
             placeholder="Search property, name, phone or message">
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-ex-green flex-grow-1">Search</button>
      <?php if ($isFiltered): ?>
        <a href="<?= url('leads.php') ?>" class="btn btn-outline-secondary">Clear</a>
      <?php endif; ?>
    </div>
  </form>

  <?php if (empty($leads)): ?>
    <p class="text-ex-muted mb-0">
      <?= $isFiltered ? 'No leads match your search.' : 'No leads yet.' ?>
    </p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table admin-table mb-0">
        <thead>
          <tr>
            <th>Property</th>
            <th>From</th>
            <th>Message</th>
            <th>Status</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($leads as $l): ?>
            <tr>
              <td><a href="<?= url('property.php?slug=' . urlencode($l['property_slug'])) ?>"><?= e($l['property_title']) ?></a></td>
              <td><?= e($l['guest_name'] ?? 'Registered user') ?><br><span class="small text-ex-muted"><?= e($l['guest_phone'] ?? '') ?></span></td>
              <td class="small text-ex-muted" title="<?= e((string)$l['message']) ?>"><?= e(mb_strimwidth((string)$l['message'], 0, 80, '...')) ?></td>
              <td><span class="badge bg-info text-dark"><?= e(ucfirst($l['status'])) ?></span></td>
              <td class="small"><?= e(date('M j, Y', strtotime((string)$l['created_at']))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
      <div class="small text-ex-muted">
        Showing <?= (int)$from ?>&ndash;<?= (int)$to ?> of <?= (int)$total ?>
      </div>

      <?php if ($pages > 1): ?>
        <?php
          $start = max(1, $page - 2);
          $end   = min($pages, $page + 2);
        ?>
        <nav aria-label="Leads pages">
          <ul class="pagination pagination-sm mb-0">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= $page <= 1 ? '#' : e($pageUrl($page - 1)) ?>">&laquo; Prev</a>
            </li>

            <?php if ($start > 1): ?>
              <li class="page-item"><a class="page-link" href="<?= e($pageUrl(1)) ?>">1</a></li>
              <?php if ($start > 2): ?>
                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
              <?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $start; $p <= $end; $p++): ?>
              <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= e($pageUrl($p)) ?>"><?= $p ?></a>
              </li>
            <?php endfor; ?>

            <?php if ($end < $pages): ?>
              <?php if ($end < $pages - 1): ?>
                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
              <?php endif; ?>
              <li class="page-item"><a class="page-link" href="<?= e($pageUrl($pages)) ?>"><?= $pages ?></a></li>
            <?php endif; ?>

            <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= $page >= $pages ? '#' : e($pageUrl($page + 1)) ?>">Next &raquo;</a>
            </li>
          </ul>
        </nav>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>