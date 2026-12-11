<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/includes/listing-ads-config.php';

Auth::requireRole(['agent', 'agency_owner']);
$user   = Auth::user();
$userId = (int)$user['id'];
$pdo    = db();

listingAdsActivateDue($pdo);   // flips due queued ads to live (throttled to once a minute)

if (empty($_SESSION['la_csrf'])) $_SESSION['la_csrf'] = bin2hex(random_bytes(16));
$error = null;

// ---------- Start payment ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    if (!hash_equals($_SESSION['la_csrf'], $_POST['csrf'] ?? '')) throw new RuntimeException('Session expired. Refresh and try again.');

    $propertyId = (int)($_POST['property_id'] ?? 0);
    $months     = (int)($_POST['months'] ?? 1);
    if ($months < 1 || $months > LISTING_AD_MAX_MONTHS) throw new RuntimeException('Please choose between 1 and ' . LISTING_AD_MAX_MONTHS . ' months.');

    // Property must belong to this user and be published. Its purpose decides which filter shows the ad.
    $st = $pdo->prepare("SELECT id, title, listing_purpose FROM properties WHERE id=? AND owner_user_id=? AND status='published' AND deleted_at IS NULL");
    $st->execute([$propertyId, $userId]);
    $prop = $st->fetch(PDO::FETCH_ASSOC);
    if (!$prop) throw new RuntimeException('Please choose one of your published properties.');
    $purpose = $prop['listing_purpose'];
    if (!isset(LISTING_AD_PURPOSES[$purpose])) throw new RuntimeException('This listing type cannot be advertised.');

    // Price and duration are always calculated on the server
    $totalAmount = LISTING_AD_PRICE * $months;
    $totalDays   = LISTING_AD_DAYS * $months;

    // Drop the user's own unpaid attempts for this property so they never block a retry
    $pdo->prepare("UPDATE listing_page_ads SET status='failed' WHERE user_id=? AND property_id=? AND status='pending'")
        ->execute([$userId, $propertyId]);

    // A paid ad that is running OR queued blocks the property
    if (listingAdPropertyBusy($pdo, $propertyId)) {
      throw new RuntimeException('This property already has an ad running or queued.');
    }

    // Slots full is NOT an error any more: the ad is queued after payment (the callback decides the date).
    $isFull = listingAdSlotsUsed($pdo, $purpose) >= LISTING_AD_SLOTS;

    $txRef = 'LPA-' . $userId . '-' . time() . '-' . bin2hex(random_bytes(3));
    $pdo->prepare("INSERT INTO listing_page_ads (user_id, property_id, amount, duration_days, tx_ref) VALUES (?,?,?,?,?)")
        ->execute([$userId, $propertyId, $totalAmount, $totalDays, $txRef]);

    $monthsLabel = $months . ' month' . ($months > 1 ? 's' : '');
    $payload = [
      'tx_ref' => $txRef,
      'amount' => $totalAmount,
      'currency' => 'NGN',
      'redirect_url' => homeAdsAbsUrl('listing-ads-callback.php'),
      'customer' => ['email' => $user['email'], 'name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: ($user['name'] ?? 'Customer')],
      'customizations' => ['title' => 'Listing Page Ad', 'description' => LISTING_AD_PURPOSES[$purpose]['label'] . ' banner – ' . $monthsLabel . ' (' . $totalDays . ' days)' . ($isFull ? ' – queued' : '')],
      'meta' => ['property_id' => $propertyId, 'purpose' => $purpose, 'months' => $months],
    ];
    $ch = curl_init('https://api.flutterwave.com/v3/payments');
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
      CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . FLW_SECRET_KEY, 'Content-Type: application/json'],
      CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);

    if (($res['status'] ?? '') !== 'success' || empty($res['data']['link'])) {
      $pdo->prepare("UPDATE listing_page_ads SET status='failed' WHERE tx_ref=?")->execute([$txRef]);
      throw new RuntimeException('Could not start payment. Please try again.');
    }
    header('Location: ' . $res['data']['link']);
    exit;
  } catch (RuntimeException $e) {
    $error = $e->getMessage();
  }
}

$selectedMonths = max(1, min(LISTING_AD_MAX_MONTHS, (int)($_POST['months'] ?? 1)));

// ---------- Data for the page ----------
$st = $pdo->prepare("SELECT id, title, listing_purpose, price FROM properties WHERE owner_user_id=? AND status='published' AND deleted_at IS NULL ORDER BY title");
$st->execute([$userId]);
$myProps = $st->fetchAll(PDO::FETCH_ASSOC);

// Slots per purpose, plus the next opening date when a purpose is full
$slotsLeft = [];
$nextOpen  = [];
foreach (LISTING_AD_PURPOSES as $k => $c) {
  $slotsLeft[$k] = max(0, LISTING_AD_SLOTS - listingAdSlotsUsed($pdo, $k));
  if ($slotsLeft[$k] < 1) [$nextOpen[$k]] = listingAdNextStart($pdo, $k);
}

// Properties of this user that already have a running/queued ad
$st = $pdo->prepare("SELECT DISTINCT property_id FROM listing_page_ads WHERE user_id=? AND status IN ('active','queued') AND ends_at > NOW()");
$st->execute([$userId]);
$busyIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));

// id => info for the live summary
$propMap = [];
foreach ($myProps as $p) {
  $pk   = $p['listing_purpose'];
  $full = ($slotsLeft[$pk] ?? 0) < 1;
  $propMap[(int)$p['id']] = [
    'title'   => $p['title'],
    'purpose' => LISTING_AD_PURPOSES[$pk]['label'] ?? ucfirst($pk),
    'full'    => $full,
    'next'    => ($full && !empty($nextOpen[$pk])) ? date('Y-m-d\TH:i:s', strtotime($nextOpen[$pk])) : null,
    'busy'    => in_array((int)$p['id'], $busyIds, true),
  ];
}

$st = $pdo->prepare("SELECT l.*, p.title, p.listing_purpose FROM listing_page_ads l JOIN properties p ON p.id=l.property_id
  WHERE l.user_id=? AND l.status <> 'failed' ORDER BY l.id DESC LIMIT 30");
$st->execute([$userId]);
$myAds = $st->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION['la_flash'] ?? null; unset($_SESSION['la_flash']);

$pageTitle = 'Listing Page Ads';
$adminActive = 'listing-ads.php';
$allowedRoles = ['agent', 'agency_owner', 'agency_manager', 'developer'];
$navItems = [
  ['dashboard-agent.php', 'bi-speedometer2', 'Dashboard'],
  ['property-form.php', 'bi-plus-circle', 'Add Property'],
  ['inspections.php', 'bi-calendar-check', 'Inspections'],
  ['home-ads.php', 'bi-megaphone', 'Homepage Ads'],
  ['listing-ads.php', 'bi-badge-ad', 'Listing Page Ads'],
  ['billing.php', 'bi-coin', 'Billing & Points'],
  ['messages.php', 'bi-chat-dots', 'Messages'],
  ['settings.php', 'bi-gear', 'Settings'],
];
include __DIR__ . '/includes/admin-header.php';
?>
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
<style>
  .months-stepper { max-width: 230px; }
  .months-stepper input { text-align: center; font-weight: 600; }
  .months-stepper .btn { width: 44px; }
  #adSummary { display: none; border-left: 4px solid var(--ex-green, #14775a); background: rgba(20,119,90,.07); border-radius: .5rem; }
  #adSummary.is-full { border-left-color: #dc3545; background: rgba(220,53,69,.07); }
  #adSummary.is-queue { border-left-color: #f59e0b; background: rgba(245,158,11,.10); }
  .slot-chip { display: inline-flex; align-items: center; gap: .4rem; padding: .35rem .75rem; border-radius: 999px; border: 1px solid #e2e8f0; font-size: .8rem; background: #fff; }
  .slot-chip.full { background: #fffbeb; border-color: #fcd34d; }
</style>
<?php include_once 'toaster.php' ?>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
  <div>
    <h4 class="fw-bold mb-1">Listing Page Ads</h4>
    <p class="text-ex-muted mb-0">Show a banner at the top of the Browse Properties page. It appears on the filter that matches your listing (for example, a lease listing shows when people filter by Lease).</p>
  </div>
</div>

<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<form method="post" class="card-ex p-4 mb-4" id="adForm">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['la_csrf']) ?>">

  <div class="d-flex flex-wrap gap-2 mb-4" aria-label="Slots available per category">
    <?php foreach (LISTING_AD_PURPOSES as $k => $c): $full = $slotsLeft[$k] < 1; ?>
      <span class="slot-chip <?= $full ? 'full' : '' ?>">
        <span class="badge <?= e($c['class']) ?>"><?= e($c['badge']) ?></span>
        <?php if ($full): ?>
          Full &middot; next opening <?= !empty($nextOpen[$k]) ? e(date('j M Y', strtotime($nextOpen[$k]))) : 'soon' ?>
        <?php else: ?>
          <?= (int)$slotsLeft[$k] ?> of <?= (int)LISTING_AD_SLOTS ?> slots open
        <?php endif; ?>
      </span>
    <?php endforeach; ?>
  </div>

  <h6 class="fw-bold mb-2">1. Choose a property</h6>
  <?php if (!$myProps): ?>
    <p class="text-ex-muted small mb-4">You have no published properties yet.</p>
  <?php else: ?>
    <select name="property_id" id="propertySelect" placeholder="Search your properties…" required class="mb-4">
      <option value=""></option>
      <?php foreach ($myProps as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= ((int)($_POST['property_id'] ?? 0) === (int)$p['id']) ? 'selected' : '' ?>>
          <?= e($p['title']) ?> — <?= e(LISTING_AD_PURPOSES[$p['listing_purpose']]['label'] ?? ucfirst($p['listing_purpose'])) ?> (₦<?= number_format((float)$p['price']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
  <?php endif; ?>

  <h6 class="fw-bold mb-2 mt-4">2. How many months?</h6>
  <div class="input-group months-stepper mb-1">
    <button class="btn btn-outline-secondary" type="button" id="monthsMinus" aria-label="Decrease months"><i class="bi bi-dash-lg"></i></button>
    <input type="number" class="form-control" name="months" id="monthsInput"
      value="<?= (int)$selectedMonths ?>" min="1" max="<?= (int)LISTING_AD_MAX_MONTHS ?>" step="1" required aria-label="Number of months">
    <button class="btn btn-outline-secondary" type="button" id="monthsPlus" aria-label="Increase months"><i class="bi bi-plus-lg"></i></button>
  </div>
  <div class="small text-ex-muted">₦<?= number_format(LISTING_AD_PRICE) ?> per month (<?= (int)LISTING_AD_DAYS ?> days). Choose 1 to <?= (int)LISTING_AD_MAX_MONTHS ?> months.</div>

  <?php if ($myProps): ?>
    <div id="adSummary" class="p-3 mt-4 small" aria-live="polite"></div>
    <button class="btn btn-ex-green mt-3" type="submit" id="payBtn"><i class="bi bi-credit-card"></i> <span id="payLabel">Pay with Flutterwave</span></button>
    <div class="small text-ex-muted mt-2" id="payNote">Your banner goes live as soon as payment is confirmed.</div>
  <?php endif; ?>
</form>

<div class="card-ex p-4">
  <h6 class="fw-bold mb-3">My listing ads</h6>
  <?php if (!$myAds): ?>
    <p class="text-ex-muted mb-0 small">Nothing here yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table admin-table mb-0">
        <thead><tr><th>Property</th><th>Shows on</th><th>Duration</th><th>Amount</th><th>Status</th><th>Schedule</th></tr></thead>
        <tbody>
          <?php foreach ($myAds as $a):
            $nowTs   = time();
            $startTs = $a['starts_at'] ? strtotime($a['starts_at']) : 0;
            $endTs   = $a['ends_at'] ? strtotime($a['ends_at']) : 0;
            $live    = in_array($a['status'], ['active', 'queued'], true) && $startTs && $startTs <= $nowTs && $endTs > $nowTs;
            $waiting = $a['status'] === 'queued' && $startTs > $nowTs;
            if ($live)         { $label = 'Live';    $badge = 'bg-success'; }
            elseif ($waiting)  { $label = 'Queued';  $badge = 'bg-warning text-dark'; }
            elseif (in_array($a['status'], ['active', 'queued'], true)) { $label = 'Expired'; $badge = 'bg-secondary'; }
            else               { $label = ucfirst(str_replace('_', ' ', $a['status'])); $badge = 'bg-secondary'; }
            $m = max(1, (int)round(((int)$a['duration_days']) / LISTING_AD_DAYS)); ?>
            <tr>
              <td><?= e($a['title']) ?></td>
              <td><?= e(LISTING_AD_PURPOSES[$a['listing_purpose']]['label'] ?? ucfirst($a['listing_purpose'])) ?></td>
              <td><?= $m ?> month<?= $m > 1 ? 's' : '' ?></td>
              <td>₦<?= number_format((float)$a['amount']) ?></td>
              <td><span class="badge <?= $badge ?>"><?= e($label) ?></span></td>
              <td>
                <?php if ($waiting): ?>
                  Goes live <?= e(date('d M Y', $startTs)) ?>
                  <div class="small text-ex-muted">Runs until <?= e(date('d M Y', $endTs)) ?></div>
                <?php elseif ($endTs): ?>
                  Until <?= e(date('d M Y', $endTs)) ?>
                <?php else: ?>—<?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
  const PRICE = <?= (int)LISTING_AD_PRICE ?>;
  const DAYS  = <?= (int)LISTING_AD_DAYS ?>;
  const MAX_MONTHS = <?= (int)LISTING_AD_MAX_MONTHS ?>;
  const PROPS = <?= json_encode($propMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

  const sel         = document.getElementById('propertySelect');
  const monthsInput = document.getElementById('monthsInput');
  const box         = document.getElementById('adSummary');
  const payBtn      = document.getElementById('payBtn');
  const payNote     = document.getElementById('payNote');
  const naira       = n => '\u20A6' + Number(n).toLocaleString('en-NG');
  const esc         = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const fmtDate     = d => d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });

  if (sel) new TomSelect(sel, { create: false, maxOptions: 200 });

  const getMonths = () => {
    let m = parseInt(monthsInput.value, 10);
    if (isNaN(m) || m < 1) m = 1;
    if (m > MAX_MONTHS) m = MAX_MONTHS;
    return m;
  };

  function refresh() {
    if (!box) return;
    const months = getMonths();
    const total  = PRICE * months;
    const p = sel && sel.value ? PROPS[sel.value] : null;
    const label = document.getElementById('payLabel');
    const periodTxt = months + (months === 1 ? ' month' : ' months') + ' (' + (DAYS * months) + ' days)';

    box.classList.remove('is-full', 'is-queue');
    payBtn.disabled = false;
    label.textContent = 'Pay ' + naira(total) + (p && p.full && !p.busy ? ' to queue my ad' : ' with Flutterwave');
    payNote.textContent = p && p.full && !p.busy
      ? 'Your ad goes live automatically on the date above.'
      : 'Your banner goes live as soon as payment is confirmed.';

    if (!p) { box.style.display = 'none'; return; }

    if (p.busy) {
      box.classList.add('is-full');
      payBtn.disabled = true;
      box.innerHTML = '<i class="bi bi-exclamation-triangle-fill text-danger"></i> <strong>' + esc(p.title) + '</strong> already has an ad running or queued.';
    } else if (p.full) {
      box.classList.add('is-queue');
      let when = 'as soon as a slot opens';
      if (p.next) {
        const start = new Date(p.next);
        const end   = new Date(start.getTime() + DAYS * months * 86400000);
        when = 'on <strong>' + fmtDate(start) + '</strong> and run until <strong>' + fmtDate(end) + '</strong>';
      }
      box.innerHTML = '<i class="bi bi-hourglass-split text-warning"></i> All <strong>' + esc(p.purpose) + '</strong> ad slots are taken right now, ' +
        'but you can still pay to secure your spot. Your ad for <strong>' + esc(p.title) + '</strong> (' + periodTxt + ', total <strong>' + naira(total) + '</strong>) ' +
        'will go live automatically ' + when + '.' +
        '<div class="mt-1 text-ex-muted">This date is the nearest opening. It is confirmed after payment, and if others secure a spot first it will be shown to you then.</div>';
    } else {
      box.innerHTML = '<i class="bi bi-check-circle-fill text-ex-green"></i> Your ad for <strong>' + esc(p.title) + '</strong> will show when people browse <strong>' + esc(p.purpose) +
        '</strong> listings &mdash; ' + periodTxt + ', total <strong>' + naira(total) + '</strong>.';
    }
    box.style.display = 'block';
  }

  if (sel) sel.addEventListener('change', refresh);
  monthsInput.addEventListener('input', refresh);
  monthsInput.addEventListener('blur', () => { monthsInput.value = getMonths(); refresh(); });
  document.getElementById('monthsMinus').addEventListener('click', () => { monthsInput.value = Math.max(1, getMonths() - 1); refresh(); });
  document.getElementById('monthsPlus').addEventListener('click', () => { monthsInput.value = Math.min(MAX_MONTHS, getMonths() + 1); refresh(); });
  refresh();
</script>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>