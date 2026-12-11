<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/Location.php';
require_once __DIR__ . '/models/PointWallet.php';
require_once __DIR__ . '/models/Subscription.php';
require_once __DIR__ . '/models/CommercialCategory.php';

const AGENT_UPLOAD_POINTS_COST = 5;

Auth::requireRole(['agent', 'agency_owner', 'agency_manager', 'developer']);

$user = Auth::user();

$userId = (int)$user['id'];

$sub_plan = Subscription::getPlan($userId);

if (empty($sub_plan)) {
  redirect('plans.php');
}

$subName = strtolower($sub_plan['name'] ?? 'free');
$activeListings = $sub_plan['active_listings'] ?? 0;
$photoUploadLimit = $sub_plan['photo_upload_limit'] ?? 0;

if (Auth::role() === 'agent') {
  Subscription::ensureFreePlan($userId);
}
$propertyId = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
$editing = null;

if ($propertyId > 0) {
  $editing = Property::findById($propertyId);
  if (!$editing || (int)$editing['owner_user_id'] !== $userId) {
    http_response_code(403);
    echo '403 Forbidden - You do not own this listing.';
    exit;
  }
}

// Draft is only relevant for brand-new listings, keyed per user so it doesn't leak across accounts.
$draftKey = 'property_draft_' . $userId;

if (isset($_GET['clear_draft'])) {
  unset($_SESSION[$draftKey]);
  redirect('property-form.php');
}

$errors = [];
$agencyRow = Database::connection()->prepare('SELECT agency_id FROM agent_profiles WHERE user_id = ?');
$agencyRow->execute([$userId]);
$agencyId = $agencyRow->fetchColumn() ?: null;
if (in_array(Auth::role(), ['agency_owner', 'agency_manager'], true)) {
  $ag = Database::connection()->prepare('SELECT id FROM agencies WHERE owner_user_id = ? LIMIT 1');
  $ag->execute([$userId]);
  $agencyId = $ag->fetchColumn() ?: $agencyId;
}

$developerEstates = [];
if (Auth::role() === 'developer') {
  $devStmt = Database::connection()->prepare('SELECT id FROM developer_profiles WHERE user_id = ?');
  $devStmt->execute([$userId]);
  $developerId = $devStmt->fetchColumn();
  if ($developerId) {
    require_once __DIR__ . '/models/Estate.php';
    $developerEstates = Estate::forDeveloper((int)$developerId);
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Normalize listing kind early — used by the validator and the data array below.
  $listingKind = ($_POST['listing_kind'] ?? 'residential') === 'commercial' ? 'commercial' : 'residential';

  $v = Validator::make($_POST)
    ->required('title')->max('title', 200)
    ->required('listing_purpose')->in('listing_purpose', ['sale', 'rent', 'lease', 'shortlet'])
    ->required('price')->numeric('price')
    ->required('state_id')
    ->required('lga_id')
    ->required('description');

  // Type is conditional: commercial listings carry a subcategory; residential carry a property_type_id.
  if ($listingKind === 'commercial') {
    $v->required('commercial_subcategory_id');
  } else {
    $v->required('property_type_id');
  }

  // Scheduling is conditional: only required when the user chose "schedule".
  $publishMode = ($_POST['publish_mode'] ?? 'now') === 'schedule' ? 'schedule' : 'now';
  $scheduledAtUtc = null;

  if ($publishMode === 'schedule') {
    if (empty($_POST['scheduled_at'])) {
      $errors['scheduled_at'][] = 'Please choose a date and time to schedule this listing.';
    } else {
      // datetime-local sends "Y-m-d\TH:i" in the browser's local time. Adjust the timezone
      // string below to match how your app stores/collects user local time.
      $localTz = new DateTimeZone(date_default_timezone_get());
      $scheduled = DateTime::createFromFormat('Y-m-d\TH:i', $_POST['scheduled_at'], $localTz);
      if (!$scheduled) {
        $errors['scheduled_at'][] = 'Invalid date/time format.';
      } elseif ($scheduled <= new DateTime('now', $localTz)) {
        $errors['scheduled_at'][] = 'Scheduled time must be in the future.';
      } else {
        $scheduled->setTimezone(new DateTimeZone('UTC'));
        $scheduledAtUtc = $scheduled->format('Y-m-d H:i:s');
      }
    }
  }

  // Make sure the submitted commercial subcategory really exists.
  if ($listingKind === 'commercial' && !empty($_POST['commercial_subcategory_id'])) {
    if (!CommercialCategory::findSubcategory((int)$_POST['commercial_subcategory_id'])) {
      $errors['commercial_subcategory_id'][] = 'Please choose a valid commercial category.';
    }
  }

  if ($v->fails()) {
    $errors = array_merge($errors, $v->errors());
  } else {

    function cleanNumber(string $value): ?float
    {
      $value = str_replace(',', '', trim((string)$value));
      return is_numeric($value) ? (float)$value : null;
    }

    $isCommercial = $listingKind === 'commercial';

    $data = [
      'owner_user_id' => $userId,
      'agency_id' => $agencyId,
      'estate_id' => !empty($_POST['estate_id']) ? (int)$_POST['estate_id'] : null,
      'listing_kind' => $listingKind,
      // Only one of these is populated, per the toggle the user picked.
      'property_type_id' => $isCommercial
        ? null
        : (!empty($_POST['property_type_id']) ? (int)$_POST['property_type_id'] : null),
      'commercial_subcategory_id' => $isCommercial
        ? (!empty($_POST['commercial_subcategory_id']) ? (int)$_POST['commercial_subcategory_id'] : null)
        : null,
      'title' => trim((string)$_POST['title']),
      'listing_purpose' => $_POST['listing_purpose'],
      'price' => cleanNumber($_POST['price']) ?? 0,
      'price_negotiable' => isset($_POST['price_negotiable']) ? 1 : 0,
      'price_period' => $_POST['price_period'] ?? 'one_time',
      'state_id' => (int)$_POST['state_id'],
      'lga_id' => (int)$_POST['lga_id'],
      'area_id' => !empty($_POST['area_id']) ? (int)$_POST['area_id'] : null,
      'other_area' => $_POST['other_area'],
      'agent_fee' => cleanNumber($_POST['agent_fee'] ?? ''),
      'agent_fee_percent' => $_POST['agent_fee_percent'],
      'caution_fee' => cleanNumber($_POST['caution_fee'] ?? ''),
      'lawyer_fee' => cleanNumber($_POST['lawyer_fee'] ?? ''),
      'address_line' => trim((string)($_POST['address_line'] ?? '')),
      'bedrooms' => $_POST['bedrooms'] !== '' ? (int)$_POST['bedrooms'] : null,
      'bathrooms' => $_POST['bathrooms'] !== '' ? (int)$_POST['bathrooms'] : null,
      'toilets' => $_POST['toilets'] !== '' ? (int)$_POST['toilets'] : null,
      'parking_spaces' => $_POST['parking_spaces'] !== '' ? (int)$_POST['parking_spaces'] : null,
      'parking_type' => $_POST['parking_type'] !== '' ? $_POST['parking_type'] : null,
      'property_size_sqm' => $_POST['property_size_sqm'] !== '' ? (float)$_POST['property_size_sqm'] : null,
      'land_size_sqm' => $_POST['land_size_sqm'] !== '' ? (float)$_POST['land_size_sqm'] : null,
      'description' => trim((string)$_POST['description']),
      'youtube_url' => trim((string)($_POST['youtube_url'] ?? '')) ?: null,
    ];

    if (empty($errors)) {
      if ($publishMode === 'schedule') {
        $data['status'] = 'scheduled';
        $data['scheduled_at'] = $scheduledAtUtc;
      } else {
        $data['status'] = 'published';
        $data['scheduled_at'] = null;
      }
    }

    $pointsBlocked = false;
    if (empty($errors)) {
      if ($editing) {
        Property::update($propertyId, $data);
      } else {
        $slugBase = slugify($data['title']);
        $data['slug'] = $slugBase . '-' . bin2hex(random_bytes(3));

        if (Auth::role() === 'agent') {
          Database::beginTransaction();
          $debited = PointWallet::debit($userId, AGENT_UPLOAD_POINTS_COST, 'debit_upload', 'property', null, 'Property listing upload');
          if (!$debited) {
            Database::rollBack();
            $pointsBlocked = true;
            $balance = PointWallet::balanceFor($userId);
            $errors['points'][] = 'You need ' . AGENT_UPLOAD_POINTS_COST . ' points to list a property — you have ' . $balance . '. Buy more points on the Billing page.';
          } else {
            $propertyId = Property::create($data);
            Database::commit();
          }
        } else {
          $propertyId = Property::create($data);
        }
      }
    }

    if (!$pointsBlocked && empty($errors)) {
      Property::setFeatures($propertyId, $_POST['features'] ?? []);

      // Remove any existing images the user unmarked in the UI. Must run before we
      // compute sort order / cover status for newly uploaded images below.
      if ($editing && !empty($_POST['removed_media_ids'])) {
        $removedIds = array_filter(array_map('intval', explode(',', $_POST['removed_media_ids'])));
        if ($removedIds) {
          Property::deleteMedias($propertyId, $removedIds);
        }
      }

      if (!empty($_FILES['photos']['name'][0])) {
        // Re-fetch after any deletions above, so sort/cover reflect what actually remains.
        $existingMedia = Property::media($propertyId);
        $sort = count($existingMedia);
        foreach ($_FILES['photos']['name'] as $i => $name) {
          if ($_FILES['photos']['error'][$i] !== UPLOAD_ERR_OK) continue;
          $file = [
            'name' => $_FILES['photos']['name'][$i],
            'type' => $_FILES['photos']['type'][$i],
            'tmp_name' => $_FILES['photos']['tmp_name'][$i],
            'error' => $_FILES['photos']['error'][$i],
            'size' => $_FILES['photos']['size'][$i],
          ];
          try {
            $path = Upload::store($file, 'properties', ['image/jpeg', 'image/png', 'image/webp'], 10 * 1024 * 1024);
            Upload::resizeImage(__DIR__ . '/' . $path);
            // Watermark applies only to freshly uploaded files. Pre-existing, untouched
            // images already carry their watermark from first upload — they're never
            // re-processed or re-written here, so nothing double-watermarks.
            $watermarkText = $user['full_name'] . ' · ' . date('Y-m-d H:i:s');
            Upload::watermarkImage(__DIR__ . '/' . $path, $watermarkText);
            Property::addMedia($propertyId, $path, $sort === 0 && empty($existingMedia), $sort);
            $sort++;
          } catch (RuntimeException $e) {
            $errors['photos'][] = $e->getMessage();
          }
        }
      }
    }

    if (empty($errors)) {
      // Full success: wipe any saved draft for this user so the next visit starts clean.
      unset($_SESSION[$draftKey]);
      $successMsg = $editing
        ? 'Property updated successfully.'
        : ($publishMode === 'schedule'
          ? 'Property scheduled — it will go live automatically at the chosen time.'
          : 'Property is now live.');
      Session::flash('success', $successMsg);
      redirect('dashboard.php');
    }
  }

  // Submission failed (validation or points). Persist what the user typed so it survives
  // a reload / navigating away and coming back — but only for brand-new listings, not edits.
  if (!empty($errors) && !$editing) {
    $draftPost = $_POST;
    unset($draftPost['csrf_token']); // don't persist a stale token
    $_SESSION[$draftKey] = $draftPost;
  }
}

// Build the values that populate the form: an in-progress edit wins, otherwise a failed POST
// on this request wins, otherwise fall back to any saved draft, otherwise empty for a fresh form.
if ($editing) {
  $formData = $editing;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $formData = $_POST;
} elseif (!empty($_SESSION[$draftKey])) {
  $formData = $_SESSION[$draftKey];
} else {
  $formData = [];
}

// Derive publish_mode / scheduled_at for pre-filling the form when editing an existing scheduled listing.
if ($editing && !isset($formData['publish_mode'])) {
  $formData['publish_mode'] = $editing['status'] === 'scheduled' ? 'schedule' : 'now';
  if (!empty($editing['scheduled_at'])) {
    // Convert stored UTC back to local for the datetime-local input.
    $dt = new DateTime($editing['scheduled_at'], new DateTimeZone('UTC'));
    $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
    $formData['scheduled_at'] = $dt->format('Y-m-d\TH:i');
  }
}

$states = Location::states();
$lgas = Location::lgas();
$areas = Location::areas();
$propertyTypes = Location::propertyTypes();
$features = Location::features();
$selectedFeatures = $editing
  ? array_column(Property::features($propertyId ?: (int)$editing['id']), 'id')
  : array_map('intval', (array)($formData['features'] ?? []));
$media = $editing ? Property::media((int)$editing['id']) : [];

// Commercial categories (parent → children) used by the cascading picker below.
$commercialTree = CommercialCategory::tree();

$selectedKind       = $formData['listing_kind'] ?? 'residential';
$selectedCommercial = (int)($formData['commercial_subcategory_id'] ?? 0);

$hasDraft = !$editing && !empty($_SESSION[$draftKey]) && $_SERVER['REQUEST_METHOD'] !== 'POST';

$pageTitle = $editing ? 'Edit Property' : 'Add Property';
$adminActive = 'property-form.php';
$allowedRoles = ['agent', 'agency_owner', 'agency_manager', 'developer'];

$dashboard = $user['role'] == 'agent' ? 'dashboard-agent' : 'dashboard-agency';

$navItems = [
  [$dashboard, 'bi-speedometer2', 'Dashboard'],
  ['property-form.php', 'bi-plus-circle', 'Add Property'],
  ['my-listings.php', 'bi-buildings', 'My Listings'],
  ['inspections.php', 'bi-calendar-check', 'Inspections'],
  ['home-ads.php', 'bi-megaphone', 'Homepage Ads'],
  ['listing-ads.php', 'bi-badge-ad', 'Listing Page Ads'],
  ['billing.php', 'bi-coin', 'Billing & Points'],
  ['messages.php', 'bi-chat-dots', 'Messages'],
  ['settings.php', 'bi-gear', 'Settings'],
];
include __DIR__ . '/includes/admin-header.php';
?>
<style>
  :root {
    --pf-green: var(--ex-green, #12805c);
    --pf-green-soft: rgba(18, 128, 92, .09);
    --pf-border: #dfe3e8;
    --pf-muted: #6b7280;
  }

  .photo-dropzone {
    border: 1.5px dashed #cfd3d8;
    border-radius: 10px;
    background: #fafbfc;
    padding: 40px 20px;
    text-align: center;
    cursor: pointer;
    transition: border-color .15s ease, background-color .15s ease;
  }

  .photo-dropzone:hover,
  .photo-dropzone:focus,
  .photo-dropzone.is-dragover {
    border-color: #8a8f98;
    background: #f3f4f6;
    outline: none;
  }

  .photo-dropzone.is-invalid {
    border-color: #dc3545;
    background: #fdf3f4;
  }

  .photo-dropzone-icon {
    margin-bottom: 12px;
  }

  .photo-dropzone-title {
    font-weight: 600;
    color: #333;
    font-size: 0.95rem;
  }

  .photo-dropzone-sub {
    color: #8a8f98;
    font-size: 0.8rem;
    margin-top: 4px;
  }

  #photoPreview img,
  #existingMedia img {
    aspect-ratio: 1 / 1;
    object-fit: cover;
    width: 100%;
  }

  .existing-remove-btn,
  .preview-remove-btn {
    position: absolute;
    top: 4px;
    right: 4px;
    width: 22px;
    height: 22px;
    padding: 0;
    line-height: 1;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
  }

  /* ---------- Listing kind: sliding segmented switch ---------- */
  .kind-switch {
    position: relative;
    display: grid;
    grid-template-columns: 1fr 1fr;
    background: #f1f3f5;
    border: 1px solid var(--pf-border);
    border-radius: 12px;
    padding: 4px;
    height: 48px;
  }

  .kind-switch input {
    position: absolute;
    opacity: 0;
    pointer-events: none;
  }

  .kind-switch label {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin: 0;
    font-size: .9rem;
    font-weight: 600;
    color: var(--pf-muted);
    cursor: pointer;
    user-select: none;
    transition: color .2s ease;
  }

  .kind-switch label i {
    font-size: 1rem;
  }

  .kind-switch .kind-thumb {
    position: absolute;
    top: 4px;
    left: 4px;
    width: calc(50% - 4px);
    height: calc(100% - 8px);
    background: var(--pf-green);
    border-radius: 9px;
    box-shadow: 0 2px 8px rgba(18, 128, 92, .35);
    transition: transform .25s cubic-bezier(.4, 0, .2, 1);
  }

  .kind-switch #kindCommercial:checked~.kind-thumb {
    transform: translateX(100%);
  }

  .kind-switch #kindResidential:checked~label[for="kindResidential"],
  .kind-switch #kindCommercial:checked~label[for="kindCommercial"] {
    color: #fff;
  }

  .kind-switch input:focus-visible~.kind-thumb {
    outline: 2px solid var(--pf-green);
    outline-offset: 2px;
  }

  /* Consistent control height for the top row */
  .pf-select {
    height: 48px;
    border-radius: 12px;
    border-color: var(--pf-border);
  }

  /* ---------- Commercial category cascading picker ---------- */
  .cc-picker {
    position: relative;
  }

  .cc-trigger {
    width: 100%;
    height: 48px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 0 14px;
    background: #fff;
    border: 1px solid var(--pf-border);
    border-radius: 12px;
    font-size: 1rem;
    color: #212529;
    text-align: left;
    transition: border-color .15s, box-shadow .15s;
  }

  .cc-trigger:hover {
    border-color: #b8bfc7;
  }

  .cc-picker.is-open .cc-trigger,
  .cc-trigger:focus-visible {
    border-color: var(--pf-green);
    box-shadow: 0 0 0 3px var(--pf-green-soft);
    outline: none;
  }

  .cc-picker.is-invalid .cc-trigger {
    border-color: #dc3545;
    box-shadow: 0 0 0 3px rgba(220, 53, 69, .1);
  }

  .cc-trigger-text {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .cc-trigger-text.is-placeholder {
    color: #8a8f98;
  }

  .cc-caret {
    color: var(--pf-muted);
    transition: transform .2s ease;
  }

  .cc-picker.is-open .cc-caret {
    transform: rotate(180deg);
  }

  .cc-panel {
    display: none;
    position: absolute;
    z-index: 50;
    top: calc(100% + 6px);
    left: 0;
    width: 100%;
    background: #fff;
    border: 1px solid var(--pf-border);
    border-radius: 14px;
    box-shadow: 0 12px 32px rgba(16, 24, 40, .14);
    padding: 6px;
    max-height: 60vh;
    overflow-y: auto;
  }

  .cc-picker.is-open .cc-panel {
    display: block;
  }

  .cc-list,
  .cc-children {
    list-style: none;
    margin: 0;
    padding: 0;
  }

  .cc-parent-btn,
  .cc-child {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    background: transparent;
    border: 0;
    border-radius: 9px;
    padding: 10px 12px;
    text-align: left;
    font-size: .93rem;
    color: #1f2937;
    transition: background-color .12s;
  }

  .cc-parent-btn {
    font-weight: 600;
  }

  .cc-parent-btn i {
    color: #9aa0a6;
    font-size: .8rem;
    transition: transform .2s ease;
  }

  .cc-parent.is-open>.cc-parent-btn,
  .cc-parent-btn:hover,
  .cc-child:hover,
  .cc-child:focus-visible,
  .cc-parent-btn:focus-visible {
    background: var(--pf-green-soft);
    outline: none;
  }

  .cc-parent.is-open>.cc-parent-btn {
    color: var(--pf-green);
  }

  .cc-parent.is-open>.cc-parent-btn i {
    color: var(--pf-green);
  }

  .cc-child {
    font-weight: 500;
  }

  .cc-child.is-selected {
    color: var(--pf-green);
    font-weight: 600;
  }

  .cc-child.is-selected::after {
    content: "\F26E";
    /* bootstrap-icons: check2 */
    font-family: "bootstrap-icons";
    font-size: 1rem;
  }

  .cc-empty {
    padding: 10px 12px;
    font-size: .85rem;
    color: var(--pf-muted);
  }

  .cc-children {
    display: none;
  }

  .cc-parent.is-open>.cc-children {
    display: block;
  }

  /* Mobile / small screens: accordion inside the panel */
  @media (max-width: 767.98px) {
    .cc-parent.is-open>.cc-parent-btn i {
      transform: rotate(90deg);
    }

    .cc-children {
      margin: 2px 0 6px 12px;
      padding-left: 10px;
      border-left: 2px solid var(--pf-green-soft);
    }
  }

  /* Desktop: parents on the left, children fly out on the right */
  @media (min-width: 768px) {
    .cc-panel {
      width: 320px;
      overflow: visible;
      max-height: none;
    }

    .cc-children {
      position: absolute;
      top: 0;
      left: calc(100% + 6px);
      width: 320px;
      min-height: 100%;
      background: #fff;
      border: 1px solid var(--pf-border);
      border-radius: 14px;
      box-shadow: 0 12px 32px rgba(16, 24, 40, .14);
      padding: 6px;
    }
  }

  .cc-hint {
    font-size: .8rem;
    color: var(--pf-muted);
    margin-top: 6px;
  }
</style>

<h4 class="fw-bold mb-4"><?= $editing ? 'Edit Property' : 'Add New Property' ?></h4>

<?php if ($hasDraft): ?>
  <div style="background-color: rgba(18, 128, 92, 0.1); border: 1px solid var(--ex-green); color: var(--ex-green);" class="alert alert-info small d-flex justify-content-between align-items-center">
    <span>We restored your unsaved draft from a previous attempt.</span>
    <a href="<?= url('property-form.php?clear_draft=1') ?>" class="text-decoration-none text-ex-green">Discard draft</a>
  </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger small">
    <ul class="mb-0">
      <?php foreach ($errors as $fieldErrors): foreach ((array)$fieldErrors as $err): ?>
          <li><?= e($err) ?></li>
      <?php endforeach;
      endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" action="<?= url('property-form.php') ?>" enctype="multipart/form-data">
  <?= Security::csrfField() ?>
  <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>

  <div class="card-ex p-4 mb-4">
    <h6 class="fw-bold mb-3">Basic Information</h6>
    <div class="mb-3">
      <label class="form-label small fw-semibold">Title</label>
      <input type="text" placeholder="e.g. Luxury 4-Bedroom Duplex with Pool in Lekki" name="title" class="form-control" value="<?= e($formData['title'] ?? '') ?>" required>
    </div>
    <?php if (!empty($developerEstates)): ?>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Estate (optional)</label>
        <select name="estate_id" class="form-select">
          <option value="">Not part of an estate</option>
          <?php foreach ($developerEstates as $es): ?>
            <option value="<?= (int)$es['id'] ?>" <?= (int)($formData['estate_id'] ?? 0) === (int)$es['id'] ? 'selected' : '' ?>><?= e($es['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div class="row">
      <!-- Listing kind -->
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold d-block">Listing Kind</label>
        <div class="kind-switch" role="radiogroup" aria-label="Listing kind">
          <input type="radio" name="listing_kind" id="kindResidential" value="residential" autocomplete="off"
            <?= $selectedKind !== 'commercial' ? 'checked' : '' ?>>
          <input type="radio" name="listing_kind" id="kindCommercial" value="commercial" autocomplete="off"
            <?= $selectedKind === 'commercial' ? 'checked' : '' ?>>
          <span class="kind-thumb" aria-hidden="true"></span>
          <label for="kindResidential"><i class="bi bi-house-door"></i> Residential</label>
          <label for="kindCommercial"><i class="bi bi-building"></i> Commercial</label>
        </div>
      </div>

      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold d-block">Purpose</label>
        <select name="listing_purpose" class="form-select pf-select" required>
          <?php foreach (['sale' => 'For Sale', 'rent' => 'For Rent', 'lease' => 'For Lease', 'shortlet' => 'Shortlet'] as $val => $label): ?>
            <option value="<?= $val ?>" <?= ($formData['listing_purpose'] ?? '') === $val ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <!-- Residential property type (hidden when Commercial) -->
    <div class="mb-3" id="residentialTypeWrap">
      <label class="form-label small fw-semibold">Property Type</label>
      <select name="property_type_id" id="property_type_id" class="form-select pf-select">
        <option value="">Select property type</option>
        <?php foreach ($propertyTypes as $pt): ?>
          <option value="<?= (int)$pt['id'] ?>" <?= (int)($formData['property_type_id'] ?? 0) === (int)$pt['id'] ? 'selected' : '' ?>><?= e($pt['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Commercial category: parents only; children open on hover (desktop) or tap (mobile) -->
    <div class="mb-3" id="commercialTypeWrap" style="display:none;">
      <label class="form-label small fw-semibold">Commercial Category</label>
      <div class="cc-picker" id="ccPicker">
        <input type="hidden" name="commercial_subcategory_id" id="commercial_subcategory_id"
          value="<?= $selectedCommercial ?: '' ?>" disabled>

        <button type="button" class="cc-trigger" id="ccTrigger" aria-haspopup="true" aria-expanded="false">
          <span class="cc-trigger-text is-placeholder" id="ccTriggerText">Select a commercial category</span>
          <i class="bi bi-chevron-down cc-caret"></i>
        </button>

        <div class="cc-panel" id="ccPanel">
          <?php if (empty($commercialTree)): ?>
            <div class="cc-empty">No commercial categories available.</div>
          <?php else: ?>
            <ul class="cc-list">
              <?php foreach ($commercialTree as $parent): ?>
                <li class="cc-parent">
                  <button type="button" class="cc-parent-btn">
                    <span><?= e($parent['name']) ?></span>
                    <i class="bi bi-chevron-right"></i>
                  </button>
                  <ul class="cc-children">
                    <?php if (empty($parent['children'])): ?>
                      <li class="cc-empty">No subcategories yet.</li>
                    <?php else: ?>
                      <?php foreach ($parent['children'] as $child): ?>
                        <li>
                          <button type="button" class="cc-child<?= $selectedCommercial === (int)$child['id'] ? ' is-selected' : '' ?>"
                            data-id="<?= (int)$child['id'] ?>"
                            data-label="<?= e($parent['name'] . ' › ' . $child['name']) ?>">
                            <span><?= e($child['name']) ?></span>
                          </button>
                        </li>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </ul>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
      <div class="cc-hint" id="ccHint">Hover a category (or tap on mobile) to choose the closest subcategory.</div>
    </div>

    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Price (&#8358;)</label>
        <input type="text" name="price" id="price" class="form-control" value="<?= e((string)($formData['price'] ?? '')) ?>" required>
      </div>
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Price Period</label>
        <select name="price_period" class="form-select">
          <?php foreach (['one_time' => 'One-time', 'per_year' => 'Per Year', 'per_month' => 'Per Month', 'per_night' => 'Per Night'] as $val => $label): ?>
            <option value="<?= $val ?>" <?= ($formData['price_period'] ?? 'one_time') === $val ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-12 mb-3">
        <div class="form-check">
          <input type="checkbox" name="price_negotiable" class="form-check-input" id="neg" <?= !empty($formData['price_negotiable']) ? 'checked' : '' ?>>
          <label class="form-check-label small" for="neg">Price negotiable</label>
        </div>
      </div>
    </div>
    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Agent Fee (&#8358;)</label>
        <input type="text" name="agent_fee" id="agent_fee" class="form-control" value="<?= e((string)($formData['agent_fee'] ?? '')) ?>" required>
      </div>
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Agent Fee (%)</label>
        <input type="number" step="1" name="agent_fee_percent" id="agent_fee_percent" class="form-control" value="<?= e((string)($formData['agent_fee_percent'] ?? '')) ?>" required>
      </div>

    </div>

    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Caution Fee (&#8358;)</label>
        <input id="caution_fee" type="text" name="caution_fee" class="form-control" value="<?= e((string)($formData['caution_fee'] ?? '')) ?>">
      </div>
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Lawyer Fee</label>
        <input id="lawyer_fee" type="text" name="lawyer_fee" class="form-control" value="<?= e((string)($formData['lawyer_fee'] ?? '')) ?>" required>
      </div>

    </div>

    <div class="mb-3">
      <label class="form-label small fw-semibold">Description</label>
      <textarea name="description" rows="5" class="form-control" required><?= e($formData['description'] ?? '') ?></textarea>
    </div>

  </div>

  <div class="card-ex p-4 mb-4">
    <h6 class="fw-bold mb-3">Publishing</h6>
    <div class="mb-3">
      <div class="form-check form-check-inline">
        <input class="form-check-input" type="radio" name="publish_mode" id="publishNow" value="now"
          <?= ($formData['publish_mode'] ?? 'now') === 'now' ? 'checked' : '' ?>>
        <label class="form-check-label" for="publishNow">Publish immediately</label>
      </div>
      <div class="form-check form-check-inline">
        <input class="form-check-input" type="radio" name="publish_mode" id="publishLater" value="schedule"
          <?= ($formData['publish_mode'] ?? '') === 'schedule' ? 'checked' : '' ?>>
        <label class="form-check-label" for="publishLater">Schedule for later</label>
      </div>
    </div>
    <div class="mb-1" id="scheduleField" style="display:none;">
      <label class="form-label small fw-semibold">Publish Date & Time</label>
      <input type="datetime-local" name="scheduled_at" id="scheduled_at" class="form-control"
        value="<?= e($formData['scheduled_at'] ?? '') ?>">
      <div class="form-text">The listing will automatically go live at this time — no further action needed from you.</div>
    </div>
  </div>

  <div class="card-ex p-4 mb-4">
    <h6 class="fw-bold mb-3">Location</h6>
    <div class="row">
      <div class="col-md-4 mb-3">
        <label class="form-label small fw-semibold">State</label>
        <select name="state_id" id="state_id" class="form-select" required>
          <option value="">Select</option>
          <?php foreach ($states as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= (int)($formData['state_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4 mb-3">
        <label class="form-label small fw-semibold">LGA</label>
        <select name="lga_id" id="lga_id" class="form-select" required>
          <option value="">Select state first</option>
        </select>
      </div>
      <div class="col-md-4 mb-3">
        <label class="form-label small fw-semibold">Area</label>
        <select name="area_id" id="area_id" class="form-select">
          <option value="">Select LGA first</option>
        </select>
      </div>
    </div>
    <div class="row mb-3">
      <div class="col-md-6">
        <label class="form-label small fw-semibold">Specific Area (Optional)</label>
        <input type="text" placeholder="Optional" name="other_area" class="form-control" value="<?= e($formData['other_area'] ?? '') ?>">
      </div>

      <div class="col-md-6">
        <label class="form-label small fw-semibold">Address</label>
        <input type="text" name="address_line" class="form-control" value="<?= e($formData['address_line'] ?? '') ?>">
      </div>
    </div>
  </div>

  <div class="card-ex p-4 mb-4">
    <h6 class="fw-bold mb-3">Specifications</h6>
    <div class="row">
      <div class="col-md-4 mb-3">
        <label class="form-label small fw-semibold">Bedrooms</label>
        <input type="number" name="bedrooms" class="form-control" value="<?= e((string)($formData['bedrooms'] ?? '')) ?>">
      </div>
      <div class="col-md-4 mb-3">
        <label class="form-label small fw-semibold">Bathrooms</label>
        <input type="number" name="bathrooms" class="form-control" value="<?= e((string)($formData['bathrooms'] ?? '')) ?>">
      </div>
      <div class="col-md-4 mb-3">
        <label class="form-label small fw-semibold">Toilets</label>
        <input type="number" name="toilets" class="form-control" value="<?= e((string)($formData['toilets'] ?? '')) ?>">
      </div>

    </div>
    <div class="row">

      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Parking Type</label>
        <select name="parking_type" class="form-select">
          <option value="">Select type</option>
          <option value="private" <?= ($formData['parking_type'] ?? '') === 'private' ? 'selected' : '' ?>>Private parking space</option>
          <option value="public" <?= ($formData['parking_type'] ?? '') === 'public' ? 'selected' : '' ?>>Public parking space</option>
        </select>
      </div>

      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Parking Spaces</label>
        <input type="number" name="parking_spaces" class="form-control" value="<?= e((string)($formData['parking_spaces'] ?? '')) ?>">
      </div>

    </div>

    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Property Size (sqm)</label>
        <input type="number" step="0.01" name="property_size_sqm" class="form-control" value="<?= e((string)($formData['property_size_sqm'] ?? '')) ?>">
      </div>
      <div class="col-md-6 mb-3">
        <label class="form-label small fw-semibold">Land Size (sqm)</label>
        <input type="number" step="0.01" name="land_size_sqm" class="form-control"
          value="<?= e((string)($formData['land_size_sqm'] ?? '')) ?>">

      </div>
    </div>
    <div class="mb-3">
      <label class="form-label small fw-semibold">YouTube Video URL (optional)</label>
      <input type="url" name="youtube_url" class="form-control"
        <?= $subName === 'free' ? 'disabled' : '' ?>
        value="<?= e($formData['youtube_url'] ?? '') ?>">


      <?php if ($subName === 'free'): ?>
        <span class="text-danger mt-1 d-block" style="font-size: 0.8rem;">
          Upgrade to a Regular or Standard plan to add a video URL.
        </span>
      <?php endif; ?>
    </div>
  </div>

  <div class="card-ex p-4 mb-4">
    <h6 class="fw-bold mb-3">Features</h6>
    <div class="row">
      <?php foreach ($features as $f): ?>
        <div class="col-md-3 mb-2">
          <div class="form-check">
            <input type="checkbox" name="features[]" value="<?= (int)$f['id'] ?>" class="form-check-input" id="feat<?= (int)$f['id'] ?>" <?= in_array((int)$f['id'], $selectedFeatures, true) ? 'checked' : '' ?>>
            <label class="form-check-label small" for="feat<?= (int)$f['id'] ?>"><?= e($f['name']) ?></label>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card-ex p-4 mb-4">
    <h6 class="fw-bold mb-3">Images</h6>

    <?php if (!empty($media)): ?>
      <div class="form-text mb-2">Current images</div>
      <div class="row mb-3" id="existingMedia">
        <?php foreach ($media as $m): ?>
          <div class="col-md-2 col-4 mb-2" data-existing-id="<?= (int)$m['id'] ?>">
            <div class="position-relative">
              <img src="<?= url($m['file_path']) ?>" class="img-fluid rounded border">
              <button type="button"
                class="btn btn-sm btn-danger existing-remove-btn"
                data-media-id="<?= (int)$m['id'] ?>"
                aria-label="Remove image"
                title="Remove image">&times;</button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <!-- Media the user removes gets tracked here and deleted server-side on submit -->
      <input type="hidden" name="removed_media_ids" id="removedMediaIds" value="">
    <?php endif; ?>

    <label class="form-label fw-semibold">Upload Images</label>

    <div id="dropZone" class="photo-dropzone" tabindex="0">
      <input
        type="file"
        id="photoInput"
        name="photos[]"
        accept="image/jpeg,image/png,image/webp"
        multiple
        <?= empty($media) ? 'required' : '' ?>
        hidden>
      <div class="photo-dropzone-icon">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#9aa0a6" stroke-width="1.5">
          <path d="M14 3v4a1 1 0 0 0 1 1h4" />
          <path d="M17 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v11a2 2 0 0 1-2 2Z" />
          <path d="M12 11v6M9 14h6" />
        </svg>
      </div>
      <div class="photo-dropzone-title">Select Images to Upload</div>
      <div class="photo-dropzone-sub">or Drag and Drop, Copy and Paste Images</div>
    </div>

    <div class="form-text mt-2">
      Accepted formats: <strong>.jpg, .jpeg, .png, .webp</strong> — up to 10MB each.
      Your <strong><?= htmlspecialchars(ucfirst($subName)) ?></strong> plan allows up to
      <strong><?= (int)$photoUploadLimit ?></strong> photo<?= $photoUploadLimit != 1 ? 's' : '' ?>.
    </div>

    <span id="photoError" class="text-danger small d-block mt-2" style="display:none;"></span>

    <div class="row mt-3" id="photoPreview"></div>

    <?php if ($hasDraft): ?>
      <div class="form-text text-warning">Photos can't be restored from a draft — please re-select them.</div>
    <?php endif; ?>
  </div>


  <button type="submit" class="btn btn-ex-green px-4">
    <?php if ($editing): ?>
      Save Changes
    <?php else: ?>
      Submit Listing
    <?php endif; ?>
  </button>
</form>

<script>
  var lgasData = <?= json_encode($lgas) ?>;
  var areasData = <?= json_encode($areas) ?>;
  var selectedLga = <?= (int)($formData['lga_id'] ?? 0) ?>;
  var selectedArea = <?= (int)($formData['area_id'] ?? 0) ?>;

  function populateLgas() {
    var stateId = parseInt(document.getElementById('state_id').value || '0', 10);
    var lgaSelect = document.getElementById('lga_id');
    lgaSelect.innerHTML = '<option value="">Select</option>';
    lgasData.filter(function(l) {
      return parseInt(l.state_id, 10) === stateId;
    }).forEach(function(l) {
      var opt = document.createElement('option');
      opt.value = l.id;
      opt.textContent = l.name;
      if (parseInt(l.id, 10) === selectedLga) opt.selected = true;
      lgaSelect.appendChild(opt);
    });
    populateAreas();
  }

  function populateAreas() {
    var lgaId = parseInt(document.getElementById('lga_id').value || '0', 10);
    var areaSelect = document.getElementById('area_id');
    areaSelect.innerHTML = '<option value="">Select (optional)</option>';
    areasData.filter(function(a) {
      return parseInt(a.lga_id, 10) === lgaId;
    }).forEach(function(a) {
      var opt = document.createElement('option');
      opt.value = a.id;
      opt.textContent = a.name;
      if (parseInt(a.id, 10) === selectedArea) opt.selected = true;
      areaSelect.appendChild(opt);
    });
  }

  function toggleScheduleField() {
    var isSchedule = document.getElementById('publishLater').checked;
    document.getElementById('scheduleField').style.display = isSchedule ? 'block' : 'none';
    document.getElementById('scheduled_at').required = isSchedule;
  }

  // Residential vs Commercial: hide/show the right type picker and sync `required`.
  function syncListingKind() {
    var commercial = document.getElementById('kindCommercial').checked;
    var rWrap = document.getElementById('residentialTypeWrap');
    var cWrap = document.getElementById('commercialTypeWrap');
    var rSelect = document.getElementById('property_type_id');
    var cInput = document.getElementById('commercial_subcategory_id');

    rWrap.style.display = commercial ? 'none' : '';
    cWrap.style.display = commercial ? '' : 'none';

    // Disabled fields are not submitted — keeps the inactive value out of $_POST.
    rSelect.disabled = commercial;
    cInput.disabled = !commercial;
    rSelect.required = !commercial;

    if (!commercial && window.ccPickerClose) window.ccPickerClose();
  }

  document.getElementById('state_id').addEventListener('change', populateLgas);
  document.getElementById('lga_id').addEventListener('change', populateAreas);
  document.getElementById('publishNow').addEventListener('change', toggleScheduleField);
  document.getElementById('publishLater').addEventListener('change', toggleScheduleField);
  document.getElementById('kindResidential').addEventListener('change', syncListingKind);
  document.getElementById('kindCommercial').addEventListener('change', syncListingKind);

  if (document.getElementById('state_id').value) populateLgas();
  toggleScheduleField();
  syncListingKind();
</script>

<!-- Commercial category cascading picker -->
<script>
  (function() {
    var picker = document.getElementById('ccPicker');
    if (!picker) return;

    var trigger = document.getElementById('ccTrigger');
    var triggerText = document.getElementById('ccTriggerText');
    var panel = document.getElementById('ccPanel');
    var hidden = document.getElementById('commercial_subcategory_id');
    var hint = document.getElementById('ccHint');
    var parents = Array.prototype.slice.call(panel.querySelectorAll('.cc-parent'));
    var desktopMq = window.matchMedia('(min-width: 768px) and (hover: hover)');

    function openParent(li, exclusive) {
      parents.forEach(function(p) {
        if (p === li) return;
        p.classList.remove('is-open');
      });
      li.classList.add('is-open');
    }

    function toggleParent(li) {
      var wasOpen = li.classList.contains('is-open');
      parents.forEach(function(p) {
        p.classList.remove('is-open');
      });
      if (!wasOpen) li.classList.add('is-open');
    }

    function openPicker() {
      picker.classList.add('is-open');
      trigger.setAttribute('aria-expanded', 'true');
      // Reveal the parent that holds the current selection
      var sel = panel.querySelector('.cc-child.is-selected');
      parents.forEach(function(p) {
        p.classList.remove('is-open');
      });
      if (sel) sel.closest('.cc-parent').classList.add('is-open');
    }

    function closePicker() {
      picker.classList.remove('is-open');
      trigger.setAttribute('aria-expanded', 'false');
      parents.forEach(function(p) {
        p.classList.remove('is-open');
      });
    }
    window.ccPickerClose = closePicker;

    function setSelection(btn) {
      panel.querySelectorAll('.cc-child.is-selected').forEach(function(b) {
        b.classList.remove('is-selected');
      });
      btn.classList.add('is-selected');
      hidden.value = btn.dataset.id;
      triggerText.textContent = btn.dataset.label;
      triggerText.classList.remove('is-placeholder');
      picker.classList.remove('is-invalid');
      hint.style.color = '';
      closePicker();
    }

    // Initial label for a pre-selected value (edit mode / restored draft)
    var preselected = panel.querySelector('.cc-child.is-selected');
    if (preselected) {
      triggerText.textContent = preselected.dataset.label;
      triggerText.classList.remove('is-placeholder');
    }

    trigger.addEventListener('click', function() {
      picker.classList.contains('is-open') ? closePicker() : openPicker();
    });

    parents.forEach(function(li) {
      var btn = li.querySelector('.cc-parent-btn');

      // Desktop: hover opens the child flyout
      btn.addEventListener('mouseenter', function() {
        if (desktopMq.matches) openParent(li);
      });

      // Click / tap: accordion on mobile, open on desktop
      btn.addEventListener('click', function() {
        if (desktopMq.matches) openParent(li);
        else toggleParent(li);
      });
    });

    panel.addEventListener('click', function(e) {
      var child = e.target.closest('.cc-child');
      if (child) setSelection(child);
    });

    document.addEventListener('click', function(e) {
      if (!picker.contains(e.target)) closePicker();
    });

    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape' && picker.classList.contains('is-open')) {
        closePicker();
        trigger.focus();
      }
    });

    // The custom picker can't use the native `required` attribute, so validate on submit.
    var form = picker.closest('form');
    if (form) {
      form.addEventListener('submit', function(e) {
        var commercial = document.getElementById('kindCommercial').checked;
        if (commercial && !hidden.value) {
          e.preventDefault();
          picker.classList.add('is-invalid');
          hint.textContent = 'Please choose a commercial category.';
          hint.style.color = '#dc3545';
          picker.scrollIntoView({
            behavior: 'smooth',
            block: 'center'
          });
          trigger.focus();
        }
      });
    }
  })();
</script>

<script>
  (function() {
    const maxPhotos = <?= (int)$photoUploadLimit ?>;
    const maxSizeMB = 10;
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    const existingCount = <?= !empty($media) ? count($media) : 0 ?>;

    const dropZone = document.getElementById('dropZone');
    const input = document.getElementById('photoInput');
    const preview = document.getElementById('photoPreview');
    const errorEl = document.getElementById('photoError');
    const form = input.closest('form');
    const submitBtn = form ? form.querySelector('[type="submit"]') : null;
    const existingMediaWrap = document.getElementById('existingMedia');
    const removedIdsInput = document.getElementById('removedMediaIds');

    // Holds the actual File objects the user has picked so far (persists across selections)
    let selectedFiles = [];
    const removedExistingIds = [];

    function activeExistingCount() {
      return existingCount - removedExistingIds.length;
    }

    function showError(msg) {
      errorEl.textContent = msg;
      errorEl.style.display = 'block';
      dropZone.classList.add('is-invalid');
      if (submitBtn) submitBtn.disabled = true;
    }

    function clearError() {
      errorEl.textContent = '';
      errorEl.style.display = 'none';
      dropZone.classList.remove('is-invalid');
      if (submitBtn) submitBtn.disabled = false;
    }

    function syncInputFiles() {
      const dt = new DataTransfer();
      selectedFiles.forEach(f => dt.items.add(f));
      input.files = dt.files;
    }

    function renderPreview() {
      preview.innerHTML = '';
      selectedFiles.forEach((file, index) => {
        const reader = new FileReader();
        reader.onload = e => {
          const col = document.createElement('div');
          col.className = 'col-md-2 col-4 mb-2';
          col.innerHTML = `
                    <div class="position-relative">
                        <img src="${e.target.result}" class="img-fluid rounded border">
                        <button type="button" class="btn btn-sm btn-danger preview-remove-btn" data-index="${index}" aria-label="Remove image" title="Remove image">&times;</button>
                    </div>`;
          preview.appendChild(col);
        };
        reader.readAsDataURL(file);
      });
    }

    function isDuplicate(file) {
      return selectedFiles.some(f =>
        f.name === file.name && f.size === file.size && f.lastModified === file.lastModified
      );
    }

    function validateAndAppend(fileList) {
      clearError();

      const incoming = Array.from(fileList).filter(f => !isDuplicate(f));
      if (!incoming.length) return;

      const totalAfter = activeExistingCount() + selectedFiles.length + incoming.length;

      if (totalAfter > maxPhotos) {
        showError(`Upgrade your plan to upload more images. Your plan allows up to ${maxPhotos} photo${maxPhotos !== 1 ? 's' : ''}, but you're trying to have ${totalAfter}.`);
        return;
      }

      for (const file of incoming) {
        if (!allowedTypes.includes(file.type)) {
          showError(`"${file.name}" is not a supported format. Please use .jpg, .jpeg, .png or .webp.`);
          return;
        }
        if (file.size > maxSizeMB * 1024 * 1024) {
          showError(`"${file.name}" is larger than ${maxSizeMB}MB.`);
          return;
        }
      }

      selectedFiles = selectedFiles.concat(incoming);
      syncInputFiles();
      renderPreview();
    }

    // Click to open file dialog
    dropZone.addEventListener('click', () => input.click());
    dropZone.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        input.click();
      }
    });

    // Native input change (appends rather than replaces)
    input.addEventListener('change', () => {
      validateAndAppend(input.files);
    });

    // Drag & drop
    ['dragenter', 'dragover'].forEach(evt =>
      dropZone.addEventListener(evt, e => {
        e.preventDefault();
        dropZone.classList.add('is-dragover');
      })
    );
    ['dragleave', 'drop'].forEach(evt =>
      dropZone.addEventListener(evt, e => {
        e.preventDefault();
        dropZone.classList.remove('is-dragover');
      })
    );
    dropZone.addEventListener('drop', e => {
      const dt = e.dataTransfer;
      if (dt && dt.files && dt.files.length) {
        validateAndAppend(dt.files);
      }
    });

    // Paste support
    dropZone.addEventListener('paste', e => {
      const items = e.clipboardData ? e.clipboardData.files : null;
      if (items && items.length) {
        validateAndAppend(items);
      }
    });

    // Remove a newly-selected (not-yet-uploaded) file
    preview.addEventListener('click', e => {
      const btn = e.target.closest('.preview-remove-btn');
      if (!btn) return;
      const idx = parseInt(btn.dataset.index, 10);
      selectedFiles.splice(idx, 1);
      syncInputFiles();
      renderPreview();
      clearError();
      // required attr only matters when there are no existing images at all
      if (selectedFiles.length === 0 && activeExistingCount() === 0) {
        input.required = true;
      }
    });

    // Remove an existing (already-uploaded) image
    if (existingMediaWrap) {
      existingMediaWrap.addEventListener('click', e => {
        const btn = e.target.closest('.existing-remove-btn');
        if (!btn) return;
        const mediaId = btn.dataset.mediaId;
        const col = btn.closest('[data-existing-id]');
        if (col) col.remove();
        removedExistingIds.push(mediaId);
        removedIdsInput.value = removedExistingIds.join(',');
        clearError();
        if (selectedFiles.length === 0 && activeExistingCount() === 0) {
          input.required = true;
        }
      });
    }
  })();


  function applyThousandsFormat(input, allowDecimal = false) {
    input.type = 'text';
    input.inputMode = allowDecimal ? 'decimal' : 'numeric';
    input.autocomplete = 'off';
    input.dataset.thousands = '1';

    const format = () => {
      const oldVal = input.value;
      const start = input.selectionStart ?? oldVal.length;

      let raw = oldVal.replace(/[^\d.]/g, '');
      if (!allowDecimal) {
        raw = raw.replace(/\./g, '');
      } else {
        const i = raw.indexOf('.');
        if (i !== -1) raw = raw.slice(0, i + 1) + raw.slice(i + 1).replace(/\./g, '');
      }

      let [intPart, decPart] = raw.split('.');
      intPart = intPart.replace(/^0+(?=\d)/, '');
      const formatted = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',') +
        (decPart !== undefined ? '.' + decPart : '');

      // keep the caret in the right place after commas are added/removed
      const sigBefore = oldVal.slice(0, start).replace(/[^\d.]/g, '').length;
      input.value = formatted;
      let pos = 0,
        count = 0;
      while (pos < formatted.length && count < sigBefore) {
        if (/[\d.]/.test(formatted[pos])) count++;
        pos++;
      }
      input.setSelectionRange(pos, pos);
    };

    input.addEventListener('input', format);
    format(); // formats prefilled values (e.g. edit forms)

    // strip commas before the form is sent (bound once per form)
    const form = input.form;
    if (form && !form.dataset.thousandsBound) {
      form.dataset.thousandsBound = '1';
      form.addEventListener('submit', () => {
        form.querySelectorAll('[data-thousands]').forEach(el => {
          el.value = el.value.replace(/,/g, '');
        });
      });
    }
  }





  document.addEventListener('DOMContentLoaded', function() {
    const price = document.getElementById('price');
    const fee = document.getElementById('agent_fee');
    const percent = document.getElementById('agent_fee_percent');

    // apply comma formatting first
    ['price', 'agent_fee', 'caution_fee', 'lawyer_fee'].forEach(id => {
      const el = document.getElementById(id);
      if (el) applyThousandsFormat(el);
    });
    applyThousandsFormat(percent, true);

    const num = el => parseFloat(el.value.replace(/,/g, ''));
    const round2 = n => Math.round(n * 100) / 100;
    const fmt = n => round2(n).toLocaleString('en-US', {
      maximumFractionDigits: 2
    });

    let exactPercent = num(percent) || 0;

    // Fee entered -> calculate percent
    fee.addEventListener('input', function() {
      const p = num(price),
        f = num(fee);
      if (p > 0 && !isNaN(f)) {
        exactPercent = (f / p) * 100;
        percent.value = fmt(exactPercent);
      } else {
        exactPercent = 0;
        percent.value = '';
      }
    });

    // Percent entered -> calculate fee
    percent.addEventListener('input', function() {
      const p = num(price),
        pct = num(percent);
      if (p > 0 && !isNaN(pct)) {
        exactPercent = pct;
        fee.value = fmt((pct / 100) * p);
      } else {
        exactPercent = 0;
        fee.value = '';
      }
    });

    // Price changed -> keep percent, recalculate fee
    price.addEventListener('input', function() {
      const p = num(price);
      if (p > 0 && exactPercent > 0) {
        fee.value = fmt((exactPercent / 100) * p);
        percent.value = fmt(exactPercent);
      } else {
        fee.value = '';
        percent.value = '';
      }
    });
  });
</script>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>