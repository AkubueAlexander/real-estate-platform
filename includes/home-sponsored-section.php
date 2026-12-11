<?php

require_once __DIR__ . '/home-ads-config.php';

// Fallbacks: used only if the homepage hasn't already defined these helpers.
if (!isset($adLink)) {
  $adLink = fn(array $p): string => 'property.php?slug=' . urlencode($p['slug']);   // CHANGE ME: your property page URL
}
if (!isset($adBadge)) {
  $adBadge = fn(array $p): string => e(ucfirst($p['listing_purpose']));
}
if (!isset($adBadgeClass)) {
  $adBadgeClass = fn(array $p): string => match ($p['listing_purpose']) {
    'sale'  => 'bg-success',
    'rent'  => 'bg-primary',
    'lease' => 'bg-warning text-dark',
    default => 'bg-info text-dark',
  };
}
if (!isset($adPrice)) {
  $adPrice = function (array $p): string {
    $suffix = ['per_year' => '/yr', 'per_month' => '/mo', 'per_night' => '/night'][$p['price_period']] ?? '';
    return '₦' . number_format((float)$p['price']) . $suffix;
  };
}

$_pdo = db();   // CHANGE ME
$_sql = "SELECT p.*, a.name AS area_name,
           (SELECT pi.path FROM property_images pi WHERE pi.property_id = p.id ORDER BY pi.id LIMIT 1) AS image  -- CHANGE ME: your image table/columns
         FROM home_page_ads h
         JOIN properties p ON p.id = h.property_id AND p.status='published' AND p.deleted_at IS NULL
         LEFT JOIN areas a ON a.id = p.area_id
         WHERE h.spot = ? AND h.status='active' AND h.ends_at > NOW()
         ORDER BY h.starts_at ASC LIMIT ?";
$_load = function (string $spot) use ($_pdo, $_sql) {
  $st = $_pdo->prepare($_sql);
  $st->bindValue(1, $spot);
  $st->bindValue(2, HOME_AD_SPOTS[$spot]['slots'], PDO::PARAM_INT);
  $st->execute();
  return $st->fetchAll(PDO::FETCH_ASSOC);
};
$sliderAds = $_load('a');
$sideB = $_load('b');
$sideC = $_load('c');
$sideGroups = array_filter(['adSideB' => $sideB, 'adSideC' => $sideC]);

// $mode: 'slide' (big) or 'side' (small)
$renderCarousel = function (string $id, array $ads, string $mode) use ($adLink, $adBadge, $adBadgeClass, $adPrice) {
  $cls = $mode === 'slide' ? 'ad-slide' : 'ad-side'; ?>
  <div id="<?= $id ?>" class="carousel slide <?= $mode === 'side' ? 'flex-fill' : '' ?>" data-bs-ride="carousel" data-bs-interval="5000" data-bs-pause="hover">
    <?php if (count($ads) > 1): ?>
      <div class="carousel-indicators">
        <?php foreach ($ads as $i => $p): ?>
          <button type="button" data-bs-target="#<?= $id ?>" data-bs-slide-to="<?= $i ?>" class="<?= $i === 0 ? 'active' : '' ?>"
            <?= $i === 0 ? 'aria-current="true"' : '' ?> aria-label="Slide <?= $i + 1 ?>"></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="carousel-inner rounded-4 h-100">
      <?php foreach ($ads as $i => $p): ?>
        <div class="carousel-item h-100 <?= $i === 0 ? 'active' : '' ?>">
          <a href="<?= e($adLink($p)) ?>" class="<?= $cls ?>">
            <?php if (!empty($p['image'])): ?>
              <img src="<?= e(url($p['image'])) ?>" alt="<?= e($p['title']) ?>" <?= $i === 0 && $mode === 'slide' ? '' : 'loading="lazy"' ?>>
            <?php else: ?><div class="ad-noimg"><i class="bi bi-image"></i></div><?php endif; ?>
            <span class="ad-shade"></span>
            <span class="badge ad-tag <?= $adBadgeClass($p) ?>"><?= $adBadge($p) ?></span>
            <span class="ad-flag">Sponsored</span>
            <span class="ad-body">
              <span class="d-block ad-price"><?= e($adPrice($p)) ?></span>
              <span class="d-block ad-title <?= $mode === 'side' ? 'text-truncate' : '' ?>"><?= e($p['title']) ?></span>
              <span class="d-block ad-loc"><i class="bi bi-geo-alt"></i> <?= e($p['area_name'] ?? '') ?>
                <?php if ($mode === 'slide' && !empty($p['bedrooms'])): ?> &nbsp;•&nbsp; <?= (int)$p['bedrooms'] ?> Beds<?php endif; ?>
                <?php if ($mode === 'slide' && !empty($p['bathrooms'])): ?> &nbsp;•&nbsp; <?= (int)$p['bathrooms'] ?> Baths<?php endif; ?>
              </span>
              <?php if ($mode === 'slide'): ?><span class="ad-cta">View property</span><?php endif; ?>
            </span>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (count($ads) > 1): ?>
      <button class="carousel-control-prev" type="button" data-bs-target="#<?= $id ?>" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span></button>
      <button class="carousel-control-next" type="button" data-bs-target="#<?= $id ?>" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span></button>
    <?php endif; ?>
  </div>
<?php };

if ($sliderAds || $sideGroups): ?>
<section class="container py-5" aria-label="Sponsored properties">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="section-title mb-0">Sponsored Properties</h2>
    <a href="properties.php" class="text-ex-green fw-semibold">View All Properties <i class="bi bi-arrow-right"></i></a>
  </div>
  <div class="row g-3">
    <?php if ($sliderAds): ?>
      <div class="<?= $sideGroups ? 'col-lg-6' : 'col-12' ?>"><?php $renderCarousel('adSlider', $sliderAds, 'slide'); ?></div>
    <?php endif; ?>
    <?php if ($sideGroups): ?>
      <div class="<?= $sliderAds ? 'col-lg-6' : 'col-12' ?>">
        <div class="d-flex flex-column gap-3 h-100">
          <?php foreach ($sideGroups as $id => $ads) $renderCarousel($id, $ads, 'side'); ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>