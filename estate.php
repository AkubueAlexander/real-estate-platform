<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Estate.php';

$slug = trim((string)($_GET['slug'] ?? ''));
$estate = $slug !== '' ? Estate::findBySlug($slug) : null;
if (!$estate) {
    http_response_code(404);
    $pageTitle = 'Estate Not Found';
    include __DIR__ . '/includes/header.php';
    echo '<div class="container py-5 text-center"><h1>404</h1><p>This estate does not exist.</p><a href="'.url('estates.php').'" class="btn btn-ex-green">Browse Estates</a></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

$properties = Estate::properties((int)$estate['id']);
$amenities = $estate['amenities'] ? json_decode((string)$estate['amenities'], true) : [];

$pageTitle = $estate['name'];
include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card-ex overflow-hidden mb-4">
        <?php if (!empty($estate['cover_image'])): ?>
          <img src="<?= e(url($estate['cover_image'])) ?>" class="w-100" style="height:340px;object-fit:cover" alt="<?= e($estate['name']) ?>">
        <?php else: ?>
          <div class="d-flex align-items-center justify-content-center bg-light text-ex-muted" style="height:340px"><i class="bi bi-building fs-1"></i></div>
        <?php endif; ?>
      </div>
      <h1 class="h4"><?= e($estate['name']) ?></h1>
      <div class="text-ex-muted small mb-3"><i class="bi bi-geo-alt"></i> <?= e($estate['area_name'] ?? $estate['lga_name'] ?? ''); ?>, <?= e($estate['state_name'] ?? '') ?></div>
      <?php if (!empty($estate['description'])): ?><p class="text-ex-muted"><?= nl2br(e($estate['description'])) ?></p><?php endif; ?>

      <?php if (!empty($amenities) && is_array($amenities)): ?>
      <h6 class="fw-bold mt-4">Estate Amenities</h6>
      <div class="row g-2 mb-4">
        <?php foreach ($amenities as $am): ?>
          <div class="col-6 col-md-4 small"><i class="bi bi-check-circle-fill text-ex-green"></i> <?= e((string)$am) ?></div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <h5 class="fw-bold mt-4 mb-3">Available Units</h5>
      <?php if (empty($properties)): ?>
        <div class="card-ex p-4 text-center text-ex-muted">No units currently listed in this estate.</div>
      <?php else: ?>
      <div class="row g-4">
        <?php foreach ($properties as $p): ?>
        <div class="col-sm-6">
          <a href="<?= url('property.php?slug=' . urlencode($p['slug'])) ?>" class="text-decoration-none text-dark">
            <div class="property-card">
              <div class="img-wrap">
                <?php if (!empty($p['image'])): ?>
                  <img src="<?= e(url($p['image'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy">
                <?php else: ?>
                  <div class="d-flex align-items-center justify-content-center h-100 bg-light text-ex-muted"><i class="bi bi-image fs-1"></i></div>
                <?php endif; ?>
              </div>
              <div class="p-3">
                <div class="price mb-1"><?= money((float)$p['price']) ?></div>
                <div class="fw-semibold small"><?= e($p['title']) ?></div>
              </div>
            </div>
          </a>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="col-lg-4">
      <?php if (!empty($estate['developer_name'])): ?>
      <div class="card-ex p-4 text-center">
        <div class="why-icon mx-auto mb-2"><i class="bi bi-building"></i></div>
        <h6 class="fw-bold mb-0"><?= e($estate['developer_name']) ?></h6>
        <?php if (!empty($estate['developer_level']) && $estate['developer_level'] !== 'registered'): ?>
          <span class="badge bg-success mt-2"><i class="bi bi-patch-check-fill"></i> <?= ucfirst($estate['developer_level']) ?> Developer</span>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
