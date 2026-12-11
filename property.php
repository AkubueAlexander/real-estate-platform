<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/Lead.php';
require_once __DIR__ . '/models/Notification.php';
require_once __DIR__ . '/models/Conversation.php';
require_once __DIR__ . '/models/Inspection.php';
require_once __DIR__ . '/models/PropertyReport.php';
require_once __DIR__ . '/models/Review.php';
require_once __DIR__ . '/models/CommercialCategory.php';

$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug === '') {
  http_response_code(404);
  $pageTitle = 'Property Not Found';
  include __DIR__ . '/includes/header.php';
  echo '<div class="container py-5 text-center"><h1>404</h1><p>Property not found.</p><a href="' . url('properties.php') . '" class="btn btn-ex-green">Browse Properties</a></div>';
  include __DIR__ . '/includes/footer.php';
  exit;
}

$property = Property::findBySlug($slug);
// Published and closed properties are viewable. Closed ones are read-only.
if (!$property || !in_array($property['status'], ['published', 'closed'], true)) {
  http_response_code(404);
  $pageTitle = 'Property Not Found';
  include __DIR__ . '/includes/header.php';
  echo '<div class="container py-5 text-center"><h1>404</h1><p>This property is not available or has been removed.</p><a href="' . url('properties.php') . '" class="btn btn-ex-green">Browse Properties</a></div>';
  include __DIR__ . '/includes/footer.php';
  exit;
}

$isClosed = $property['status'] === 'closed';
$isOwner  = Auth::check() && (int)Auth::id() === (int)$property['owner_user_id'];

if (!$isClosed) {
  Property::incrementViews((int)$property['id']);
}
$media = Property::media((int)$property['id']);
$features = Property::features((int)$property['id']);
$owner = Property::owner((int)$property['owner_user_id']);
$similar = Property::similar($property, 4);

// Residential vs commercial
$isCommercial  = ($property['listing_kind'] ?? 'residential') === 'commercial';
$categoryLabel = $property['type_name'] ?? '';

if ($isCommercial && !empty($property['commercial_subcategory_id'])) {
  foreach (CommercialCategory::tree() as $parent) {
    foreach ($parent['children'] ?? [] as $child) {
      if ((int)$child['id'] === (int)$property['commercial_subcategory_id']) {
        $categoryLabel = $parent['name'] . ' › ' . $child['name'];
        break 2;
      }
    }
  }
}

// Price period (falls back to "/ year" for older rent listings)
$periodLabels = ['per_year' => '/ year', 'per_month' => '/ month', 'per_night' => '/ night'];
$pricePeriod  = $periodLabels[$property['price_period'] ?? ''] ?? ($property['listing_purpose'] === 'rent' ? '/ year' : '');

// ---- Enquiry, inspection, report and message handlers are blocked for closed properties ----
$leadSuccess = false;
$leadErrors = [];
if (!$isClosed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lead_submit'])) {
  $v = Validator::make($_POST)->required('name')->required('phone')->phone('phone')->required('message');
  if (Auth::check()) { /* email optional when logged in */
  } else {
    $v->required('email')->email('email');
  }
  if ($v->fails()) {
    $leadErrors = $v->errors();
  } else {
    Lead::create([
      'property_id' => $property['id'],
      'agent_user_id' => $property['owner_user_id'],
      'buyer_user_id' => Auth::id(),
      'guest_name' => $_POST['name'],
      'guest_phone' => $_POST['phone'],
      'guest_email' => $_POST['email'] ?? (Auth::user()['email'] ?? null),
      'message' => $_POST['message'],
      'source' => 'direct',
    ]);
    Notification::create(
      (int)$property['owner_user_id'],
      'new_lead',
      'New enquiry received',
      $_POST['name'] . ' is interested in "' . $property['title'] . '"',
      url('dashboard.php')
    );
    $leadSuccess = true;
  }
}

$inspectionSuccess = false;
$inspectionErrors = [];
if (!$isClosed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inspection_submit'])) {
  $v = Validator::make($_POST)->required('insp_name')->required('insp_phone')->phone('insp_phone')
    ->required('insp_date')->required('insp_time');
  if ($v->fails()) {
    $inspectionErrors = $v->errors();
  } else {
    Inspection::create([
      'property_id' => $property['id'],
      'buyer_user_id' => Auth::id(),
      'guest_name' => $_POST['insp_name'],
      'guest_phone' => $_POST['insp_phone'],
      'agent_user_id' => $property['owner_user_id'],
      'scheduled_date' => $_POST['insp_date'],
      'scheduled_time' => $_POST['insp_time'],
      'attendee_count' => max(1, (int)($_POST['insp_attendees'] ?? 1)),
    ]);
    Notification::create(
      (int)$property['owner_user_id'],
      'inspection_requested',
      'New inspection request',
      $_POST['insp_name'] . ' requested an inspection for "' . $property['title'] . '"',
      url('dashboard.php')
    );
    $inspectionSuccess = true;
  }
}

$reportSuccess = false;
$reportErrors = [];
if (!$isClosed && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['report_submit'])) {
  $v = Validator::make($_POST)->required('reason');
  if ($v->fails()) {
    $reportErrors = $v->errors();
  } else {
    PropertyReport::create((int)$property['id'], Auth::id(), (string)$_POST['reason'], trim((string)($_POST['details'] ?? '')) ?: null);
    $reportSuccess = true;
  }
}

if (!$isClosed && Auth::check() && Auth::role() === 'buyer' && isset($_POST['message_agent'])) {
  $convId = Conversation::findOrCreate((int)Auth::id(), (int)$property['owner_user_id'], (int)$property['id']);
  redirect('messages.php?id=' . $convId);
}

// ---- Reviews stay open on closed properties ----
$reviewSuccess = false;
$reviewErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_submit'])) {
  if (!Auth::check()) {
    $reviewErrors[] = 'Please log in to leave a review.';
  } elseif ((int)Auth::id() === (int)$property['owner_user_id']) {
    $reviewErrors[] = 'You cannot review your own property.';
  } else {
    $rating = (int)($_POST['rating'] ?? 0);
    $comment = trim((string)($_POST['review_comment'] ?? ''));

    if ($rating < 1 || $rating > 5) {
      $reviewErrors[] = 'Please select a star rating between 1 and 5.';
    } elseif (Review::hasReviewed((int)Auth::id(), (int)$property['owner_user_id'], (int)$property['id'])) {
      $reviewErrors[] = 'You have already reviewed this agent for this property.';
    } else {
      Review::create([
        'agent_user_id'    => $property['owner_user_id'],
        'reviewer_user_id' => Auth::id(),
        'property_id'      => $property['id'],
        'rating'           => $rating,
        'comment'          => $comment !== '' ? $comment : null,
      ]);
      Notification::create(
        (int)$property['owner_user_id'],
        'new_review',
        'New review received',
        (Auth::user()['full_name'] ?? 'Someone') . ' left a ' . $rating . '-star review on "' . $property['title'] . '"',
        url('agent-profile.php?id=' . (int)$property['owner_user_id'])
      );
      $reviewSuccess = true;
    }
  }
}

$propertyReviews = Review::forProperty((int)$property['id']);

$pageTitle = $property['title'];
$pageDescription = mb_substr(strip_tags((string)$property['description']), 0, 155);

$agentFee     = (float)($property['agent_fee'] ?? 0);
$agentPercent = (float)($property['agent_fee_percent'] ?? 0);
$cautionFee   = (float)($property['caution_fee'] ?? 0);
$lawyerFee    = (float)($property['lawyer_fee'] ?? 0);
$hasFees      = $agentFee > 0 || $agentPercent > 0 || $cautionFee > 0 || $lawyerFee > 0;

// Parking info (shown in its own highlighted block)
$parkingLabels = [
  'private' => 'Private parking space',
  'public'  => 'Public parking space',
];
$parkingType   = $property['parking_type'] ?? '';
$parkingSpaces = (int)($property['parking_spaces'] ?? 0);
$hasParking    = isset($parkingLabels[$parkingType]) || $parkingSpaces > 0;

include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
  <nav aria-label="breadcrumb" class="small mb-3">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= url() ?>">Home</a></li>
      <li class="breadcrumb-item"><a href="<?= url('properties.php') ?>">Properties</a></li>
      <li class="breadcrumb-item active" aria-current="page"><?= e($property['title']) ?></li>
    </ol>
  </nav>

  <?php if ($isClosed): ?>
    <div class="alert alert-secondary d-flex align-items-center gap-2 mb-4" role="alert">
      <i class="bi bi-lock-fill fs-5"></i>
      <div>
        <strong>This property is closed.</strong>
        It is no longer accepting enquiries or inspection requests. You can still contact the agent or leave a review below.
      </div>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card-ex overflow-hidden mb-4">
        <?php if (!empty($media)): ?>
          <div id="propGallery" class="carousel slide" data-bs-ride="false">
            <div class="carousel-inner" style="height:420px;background:#0b1220;border-radius:8px 8px 0 0;">
              <?php foreach ($media as $i => $m): ?>
                <div class="carousel-item <?= $i === 0 ? 'active' : '' ?> h-100">
                  <img src="<?= e(url($m['file_path'])) ?>" class="d-block w-100 h-100" style="object-fit:cover" alt="<?= e($property['title']) ?>">
                </div>
              <?php endforeach; ?>
            </div>

            <!-- Always show controls if there's at least 1 image -->
            <?php if (count($media) >= 1): ?>
              <button class="carousel-control-prev" type="button" data-bs-target="#propGallery" data-bs-slide="prev">
                <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                <span class="visually-hidden">Previous</span>
              </button>
              <button class="carousel-control-next" type="button" data-bs-target="#propGallery" data-bs-slide="next">
                <span class="carousel-control-next-icon" aria-hidden="true"></span>
                <span class="visually-hidden">Next</span>
              </button>
            <?php endif; ?>
          </div>

          <!-- Thumbnail Gallery - Always show if there's at least 1 image -->
          <div style="display:flex;gap:8px;padding:12px 15px;background:#f8f9fa;border-radius:0 0 8px 8px;flex-wrap:wrap;border-top:1px solid #dee2e6;">
            <?php foreach ($media as $i => $m): ?>
              <button type="button"
                onclick="var items = document.querySelectorAll('#propGallery .carousel-item'); items.forEach(function(el) { el.classList.remove('active'); }); items[<?= $i ?>].classList.add('active');"
                style="width:70px;height:50px;border:2px solid <?= $i === 0 ? '#28a745' : '#dee2e6' ?>;border-radius:4px;padding:0;overflow:hidden;background:none;cursor:pointer;transition:border-color 0.2s ease;"
                onmouseover="this.style.borderColor='#28a745'"
                onmouseout="this.style.borderColor='<?= $i === 0 ? '#28a745' : '#dee2e6' ?>'">
                <img src="<?= e(url($m['file_path'])) ?>" style="width:100%;height:100%;object-fit:cover;">
              </button>
            <?php endforeach; ?>
          </div>

        <?php else: ?>
          <div class="d-flex align-items-center justify-content-center bg-light text-ex-muted" style="height:420px;border-radius:8px;">
            <div class="text-center"><i class="bi bi-image fs-1"></i>
              <div class="small mt-2">No photos uploaded yet</div>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <div class="card-ex p-4 mb-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
          <div>
            <span class="badge bg-<?= $property['listing_purpose'] === 'sale' ? 'success' : 'primary' ?> mb-2"><?= $property['listing_purpose'] === 'sale' ? 'FOR SALE' : strtoupper($property['listing_purpose']) ?></span>
            <?php if ($isClosed): ?>
              <span class="badge bg-dark mb-2"><i class="bi bi-lock-fill"></i> CLOSED</span>
            <?php endif; ?>
            <span class="badge <?= $isCommercial ? 'bg-dark' : 'bg-secondary-subtle text-secondary' ?> mb-2">
              <i class="bi bi-<?= $isCommercial ? 'building' : 'house-door' ?>"></i> <?= $isCommercial ? 'Commercial' : 'Residential' ?>
            </span>
            <?php if ($categoryLabel !== ''): ?>
              <span class="badge bg-light text-dark border mb-2"><?= e($categoryLabel) ?></span>
            <?php endif; ?>
            <h1 class="h4 mb-1"><?= e($property['title']) ?></h1>
            <div class="text-ex-muted small"><i class="bi bi-geo-alt"></i> <?= e($property['address_line'] ?? ($property['area_name'] ?? $property['lga_name'] ?? '')) ?>, <?= e($property['state_name']) ?></div>
          </div>
          <div class="text-end">
            <div class="price fs-3"><?= money((float)$property['price']) ?><?php if ($pricePeriod): ?><span class="fs-6 fw-normal text-ex-muted"> <?= e($pricePeriod) ?></span><?php endif; ?></div>
            <?php if ($property['price_negotiable']): ?><span class="badge bg-light text-dark border">Negotiable</span><?php endif; ?>
          </div>
        </div>

        <div class="d-flex flex-wrap gap-4 py-3 border-top border-bottom my-3 small">
          <?php if (!$isCommercial && !empty($property['bedrooms'])): ?><span><i class="bi bi-door-closed text-ex-green"></i> <?= (int)$property['bedrooms'] ?> Bedrooms</span><?php endif; ?>
          <?php if (!$isCommercial && !empty($property['bathrooms'])): ?><span><i class="bi bi-droplet text-ex-green"></i> <?= (int)$property['bathrooms'] ?> Bathrooms</span><?php endif; ?>
          <?php if (!empty($property['toilets'])): ?><span><i class="bi bi-water text-ex-green"></i> <?= (int)$property['toilets'] ?> Toilets</span><?php endif; ?>
          <?php if (!empty($property['property_size_sqm'])): ?><span><i class="bi bi-arrows-angle-expand text-ex-green"></i> <?= (int)$property['property_size_sqm'] ?> sqm</span><?php endif; ?>
          <span><i class="bi bi-eye text-ex-green"></i> <?= (int)$property['views_count'] ?> views</span>
        </div>

        <?php if ($hasParking): ?>
          <div class="d-flex flex-wrap align-items-center gap-3 p-3 mb-4 rounded-3 border bg-light" style="border-left:4px solid var(--ex-green) !important;">
            <div class="text-ex-green fs-3 lh-1"><i class="bi bi-car-front-fill"></i></div>

            <div class="d-flex flex-wrap gap-4">
              <?php if (isset($parkingLabels[$parkingType])): ?>
                <div>
                  <div class="small text-ex-muted">Parking Type</div>
                  <div class="fw-bold"><?= e($parkingLabels[$parkingType]) ?></div>
                </div>
              <?php endif; ?>

              <?php if ($parkingSpaces > 0): ?>
                <div>
                  <div class="small text-ex-muted">Parking Spaces</div>
                  <div class="fw-bold"><?= $parkingSpaces ?> <?= $parkingSpaces === 1 ? 'space' : 'spaces' ?></div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($hasFees): ?>
          <h6 class="fw-bold">Fees &amp; Charges</h6>
          <div class="row g-2 mb-4">

            <?php if ($agentPercent > 0): ?>
              <div class="col-6 col-md-3">
                <div class="h-100 p-3 border rounded-3 bg-light">
                  <div class="text-ex-green mb-1"><i class="bi bi-percent fs-5"></i></div>
                  <div class="small text-ex-muted">Agent Fee (%)</div>
                  <div class="fw-bold"><?= rtrim(rtrim(number_format($agentPercent, 2), '0'), '.') ?>%</div>
                  <div class="small text-ex-muted">≈ <?= money((float)$property['price'] * $agentPercent / 100) ?></div>
                </div>
              </div>
            <?php endif; ?>

            <?php if ($cautionFee > 0): ?>
              <div class="col-6 col-md-3">
                <div class="h-100 p-3 border rounded-3 bg-light">
                  <div class="text-ex-green mb-1"><i class="bi bi-shield-check fs-5"></i></div>
                  <div class="small text-ex-muted">Caution Fee</div>
                  <div class="fw-bold"><?= money($cautionFee) ?></div>
                </div>
              </div>
            <?php endif; ?>

            <?php if ($lawyerFee > 0): ?>
              <div class="col-6 col-md-3">
                <div class="h-100 p-3 border rounded-3 bg-light">
                  <div class="text-ex-green mb-1"><i class="bi bi-briefcase fs-5"></i></div>
                  <div class="small text-ex-muted">Lawyer Fee</div>
                  <div class="fw-bold"><?= money($lawyerFee) ?></div>
                </div>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <h6 class="fw-bold">Description</h6>
        <p class="text-ex-muted"><?= nl2br(e($property['description'] ?? '')) ?></p>

        <?php if (!empty($features)): ?>
          <h6 class="fw-bold mt-4">Features & Amenities</h6>
          <div class="row g-2">
            <?php foreach ($features as $f): ?>
              <div class="col-6 col-md-4 small"><i class="bi bi-check-circle-fill text-ex-green"></i> <?= e($f['name']) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php
        $verLabels = ['none' => 'Not Verified', 'agent_verified' => 'Agent Verified', 'property_visited' => 'Property Visited', 'documents_reviewed' => 'Documents Reviewed', 'fully_verified' => 'Fully Verified'];
        if ($property['verification_level'] !== 'none'):
        ?>
          <div class="alert alert-success small mt-4 mb-0"><i class="bi bi-patch-check-fill"></i> <?= e($verLabels[$property['verification_level']] ?? 'Verified') ?></div>
        <?php endif; ?>

        <?php if (!$isClosed): ?>
          <div class="mt-4 pt-3 border-top d-flex flex-wrap gap-2">
            <?php if (!$isOwner): ?>
              <?php if (Auth::check() && Auth::role() === 'buyer'): ?>
                <form method="post" class="d-inline">
                  <?= Security::csrfField() ?>
                  <button type="submit" name="message_agent" value="1" class="btn btn-outline-dark btn-sm"><i class="bi bi-chat-dots"></i> Message Agent</button>
                </form>
              <?php endif; ?>
              <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#reportModal"><i class="bi bi-flag"></i> Report This Property</button>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if (!$isClosed): ?>
        <div class="card-ex p-4 mb-4">
          <h6 class="fw-bold mb-3">Request an Inspection</h6>
          <?php if ($inspectionSuccess): ?>
            <div class="alert alert-success">Inspection request sent. The agent will confirm shortly.</div>
          <?php else: ?>
            <?php if ($inspectionErrors): ?><div class="alert alert-danger small"><?php foreach ($inspectionErrors as $errs) foreach ($errs as $er) echo e($er) . '<br>'; ?></div><?php endif; ?>
            <form method="post">
              <?= Security::csrfField() ?>
              <div class="row g-2">
                <div class="col-md-6">
                  <label for="insp_name" class="form-label small fw-semibold mb-1">Your Name</label>
                  <input type="text" id="insp_name" name="insp_name" class="form-control" placeholder="Your Name" value="<?= e(Auth::user()['full_name'] ?? '') ?>" required>
                </div>
                <div class="col-md-6">
                  <label for="insp_phone" class="form-label small fw-semibold mb-1">Phone Number</label>
                  <input type="text" id="insp_phone" name="insp_phone" class="form-control" placeholder="Phone Number" value="<?= e(Auth::user()['phone'] ?? '') ?>" required>
                </div>
                <div class="col-md-4">
                  <label for="insp_date" class="form-label small fw-semibold mb-1">Inspection Date</label>
                  <input type="date" id="insp_date" name="insp_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-4">
                  <label for="insp_time" class="form-label small fw-semibold mb-1">Inspection Time</label>
                  <input type="time" id="insp_time" name="insp_time" class="form-control" required>
                </div>
                <div class="col-md-4">
                  <label for="insp_attendees" class="form-label small fw-semibold mb-1">Attendees</label>
                  <input type="number" id="insp_attendees" name="insp_attendees" class="form-control" min="1" value="1" placeholder="Attendees">
                </div>
                <div class="col-12 mt-3">
                  <button type="submit" name="inspection_submit" value="1" class="btn btn-ex-green px-4">Request Inspection</button>
                </div>
              </div>
            </form>
          <?php endif; ?>
        </div>

        <div class="card-ex p-4">
          <h6 class="fw-bold mb-3">Enquire About This Property</h6>
          <?php if ($leadSuccess): ?>
            <div class="alert alert-success">Your enquiry has been sent. The agent will contact you shortly.</div>
          <?php else: ?>
            <?php if ($leadErrors): ?><div class="alert alert-danger small"><?php foreach ($leadErrors as $errs) foreach ($errs as $er) echo e($er) . '<br>'; ?></div><?php endif; ?>
            <form method="post">
              <?= Security::csrfField() ?>
              <div class="row g-2">
                <div class="col-md-6"><input type="text" name="name" class="form-control" placeholder="Your Name" value="<?= e(Auth::user()['full_name'] ?? '') ?>" required></div>
                <div class="col-md-6"><input type="text" name="phone" class="form-control" placeholder="Phone Number" value="<?= e(Auth::user()['phone'] ?? '') ?>" required></div>
                <?php if (!Auth::check()): ?><div class="col-12"><input type="email" name="email" class="form-control" placeholder="Email Address" required></div><?php endif; ?>
                <div class="col-12"><textarea name="message" class="form-control" rows="3" placeholder="I'm interested in this property..." required>I'm interested in this property. Please provide more details.</textarea></div>
                <div class="col-12"><button type="submit" name="lead_submit" value="1" class="btn btn-ex-green px-4">Send Enquiry</button></div>
              </div>
            </form>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="card-ex p-4 mt-4">
        <h6 class="fw-bold mb-3">Reviews<?php if (!empty($propertyReviews)): ?> <span class="text-ex-muted fw-normal">(<?= count($propertyReviews) ?>)</span><?php endif; ?></h6>

        <?php if (!$isOwner): ?>
          <?php if ($reviewSuccess): ?>
            <div class="alert alert-success">Thanks! Your review has been posted.</div>
          <?php else: ?>
            <?php if ($reviewErrors): ?>
              <div class="alert alert-danger small"><?php foreach ($reviewErrors as $er) echo e($er) . '<br>'; ?></div>
            <?php endif; ?>

            <?php if (Auth::check()): ?>
              <form method="post" class="mb-4">
                <?= Security::csrfField() ?>
                <label class="form-label small fw-semibold d-block">Your Rating</label>
                <div class="star-rating mb-3">
                  <input type="radio" id="star5" name="rating" value="5" <?= (($_POST['rating'] ?? '') === '5') ? 'checked' : '' ?>><label for="star5" title="5 stars">★</label>
                  <input type="radio" id="star4" name="rating" value="4" <?= (($_POST['rating'] ?? '') === '4') ? 'checked' : '' ?>><label for="star4" title="4 stars">★</label>
                  <input type="radio" id="star3" name="rating" value="3" <?= (($_POST['rating'] ?? '') === '3') ? 'checked' : '' ?>><label for="star3" title="3 stars">★</label>
                  <input type="radio" id="star2" name="rating" value="2" <?= (($_POST['rating'] ?? '') === '2') ? 'checked' : '' ?>><label for="star2" title="2 stars">★</label>
                  <input type="radio" id="star1" name="rating" value="1" <?= (($_POST['rating'] ?? '') === '1') ? 'checked' : '' ?>><label for="star1" title="1 star">★</label>
                </div>
                <textarea name="review_comment" class="form-control mb-2" rows="3" placeholder="Share your experience with this agent (optional)"><?= e($_POST['review_comment'] ?? '') ?></textarea>
                <button type="submit" name="review_submit" value="1" class="btn btn-ex-green px-4">Submit Review</button>
              </form>
            <?php else: ?>
              <div class="alert alert-light border small">Please <a href="<?= url('login.php') ?>">log in</a> to leave a review.</div>
            <?php endif; ?>
          <?php endif; ?>
        <?php endif; ?>

        <?php if (empty($propertyReviews)): ?>
          <p class="text-ex-muted small mb-0">No reviews yet for this property.</p>
        <?php else: ?>
          <div class="d-flex flex-column gap-3">
            <?php foreach ($propertyReviews as $r): ?>
              <div class="border-top pt-3">
                <div class="d-flex justify-content-between align-items-start">
                  <div class="fw-semibold small"><?= e($r['reviewer_name']) ?></div>
                  <div class="text-warning small">
                    <?php for ($i = 1; $i <= 5; $i++): ?><i class="bi bi-star<?= $i <= (int)$r['rating'] ? '-fill' : '' ?>"></i><?php endfor; ?>
                  </div>
                </div>
                <div class="text-ex-muted small mb-1"><?= date('M j, Y', strtotime($r['created_at'])) ?></div>
                <?php if (!empty($r['comment'])): ?><p class="small mb-0"><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-lg-4">
      <?php if ($owner): ?>
        <div class="card-ex p-4 mb-4 text-center">
          <div class="why-icon mx-auto mb-2"><i class="bi bi-person-fill"></i></div>
          <h6 class="fw-bold mb-0"><?= e($owner['full_name']) ?></h6>
          <?php if (!empty($owner['company_name'])): ?><div class="small text-ex-muted"><?= e($owner['company_name']) ?></div><?php endif; ?>
          <?php if (!empty($owner['verification_level']) && $owner['verification_level'] !== 'registered'): ?>
            <span class="badge bg-success mt-2"><i class="bi bi-patch-check-fill"></i> <?= ucfirst($owner['verification_level']) ?> Agent</span>
          <?php endif; ?>
          <?php if (!empty($owner['rating_count'])): ?>
            <div class="small text-ex-muted mt-1"><i class="bi bi-star-fill text-warning"></i> <?= number_format((float)$owner['rating_avg'], 1) ?> (<?= (int)$owner['rating_count'] ?> reviews)</div>
          <?php endif; ?>
          <div class="d-grid gap-2 mt-3">
            <?php if (!empty($owner['phone'])): ?><a href="tel:<?= e($owner['phone']) ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-telephone"></i> Call Agent</a><?php endif; ?>
            <?php if (!empty($owner['whatsapp'])): ?><a href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', $owner['whatsapp'])) ?>" target="_blank" rel="noopener" class="btn btn-ex-green btn-sm"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif; ?>
            <a href="<?= url('agent-profile.php?id=' . (int)$owner['id']) ?>" class="btn btn-link btn-sm">View Agent Profile</a>
          </div>
        </div>
      <?php endif; ?>

      <div class="card-ex p-4">
        <h6 class="fw-bold mb-2">Safety Tips</h6>
        <ul class="small text-ex-muted ps-3 mb-0">
          <li>Always inspect the property before payment.</li>
          <li>Never send money before verifying ownership documents.</li>
          <li>Report suspicious listings to our support team.</li>
        </ul>
      </div>
    </div>
  </div>

  <?php if (!empty($similar)): ?>
    <div class="mt-5">
      <h5 class="fw-bold mb-4">Similar Properties</h5>
      <div class="row g-4">
        <?php foreach ($similar as $p): ?>
          <div class="col-sm-6 col-lg-3">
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
    </div>
  <?php endif; ?>
</div>

<?php if (!$isClosed): ?>
  <div class="modal fade" id="reportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <form method="post">
          <?= Security::csrfField() ?>
          <div class="modal-header">
            <h5 class="modal-title">Report This Property</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <?php if ($reportSuccess): ?>
              <div class="alert alert-success mb-0">Thank you. Our team will review this report shortly.</div>
            <?php else: ?>
              <?php if ($reportErrors): ?><div class="alert alert-danger small"><?php foreach ($reportErrors as $errs) foreach ($errs as $er) echo e($er) . '<br>'; ?></div><?php endif; ?>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Reason</label>
                <select name="reason" class="form-select" required>
                  <option value="">Select a reason</option>
                  <option value="fake_property">Fake property</option>
                  <option value="wrong_location">Wrong location</option>
                  <option value="wrong_price">Wrong price</option>
                  <option value="already_sold">Already sold / rented</option>
                  <option value="agent_fraud">Agent fraud</option>
                  <option value="duplicate_listing">Duplicate listing</option>
                  <option value="misleading_images">Misleading images</option>
                  <option value="suspicious_documents">Suspicious documents</option>
                  <option value="other">Other</option>
                </select>
              </div>
              <div class="mb-0">
                <label class="form-label small fw-semibold">Additional Details (optional)</label>
                <textarea name="details" class="form-control" rows="3"></textarea>
              </div>
            <?php endif; ?>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Close</button>
            <?php if (!$reportSuccess): ?><button type="submit" name="report_submit" value="1" class="btn btn-ex-green btn-sm">Submit Report</button><?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['report_submit'])): ?>
    <script>
      document.addEventListener('DOMContentLoaded', function() {
        new bootstrap.Modal(document.getElementById('reportModal')).show();
      });
    </script>
  <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>