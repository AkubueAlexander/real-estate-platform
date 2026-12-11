<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/Estate.php';
require_once __DIR__ . '/models/Lead.php';
require_once __DIR__ . '/models/Inspection.php';

Auth::requireRole(['developer']);

$user = Auth::user();
$userId = (int)$user['id'];
$pdo = Database::connection();

$devStmt = $pdo->prepare('SELECT * FROM developer_profiles WHERE user_id = ? LIMIT 1');
$devStmt->execute([$userId]);
$developer = $devStmt->fetch() ?: null;

$estates = $developer ? Estate::forDeveloper((int)$developer['id']) : [];
$properties = Property::forOwner($userId);
$leads = Lead::forAgent($userId);
$inspections = Inspection::forAgent($userId);
$published = count(array_filter($properties, fn($p) => $p['status'] === 'published'));

$pageTitle = 'Developer Dashboard';
$adminActive = 'dashboard-developer.php';
$allowedRoles = ['developer'];
$navItems = [
    ['dashboard-developer.php', 'bi-speedometer2', 'Dashboard'],
    ['estate-form.php', 'bi-building-add', 'Add Estate'],
    ['property-form.php', 'bi-plus-circle', 'Add Unit'],
    ['messages.php', 'bi-chat-dots', 'Messages'],
];
include __DIR__ . '/includes/admin-header.php';
?>

<h4 class="fw-bold mb-1"><?= e($developer['company_name'] ?? $user['full_name']) ?></h4>
<p class="text-ex-muted mb-4">Manage your estates and units.</p>

<div class="row g-4 mb-4">
  <div class="col-md-3">
    <div class="card-ex p-4 h-100">
      <span class="text-ex-muted small">Estates</span>
      <div class="h2 fw-bold mb-0"><?= count($estates) ?></div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card-ex p-4 h-100">
      <span class="text-ex-muted small">Total Units</span>
      <div class="h2 fw-bold mb-0"><?= count($properties) ?></div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card-ex p-4 h-100">
      <span class="text-ex-muted small">Published Units</span>
      <div class="h2 fw-bold mb-0"><?= $published ?></div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card-ex p-4 h-100">
      <span class="text-ex-muted small">Leads Received</span>
      <div class="h2 fw-bold mb-0"><?= count($leads) ?></div>
    </div>
  </div>
</div>

<div class="card-ex p-4 mb-4">
  <h5 class="fw-bold mb-3">Inspection Requests</h5>
  <?php if (empty($inspections)): ?>
    <p class="text-ex-muted mb-0">No inspection requests yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Unit</th><th>Requester</th><th>Date/Time</th><th>Status</th><th></th></tr></thead>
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
  <?php endif; ?>
</div>

<div class="card-ex p-4 mb-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="fw-bold mb-0">My Estates</h5>
    <a href="<?= url('estate-form.php') ?>" class="btn btn-ex-green btn-sm"><i class="bi bi-building-add"></i> Add Estate</a>
  </div>
  <?php if (empty($estates)): ?>
    <p class="text-ex-muted mb-0">You haven't created any estates yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Estate</th><th>State</th><th>Units</th></tr></thead>
        <tbody>
        <?php foreach ($estates as $es): ?>
          <tr>
            <td><a href="<?= url('estate.php?slug=' . urlencode($es['slug'])) ?>"><?= e($es['name']) ?></a></td>
            <td><?= e($es['state_name'] ?? '-') ?></td>
            <td><?= (int)$es['units_count'] ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card-ex p-4 mb-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="fw-bold mb-0">My Units</h5>
    <a href="<?= url('property-form.php') ?>" class="btn btn-ex-green btn-sm"><i class="bi bi-plus-circle"></i> Add Unit</a>
  </div>
  <?php if (empty($properties)): ?>
    <p class="text-ex-muted mb-0">No units listed yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Unit</th><th>Type</th><th>Price</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($properties as $p): ?>
          <tr>
            <td><?= e($p['title']) ?></td>
            <td><?= e($p['type_name']) ?></td>
            <td>&#8358;<?= number_format((float)$p['price']) ?></td>
            <td><span class="badge bg-<?= $p['status'] === 'published' ? 'success' : ($p['status'] === 'pending_review' ? 'warning text-dark' : 'secondary') ?>"><?= e(ucwords(str_replace('_', ' ', $p['status']))) ?></span></td>
            <td class="text-nowrap">
              <a href="<?= url('property-form.php?id=' . (int)$p['id']) ?>" class="btn btn-sm btn-outline-dark">Edit</a>
              <form method="post" action="<?= url('property-delete.php') ?>" class="d-inline" onsubmit="return confirm('Delete this unit?');">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
