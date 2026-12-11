<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/includes/home-ads-config.php';

Auth::requireRole(['agent', 'agency_owner']);
$user   = Auth::user();
$userId = (int)$user['id'];
$pdo    = db();


// Expire abandoned checkouts older than 1 hour
$pdo->prepare("UPDATE home_page_ads SET status='failed'
  WHERE user_id=? AND status='pending' AND created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)")
    ->execute([$userId]);

// Maximum number of months a person can pay for in one go
if (!defined('HOME_AD_MAX_MONTHS')) define('HOME_AD_MAX_MONTHS', 12);

if (empty($_SESSION['ha_csrf'])) $_SESSION['ha_csrf'] = bin2hex(random_bytes(16));
$error = null;

$fmtWhen = static fn(string $dt): string => date('d M Y, g:i A', strtotime($dt));

// ---------- Start payment ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    if (!hash_equals($_SESSION['ha_csrf'], $_POST['csrf'] ?? '')) throw new RuntimeException('Session expired. Refresh and try again.');

    $spot = $_POST['spot'] ?? '';
    $propertyId = (int)($_POST['property_id'] ?? 0);
    $months = (int)($_POST['months'] ?? 1);
    if (!isset(HOME_AD_SPOTS[$spot])) throw new RuntimeException('Please choose an ad spot.');
    if ($months < 1 || $months > HOME_AD_MAX_MONTHS) throw new RuntimeException('Please choose between 1 and ' . HOME_AD_MAX_MONTHS . ' months.');
    $cfg = HOME_AD_SPOTS[$spot];

    // Price and duration are always calculated on the server, never trusted from the form
    $totalAmount = $cfg['price'] * $months;
    $totalDays   = $cfg['days'] * $months;

    // Property must belong to this user and be live
    $st = $pdo->prepare("SELECT id FROM properties WHERE id=? AND owner_user_id=? AND status='published' AND deleted_at IS NULL");
    $st->execute([$propertyId, $userId]);
    if (!$st->fetch()) throw new RuntimeException('Please choose one of your published properties.');


    [$nextStart, $nowDb] = homeAdNextStart($pdo, $spot);
    if ($nextStart > $nowDb && ($_POST['confirm_queue'] ?? '') !== '1') {
      throw new RuntimeException($cfg['name'] . ' is full. The next opening is ' . $fmtWhen($nextStart) . '. Review the new start date and confirm to secure the spot.');
    }

    // The user is starting again: drop their own unpaid attempts for this property/spot
    // (e.g. a cancelled Flutterwave checkout) so they never block a retry.
    $pdo->prepare("UPDATE home_page_ads SET status='failed' WHERE user_id=? AND property_id=? AND spot=? AND status='pending'")
        ->execute([$userId, $propertyId, $spot]);

    $txRef = 'HPA-' . $userId . '-' . time() . '-' . bin2hex(random_bytes(3));
    $pdo->prepare("INSERT INTO home_page_ads (user_id, property_id, spot, amount, duration_days, tx_ref) VALUES (?,?,?,?,?,?)")
        ->execute([$userId, $propertyId, $spot, $totalAmount, $totalDays, $txRef]);

    $monthsLabel = $months . ' month' . ($months > 1 ? 's' : '');
    $payload = [
      'tx_ref' => $txRef,
      'amount' => $totalAmount,
      'currency' => 'NGN',
      'redirect_url' => homeAdsAbsUrl('home-ads-callback.php'),
      'customer' => ['email' => $user['email'], 'name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: ($user['name'] ?? 'Customer')],
      'customizations' => ['title' => 'Homepage Ad', 'description' => $cfg['name'] . ' – ' . $monthsLabel . ' (' . $totalDays . ' days)'],
      'meta' => ['spot' => $spot, 'property_id' => $propertyId, 'months' => $months],
    ];
        $ch = curl_init('https://api.flutterwave.com/v3/payments');
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
      CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . FLW_SECRET_KEY, 'Content-Type: application/json'],
      CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $raw      = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $res = json_decode((string)$raw, true);

    if (($res['status'] ?? '') !== 'success' || empty($res['data']['link'])) {
      error_log('[HomeAds] Flutterwave failed. HTTP ' . $httpCode
        . ' | curl: ' . ($curlErr ?: 'none')
        . ' | body: ' . substr((string)$raw, 0, 500));
      $pdo->prepare("UPDATE home_page_ads SET status='failed' WHERE tx_ref=?")->execute([$txRef]);
      throw new RuntimeException('Could not start payment. Please try again.');
    }
    header('Location: ' . $res['data']['link']);
    exit;
  } catch (RuntimeException $e) {
    $error = $e->getMessage();
  }
}

// Keep the chosen number of months if the page re-renders after an error
$selectedMonths = max(1, min(HOME_AD_MAX_MONTHS, (int)($_POST['months'] ?? 1)));

// ---------- Data for the page ----------
$st = $pdo->prepare("SELECT id, title, listing_purpose, price FROM properties WHERE owner_user_id=? AND status='published' AND deleted_at IS NULL ORDER BY title");
$st->execute([$userId]);
$myProps = $st->fetchAll(PDO::FETCH_ASSOC);

// $nextOpen[spot] = date the next ad could start, or null when a slot is free right now
$slotsLeft = [];
$nextOpen = [];
foreach (HOME_AD_SPOTS as $k => $c) {
  [$ns, $nw] = homeAdNextStart($pdo, $k);
  $nextOpen[$k] = $ns > $nw ? $ns : null;
  $slotsLeft[$k] = max(0, $c['slots'] - homeAdSlotsUsed($pdo, $k));
}

$st = $pdo->prepare("SELECT h.*, p.title FROM home_page_ads h JOIN properties p ON p.id=h.property_id
  WHERE h.user_id=? AND h.status <> 'failed' ORDER BY h.id DESC LIMIT 30");
$st->execute([$userId]);
$myAds = $st->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION['ha_flash'] ?? null; unset($_SESSION['ha_flash']);

$pageTitle = 'Homepage Ads';
$adminActive = 'home-ads.php';
$allowedRoles = ['agent', 'agency_owner', 'agency_manager', 'developer'];
$navItems = [
  ['dashboard-agent.php', 'bi-speedometer2', 'Dashboard'],
  ['my-listings.php', 'bi-buildings', 'My Listings'],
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
  .spot-card { position: relative; border: 2px solid #e2e8f0; transition: border-color .15s, box-shadow .15s, background .15s; }
  .spot-card:hover { border-color: #9fd3bd; }
  .btn-check:checked + .spot-card {
    border-color: var(--ex-green, #14775a);
    background: rgba(20, 119, 90, .08);
    box-shadow: 0 0 0 4px rgba(20, 119, 90, .18);
  }
  .btn-check:focus-visible + .spot-card { outline: 3px solid var(--ex-green, #14775a); outline-offset: 2px; }
  .spot-check {
    display: none; position: absolute; top: .7rem; right: .7rem;
    align-items: center; gap: .25rem; font-size: .72rem; font-weight: 700;
    padding: .15rem .55rem; border-radius: 999px; color: #fff; background: var(--ex-green, #14775a);
  }
  .btn-check:checked + .spot-card .spot-check { display: inline-flex; }
  #spotSummary { display: none; border-left: 4px solid var(--ex-green, #14775a); background: rgba(20,119,90,.07); border-radius: .5rem; }

  /* months stepper */
  .months-stepper { max-width: 230px; }
  .months-stepper input { text-align: center; font-weight: 600; }
  .months-stepper .btn { width: 44px; }
</style>
<?php include_once 'toaster.php' ?>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
  <div>
    <h4 class="fw-bold mb-1">Homepage Ads</h4>
    <p class="text-ex-muted mb-0">Feature one of your listings in a sponsored spot on the homepage.</p>
  </div>
</div>

<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div><?php endif; ?>

<form method="post" class="card-ex p-4 mb-4" id="adForm">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['ha_csrf']) ?>">
  <input type="hidden" name="confirm_queue" id="confirmQueue" value="0">
  <h6 class="fw-bold mb-3">1. Choose a spot</h6>
  <div class="row g-3 mb-4">
    <?php foreach (HOME_AD_SPOTS as $k => $c): $queue = $nextOpen[$k] !== null; ?>
      <div class="col-md-4">
        <input type="radio" class="btn-check" name="spot" id="spot-<?= $k ?>" value="<?= $k ?>"
          data-name="<?= e($c['name']) ?>" data-price="<?= (int)$c['price'] ?>" data-days="<?= (int)$c['days'] ?>"
          data-queue="<?= $queue ? '1' : '0' ?>" data-start="<?= $queue ? e(date('Y-m-d\TH:i:s', strtotime($nextOpen[$k]))) : '' ?>"
          <?= (($_POST['spot'] ?? '') === $k) ? 'checked' : '' ?> required>
        <label for="spot-<?= $k ?>" class="spot-card card-ex p-3 w-100 h-100 d-block" style="cursor:pointer">
          <span class="spot-check"><i class="bi bi-check-lg"></i> Selected</span>
          <i class="bi <?= e($c['icon']) ?> fs-4 text-ex-green"></i>
          <div class="fw-bold mt-1"><?= e($c['name']) ?></div>
          <div class="small text-ex-muted mb-2"><?= e($c['desc']) ?></div>
          <div class="fw-bold">₦<?= number_format($c['price']) ?> <span class="small fw-normal text-ex-muted">/ <?= (int)$c['days'] ?> days</span></div>
          <?php if ($queue): ?>
            <div class="small text-warning-emphasis fw-semibold">Full &middot; next opening <?= e(date('d M Y', strtotime($nextOpen[$k]))) ?></div>
            <div class="small text-ex-muted">You can still book and secure it</div>
          <?php else: ?>
            <div class="small text-ex-muted"><?= $slotsLeft[$k] . ' of ' . $c['slots'] . ' slots available' ?></div>
          <?php endif; ?>
        </label>
      </div>
    <?php endforeach; ?>
  </div>

  <h6 class="fw-bold mb-2">2. How many months?</h6>
  <div class="input-group months-stepper mb-1">
    <button class="btn btn-outline-secondary" type="button" id="monthsMinus" aria-label="Decrease months"><i class="bi bi-dash-lg"></i></button>
    <input type="number" class="form-control" name="months" id="monthsInput"
      value="<?= (int)$selectedMonths ?>" min="1" max="<?= (int)HOME_AD_MAX_MONTHS ?>" step="1" required aria-label="Number of months">
    <button class="btn btn-outline-secondary" type="button" id="monthsPlus" aria-label="Increase months"><i class="bi bi-plus-lg"></i></button>
  </div>
  <div class="small text-ex-muted mb-4">Choose 1 to <?= (int)HOME_AD_MAX_MONTHS ?> months. Each month is 30 days.</div>

  <h6 class="fw-bold mb-2">3. Choose a property</h6>
  <?php if (!$myProps): ?>
    <p class="text-ex-muted small">You have no published properties yet.</p>
  <?php else: ?>
    <select name="property_id" id="propertySelect" placeholder="Search your properties…" required>
      <option value=""></option>
      <?php foreach ($myProps as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= ((int)($_POST['property_id'] ?? 0) === (int)$p['id']) ? 'selected' : '' ?>><?= e($p['title']) ?> — <?= e(ucfirst($p['listing_purpose'])) ?> (₦<?= number_format((float)$p['price']) ?>)</option>
      <?php endforeach; ?>
    </select>
    <div id="spotSummary" class="p-3 mt-4 small" aria-live="polite">
      <i class="bi bi-check-circle-fill text-ex-green"></i>
      You selected <strong id="sumName"></strong> for <strong id="sumMonths"></strong> (<span id="sumDays"></span> days)
      &mdash; total <strong id="sumPrice"></strong>.
    </div>
    <div id="queueNotice" class="alert alert-warning small mt-3 mb-0" style="display:none" aria-live="polite">
      <i class="bi bi-hourglass-split"></i> <strong>This spot is currently full.</strong>
      You can still pay now to secure it. Your ad will go live on <strong id="qStart"></strong> and run until <strong id="qEnd"></strong>.
      We will email you when it goes live. Queued ads can't be cancelled or refunded. To stop, just leave this page or pick another spot.
    </div>
    <button class="btn btn-ex-green mt-3" type="submit"><i class="bi bi-credit-card"></i> <span id="payLabel">Pay with Flutterwave</span></button>
    <div class="small text-ex-muted mt-2" id="payHint">Your ad goes live on the homepage as soon as payment is confirmed.</div>
  <?php endif; ?>
</form>

<div class="card-ex p-4">
  <h6 class="fw-bold mb-3">My ads</h6>
  <?php if (!$myAds): ?>
    <p class="text-ex-muted mb-0 small">Nothing here yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table admin-table mb-0">
        <thead><tr><th>Property</th><th>Spot</th><th>Duration</th><th>Amount</th><th>Status</th><th>Runs</th></tr></thead>
        <tbody>
          <?php foreach ($myAds as $a):
            $scheduled = in_array($a['status'], ['active', 'queued'], true) && $a['starts_at'] && $a['ends_at'];
            $started   = $scheduled && strtotime($a['starts_at']) <= time();
            $live      = $started && strtotime($a['ends_at']) > time();
            $waiting   = $a['status'] === 'queued' && !$started;
            $label = $live ? 'Live' : ($waiting ? 'Queued' : ($scheduled ? 'Expired' : ucfirst(str_replace('_', ' ', $a['status']))));
            $badge = $live ? 'bg-success' : ($waiting ? 'bg-info text-dark' : 'bg-secondary');
            $perMonth = max(1, (int)(HOME_AD_SPOTS[$a['spot']]['days'] ?? 30));
            $m = max(1, (int)round(((int)$a['duration_days']) / $perMonth)); ?>
            <tr>
              <td><?= e($a['title']) ?></td>
              <td><?= e(HOME_AD_SPOTS[$a['spot']]['name']) ?></td>
              <td><?= $m ?> month<?= $m > 1 ? 's' : '' ?></td>
              <td>₦<?= number_format((float)$a['amount']) ?></td>
              <td><span class="badge <?= $badge ?>"><?= e($label) ?></span></td>
              <td>
                <?php if ($waiting): ?>
                  Starts <?= e(date('d M Y', strtotime($a['starts_at']))) ?><br><span class="text-ex-muted small">until <?= e(date('d M Y', strtotime($a['ends_at']))) ?></span>
                <?php else: ?>
                  <?= $a['ends_at'] ? e(date('d M Y', strtotime($a['ends_at']))) : '—' ?>
                <?php endif; ?>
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
  const MAX_MONTHS = <?= (int)HOME_AD_MAX_MONTHS ?>;

  const sel = document.getElementById('propertySelect');
  if (sel) new TomSelect(sel, { create: false, maxOptions: 200 });

  const box         = document.getElementById('spotSummary');
  const monthsInput = document.getElementById('monthsInput');
  const naira       = n => '\u20A6' + Number(n).toLocaleString('en-NG');
  const fmtDate     = d => d.toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });
  let queueStartText = '';

  const getMonths = () => {
    let m = parseInt(monthsInput.value, 10);
    if (isNaN(m) || m < 1) m = 1;
    if (m > MAX_MONTHS) m = MAX_MONTHS;
    return m;
  };

  // Update the summary box, queue notice + pay button from the chosen spot and months
  function refreshSummary() {
    const r = document.querySelector('input[name="spot"]:checked');
    if (!box || !r) return;
    const months = getMonths();
    const total  = Number(r.dataset.price) * months;
    const days   = Number(r.dataset.days) * months;
    const queued = r.dataset.queue === '1';

    document.getElementById('sumName').textContent   = r.dataset.name;
    document.getElementById('sumMonths').textContent = months + (months === 1 ? ' month' : ' months');
    document.getElementById('sumDays').textContent   = days;
    document.getElementById('sumPrice').textContent  = naira(total);
    box.style.display = 'block';

    const notice = document.getElementById('queueNotice');
    document.getElementById('confirmQueue').value = queued ? '1' : '0';
    notice.style.display = queued ? 'block' : 'none';

    if (queued) {
      const start = new Date(r.dataset.start);
      const end   = new Date(start);
      end.setDate(end.getDate() + days);
      queueStartText = fmtDate(start);
      document.getElementById('qStart').textContent = queueStartText;
      document.getElementById('qEnd').textContent   = fmtDate(end);
      document.getElementById('payLabel').textContent = 'Pay ' + naira(total) + ' to secure this spot';
      document.getElementById('payHint').textContent  = 'Your ad starts on the date above, not today.';
    } else {
      queueStartText = '';
      document.getElementById('payLabel').textContent = 'Pay ' + naira(total) + ' with Flutterwave';
      document.getElementById('payHint').textContent  = 'Your ad goes live on the homepage as soon as payment is confirmed.';
    }
  }

  document.querySelectorAll('input[name="spot"]').forEach(r => r.addEventListener('change', refreshSummary));

  // Last chance to stop: a full spot only goes ahead after the user accepts the later start date
  document.getElementById('adForm').addEventListener('submit', e => {
    const r = document.querySelector('input[name="spot"]:checked');
    if (r && r.dataset.queue === '1') {
      if (!confirm('This spot is full. Your ad will start on ' + queueStartText + ', not today. Continue to payment?')) e.preventDefault();
    }
  });

  monthsInput.addEventListener('input', refreshSummary);
  monthsInput.addEventListener('blur', () => { monthsInput.value = getMonths(); refreshSummary(); });
  document.getElementById('monthsMinus').addEventListener('click', () => {
    monthsInput.value = Math.max(1, getMonths() - 1);
    refreshSummary();
  });
  document.getElementById('monthsPlus').addEventListener('click', () => {
    monthsInput.value = Math.min(MAX_MONTHS, getMonths() + 1);
    refreshSummary();
  });

  refreshSummary(); // restores the summary if the page re-rendered after an error
</script>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>