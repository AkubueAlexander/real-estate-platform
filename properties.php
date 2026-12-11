<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/includes/listing-ads-config.php';

$pageTitle = 'Browse Properties for Sale & Rent';

$filters = [
  'purpose' => in_array($_GET['purpose'] ?? '', ['sale', 'rent', 'lease', 'shortlet'], true) ? $_GET['purpose'] : null,
  'type' => trim((string)($_GET['type'] ?? '')) ?: null,
  'state_id' => filter_input(INPUT_GET, 'state_id', FILTER_VALIDATE_INT) ?: null,
  'lga_id'   => (int)($_GET['lga_id'] ?? 0) ?: '',
  'area_id'  => (int)($_GET['area_id'] ?? 0) ?: '',
  'property_type_id' => filter_input(INPUT_GET, 'property_type_id', FILTER_VALIDATE_INT) ?: null,
  'min_price' => filter_input(INPUT_GET, 'min_price', FILTER_VALIDATE_FLOAT) ?: null,
  'max_price' => filter_input(INPUT_GET, 'max_price', FILTER_VALIDATE_FLOAT) ?: null,
  'bedrooms' => filter_input(INPUT_GET, 'bedrooms', FILTER_VALIDATE_INT) ?: null,
  'keyword' => trim((string)($_GET['keyword'] ?? '')) ?: null,
  'sort' => in_array($_GET['sort'] ?? '', ['price_asc', 'price_desc', 'newest'], true) ? $_GET['sort'] : null,
];

$lgas  = $filters['state_id'] ? Property::lgasByState((int)$filters['state_id']) : [];
$areas = $filters['lga_id']   ? Property::areasByLga((int)$filters['lga_id'])   : [];

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

try {
  $results = Property::rankedFeed($filters, $page, $perPage);
  $total = Property::searchCount($filters);
  $dbReady = true;
} catch (Throwable $e) {
  $results = [];
  $total = 0;
  $dbReady = false;
}

$pdo = null;
$states = [];
$propertyTypes = [];
if ($dbReady) {
  $pdo = Database::connection();
  $states = $pdo->query('SELECT id, name FROM states ORDER BY name')->fetchAll();
  $propertyTypes = $pdo->query('SELECT id, name FROM property_types ORDER BY name')->fetchAll();
}

/* =====================================================================
 * SPONSORED BANNER (paid listing ads). First page only.
 * Filter purpose = lease -> only lease ads, rent -> only rent ads, etc.
 * No purpose filter -> ads of every purpose.
 * ===================================================================== */
$lAds = [];
$lOpen = null;
$lNext = null;   // next opening date for the selected purpose when its slots are full
if ($dbReady && $page === 1) {
  try {
    listingAdsActivateDue($pdo);   // flips due queued ads to live (throttled to once a minute)
    $lAds = listingAdsLoad($pdo, $filters['purpose'], 6);
    if ($filters['purpose']) {
      $lOpen = max(0, LISTING_AD_SLOTS - listingAdSlotsUsed($pdo, $filters['purpose']));
      if ($lOpen < 1) [$lNext] = listingAdNextStart($pdo, $filters['purpose']);
    }
  } catch (Throwable $e) {
    $lAds = [];
  }
}
$lBookUrl  = Auth::check() ? url('listing-ads.php') : url('login.php');
$lPhoneTel = preg_replace('/[^\d+]/', '', LISTING_AD_PHONE);
$lWaUrl    = 'https://wa.me/' . ltrim($lPhoneTel, '+') . '?text=' . rawurlencode("Hello, I'd like to advertise a listing on the Browse Properties page.");
$lImg      = fn(string $path): string => preg_match('#^(https?:)?//#i', $path) ? $path : url($path);
$lPrice    = function (array $p): string {
  $suffix = ['per_year' => ' / year', 'per_month' => ' / month', 'per_night' => ' / night'][$p['price_period'] ?? ''] ?? '';
  return money((float)$p['price']) . $suffix;
};
$lTotalSlides = count($lAds) + 1;   // + "Advertise here" slide

include __DIR__ . '/includes/header.php';
?>

<style>
  /* ---------- sponsored banner (browse page) ---------- */
  .lad-carousel {
    position: relative;
    height: 260px;
    border-radius: 1rem;
    overflow: hidden;
    background: #1b1f24;
    box-shadow: 0 6px 18px rgba(10, 22, 40, .18);
  }

  .lad-carousel .carousel-inner,
  .lad-carousel .carousel-item {
    height: 100%;
  }

  .lad-slide {
    position: relative;
    display: flex;
    align-items: center;
    height: 100%;
    color: #fff;
    text-decoration: none;
    overflow: hidden;
  }

  .lad-slide:hover {
    color: #fff;
  }

  .lad-content {
    position: relative;
    z-index: 2;
    flex: 0 0 60%;
    max-width: 60%;
    padding: 1.5rem 3.25rem 2.5rem;
  }

  .lad-eyebrow {
    font-size: .72rem;
    letter-spacing: .06em;
    text-transform: uppercase;
    font-weight: 600;
    color: #8ff0c6;
  }

  .lad-price {
    font-weight: 800;
    font-size: 2rem;
    line-height: 1.1;
    margin: .5rem 0 .2rem;
  }

  .lad-title {
    font-weight: 600;
    font-size: 1.05rem;
    margin: 0 0 .25rem;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .lad-loc {
    font-size: .85rem;
    opacity: .85;
  }

  .lad-fees {
    display: flex;
    flex-wrap: wrap;
    gap: .25rem 1rem;
    font-size: .8rem;
    opacity: .9;
    margin-top: .25rem;
  }

  .lad-cta {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    margin-top: .9rem;
    padding: .5rem 1.15rem;
    border-radius: 999px;
    background: #fff;
    color: #0a1628;
    font-weight: 700;
    font-size: .85rem;
  }

  .lad-tag {
    font-size: .68rem;
  }

  .lad-media {
    position: absolute;
    inset: 0;
    z-index: 0;
    overflow: hidden;
  }

  .lad-media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform .5s ease;
  }

  a.lad-slide:hover .lad-media img {
    transform: scale(1.04);
  }

  /* thin neutral shade (no colour) so the white text stays readable on any photo */
  .lad-shade {
    position: absolute;
    inset: 0;
    z-index: 1;
    pointer-events: none;
    background: linear-gradient(to right, rgba(0, 0, 0, .62) 0%, rgba(0, 0, 0, .35) 45%, rgba(0, 0, 0, 0) 75%);
  }

  .lad-noimg {
    width: 100%;
    height: 100%;
    display: grid;
    place-items: center;
    font-size: 4rem;
    opacity: .2;
  }

  .lad-flag {
    position: absolute;
    top: .8rem;
    right: 3.4rem;
    z-index: 3;
    font-size: .65rem;
    padding: .15rem .5rem;
    border-radius: .25rem;
    background: rgba(0, 0, 0, .45);
    color: #fff;
  }

  /* company "advertise here" slide */
  .lad-house {
    background: linear-gradient(120deg, #0a1628 0%, #0b2a3d 55%, #0b3d2e 100%);
  }

  .lad-house .lad-media {
    inset: 0 0 0 auto;
    width: 45%;
    display: grid;
    place-items: center;
    font-size: 8rem;
    color: rgba(255, 255, 255, .08);
  }

  .lad-house .lad-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    color: #8ff0c6;
  }

  /* specific selector beats the global h3 colour/font */
  .lad-slide.lad-house .lad-house-title {
    color: #fff;
    font-family: inherit;
    font-weight: 800;
    font-size: 1.75rem;
    line-height: 1.2;
    margin: .6rem 0 .75rem;
  }

  .lad-house .lad-house-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem .75rem;
    margin: 0 0 1.1rem;
    color: #fff;
    opacity: 1;
  }

  .lad-house-pill {
    background: rgba(255, 255, 255, .14);
    border: 1px solid rgba(255, 255, 255, .22);
    border-radius: 999px;
    padding: .25rem .8rem;
    font-size: .85rem;
    font-weight: 700;
  }

  .lad-house-slots {
    font-size: .85rem;
    color: #8ff0c6;
    font-weight: 600;
  }

  .lad-house-slots.is-full {
    color: #ffd27a;
  }

  .lad-actions {
    display: flex;
    flex-wrap: wrap;
    gap: .6rem;
  }

  .lad-actions .lad-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    padding: .55rem 1.2rem;
    border-radius: 999px;
    font-size: .85rem;
    line-height: 1;
    border: 0;
  }

  .lad-actions .btn-light {
    background: #fff;
    color: #0a1628;
  }

  .lad-actions .btn-light:hover {
    background: #e9f7f1;
  }

  /* dots (pill, like the reference) + arrows */
  .lad-carousel .carousel-indicators {
    z-index: 6;
    width: fit-content;
    margin: 0 auto .8rem;
    padding: 5px 10px;
    border-radius: 999px;
    background: rgba(255, 255, 255, .18);
    align-items: center;
  }

  .lad-carousel .carousel-indicators [data-bs-target] {
    width: 8px;
    height: 8px;
    margin: 0 4px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background-color: #fff;
    opacity: .55;
    transition: width .25s, opacity .25s;
  }

  .lad-carousel .carousel-indicators .active {
    width: 22px;
    border-radius: 999px;
    opacity: 1;
  }

  .lad-carousel .carousel-control-prev,
  .lad-carousel .carousel-control-next {
    z-index: 6;
    width: 40px;
    height: 40px;
    top: 50%;
    bottom: auto;
    transform: translateY(-50%);
    margin: 0 .7rem;
    border-radius: 50%;
    background: rgba(255, 255, 255, .14);
    opacity: 1;
  }

  .lad-carousel .carousel-control-prev:hover,
  .lad-carousel .carousel-control-next:hover {
    background: rgba(255, 255, 255, .28);
  }

  .lad-carousel .carousel-control-prev-icon,
  .lad-carousel .carousel-control-next-icon {
    width: 1rem;
    height: 1rem;
  }

  @media (max-width: 767.98px) {
    .lad-carousel {
      height: 300px;
    }

    .lad-content {
      flex-basis: 100%;
      max-width: 100%;
      padding: 1.25rem 2.75rem 2.75rem;
    }

    .lad-shade {
      background: linear-gradient(to top, rgba(0, 0, 0, .75) 0%, rgba(0, 0, 0, .45) 60%, rgba(0, 0, 0, .25) 100%);
    }

    .lad-house .lad-media {
      width: 100%;
    }

    .lad-price {
      font-size: 1.6rem;
    }

    .lad-slide.lad-house .lad-house-title {
      font-size: 1.4rem;
    }

    .lad-flag {
      right: .8rem;
      top: .6rem;
    }
  }

  @media (prefers-reduced-motion: reduce) {
    .lad-media img {
      transition: none;
    }
  }
</style>

<section class="bg-ex-navy py-4" style="padding: 20px !important">
  <div class="container">
    <h1 class="h3 text-white mb-0">Browse Properties</h1>
    <p class="text-white-50 mb-0 small"><?= number_format($total) ?> properties found</p>
  </div>
</section>

<div class="container py-4">
  <div class="row g-4">
    <div class="col-lg-3">
      <form method="get" class="card-ex p-3 mb-4">
        <h6 class="fw-bold mb-3">Filter Results</h6>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Keyword</label>
          <input type="text" name="keyword" class="form-control form-control-sm" value="<?= e($filters['keyword'] ?? '') ?>" placeholder="Location, title...">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Purpose</label>
          <select name="purpose" class="form-select form-select-sm">
            <option value="">Any</option>
            <option value="sale" <?= $filters['purpose'] === 'sale' ? 'selected' : '' ?>>For Sale</option>
            <option value="rent" <?= $filters['purpose'] === 'rent' ? 'selected' : '' ?>>For Rent</option>
            <option value="lease" <?= $filters['purpose'] === 'lease' ? 'selected' : '' ?>>For Lease</option>
            <option value="shortlet" <?= $filters['purpose'] === 'shortlet' ? 'selected' : '' ?>>Short-let</option>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Property Type</label>
          <select name="property_type_id" class="form-select form-select-sm">
            <option value="">Any</option>
            <?php foreach ($propertyTypes as $pt): ?>
              <option value="<?= (int)$pt['id'] ?>" <?= $filters['property_type_id'] == $pt['id'] ? 'selected' : '' ?>><?= e($pt['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold">State</label>
          <select name="state_id" id="filterState" class="form-select form-select-sm">
            <option value="">Any</option>
            <?php foreach ($states as $st): ?>
              <option value="<?= (int)$st['id'] ?>" <?= $filters['state_id'] == $st['id'] ? 'selected' : '' ?>><?= e($st['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold">City / LGA</label>
          <select name="lga_id" id="filterLga" class="form-select form-select-sm" <?= empty($lgas) ? 'disabled' : '' ?>>
            <option value="">Any</option>
            <?php foreach ($lgas as $l): ?>
              <option value="<?= (int)$l['id'] ?>" <?= $filters['lga_id'] == $l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold">Area</label>
          <select name="area_id" id="filterArea" class="form-select form-select-sm" <?= empty($areas) ? 'disabled' : '' ?>>
            <option value="">Any</option>
            <?php foreach ($areas as $a): ?>
              <option value="<?= (int)$a['id'] ?>" <?= $filters['area_id'] == $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Min Price</label>
            <input type="number" name="min_price" class="form-control form-control-sm" value="<?= e((string)($filters['min_price'] ?? '')) ?>">
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Max Price</label>
            <input type="number" name="max_price" class="form-control form-control-sm" value="<?= e((string)($filters['max_price'] ?? '')) ?>">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Min Bedrooms</label>
          <select name="bedrooms" class="form-select form-select-sm">
            <option value="">Any</option>
            <?php foreach ([1, 2, 3, 4, 5] as $bd): ?>
              <option value="<?= $bd ?>" <?= $filters['bedrooms'] == $bd ? 'selected' : '' ?>><?= $bd ?>+</option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-ex-green w-100 btn-sm">Search</button>
        <a href="<?= url('properties.php') ?>" class="btn btn-link btn-sm w-100 mt-1">Clear Filters</a>
      </form>

    </div>

    <div class="col-lg-9">

      <?php if ($dbReady && $page === 1): ?>
        <!-- SPONSORED BANNER: Bootstrap autoplay is OFF; one JS timer advances it every 5s -->
        <div id="listingAdBanner" class="carousel slide lad-carousel mb-4" aria-label="Sponsored properties"
          data-bs-interval="false" data-bs-pause="false" data-bs-wrap="true"
          data-ad-autoplay="<?= $lTotalSlides > 1 ? '1' : '0' ?>">

          <?php if ($lTotalSlides > 1): ?>
            <div class="carousel-indicators">
              <?php for ($i = 0; $i < $lTotalSlides; $i++): ?>
                <button type="button" data-bs-target="#listingAdBanner" data-bs-slide-to="<?= $i ?>"
                  class="<?= $i === 0 ? 'active' : '' ?>" <?= $i === 0 ? 'aria-current="true"' : '' ?>
                  aria-label="Slide <?= $i + 1 ?>"></button>
              <?php endfor; ?>
            </div>
          <?php endif; ?>

          <div class="carousel-inner">
            <?php foreach ($lAds as $i => $p):
              $meta = LISTING_AD_PURPOSES[$p['listing_purpose']] ?? ['badge' => strtoupper($p['listing_purpose']), 'class' => 'bg-secondary']; ?>
              <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
                <a href="<?= url('property.php?slug=' . urlencode($p['slug'])) ?>" class="lad-slide">
                  <div class="lad-content">
                    <span class="badge lad-tag <?= e($meta['class']) ?>"><?= e($meta['badge']) ?></span>
                    <div class="lad-price"><?= e($lPrice($p)) ?></div>
                    <div class="lad-title"><?= e($p['title']) ?></div>
                    <div class="lad-loc">
                      <i class="bi bi-geo-alt"></i> <?= e($p['area_name'] ?? '') ?>
                      <?php if (!empty($p['bedrooms'])): ?> &nbsp;•&nbsp; <?= (int)$p['bedrooms'] ?> Beds<?php endif; ?>
                      <?php if (!empty($p['bathrooms'])): ?> &nbsp;•&nbsp; <?= (int)$p['bathrooms'] ?> Baths<?php endif; ?>
                    </div>

                    <?php if (!empty($p['agent_fee']) || !empty($p['caution_fee'])): ?>
                      <div class="lad-fees">
                        <?php if (!empty($p['agent_fee'])): ?>
                          <span><i class="bi bi-person-badge"></i> Agent fee: <?= money((float)$p['agent_fee']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($p['caution_fee'])): ?>
                          <span><i class="bi bi-shield-check"></i> Caution fee: <?= money((float)$p['caution_fee']) ?></span>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>

                    <span class="lad-cta">View property <i class="bi bi-arrow-right"></i></span>
                  </div>
                  <div class="lad-media">
                    <?php if (!empty($p['image'])): ?>
                      <img src="<?= e($lImg($p['image'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy">
                    <?php else: ?>
                      <div class="lad-noimg"><i class="bi bi-image"></i></div>
                    <?php endif; ?>
                  </div>
                  <span class="lad-shade"></span>
                  <span class="lad-flag">Sponsored</span>
                </a>
              </div>
            <?php endforeach; ?>

            <!-- Company slide (always last; active when there are no ads) -->
            <div class="carousel-item <?= empty($lAds) ? 'active' : '' ?>">
              <div class="lad-slide lad-house">
                <div class="lad-content">
                  <span class="lad-eyebrow"><i class="bi bi-megaphone-fill"></i> Advertise with EstateXchange</span>
                  <h3 class="lad-house-title">Get your listing seen first</h3>
                  <p class="lad-house-meta">
                    <span class="lad-house-pill">₦<?= number_format(LISTING_AD_PRICE) ?> for <?= (int)LISTING_AD_DAYS ?> days</span>
                    <?php if ($filters['purpose'] && $lOpen !== null): ?>
                      <span class="lad-house-slots <?= $lOpen > 0 ? '' : 'is-full' ?>">
                        <?= $lOpen > 0
                          ? $lOpen . ' of ' . LISTING_AD_SLOTS . ' ' . e(LISTING_AD_PURPOSES[$filters['purpose']]['label']) . ' slots open'
                          : 'Full &middot; next opening ' . ($lNext ? e(date('M j, Y', strtotime($lNext))) : 'soon') ?>
                      </span>
                    <?php else: ?>
                      <span class="lad-house-slots">Shows on the filter that matches your listing</span>
                    <?php endif; ?>
                  </p>
                  <div class="lad-actions">
                    <a class="btn btn-light btn-sm fw-semibold lad-btn" href="<?= e($lBookUrl) ?>">Advertise now <i class="bi bi-arrow-right"></i></a>
                    <a class="btn btn-ex-green btn-sm fw-semibold lad-btn" href="<?= e($lWaUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> WhatsApp</a>
                  </div>
                </div>
                <div class="lad-media"><i class="bi bi-buildings"></i></div>
                <span class="lad-flag"><?= ($lOpen !== null && $lOpen < 1) ? 'Fully booked' : 'Your ad here' ?></span>
              </div>
            </div>
          </div>

          <?php if ($lTotalSlides > 1): ?>
            <button class="carousel-control-prev" type="button" data-bs-target="#listingAdBanner" data-bs-slide="prev">
              <span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span>
            </button>
            <button class="carousel-control-next" type="button" data-bs-target="#listingAdBanner" data-bs-slide="next">
              <span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span>
            </button>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="d-flex justify-content-end mb-3">
        <?php $currentSort = $filters['sort'] ?? ''; ?>
        <form method="get" class="d-flex align-items-center gap-2">
          <?php foreach ($_GET as $k => $v):
            if ($k === 'sort' || $k === 'page' || is_array($v)) continue; ?>
            <input type="hidden" name="<?= e($k) ?>" value="<?= e((string)$v) ?>">
          <?php endforeach; ?>
          <label class="small text-ex-muted mb-0" for="sortSelect">Sort by</label>
          <select id="sortSelect" name="sort" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
            <option value="" <?= $currentSort === '' ? 'selected' : '' ?>>Sort</option>
            <option value="newest" <?= $currentSort === 'newest'     ? 'selected' : '' ?>>Newest</option>
            <option value="price_asc" <?= $currentSort === 'price_asc'  ? 'selected' : '' ?>>Price: Low to High</option>
            <option value="price_desc" <?= $currentSort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
          </select>
        </form>
      </div>

      <?php if (!$dbReady): ?>
        <div class="alert alert-warning small">Database not connected. Please check configuration.</div>
      <?php elseif (empty($results)): ?>
        <div class="text-center py-5">
          <i class="bi bi-search fs-1 text-ex-muted"></i>
          <h5 class="mt-3">No properties match your filters</h5>
          <p class="text-ex-muted">Try adjusting your search criteria.</p>
        </div>
      <?php else: ?>
        <div class="row g-4">
          <?php foreach ($results as $p): ?>
            <div class="col-sm-6 col-lg-4">
              <a href="<?= url('property.php?slug=' . urlencode($p['slug'])) ?>" class="text-decoration-none text-dark">
                <div class="property-card">
                  <div class="img-wrap">
                    <?php if (!empty($p['image'])): ?>
                      <img src="<?= e(url($p['image'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy">
                    <?php else: ?>
                      <div class="d-flex align-items-center justify-content-center h-100 bg-light text-ex-muted"><i class="bi bi-image fs-1"></i></div>
                    <?php endif; ?>
                    <span class="badge badge-purpose bg-<?= $p['listing_purpose'] === 'sale' ? 'success' : 'primary' ?>">
                      <?= $p['listing_purpose'] === 'sale' ? 'FOR SALE' : strtoupper($p['listing_purpose']) ?>
                    </span>
                    <span class="fav-btn" data-fav-btn data-property-id="<?= (int)$p['id'] ?>"><i class="bi <?= (Auth::check() && Property::isFavorited((int)Auth::user()['id'], (int)$p['id'])) ? 'bi-heart-fill text-danger' : 'bi-heart' ?>"></i></span>
                  </div>
                  <div class="p-3">
                    <div class="price mb-1"><?= money((float)$p['price']) ?><?= $p['listing_purpose'] === 'rent' ? ' <span class="fs-6 fw-normal text-ex-muted">/ year</span>' : '' ?></div>
                    <div class="fw-semibold small mb-1"><?= e($p['title']) ?></div>
                    <div class="meta mb-2"><i class="bi bi-geo-alt"></i> <?= e($p['area_name'] ?? $p['state_name'] ?? '') ?></div>

                    <?php if (!empty($p['agent_fee']) || !empty($p['caution_fee'])): ?>
                      <div class="d-flex flex-wrap gap-3 text-ex-muted small mb-2">
                        <?php if (!empty($p['agent_fee'])): ?>
                          <span><i class="bi bi-person-badge"></i> Agent fee: <?= money((float)$p['agent_fee']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($p['caution_fee'])): ?>
                          <span><i class="bi bi-shield-check"></i> Caution fee: <?= money((float)$p['caution_fee']) ?></span>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>

                    <div class="d-flex gap-3 text-ex-muted small">
                      <?php if (!empty($p['bedrooms'])): ?><span><i class="bi bi-door-closed"></i> <?= (int)$p['bedrooms'] ?> Beds</span><?php endif; ?>
                      <?php if (!empty($p['bathrooms'])): ?><span><i class="bi bi-droplet"></i> <?= (int)$p['bathrooms'] ?> Baths</span><?php endif; ?>
                      <?php if (!empty($p['property_size_sqm'])): ?><span><i class="bi bi-arrows-angle-expand"></i> <?= (int)$p['property_size_sqm'] ?> sqm</span><?php endif; ?>
                    </div>
                  </div>
                </div>
              </a>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="mt-4"><?= render_pagination($page, $total, $perPage) ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div id="fav-toast" style="
  position: fixed;
  top: 24px;
  right: 24px;
  z-index: 1080;
  padding: 12px 20px;
  border-radius: 8px;
  font-size: 0.875rem;
  font-weight: 600;
  color: #fff;
  background-color: var(--ex-green);
  box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1), 0 4px 6px -4px rgba(0,0,0,0.1);
  opacity: 0;
  transform: translateY(-12px);
  transition: all 0.3s ease;
  pointer-events: none;
"></div>

<script>
  (function() {
    const endpoint = <?= json_encode(url('location-options.php')) ?>;
    const state = document.getElementById('filterState');
    const lga = document.getElementById('filterLga');
    const area = document.getElementById('filterArea');

    function fill(select, rows) {
      select.innerHTML = '<option value="">Any</option>';
      rows.forEach(r => select.add(new Option(r.name, r.id)));
      select.disabled = rows.length === 0;
    }

    async function load(type, id) {
      if (!id) return [];
      try {
        const res = await fetch(endpoint + '?type=' + type + '&id=' + encodeURIComponent(id));
        return res.ok ? await res.json() : [];
      } catch (e) {
        return [];
      }
    }

    state.addEventListener('change', async () => {
      fill(area, []);
      fill(lga, await load('lgas', state.value));
    });

    lga.addEventListener('change', async () => {
      fill(area, await load('areas', lga.value));
    });
  })();
</script>

<!-- SPONSORED BANNER: constant 5-second loop, never paused by hover/touch/clicks -->
<script>
  (function() {
    const INTERVAL = 5000;

    function initBanner() {
      if (!window.bootstrap) return;
      const el = document.querySelector('#listingAdBanner[data-ad-autoplay="1"]');
      if (!el) return;

      const carousel = bootstrap.Carousel.getOrCreateInstance(el, {
        interval: false,
        pause: false,
        wrap: true,
        touch: true
      });
      let timer = null;
      const stop = () => {
        if (timer) {
          clearInterval(timer);
          timer = null;
        }
      };
      const start = () => {
        stop();
        timer = setInterval(() => carousel.next(), INTERVAL);
      };

      // Any slide change (auto, arrow, dot, swipe) restarts the clock: next slide is always 5s later
      el.addEventListener('slid.bs.carousel', start);
      document.addEventListener('visibilitychange', () => document.hidden ? stop() : start());
      start();
    }

    if (document.readyState === 'complete') initBanner();
    else window.addEventListener('load', initBanner);
  })();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>