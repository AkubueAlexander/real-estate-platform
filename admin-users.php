<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/User.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Users';
$adminActive = 'admin-users.php';

$filters = [
    'role' => $_GET['role'] ?? '',
    'status' => $_GET['status'] ?? '',
    'keyword' => trim((string)($_GET['q'] ?? '')),
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$users = User::adminList($filters, $page, $perPage);
$total = User::adminCount($filters);

$roles = ['buyer', 'agent', 'agency_owner', 'agency_manager', 'developer', 'influencer', 'super_admin', 'admin', 'operations_manager', 'verification_officer', 'finance_officer', 'support_staff'];
$currentUserId = (int)Auth::user()['id'];

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Users</h1>
<p class="text-ex-muted small mb-4">Manage all platform users across every role.</p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Name, email or phone" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Role</label>
      <select name="role" class="form-select form-select-sm">
        <option value="">All Roles</option>
        <?php foreach ($roles as $r): ?>
          <option value="<?= e($r) ?>" <?= $filters['role'] === $r ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $r))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="suspended" <?= $filters['status'] === 'suspended' ? 'selected' : '' ?>>Suspended</option>
        <option value="deactivated" <?= $filters['status'] === 'deactivated' ? 'selected' : '' ?>>Deactivated</option>
        <option value="pending" <?= $filters['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
      </select>
    </div>
    <div class="col-md-2">
      <button class="btn btn-ex-green btn-sm w-100" type="submit"><i class="bi bi-search"></i> Filter</button>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead><tr><th>User</th><th>Role</th><th>Joined</th><th>Status</th><th style="width:170px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td>
            <div class="d-flex align-items-center gap-2">
              <img src="<?= e($u['profile_photo'] ?: 'https://ui-avatars.com/api/?background=5aa62b&color=fff&name=' . urlencode($u['full_name'])) ?>" alt="">
              <div>
                <div class="fw-semibold"><?= e($u['full_name']) ?></div>
                <div class="text-ex-muted" style="font-size:.72rem;"><?= e($u['email']) ?></div>
              </div>
            </div>
          </td>
          <td><span class="small"><?= e(ucwords(str_replace('_', ' ', $u['role']))) ?></span></td>
          <td class="small text-ex-muted"><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
          <td><span class="badge bg-<?= $u['status'] === 'active' ? 'success' : 'danger' ?>-subtle text-<?= $u['status'] === 'active' ? 'success' : 'danger' ?>"><?= e(ucfirst($u['status'])) ?></span></td>
          <td>
            <?php if ((int)$u['id'] !== $currentUserId): ?>
            <div class="d-flex flex-wrap gap-1">
              <?php if ($u['status'] === 'active'): ?>
              <form method="post" action="<?= url('admin-user-action.php') ?>" class="d-inline" onsubmit="return confirm('Suspend this user?');">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="action" value="suspend">
                <button class="btn btn-outline-danger btn-sm" title="Suspend"><i class="bi bi-slash-circle"></i></button>
              </form>
              <?php else: ?>
              <form method="post" action="<?= url('admin-user-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="action" value="activate">
                <button class="btn btn-outline-success btn-sm" title="Activate"><i class="bi bi-check-circle"></i></button>
              </form>
              <?php endif; ?>
              <form method="post" action="<?= url('admin-user-action.php') ?>" class="d-inline" onsubmit="return confirm('Delete this user? This is reversible by an admin.');">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="action" value="delete">
                <button class="btn btn-outline-danger btn-sm" title="Delete"><i class="bi bi-trash"></i></button>
              </form>
            </div>
            <?php else: ?>
            <span class="small text-ex-muted">You</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($users)): ?>
        <tr><td colspan="5" class="text-center text-ex-muted py-4">No users found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
