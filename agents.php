<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Agent.php';

$pageTitle = 'Find Trusted Real Estate Agents';

$filters = [
    'keyword' => trim((string)($_GET['keyword'] ?? '')) ?: null,
    'verification_level' => in_array($_GET['verification_level'] ?? '', ['registered', 'verified', 'trusted'], true) ? $_GET['verification_level'] : null,
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

try {
    $agents = Agent::search($filters, $page, $perPage);
    $total = Agent::searchCount($filters);
    $dbReady = true;
} catch (Throwable $e) {
    $agents = [];
    $total = 0;
    $dbReady = false;
}

include __DIR__ . '/includes/header.php';
?>

<section class="bg-ex-navy py-4">
  <div class="container">
    <h1 class="h3 text-white mb-0">Find Trusted Agents</h1>
    <p class="text-white-50 mb-0 small"><?= number_format($total) ?> agents on EstateXchange</p>
  </div>
</section>

<div class="container py-4">
  <form method="get" class="row g-2 mb-4">
    <div class="col-md-6">
      <input type="text" name="keyword" class="form-control" placeholder="Search by name, company, or area covered" value="<?= e($filters['keyword'] ?? '') ?>">
    </div>
    <div class="col-md-3">
      <select name="verification_level" class="form-select">
        <option value="">Any Verification Level</option>
        <option value="registered" <?= $filters['verification_level'] === 'registered' ? 'selected' : '' ?>>Registered</option>
        <option value="verified" <?= $filters['verification_level'] === 'verified' ? 'selected' : '' ?>>Verified</option>
        <option value="trusted" <?= $filters['verification_level'] === 'trusted' ? 'selected' : '' ?>>Trusted</option>
      </select>
    </div>
    <div class="col-md-3"><button class="btn btn-ex-green w-100"><i class="bi bi-search"></i> Search</button></div>
  </form>

  <?php if (!$dbReady): ?>
    <div class="alert alert-warning small">Database not connected.</div>
  <?php elseif (empty($agents)): ?>
    <div class="text-center py-5"><i class="bi bi-people fs-1 text-ex-muted"></i><h5 class="mt-3">No agents found</h5></div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($agents as $a): ?>
      <div class="col-sm-6 col-lg-3">
        <a href="<?= url('agent-profile.php?id=' . (int)$a['id']) ?>" class="text-decoration-none text-dark">
          <div class="card-ex p-4 text-center h-100">
            <div class="why-icon mx-auto mb-2"><i class="bi bi-person-fill"></i></div>
            <h6 class="fw-bold mb-0"><?= e($a['full_name']) ?></h6>
            <?php if (!empty($a['company_name'])): ?><div class="small text-ex-muted"><?= e($a['company_name']) ?></div><?php endif; ?>
            <?php if (!empty($a['verification_level']) && $a['verification_level'] !== 'registered'): ?>
              <span class="badge bg-success mt-2"><i class="bi bi-patch-check-fill"></i> <?= ucfirst($a['verification_level']) ?></span>
            <?php endif; ?>
            <div class="small text-ex-muted mt-2">
              <?php if (!empty($a['rating_count'])): ?><i class="bi bi-star-fill text-warning"></i> <?= number_format((float)$a['rating_avg'], 1) ?> &middot; <?php endif; ?>
              <?= (int)$a['listings_count'] ?> listings
            </div>
          </div>
        </a>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="mt-4"><?= render_pagination($page, $total, $perPage) ?></div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
