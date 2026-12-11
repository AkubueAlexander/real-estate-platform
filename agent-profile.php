<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Agent.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/Review.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) { http_response_code(404); $pageTitle = 'Agent Not Found'; include __DIR__ . '/includes/header.php'; echo '<div class="container py-5 text-center"><h1>404</h1><p>Agent not found.</p></div>'; include __DIR__ . '/includes/footer.php'; exit; }

$agent = Agent::findByIdWithProfile($id);
if (!$agent) {
    http_response_code(404);
    $pageTitle = 'Agent Not Found';
    include __DIR__ . '/includes/header.php';
    echo '<div class="container py-5 text-center"><h1>404</h1><p>This agent profile does not exist.</p><a href="'.url('agents.php').'" class="btn btn-ex-green">Browse Agents</a></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

// include_closed: show published AND closed properties on the agent's profile
$listings = Property::search(['owner_user_id' => $id, 'include_closed' => true], 1, 8);
$reviews = Review::forAgent($id, 10);

$pageTitle = $agent['full_name'] . ' - Real Estate Agent';
include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
  <div class="row g-4">
    <div class="col-lg-4">
      <div class="card-ex p-4 text-center">
        <div class="why-icon mx-auto mb-2" style="width:80px;height:80px;font-size:2rem"><i class="bi bi-person-fill"></i></div>
        <h4 class="fw-bold mb-0"><?= e($agent['full_name']) ?></h4>
        <?php if (!empty($agent['company_name'])): ?><div class="text-ex-muted"><?= e($agent['company_name']) ?></div><?php endif; ?>
        <?php if (!empty($agent['verification_level']) && $agent['verification_level'] !== 'registered'): ?>
          <span class="badge bg-success mt-2"><i class="bi bi-patch-check-fill"></i> <?= ucfirst($agent['verification_level']) ?> Agent</span>
        <?php endif; ?>
        <?php if (!empty($agent['rating_count'])): ?>
          <div class="mt-2"><i class="bi bi-star-fill text-warning"></i> <?= number_format((float)$agent['rating_avg'], 1) ?> (<?= (int)$agent['rating_count'] ?> reviews)</div>
        <?php endif; ?>
        <hr>
        <div class="text-start small">
          <?php if (!empty($agent['years_experience'])): ?><div class="mb-2"><i class="bi bi-briefcase text-ex-green"></i> <?= (int)$agent['years_experience'] ?> years experience</div><?php endif; ?>
          <?php if (!empty($agent['areas_covered'])): ?><div class="mb-2"><i class="bi bi-geo-alt text-ex-green"></i> <?= e($agent['areas_covered']) ?></div><?php endif; ?>
          <?php if (!empty($agent['agency_name'])): ?><div class="mb-2"><i class="bi bi-building text-ex-green"></i> <?= e($agent['agency_name']) ?></div><?php endif; ?>
        </div>
        <div class="d-grid gap-2 mt-3">
          <?php if (!empty($agent['phone'])): ?><a href="tel:<?= e($agent['phone']) ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-telephone"></i> Call</a><?php endif; ?>
          <?php if (!empty($agent['whatsapp'])): ?><a href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', $agent['whatsapp'])) ?>" target="_blank" rel="noopener" class="btn btn-ex-green btn-sm"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif; ?>
        </div>
      </div>
      <?php if (!empty($agent['bio'])): ?>
      <div class="card-ex p-4 mt-4">
        <h6 class="fw-bold">About</h6>
        <p class="small text-ex-muted mb-0"><?= nl2br(e($agent['bio'])) ?></p>
      </div>
      <?php endif; ?>
    </div>

    <div class="col-lg-8">
      <h5 class="fw-bold mb-3">Listings by <?= e($agent['full_name']) ?></h5>
      <?php if (empty($listings)): ?>
        <div class="card-ex p-4 text-center text-ex-muted">No listings yet.</div>
      <?php else: ?>
        <div class="row g-4 mb-5">
          <?php foreach ($listings as $p): ?>
          <?php $isClosed = ($p['status'] ?? '') === 'closed'; ?>
          <div class="col-sm-6">
            <a href="<?= url('property.php?slug=' . urlencode($p['slug'])) ?>" class="text-decoration-none text-dark">
              <div class="property-card">
                <div class="img-wrap">
                  <?php if (!empty($p['image'])): ?>
                    <img src="<?= e(url($p['image'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy"<?= $isClosed ? ' style="filter:grayscale(.6);opacity:.75"' : '' ?>>
                  <?php else: ?>
                    <div class="d-flex align-items-center justify-content-center h-100 bg-light text-ex-muted"><i class="bi bi-image fs-1"></i></div>
                  <?php endif; ?>
                  <span class="badge badge-purpose bg-<?= $p['listing_purpose'] === 'sale' ? 'success' : 'primary' ?>"><?= $p['listing_purpose'] === 'sale' ? 'FOR SALE' : strtoupper($p['listing_purpose']) ?></span>
                  <?php if ($isClosed): ?>
                    <span class="badge bg-dark" style="position:absolute;top:12px;right:12px;z-index:2;"><i class="bi bi-lock-fill"></i> CLOSED</span>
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

      <h5 class="fw-bold mb-3">Reviews</h5>
      <?php if (empty($reviews)): ?>
        <div class="card-ex p-4 text-center text-ex-muted">No reviews yet.</div>
      <?php else: ?>
        <?php foreach ($reviews as $r): ?>
        <div class="card-ex p-3 mb-3">
          <div class="d-flex justify-content-between">
            <strong class="small"><?= e($r['reviewer_name']) ?></strong>
            <span class="small text-warning">
              <?php for ($i = 1; $i <= 5; $i++): ?><i class="bi bi-star<?= $i <= (int)$r['rating'] ? '-fill' : '' ?>"></i><?php endfor; ?>
            </span>
          </div>
          <p class="small text-ex-muted mb-1"><?= nl2br(e($r['comment'] ?? '')) ?></p>
          <span class="small text-ex-muted"><?= time_ago($r['created_at']) ?></span>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>