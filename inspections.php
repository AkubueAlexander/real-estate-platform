<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Inspection.php';

Auth::requireRole(['agent', 'agency_owner']);

$user = Auth::user();
$userId = (int)$user['id'];

// ---------- Search / filter / pagination input ----------
$statuses = ['requested', 'accepted', 'rejected', 'rescheduled', 'completed', 'cancelled'];

$q       = trim((string)($_GET['q'] ?? ''));
$status  = (string)($_GET['status'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

if (!in_array($status, $statuses, true)) {
  $status = '';
}

$result      = Inspection::searchForAgent($userId, $q, $status, $page, $perPage);
$inspections = $result['rows'];
$total       = $result['total'];
$page        = $result['page'];   // clamped to a valid page by the model
$pages       = $result['pages'];

$from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
$to   = min($page * $perPage, $total);

// Builds a link to this page that keeps the current search + filter
$pageUrl = function (int $p) use ($q, $status): string {
  $params = [];
  if ($q !== '')      $params['q'] = $q;
  if ($status !== '') $params['status'] = $status;
  if ($p > 1)         $params['page'] = $p;
  return url('inspections.php' . ($params ? '?' . http_build_query($params) : ''));
};

$isFiltered = ($q !== '' || $status !== '');

$pageTitle = 'Inspections';
$adminActive = 'inspections.php';
$allowedRoles = ['agent', 'agency_owner', 'agency_manager', 'developer'];
$navItems = [
  ['dashboard-agent.php', 'bi-speedometer2', 'Dashboard'],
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

<?php include_once 'toaster.php' ?>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
  <div>
    <h4 class="fw-bold mb-1">Inspections</h4>
    <p class="text-ex-muted mb-0">All inspection requests for your properties.</p>
  </div>
  <a href="<?= url('dashboard-agent.php') ?>" class="btn btn-outline-secondary">Back to Dashboard</a>
</div>

<div class="card-ex p-4">

  <!-- Search + filter -->
  <form method="get" action="<?= url('inspections.php') ?>" class="row g-2 mb-3">
    <div class="col-md-6">
      <input type="search" name="q" value="<?= e($q) ?>" class="form-control"
             placeholder="Search property, name or phone">
    </div>
    <div class="col-md-3">
      <select name="status" class="form-select">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-ex-green flex-grow-1">Search</button>
      <?php if ($isFiltered): ?>
        <a href="<?= url('inspections.php') ?>" class="btn btn-outline-secondary">Clear</a>
      <?php endif; ?>
    </div>
  </form>

  <?php if (empty($inspections)): ?>
    <p class="text-ex-muted mb-0">
      <?= $isFiltered ? 'No inspections match your search.' : 'No inspection requests yet.' ?>
    </p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table admin-table mb-0">
        <thead>
          <tr>
            <th>Property</th>
            <th>Requester</th>
            <th>Date/Time</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($inspections as $i): ?>
            <tr>
              <td><a href="<?= url('property.php?slug=' . urlencode($i['property_slug'])) ?>"><?= e($i['property_title']) ?></a></td>
              <td><?= e($i['guest_name'] ?? 'Registered user') ?><br><span class="small text-ex-muted"><?= e($i['guest_phone'] ?? '') ?></span></td>
              <td class="small"><?= e(date('M j, Y', strtotime($i['scheduled_date']))) ?> at <?= e(date('g:i A', strtotime($i['scheduled_time']))) ?></td>
              <td><span class="badge bg-<?= $i['status'] === 'accepted' ? 'success' : ($i['status'] === 'requested' ? 'warning text-dark' : ($i['status'] === 'rejected' || $i['status'] === 'cancelled' ? 'secondary' : 'info')) ?>"><?= e(ucwords(str_replace('_', ' ', $i['status']))) ?></span></td>
              <td class="text-nowrap">
                <?php if ($i['status'] === 'requested'): ?>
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
                <?php elseif ($i['status'] === 'accepted'): ?>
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
        <nav aria-label="Inspections pages">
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