<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Agent.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Agents';
$adminActive = 'admin-agents.php';

$filters = [
    'status' => $_GET['status'] ?? '',
    'verification_level' => $_GET['level'] ?? '',
    'keyword' => trim((string)($_GET['q'] ?? '')),
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$agents = Agent::adminList($filters, $page, $perPage);
$total = Agent::adminCount($filters);

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Agents &amp; Agencies</h1>
<p class="text-ex-muted small mb-4">Manage agent verification levels and account status.</p>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Name, email or company" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Verification Level</label>
      <select name="level" class="form-select form-select-sm">
        <option value="">All Levels</option>
        <option value="registered" <?= $filters['verification_level'] === 'registered' ? 'selected' : '' ?>>Registered</option>
        <option value="verified" <?= $filters['verification_level'] === 'verified' ? 'selected' : '' ?>>Verified</option>
        <option value="trusted" <?= $filters['verification_level'] === 'trusted' ? 'selected' : '' ?>>Trusted</option>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="suspended" <?= $filters['status'] === 'suspended' ? 'selected' : '' ?>>Suspended</option>
        <option value="deactivated" <?= $filters['status'] === 'deactivated' ? 'selected' : '' ?>>Deactivated</option>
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
      <thead><tr><th>Agent</th><th>Company</th><th>Listings</th><th>Rating</th><th>Verification</th><th>Status</th><th style="width:220px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($agents as $a): ?>
        <tr>
          <td>
            <div class="d-flex align-items-center gap-2">
              <img src="<?= e($a['profile_photo'] ?: 'https://ui-avatars.com/api/?background=5aa62b&color=fff&name=' . urlencode($a['full_name'])) ?>" alt="">
              <div>
                <div class="fw-semibold"><?= e($a['full_name']) ?></div>
                <div class="text-ex-muted" style="font-size:.72rem;"><?= e($a['email']) ?></div>
              </div>
            </div>
          </td>
          <td><?= e($a['company_name'] ?: '—') ?></td>
          <td><?= number_format((int)$a['listings_count']) ?></td>
          <td><?= number_format((float)$a['rating_avg'], 1) ?> (<?= (int)$a['rating_count'] ?>)</td>
          <td><span class="badge bg-<?= $a['verification_level'] === 'trusted' ? 'success' : ($a['verification_level'] === 'verified' ? 'primary' : 'secondary') ?>-subtle text-<?= $a['verification_level'] === 'trusted' ? 'success' : ($a['verification_level'] === 'verified' ? 'primary' : 'secondary') ?>"><?= e(ucfirst($a['verification_level'] ?? 'registered')) ?></span></td>
          <td><span class="badge bg-<?= $a['status'] === 'active' ? 'success' : 'danger' ?>-subtle text-<?= $a['status'] === 'active' ? 'success' : 'danger' ?>"><?= e(ucfirst($a['status'])) ?></span></td>
          <td>
            <div class="d-flex flex-wrap gap-1">
              <a href="<?= url('agent-profile.php?id=' . (int)$a['id']) ?>" class="btn btn-outline-secondary btn-sm" title="View"><i class="bi bi-eye"></i></a>
              <form method="post" action="<?= url('admin-agent-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <input type="hidden" name="action" value="set_level">
                <select name="level" class="form-select form-select-sm d-inline-block" style="width:auto;" onchange="this.form.submit()">
                  <option value="registered" <?= ($a['verification_level'] ?? 'registered') === 'registered' ? 'selected' : '' ?>>Registered</option>
                  <option value="verified" <?= $a['verification_level'] === 'verified' ? 'selected' : '' ?>>Verified</option>
                  <option value="trusted" <?= $a['verification_level'] === 'trusted' ? 'selected' : '' ?>>Trusted</option>
                </select>
              </form>
              <?php if ($a['status'] === 'active'): ?>
              <form method="post" action="<?= url('admin-agent-action.php') ?>" class="d-inline" onsubmit="return confirm('Suspend this agent?');">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <input type="hidden" name="action" value="suspend">
                <button class="btn btn-outline-danger btn-sm" title="Suspend"><i class="bi bi-slash-circle"></i></button>
              </form>
              <?php else: ?>
              <form method="post" action="<?= url('admin-agent-action.php') ?>" class="d-inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <input type="hidden" name="action" value="activate">
                <button class="btn btn-outline-success btn-sm" title="Activate"><i class="bi bi-check-circle"></i></button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($agents)): ?>
        <tr><td colspan="7" class="text-center text-ex-muted py-4">No agents found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
