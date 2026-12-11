<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/includes/home-ads-config.php';   // HOME_AD_SPOTS (names, prices, slots)

$pageTitle = 'Find. Buy. Rent. Your Perfect Property Journey';

try {
  $stats = Property::platformStats();
  $dbReady = true;
} catch (Throwable $e) {
  $dbReady = false;
  $stats = ['agents' => 0, 'properties' => 0, 'clients' => 0, 'cities' => 0];
}

$cities = [
  'Abuja', 'Port Harcourt', 'Enugu', 'Benin', 'Warri', 'Asaba',
  'Ibadan', 'Bayelsa', 'Owerri', 'Umuahia', 'Lagos', 'Calabar'
];

$categories = [
  ['icon' => 'bi-house', 'label' => 'Houses', 'sub' => 'For Sale & Rent', 'link' => 'properties.php?type=house'],
  ['icon' => 'bi-buildings', 'label' => 'Apartments', 'sub' => 'For Rent & Sale', 'link' => 'properties.php?type=apartment'],
  ['icon' => 'bi-signpost-split', 'label' => 'Land', 'sub' => 'For Sale', 'link' => 'properties.php?type=land'],
  ['icon' => 'bi-shop', 'label' => 'Commercial', 'sub' => 'Spaces', 'link' => 'properties.php?type=office'],
  ['icon' => 'bi-key', 'label' => 'Short-let', 'sub' => '& Vacation Rentals', 'link' => 'properties.php?type=short-let'],
  ['icon' => 'bi-building-add', 'label' => 'New Homes', 'sub' => '& Developments', 'link' => 'estates.php'],
];

/* =====================================================================
 * SPONSORED ADS (paid spots A / B / C from home_page_ads)
 * ===================================================================== */

// ---- Company details shown on the "Advertise here" slide --------------
$adCompany  = 'EstateXchange';
$adPhone    = '+234 800 000 0000';                       // CHANGE ME: your booking number (international format)
$adPhoneTel = preg_replace('/[^\d+]/', '', $adPhone);
$adWaUrl    = 'https://wa.me/' . ltrim($adPhoneTel, '+') . '?text=' . rawurlencode("Hello, I'd like to book a homepage ad spot on {$adCompany}.");
$adBookUrl  = Auth::check() ? url('home-ads.php') : url('login.php');

// ---- Finds where your property photos are stored (table + column) ------
$adDetectImageSql = function (PDO $pdo): ?string {
  $tables    = ['property_images', 'property_photos', 'property_media', 'property_gallery', 'listing_images', 'property_pictures', 'property_files'];
  $pathCols  = ['watermarked_path', 'image_path', 'file_path', 'path', 'image_url', 'photo_path', 'url', 'image', 'filename', 'file_name'];
  $orderCols = ['is_primary', 'is_cover', 'is_main', 'sort_order', 'position', 'id'];

  $in = implode(',', array_fill(0, count($tables), '?'));
  $st = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)");
  $st->execute($tables);
  $cols = [];
  foreach ($st->fetchAll(PDO::FETCH_NUM) as [$t, $c]) $cols[$t][] = $c;

  foreach ($tables as $t) {
    if (empty($cols[$t]) || !in_array('property_id', $cols[$t], true)) continue;
    foreach ($pathCols as $pc) {
      if (!in_array($pc, $cols[$t], true)) continue;
      $order = [];
      foreach ($orderCols as $oc) {
        if (in_array($oc, $cols[$t], true)) $order[] = "i.`{$oc}` " . (str_starts_with($oc, 'is_') ? 'DESC' : 'ASC');
      }
      $orderSql = $order ? 'ORDER BY ' . implode(', ', $order) : '';
      return "(SELECT i.`{$pc}` FROM `{$t}` i WHERE i.property_id = p.id {$orderSql} LIMIT 1)";
    }
  }
  return null;
};

// ---- Loader: live, paid ads for a spot --------------------------------
$adLoad = function (PDO $pdo, string $spot, int $limit, bool $withArea, ?string $imageSql): array {
  $extra = ($withArea ? ", a.name AS area_name" : ", NULL AS area_name")
         . ($imageSql ? ", {$imageSql} AS image" : ", NULL AS image");
  $join  = $withArea ? "LEFT JOIN areas a ON a.id = p.area_id" : "";
  $st = $pdo->prepare(
    "SELECT p.id, p.title, p.slug, p.listing_purpose, p.price, p.price_period, p.bedrooms, p.bathrooms {$extra}
       FROM home_page_ads h
       JOIN properties p ON p.id = h.property_id AND p.status = 'published' AND p.deleted_at IS NULL
       {$join}
      WHERE h.spot = :spot AND h.status IN ('active','queued') AND h.starts_at <= NOW() AND h.ends_at > NOW()
      ORDER BY h.starts_at ASC
      LIMIT :lim"
  );
  $st->bindValue(':spot', $spot);
  $st->bindValue(':lim', $limit, PDO::PARAM_INT);
  $st->execute();
  return $st->fetchAll(PDO::FETCH_ASSOC);
};

$adSpots    = ['a' => 'adSlider', 'b' => 'adSideB', 'c' => 'adSideC'];
$adData     = ['a' => [], 'b' => [], 'c' => []];
$adImageSql = null;
try {
  $adPdo = Database::connection();
  homeAdsActivateDue($adPdo); 
  try { $adImageSql = $adDetectImageSql($adPdo); } catch (Throwable $e) { $adImageSql = null; }

  foreach ($adSpots as $spot => $id) {
    $limit = (int)HOME_AD_SPOTS[$spot]['slots'];
    // Try the richest query first; fall back step by step so ads always show
    foreach ([[true, $adImageSql], [false, $adImageSql], [true, null], [false, null]] as [$withArea, $img]) {
      try { $adData[$spot] = $adLoad($adPdo, $spot, $limit, $withArea, $img); break; } catch (Throwable $e) { /* try next */ }
    }
  }
} catch (Throwable $e) {
  // no DB: only the "Advertise here" slides are shown
}

// Absolute links stay as they are; relative paths go through url()
$adImgSrc = fn(string $path): string => preg_match('#^(https?:)?//#i', $path) ? $path : url($path);

// ---- Display helpers ---------------------------------------------------
$adLink  = fn(array $p) => !empty($p['slug']) ? url('property.php?slug=' . urlencode($p['slug'])) : '#';
$adPrice = function (array $p): string {
  $suffix = ['per_year' => ' / year', 'per_month' => ' / month', 'per_night' => ' / night'][$p['price_period'] ?? ''] ?? '';
  return money((float)$p['price']) . $suffix;
};
$adBadge = fn(array $p) => match ($p['listing_purpose']) {
  'sale' => 'FOR SALE', 'rent' => 'FOR RENT', 'lease' => 'FOR LEASE', default => 'SHORT-LET',
};
$adBadgeClass = fn(array $p) => match ($p['listing_purpose']) {
  'sale' => 'bg-success', 'rent' => 'bg-primary', 'lease' => 'bg-warning text-dark', default => 'bg-info text-dark',
};

// ---- Company "Advertise here" slide (always the first slide) ----------
$adHouseSlide = function (string $spot, int $open, bool $large) use ($adCompany, $adPhone, $adPhoneTel, $adWaUrl, $adBookUrl) {
  $cfg  = HOME_AD_SPOTS[$spot];
  $full = $open < 1;
  ?>
  <div class="ad-house <?= $large ? 'ad-house-lg' : 'ad-house-sm' ?>">
    <span class="ad-flag"><?= $full ? 'Fully booked' : 'Your ad here' ?></span>
    <div class="ad-house-inner">
      <span class="ad-house-eyebrow"><i class="bi bi-megaphone-fill"></i> Advertise with <?= e($adCompany) ?></span>
      <?php if ($large): ?>
        <h3 class="ad-house-title">Put your property in front of serious buyers &amp; renters</h3>
        <p class="ad-house-meta">
          <strong><?= e($cfg['name']) ?></strong> &nbsp;•&nbsp; ₦<?= number_format($cfg['price']) ?> for <?= (int)$cfg['days'] ?> days
          &nbsp;•&nbsp; <?= $full ? 'Join the waiting list' : $open . ' of ' . (int)$cfg['slots'] . ' slots open' ?>
        </p>
        <div class="ad-house-actions">
          <a class="btn btn-light fw-semibold" href="tel:<?= e($adPhoneTel) ?>"><i class="bi bi-telephone-fill"></i> Call <?= e($adPhone) ?> to book</a>
          <a class="btn btn-ex-green fw-semibold" href="<?= e($adWaUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> WhatsApp</a>
          <a class="btn btn-outline-ex" href="<?= e($adBookUrl) ?>">Book online <i class="bi bi-arrow-right"></i></a>
        </div>
      <?php else: ?>
        <h3 class="ad-house-title">Advertise here</h3>
        <p class="ad-house-meta">₦<?= number_format($cfg['price']) ?> / <?= (int)$cfg['days'] ?> days &nbsp;•&nbsp; <?= $full ? 'Waiting list' : $open . ' of ' . (int)$cfg['slots'] . ' open' ?></p>
        <div class="ad-house-actions">
          <a class="btn btn-light btn-sm fw-semibold" href="tel:<?= e($adPhoneTel) ?>"><i class="bi bi-telephone-fill"></i> <?= e($adPhone) ?></a>
          <a class="btn btn-ex-green btn-sm" href="<?= e($adWaUrl) ?>" target="_blank" rel="noopener" aria-label="Book on WhatsApp"><i class="bi bi-whatsapp"></i></a>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php };

// ---- Carousel renderer -------------------------------------------------
$adCarousel = function (string $spot, string $id, array $ads) use ($adHouseSlide, $adLink, $adPrice, $adBadge, $adBadgeClass, $adImgSrc) {
  $large = $spot === 'a';
  $open  = max(0, (int)HOME_AD_SPOTS[$spot]['slots'] - count($ads));
  $total = count($ads) + 1;   // + company slide
  $linkClass = $large ? 'ad-slide' : 'ad-side';
  ?>
  <!-- Bootstrap autoplay is OFF on purpose: a single JS timer (see bottom of page) advances every carousel every 5s -->
  <div id="<?= e($id) ?>" class="carousel slide ad-carousel <?= $large ? 'ad-carousel-main' : 'ad-carousel-side' ?>"
    data-bs-interval="false" data-bs-pause="false" data-bs-wrap="true"
    data-ad-autoplay="<?= $total > 1 ? '1' : '0' ?>">
    <?php if ($total > 1): ?>
      <div class="carousel-indicators">
        <?php for ($i = 0; $i < $total; $i++): ?>
          <button type="button" data-bs-target="#<?= e($id) ?>" data-bs-slide-to="<?= $i ?>"
            class="<?= $i === 0 ? 'active' : '' ?>" <?= $i === 0 ? 'aria-current="true"' : '' ?>
            aria-label="Slide <?= $i + 1 ?>"></button>
        <?php endfor; ?>
      </div>
    <?php endif; ?>

    <div class="carousel-inner">
      <div class="carousel-item active">
        <?php $adHouseSlide($spot, $open, $large); ?>
      </div>

      <?php foreach ($ads as $p): ?>
        <div class="carousel-item">
          <a href="<?= e($adLink($p)) ?>" class="<?= $linkClass ?>">
            <?php if (!empty($p['image'])): ?>
              <img src="<?= e($adImgSrc($p['image'])) ?>" alt="<?= e($p['title']) ?>">
            <?php else: ?>
              <div class="ad-noimg"><i class="bi bi-image"></i></div>
            <?php endif; ?>
            <span class="ad-shade"></span>
            <span class="badge ad-tag <?= $adBadgeClass($p) ?>"><?= $adBadge($p) ?></span>
            <span class="ad-flag">Sponsored</span>
            <span class="ad-body">
              <span class="d-block ad-price"><?= e($adPrice($p)) ?></span>
              <span class="d-block ad-title <?= $large ? '' : 'text-truncate' ?>"><?= e($p['title']) ?></span>
              <span class="d-block ad-loc"><i class="bi bi-geo-alt"></i> <?= e($p['area_name'] ?? '') ?>
                <?php if ($large && !empty($p['bedrooms'])): ?> &nbsp;•&nbsp; <?= (int)$p['bedrooms'] ?> Beds<?php endif; ?>
                <?php if ($large && !empty($p['bathrooms'])): ?> &nbsp;•&nbsp; <?= (int)$p['bathrooms'] ?> Baths<?php endif; ?>
              </span>
              <?php if ($large): ?><span class="ad-cta">View property</span><?php endif; ?>
            </span>
          </a>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($total > 1): ?>
      <button class="carousel-control-prev" type="button" data-bs-target="#<?= e($id) ?>" data-bs-slide="prev">
        <span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span>
      </button>
      <button class="carousel-control-next" type="button" data-bs-target="#<?= e($id) ?>" data-bs-slide="next">
        <span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span>
      </button>
    <?php endif; ?>
  </div>
<?php };

include __DIR__ . '/includes/header.php';
?>

<!-- HERO -->
<section class="hero py-5">
  <div class="container py-4">
    <div class=" align-items-center g-5">
      <div class="">
        <div class="hero-eyebrow mb-2">
          <a href="properties.php" style="color: inherit; text-decoration: none;">Find.</a>
          <a href="properties.php?purpose=sale" style="color: inherit; text-decoration: none;">Buy.</a>
          <a href="properties.php?purpose=rent" style="color: inherit; text-decoration: none;">Rent.</a>
        </div>
        <h1 class="display-5 mb-3">Properties <span class="text-ex-green">Without Borders</span></h1>
        <p class="mb-4" style="color:#c9d2dc;max-width:520px">EstateXchange is a smart real estate platform that connects buyers, renters, and investors with verified agents.</p>
        <div class="d-flex gap-2 flex-wrap">
          <a href="properties.php" class="btn btn-ex-green px-4 py-2">Explore Properties <i class="bi bi-arrow-right"></i></a>
          <a href="<?= Auth::check() ? url('property-form.php') : url('register.php') ?>" class="btn btn-outline-ex px-4 py-2">List Your Property</a>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- SEARCH BAR -->
<div class="container">
  <div class="search-bar">
    <ul class="nav mb-3 gap-2" id="searchTabs">
      <li><a href="properties.php?purpose=sale" class="search-tab active" data-purpose="sale" style="text-decoration: none;"><i class="bi bi-house-add"></i> Buy</a></li>
      <li><a href="property-form.php" class="search-tab active" data-sell="sale" style="text-decoration: none;"><i class="bi bi-house-door"></i> Sell</a></li>
      <li><a href="properties.php?purpose=rent" class="search-tab" data-purpose="rent" style="text-decoration: none;"><i class="bi bi-key"></i> Rent</a></li>
      <li><a href="agents.php" class="search-tab" data-purpose="agents" style="text-decoration: none;"><i class="bi bi-people"></i> Agents</a></li>
    </ul>
    <form action="properties.php" method="get" class="row g-2">
      <input type="hidden" name="purpose" id="purposeInput" value="sale">
      <div class="col-md-5">
        <input type="text" name="keyword" class="form-control" placeholder="Search by location, city, neighbourhood or keyword">
      </div>
      <div class="col-md-3">
        <select name="property_type_id" class="form-select">
          <option value="">Property Type</option>
          <option value="1">House</option>
          <option value="2">Apartment</option>
          <option value="3">Duplex</option>
          <option value="4">Land</option>
        </select>
      </div>
      <div class="col-md-2">
        <select name="max_price" class="form-select">
          <option value="">Price Range</option>
          <option value="5000000">Under ₦5m</option>
          <option value="20000000">Under ₦20m</option>
          <option value="100000000">Under ₦100m</option>
        </select>
      </div>
      <div class="col-md-2">
        <button class="btn btn-ex-green w-100"><i class="bi bi-search"></i> Search</button>
      </div>
    </form>
  </div>
</div>

<!-- CATEGORIES -->
<section class="container py-5">
  <div class="row g-3">
    <?php foreach ($categories as $c): ?>
      <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= e($c['link']) ?>" class="category-pill">
          <span class="category-icon"><i class="bi <?= e($c['icon']) ?>"></i></span>
          <span>
            <span class="d-block fw-semibold small"><?= e($c['label']) ?></span>
            <span class="d-block text-ex-muted" style="font-size:.72rem"><?= e($c['sub']) ?></span>
          </span>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- SPONSORED PROPERTIES -->
<style>
  /* ---------- paid ad slides ---------- */
  .ad-slide,
  .ad-side {
    position: relative;
    display: block;
    height: 100%;
    overflow: hidden;
    color: #fff;
    text-decoration: none;
    background: linear-gradient(135deg, #0b3d2e, #14775a);
  }

  .ad-slide img,
  .ad-side img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .5s ease;
  }

  .ad-slide:hover img,
  .ad-side:hover img { transform: scale(1.04); }

  .ad-shade {
    position: absolute;
    inset: 0;
    background: linear-gradient(to top, rgba(0, 0, 0, .78) 0%, rgba(0, 0, 0, .25) 55%, rgba(0, 0, 0, 0) 100%);
  }

  .ad-body { position: absolute; left: 0; right: 0; bottom: 0; padding: 1.5rem 1.5rem 2.6rem; }
  .ad-side .ad-body { padding: 1rem 1rem 1.8rem; }
  .ad-price { font-weight: 700; font-size: 1.8rem; line-height: 1.1; }
  .ad-side .ad-price { font-size: 1.25rem; }
  .ad-title { font-weight: 600; font-size: 1.15rem; margin: .25rem 0; max-width: 36ch; }
  .ad-side .ad-title { font-size: .95rem; margin: .15rem 0; }
  .ad-loc { font-size: .85rem; opacity: .9; }

  .ad-cta {
    display: inline-block;
    margin-top: .75rem;
    padding: .45rem 1rem;
    border-radius: .5rem;
    background: #fff;
    color: #0b3d2e;
    font-weight: 600;
    font-size: .85rem;
  }

  .ad-tag { position: absolute; top: .9rem; left: .9rem; z-index: 2; }

  .ad-flag {
    position: absolute;
    top: .9rem;
    right: .9rem;
    z-index: 2;
    font-size: .65rem;
    padding: .15rem .45rem;
    border-radius: .25rem;
    background: rgba(0, 0, 0, .45);
    color: #fff;
  }

  .ad-slide:focus-visible,
  .ad-side:focus-visible { outline: 3px solid #fff; outline-offset: -6px; }

  .ad-noimg { position: absolute; inset: 0; display: grid; place-items: center; font-size: 4rem; opacity: .25; }

  /* ---------- carousel frames ---------- */
  .ad-carousel { border-radius: .9rem; overflow: hidden; }
  .ad-carousel .carousel-inner,
  .ad-carousel .carousel-item { height: 100%; }
  .ad-carousel-main { height: 400px; }
  .ad-carousel-side { height: 192px; }
  .ad-carousel .carousel-control-prev,
  .ad-carousel .carousel-control-next { width: 8%; }
  .ad-carousel-side .carousel-control-prev-icon,
  .ad-carousel-side .carousel-control-next-icon { width: 1.2rem; height: 1.2rem; }
  /* arrows + dots must sit ABOVE the slide content, otherwise clicks never reach them */
  .ad-carousel .carousel-control-prev,
  .ad-carousel .carousel-control-next,
  .ad-carousel .carousel-indicators { z-index: 6; }
  .ad-carousel-main .carousel-indicators { margin-bottom: .9rem; }
  .ad-carousel-side .carousel-indicators { margin: 0 .8rem .55rem 0; justify-content: flex-end; }
  .ad-carousel-side .carousel-indicators [data-bs-target] { width: 18px; }

  /* ---------- company "Advertise here" slide ---------- */
  .ad-house {
    position: relative;
    height: 100%;
    overflow: hidden;
    color: #fff;
    display: flex;
    align-items: center;
    background:
      radial-gradient(circle at 88% 12%, rgba(255, 255, 255, .14) 0, rgba(255, 255, 255, 0) 38%),
      radial-gradient(circle at 8% 110%, rgba(255, 255, 255, .10) 0, rgba(255, 255, 255, 0) 42%),
      linear-gradient(135deg, #072b21 0%, #0b3d2e 45%, #14775a 100%);
  }

  .ad-house::before,
  .ad-house::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, .12);
    pointer-events: none;
  }

  .ad-house::before { width: 340px; height: 340px; right: -110px; bottom: -150px; }
  .ad-house::after { width: 200px; height: 200px; right: 40px; bottom: -110px; }

  .ad-house-inner { position: relative; z-index: 2; padding: 1.5rem 3.2rem; width: 100%; pointer-events: none; }
  .ad-house-sm .ad-house-inner { padding: .9rem 2.6rem .9rem 2.6rem; }

  .ad-house-eyebrow {
    display: inline-block;
    font-size: .72rem;
    letter-spacing: .06em;
    text-transform: uppercase;
    font-weight: 600;
    color: #8ff0c6;
  }

  .ad-house-title { font-weight: 700; font-size: 1.9rem; line-height: 1.2; margin: .6rem 0 .5rem; max-width: 24ch; color: #fff; }
  .ad-house-sm .ad-house-title { font-size: 1.15rem; margin: .25rem 0 .2rem; }
  .ad-house-meta { font-size: .9rem; opacity: .9; margin-bottom: 1.1rem; }
  .ad-house-sm .ad-house-meta { font-size: .78rem; margin-bottom: .55rem; }
  .ad-house-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
  .ad-house-actions a { position: relative; z-index: 3; pointer-events: auto; }   /* buttons clickable, empty space lets arrows through */

  @media (max-width: 991.98px) {
    .ad-carousel-main { height: 340px; }
    .ad-house-title { font-size: 1.55rem; }
  }

  @media (max-width: 575.98px) {
    .ad-carousel-main { height: 360px; }
    .ad-carousel-side { height: 190px; }
    .ad-price { font-size: 1.4rem; }
    .ad-body { padding: 1rem 1rem 2.4rem; }
    .ad-house-inner { padding: 1.1rem 2.4rem; }
    .ad-house-title { font-size: 1.3rem; }
    .ad-house-lg .ad-house-actions .btn { font-size: .8rem; padding: .4rem .7rem; }
    .ad-house-sm .ad-house-title { font-size: 1.05rem; }
  }

  @media (prefers-reduced-motion: reduce) {
    .ad-slide img,
    .ad-side img { transition: none; }
  }
</style>

<?php if (!empty(app_config()['debug'])): ?><!-- ad image source: <?= e($adImageSql ?? 'NOT FOUND') ?> --><?php endif; ?>
<section class="container py-5" aria-label="Sponsored properties">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="section-title mb-0">Sponsored Properties</h2>
    <a href="properties.php" class="text-ex-green fw-semibold">View All Properties <i class="bi bi-arrow-right"></i></a>
  </div>

  <div class="row g-3">
    <div class="col-lg-6">
      <?php $adCarousel('a', 'adSlider', $adData['a']); ?>
    </div>
    <div class="col-lg-6">
      <div class="d-flex flex-column gap-3">
        <?php $adCarousel('b', 'adSideB', $adData['b']); ?>
        <?php $adCarousel('c', 'adSideC', $adData['c']); ?>
      </div>
    </div>
  </div>
</section>

<!-- WHY CHOOSE -->
<section class="py-5 bg-white border-top border-bottom">
  <div class="container">
    <h2 class="text-center section-title mb-5">Why Choose <span class="accent">EstateXchange</span>?</h2>
    <div class="row g-4 text-center">
      <div class="col-md-3">
        <div class="why-icon mx-auto mb-3"><i class="bi bi-shield-check"></i></div>
        <h6 class="fw-bold">Verified Agents</h6>
        <p class="small text-ex-muted">All our agents are verified</p>
      </div>
      <div class="col-md-3">
        <div class="why-icon mx-auto mb-3"><i class="bi bi-person-workspace"></i></div>
        <h6 class="fw-bold">Agent Empowerment</h6>
        <p class="small text-ex-muted">Agents can easily list, manage and promote their properties.</p>
      </div>
      <div class="col-md-3">
        <div class="why-icon mx-auto mb-3"><i class="bi bi-search-heart"></i></div>
        <h6 class="fw-bold">Smart Search</h6>
        <p class="small text-ex-muted">Find the right property faster with our advanced search and filters.</p>
      </div>
      <div class="col-md-3">
        <div class="why-icon mx-auto mb-3"><i class="bi bi-lock"></i></div>
        <h6 class="fw-bold">Secure & Reliable</h6>
        <p class="small text-ex-muted">Secure accounts, data protection and trusted transactions.</p>
      </div>
    </div>
  </div>
</section>

<!-- AGENT CTA -->
<section class="container pb-5">
  <div class="cta-band p-5">
    <div class="row align-items-center g-4">
      <div class="col-lg-7">
        <h3 class="fw-bold mb-2">Are you a Real Estate Agent?</h3>
        <p style="color:#c9d2dc;max-width:520px" class="mb-4">Join thousands of agents already using EstateXchange to grow their business. Register, login and start uploading properties for sale or rent in minutes.</p>
        <div class="d-flex gap-2 flex-wrap">
          <a href="register.php" class="btn btn-ex-green px-4">Register <i class="bi bi-arrow-right"></i></a>
          <a href="login.php" class="btn btn-outline-ex px-4">Login to Account</a>
        </div>
      </div>
      <div class="col-lg-5 text-center d-none d-lg-block"></div>
    </div>
  </div>
</section>

<!-- CITIES WE COVER -->
<section class="container pb-5">
  <h2 class="text-center section-title mb-2">Cities We <span class="accent">Cover</span></h2>
  <p class="text-center text-ex-muted mb-4">EstateXchange currently supports property listings in these cities and more</p>
  <div class="row g-3">
    <?php foreach ($cities as $city): ?>
      <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= url('properties.php?keyword=' . urlencode($city)) ?>" class="city-pill">
          <i class="bi bi-geo-alt-fill"></i>
          <span><?= e($city) ?></span>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- STATS -->
<div class="stat-strip py-4">
  <div class="container">
    <div class="row text-center g-3">
      <div class="col-6 col-md-3">
        <div class="stat-num"><?= number_format($stats['agents']) ?></div>
        <div class="small"><a href="agents.php" style="color: inherit; text-decoration: none;">Active Agents</a></div>
      </div>
      <div class="col-6 col-md-3">
        <div class="stat-num"><?= number_format($stats['properties']) ?></div>
        <div class="small"><a href="properties.php" style="color: inherit; text-decoration: none;">Properties Listed</a></div>
      </div>
      <div class="col-6 col-md-3">
        <div class="stat-num"><?= number_format($stats['clients']) ?></div>
        <div class="small">Happy Clients</div>
      </div>
      <div class="col-6 col-md-3">
        <div class="stat-num"><?= $stats['cities'] > 0 ? number_format($stats['cities']) . ' ' . ($stats['cities'] === 1 ? 'City/Town' : 'Cities/Towns') : 'All Major Cities' ?></div>
        <div class="small">Across Nigeria</div>
      </div>
    </div>
  </div>
</div>

<?php if (!$dbReady): ?>
  <div class="container mt-4">
    <div class="alert alert-warning small">
      <i class="bi bi-exclamation-triangle"></i> Database not yet connected. Import <code>database/schema.sql</code> and <code>database/seed.sql</code>, then set credentials in <code>.env</code>.
    </div>
  </div>
<?php endif; ?>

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
  document.querySelectorAll('.search-tab').forEach(tab => {
    tab.addEventListener('click', () => {
      document.querySelectorAll('.search-tab').forEach(t => t.classList.remove('active'));
      tab.classList.add('active');
      const purpose = tab.dataset.purpose;
      if (purpose === 'agents') {
        window.location.href = '<?= url('agents.php') ?>';
        return;
      }
      document.getElementById('purposeInput').value = purpose;
    });
  });
</script>

<!-- AD CAROUSELS: constant 5-second loop, never paused by hover/touch/clicks -->
<script>
  (function () {
    const INTERVAL = 5000; // every ad carousel advances every 5 seconds

    function initAdCarousels() {
      if (!window.bootstrap) return;

      const runners = [];

      document.querySelectorAll('.ad-carousel[data-ad-autoplay="1"]').forEach(el => {
        const carousel = bootstrap.Carousel.getOrCreateInstance(el, {
          interval: false,   // Bootstrap's own timer is disabled
          pause: false,      // never pause on hover / touch
          wrap: true,        // loop forever
          touch: true        // swipe still works
        });

        let timer = null;

        const stop = () => {
          if (timer) { clearInterval(timer); timer = null; }
        };
        const start = () => {
          stop();
          timer = setInterval(() => carousel.next(), INTERVAL);
        };

        // After ANY slide change (auto, arrow, dot or swipe) restart the clock,
        // so the next auto-slide is always exactly 5s after the last change.
        el.addEventListener('slid.bs.carousel', start);

        runners.push({ start, stop });
        start();
      });

      // Pause while the browser tab is hidden so slides don't pile up, then resume cleanly.
      document.addEventListener('visibilitychange', () => {
        runners.forEach(r => document.hidden ? r.stop() : r.start());
      });
    }

    // Wait until Bootstrap's JS (usually loaded in the footer) is ready.
    if (document.readyState === 'complete') {
      initAdCarousels();
    } else {
      window.addEventListener('load', initAdCarousels);
    }
  })();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>