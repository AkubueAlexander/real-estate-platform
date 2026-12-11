<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/BuyerDashboard.php';
require_once __DIR__ . '/models/BuyerFavorite.php';

Auth::requireRole(['buyer']);

$user   = Auth::user();
$userId = (int)$user['id'];

// CSRF token shared by all buyer pages
if (empty($_SESSION['csrf_buyer'])) {
    $_SESSION['csrf_buyer'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_buyer'];

// ---- Filters (GET) ------------------------------------------------------
$filters = [
    'q'            => trim((string)($_GET['q'] ?? '')),
    'purpose'      => (string)($_GET['purpose'] ?? ''),
    'availability' => (string)($_GET['availability'] ?? 'all'),
    'sort'         => (string)($_GET['sort'] ?? 'recent'),
    'page'         => (int)($_GET['page'] ?? 1),
];
if (!in_array($filters['purpose'], BuyerFavorite::PURPOSES, true)) {
    $filters['purpose'] = '';
}
if (!in_array($filters['availability'], ['all', 'available', 'unavailable'], true)) {
    $filters['availability'] = 'all';
}
if (!in_array($filters['sort'], ['recent', 'price_low', 'price_high'], true)) {
    $filters['sort'] = 'recent';
}

// ---- Data ---------------------------------------------------------------
$result = BuyerFavorite::search($userId, $filters);
$rows   = $result['rows'];
$counts = BuyerFavorite::counts($userId);

$isFiltered = $filters['q'] !== '' || $filters['purpose'] !== '' || $filters['availability'] !== 'all';

$purposeLabels = ['sale' => 'For Sale', 'rent' => 'For Rent', 'lease' => 'For Lease', 'shortlet' => 'Shortlet'];

// Builds a link to another page of the same filtered view
$pageUrl = function (int $page) use ($filters): string {
    $qs = array_filter([
        'q'            => $filters['q'],
        'purpose'      => $filters['purpose'],
        'availability' => $filters['availability'] !== 'all' ? $filters['availability'] : '',
        'sort'         => $filters['sort'] !== 'recent' ? $filters['sort'] : '',
        'page'         => $page > 1 ? $page : '',
    ], static fn($v) => $v !== '' && $v !== null);
    return url('buyer-favorites.php' . ($qs ? '?' . http_build_query($qs) : ''));
};

// ---- Layout -------------------------------------------------------------
$pageTitle    = 'Saved Properties';
$adminActive  = 'buyer-favorites.php';
$allowedRoles = ['buyer'];
$navItems = [
    ['dashboard-buyer.php', 'bi-speedometer2', 'Dashboard'],
    ['buyer-favorites.php', 'bi-heart', 'Saved Properties'],
    ['buyer-enquiries.php', 'bi-chat-left-text', 'Enquiries'],
    ['buyer-inspections.php', 'bi-calendar-check', 'Inspections'],
    ['messages.php', 'bi-chat-dots', 'Messages'],
    // more buyer pages get added here as they're built
];
include __DIR__ . '/includes/admin-header.php';
include __DIR__ . '/includes/buyer-styles.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h4 class="fw-bold mb-1 bx-card-title">Saved Properties</h4>
    <p class="text-ex-muted mb-0">
      <?= (int)$counts['total'] ?> saved<?= $counts['unavailable'] > 0 ? ' &middot; ' . (int)$counts['unavailable'] . ' no longer available' : '' ?>
    </p>
  </div>
  <a href="<?= url('properties.php') ?>" class="bx-btn bx-btn-primary"><i class="bi bi-search"></i> Browse properties</a>
</div>

<?php if ($counts['unavailable'] > 0): ?>
  <div class="alert alert-warning border-0 d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3" style="border-radius:12px;">
    <div>
      <i class="bi bi-info-circle me-1"></i>
      <strong><?= (int)$counts['unavailable'] ?></strong> of your saved <?= $counts['unavailable'] === 1 ? 'property is' : 'properties are' ?> sold, rented or taken down.
    </div>
    <button type="button" class="bx-btn bx-btn-soft-danger bx-btn-sm js-remove-unavailable">
      <i class="bi bi-trash3"></i> Remove unavailable
    </button>
  </div>
<?php endif; ?>

<?php if ($counts['total'] > 0): ?>
  <form method="get" class="card-ex bx-filter p-3 mb-4" id="filterForm">
    <div class="row g-2 align-items-center">
      <div class="col-lg-4">
        <div class="position-relative">
          <i class="bi bi-search position-absolute top-50 translate-middle-y ms-3 text-ex-muted"></i>
          <input type="search" name="q" value="<?= e($filters['q']) ?>" class="form-control ps-5" placeholder="Search title, area or address">
        </div>
      </div>
      <div class="col-6 col-lg-2">
        <select name="purpose" class="form-select js-autosubmit" aria-label="Listing type">
          <option value="">All types</option>
          <?php foreach ($purposeLabels as $val => $label): ?>
            <option value="<?= e($val) ?>" <?= $filters['purpose'] === $val ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-lg-2">
        <select name="availability" class="form-select js-autosubmit" aria-label="Availability">
          <option value="all" <?= $filters['availability'] === 'all' ? 'selected' : '' ?>>All</option>
          <option value="available" <?= $filters['availability'] === 'available' ? 'selected' : '' ?>>Available</option>
          <option value="unavailable" <?= $filters['availability'] === 'unavailable' ? 'selected' : '' ?>>Unavailable</option>
        </select>
      </div>
      <div class="col-6 col-lg-2">
        <select name="sort" class="form-select js-autosubmit" aria-label="Sort">
          <option value="recent" <?= $filters['sort'] === 'recent' ? 'selected' : '' ?>>Recently saved</option>
          <option value="price_low" <?= $filters['sort'] === 'price_low' ? 'selected' : '' ?>>Price: low to high</option>
          <option value="price_high" <?= $filters['sort'] === 'price_high' ? 'selected' : '' ?>>Price: high to low</option>
        </select>
      </div>
      <div class="col-6 col-lg-2 d-flex gap-2">
        <button type="submit" class="bx-btn bx-btn-navy flex-fill">Search</button>
        <?php if ($isFiltered || $filters['sort'] !== 'recent'): ?>
          <a href="<?= url('buyer-favorites.php') ?>" class="bx-btn bx-btn-ghost" title="Clear filters"><i class="bi bi-x-lg"></i></a>
        <?php endif; ?>
      </div>
    </div>
  </form>
<?php endif; ?>

<?php if (empty($rows)): ?>
  <div class="card-ex p-4">
    <div class="text-center py-5">
      <div class="bx-empty-icon mb-3"><i class="bi bi-heart"></i></div>
      <?php if ($counts['total'] === 0): ?>
        <h5 class="fw-bold bx-card-title">No saved properties yet</h5>
        <p class="text-ex-muted mb-3">Tap the heart on any listing to keep it here for later.</p>
        <a href="<?= url('properties.php') ?>" class="bx-btn bx-btn-primary">Browse properties</a>
      <?php else: ?>
        <h5 class="fw-bold bx-card-title">No matches</h5>
        <p class="text-ex-muted mb-3">None of your saved properties match these filters.</p>
        <a href="<?= url('buyer-favorites.php') ?>" class="bx-btn bx-btn-ghost">Clear filters</a>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
  <div class="row g-4">
    <?php foreach ($rows as $p): ?>
      <?php
        $available = BuyerFavorite::isAvailable($p);
        $link      = url('property.php?slug=' . urlencode($p['slug']));
        $location  = trim(implode(', ', array_filter([$p['area_name'] ?? '', $p['lga_name'] ?? ''])));
        $purpose   = $purposeLabels[$p['listing_purpose']] ?? ucfirst((string)$p['listing_purpose']);
      ?>
      <div class="col-md-6 col-xl-4">
        <div class="card-ex bx-prop-card h-100 <?= $available ? '' : 'is-gone' ?>">
          <div class="bx-prop-img">
            <div class="bx-prop-ph"><i class="bi bi-house-door"></i></div>
            <?php if (!empty($p['image_path'])): ?>
              <a href="<?= $link ?>"><img src="<?= e(url($p['image_path'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy" onerror="this.style.display='none'"></a>
            <?php endif; ?>
            <span class="bx-prop-tag"><?= e($purpose) ?></span>
            <button type="button" class="bx-fav-btn js-remove" title="Remove from saved"
                    data-id="<?= (int)$p['id'] ?>" data-title="<?= e($p['title']) ?>" aria-label="Remove from saved">
              <i class="bi bi-heart-fill"></i>
            </button>
            <?php if (!$available): ?>
              <div class="bx-prop-gone">No longer available</div>
            <?php endif; ?>
          </div>

          <div class="p-3 d-flex flex-column flex-grow-1">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
              <div class="bx-price">
                <?= BuyerDashboard::priceLabel($p) ?>
              </div>
              <?php if ($p['verification_level'] === 'fully_verified' && $available): ?>
                <span class="badge bg-success"><i class="bi bi-patch-check-fill me-1"></i>Verified</span>
              <?php elseif ($available && $p['status'] === 'reserved'): ?>
                <span class="badge bg-warning">Reserved</span>
              <?php endif; ?>
            </div>
            <?php if (!empty($p['price_negotiable']) && $available): ?>
              <div class="small text-ex-muted mb-1">Negotiable</div>
            <?php endif; ?>

            <a href="<?= $link ?>" class="fw-semibold bx-card-title text-decoration-none bx-clamp-2 mb-1"><?= e($p['title']) ?></a>

            <?php if ($location !== ''): ?>
              <div class="small text-ex-muted mb-2"><i class="bi bi-geo-alt me-1"></i><?= e($location) ?></div>
            <?php endif; ?>

            <div class="bx-specs mb-3">
              <?php if ($p['bedrooms'] !== null): ?><span><i class="bi bi-door-closed"></i><?= (int)$p['bedrooms'] ?> bed</span><?php endif; ?>
              <?php if ($p['bathrooms'] !== null): ?><span><i class="bi bi-droplet"></i><?= (int)$p['bathrooms'] ?> bath</span><?php endif; ?>
              <?php if (!empty($p['type_name'])): ?><span><i class="bi bi-building"></i><?= e($p['type_name']) ?></span><?php endif; ?>
            </div>

            <div class="mt-auto d-flex justify-content-between align-items-center gap-2 pt-2 border-top">
              <span class="small text-ex-muted">Saved <?= e(date('M j, Y', strtotime((string)$p['saved_at']))) ?></span>
              <a href="<?= $link ?>" class="bx-btn bx-btn-sm <?= $available ? 'bx-btn-primary' : 'bx-btn-ghost' ?>">
                <?= $available ? 'View property' : 'View' ?> <i class="bi bi-arrow-right"></i>
              </a>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($result['pages'] > 1): ?>
    <nav class="mt-4 d-flex justify-content-center" aria-label="Saved properties pages">
      <ul class="pagination mb-0">
        <li class="page-item <?= $result['page'] <= 1 ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= $pageUrl(max(1, $result['page'] - 1)) ?>" aria-label="Previous"><i class="bi bi-chevron-left"></i></a>
        </li>
        <?php for ($n = max(1, $result['page'] - 2); $n <= min($result['pages'], $result['page'] + 2); $n++): ?>
          <li class="page-item <?= $n === $result['page'] ? 'active' : '' ?>">
            <a class="page-link" href="<?= $pageUrl($n) ?>"><?= $n ?></a>
          </li>
        <?php endfor; ?>
        <li class="page-item <?= $result['page'] >= $result['pages'] ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= $pageUrl(min($result['pages'], $result['page'] + 1)) ?>" aria-label="Next"><i class="bi bi-chevron-right"></i></a>
        </li>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<!-- Confirm dialog -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content text-center">
      <div class="modal-body p-4">
        <div class="bx-empty-icon mb-3" style="background:rgba(192,57,43,.1);color:var(--bx-danger);"><i class="bi bi-heartbreak"></i></div>
        <h5 class="fw-bold bx-card-title" id="cfHeading">Remove from saved?</h5>
        <p class="text-ex-muted small mb-4" id="cfText"></p>
        <div class="d-flex gap-2 justify-content-center">
          <button type="button" class="bx-btn bx-btn-ghost" data-bs-dismiss="modal">Keep it</button>
          <button type="button" class="bx-btn bx-btn-danger" id="cfConfirm">Yes, remove</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Toast -->
<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index:1100;">
  <div id="pageToast" class="toast align-items-center border-0" role="alert" aria-live="assertive" aria-atomic="true">
    <div class="d-flex">
      <div class="toast-body fw-semibold" id="pageToastBody"></div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var CSRF = <?= json_encode($csrf) ?>;
  var ENDPOINT = <?= json_encode(url('buyer-favorites-action.php')) ?>;

  var $ = function (id) { return document.getElementById(id); };
  var confirmModal = new bootstrap.Modal($('confirmModal'));
  var toastEl = $('pageToast');

  // Filters apply as soon as a dropdown changes
  document.querySelectorAll('.js-autosubmit').forEach(function (sel) {
    sel.addEventListener('change', function () { $('filterForm').submit(); });
  });

  function toast(message, ok) {
    toastEl.classList.remove('bx-toast-ok', 'bx-toast-err');
    toastEl.classList.add(ok ? 'bx-toast-ok' : 'bx-toast-err');
    $('pageToastBody').textContent = message;
    bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 3500 }).show();
  }

  function send(data) {
    var fd = new FormData();
    fd.append('csrf_token', CSRF);
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(ENDPOINT, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) {
      return r.json().catch(function () {
        return { ok: false, message: 'Unexpected response. Please refresh and try again.' };
      });
    }).catch(function () {
      return { ok: false, message: 'Network error. Please try again.' };
    });
  }

  var pending = null;

  function ask(heading, text, payload) {
    pending = payload;
    $('cfHeading').textContent = heading;
    $('cfText').textContent = text;
    $('cfConfirm').disabled = false;
    confirmModal.show();
  }

  document.querySelectorAll('.js-remove').forEach(function (btn) {
    btn.addEventListener('click', function () {
      ask('Remove from saved?', btn.dataset.title, { action: 'remove', property_id: btn.dataset.id });
    });
  });

  document.querySelectorAll('.js-remove-unavailable').forEach(function (btn) {
    btn.addEventListener('click', function () {
      ask('Remove unavailable?', 'This clears every saved property that is sold, rented or taken down.', { action: 'remove_unavailable' });
    });
  });

  $('cfConfirm').addEventListener('click', function () {
    if (!pending) return;
    var b = this;
    b.disabled = true;
    send(pending).then(function (res) {
      confirmModal.hide();
      toast(res.message, res.ok);
      if (res.ok) setTimeout(function () { location.reload(); }, 800);
      else b.disabled = false;
    });
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>