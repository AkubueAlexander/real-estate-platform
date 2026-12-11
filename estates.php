<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Estate.php';

$pageTitle = 'New Homes & Estate Developments';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

try {
    $estates = Estate::all($page, $perPage);
    $total = Estate::count();
    $dbReady = true;
} catch (Throwable $e) {
    $estates = [];
    $total = 0;
    $dbReady = false;
}

include __DIR__ . '/includes/header.php';
?>

<section class="bg-ex-navy py-4">
  <div class="container">
    <h1 class="h3 text-white mb-0">New Homes & Estate Developments</h1>
    <p class="text-white-50 mb-0 small"><?= number_format($total) ?> estates listed</p>
  </div>
</section>

<div class="container py-4">
  <?php if (!$dbReady): ?>
    <div class="alert alert-warning small">Database not connected.</div>
  <?php elseif (empty($estates)): ?>
    <div class="text-center py-5"><i class="bi bi-building fs-1 text-ex-muted"></i><h5 class="mt-3">No estates listed yet</h5></div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($estates as $es): ?>
      <div class="col-sm-6 col-lg-4">
        <a href="<?= url('estate.php?slug=' . urlencode($es['slug'])) ?>" class="text-decoration-none text-dark">
          <div class="property-card">
            <div class="img-wrap">
              <?php if (!empty($es['cover_image'])): ?>
                <img src="<?= e(url($es['cover_image'])) ?>" alt="<?= e($es['name']) ?>" loading="lazy">
              <?php else: ?>
                <div class="d-flex align-items-center justify-content-center h-100 bg-light text-ex-muted"><i class="bi bi-building fs-1"></i></div>
              <?php endif; ?>
            </div>
            <div class="p-3">
              <div class="fw-semibold mb-1"><?= e($es['name']) ?></div>
              <div class="meta mb-2"><i class="bi bi-geo-alt"></i> <?= e($es['state_name'] ?? '') ?></div>
              <?php if (!empty($es['developer_name'])): ?><div class="small text-ex-muted">By <?= e($es['developer_name']) ?></div><?php endif; ?>
              <div class="small text-ex-green mt-1"><?= (int)$es['listings_count'] ?> units available</div>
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
