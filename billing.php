<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Plan.php';
require_once __DIR__ . '/models/PointWallet.php';
require_once __DIR__ . '/models/Subscription.php';
require_once __DIR__ . '/models/Payment.php';

Auth::requireRole(['agent', 'agency_owner']);

$user = Auth::user();
$userId = (int)$user['id'];

Subscription::ensureFreePlan($userId);

$balance = PointWallet::balanceFor($userId);
$activeSub = Subscription::activeFor($userId);
$history = PointWallet::history($userId, 20);
$payments = Payment::recentForUser($userId, 10);

/* ---------- Boost allowance: total, used, remaining ---------- */
$pdo = Database::connection();
$boostStmt = $pdo->prepare(
  "SELECT s.starts_at, s.ends_at, s.boostable, s.boost_remaining, p.boosts AS plan_boosts
     FROM subscriptions s
     JOIN subscription_plans p ON p.id = s.plan_id
    WHERE s.user_id = ? AND s.status = 'active' AND s.ends_at > NOW()
    ORDER BY s.id DESC LIMIT 1"
);
$boostStmt->execute([$userId]);
$boostSub = $boostStmt->fetch() ?: null;

$boostUnlimited = false;
$boostTotal = $boostUsed = $boostLeft = 0;

if ($boostSub) {
  if ($boostSub['plan_boosts'] === null) {
    $boostUnlimited = true;
  }

  // Boosts actually used since this subscription started (each boost is a debit_boost transaction).
  $usedStmt = $pdo->prepare("SELECT COUNT(*) FROM point_transactions WHERE user_id = ? AND type = 'debit_boost' AND created_at >= ?");
  $usedStmt->execute([$userId, $boostSub['starts_at']]);
  $boostUsed = (int)$usedStmt->fetchColumn();

  if (!$boostUnlimited) {
    // Prefer the subscription's own counters; fall back to the plan quota when they were never initialised.
    $boostTotal = (int)$boostSub['boostable'] > 0 ? (int)$boostSub['boostable'] : (int)$boostSub['plan_boosts'];
    $boostLeft  = (int)$boostSub['boostable'] > 0 ? (int)$boostSub['boost_remaining'] : max(0, $boostTotal - $boostUsed);
    $boostUsed  = max(0, $boostTotal - $boostLeft);
  }
}
$boostPct = (!$boostUnlimited && $boostTotal > 0) ? round(($boostUsed / $boostTotal) * 100) : 0;

$discounts = [1 => 0, 3 => 5, 6 => 10, 12 => 15];

$pointsStep = 50;
$pointsRate = 2000 / $pointsStep; // ₦40 per point

$pageTitle = 'Billing & Points';
$adminActive = 'billing.php';
$allowedRoles = ['agent', 'agency_owner', 'agency_manager', 'developer'];
$dashboard = $user['role'] == 'agent' ? 'dashboard-agent' : 'dashboard-agency';

$navItems = [
  [$dashboard, 'bi-speedometer2', 'Dashboard'],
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

<style>
  body { transition: opacity .2s ease; }
  body.page-fade-out { opacity: 0; }

  .boost-donut {
    --pct: 0;
    width: 76px; height: 76px; border-radius: 50%; flex-shrink: 0;
    background: conic-gradient(#c99a3b calc(var(--pct) * 1%), #e4e0d4 0);
    display: flex; align-items: center; justify-content: center;
  }
  .boost-donut span {
    width: 56px; height: 56px; border-radius: 50%; background: #fff;
    display: flex; align-items: center; justify-content: center;
    font-size: .8rem; font-weight: 700;
  }
  .boost-meter { height: 8px; border-radius: 999px; background: #e4e0d4; overflow: hidden; }
  .boost-meter > div { height: 100%; background: #c99a3b; }
</style>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-1">

<?php include_once 'toaster.php' ?>
  <div>
    <h4 class="fw-bold mb-1">Billing &amp; Points</h4>
    <p class="text-ex-muted mb-0">Buy points to list, feature and boost your properties.</p>
  </div>
  <button type="button" class="btn btn-ex-green" data-bs-toggle="modal" data-bs-target="#buyPointsModal">
    Buy Points
  </button>
</div>

<?php if (isset($_GET['points_purchase'])): ?>
  <?php if ($_GET['points_purchase'] === 'success'): ?>
    <div class="alert alert-success mt-3 mb-0">Points purchase successful — your balance has been updated.</div>
  <?php elseif ($_GET['points_purchase'] === 'failed'): ?>
    <div class="alert alert-warning mt-3 mb-0">That payment wasn't successful, so no points were added. You haven't been charged.</div>
  <?php else: ?>
    <div class="alert alert-danger mt-3 mb-0">Something went wrong confirming your points purchase. If you were charged, contact support with your reference.</div>
  <?php endif; ?>
<?php endif; ?>

<div class="row g-4 mb-4 mt-1">
  <div class="col-md-3">
    <div class="card-ex p-4 h-100">
      <span class="text-ex-muted small">Points Balance</span>
      <div class="h2 fw-bold mb-0"><?= number_format($balance) ?></div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card-ex p-4 h-100">
      <span class="text-ex-muted small">Current Plan</span>
      <div class="h5 fw-bold mb-0"><?= e($activeSub['plan_name'] ?? 'No active plan') ?></div>
      <?php if ($activeSub): ?>
        <div class="small text-ex-muted">Renews/expires <?= e(date('M j, Y', strtotime((string)$activeSub['ends_at']))) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card-ex p-4 h-100">
      <span class="text-ex-muted small">Boosts</span>
      <?php if (!$boostSub): ?>
        <div class="small mt-2 text-ex-muted">No active plan.</div>
      <?php elseif ($boostUnlimited): ?>
        <div class="h2 fw-bold mb-0">Unlimited</div>
        <div class="small text-ex-muted"><?= number_format($boostUsed) ?> used this cycle</div>
      <?php elseif ($boostTotal === 0): ?>
        <div class="small mt-2 text-ex-muted">Your plan doesn't include boosts. <a href="<?= url('plans.php') ?>">Upgrade</a></div>
      <?php else: ?>
        <div class="d-flex align-items-center gap-3 mt-1">
          <div class="boost-donut" style="--pct: <?= (int)$boostPct ?>"><span><?= (int)$boostPct ?>%</span></div>
          <div>
            <div class="fw-bold"><?= number_format($boostLeft) ?> remaining</div>
            <div class="small text-ex-muted"><?= number_format($boostUsed) ?> used of <?= number_format($boostTotal) ?></div>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card-ex p-4 h-100">
      <span class="text-ex-muted small">Costs</span>
      <div class="small mb-0">1 Upload = 5 pts &middot; Boost = 10 pts</div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-md-6">
    <div class="card-ex p-4">
      <h6 class="fw-bold mb-3">Points History</h6>
      <?php if (empty($history)): ?>
        <p class="text-ex-muted mb-0 small">No point transactions yet.</p>
      <?php else: ?>
        <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
          <table class="table table-sm align-middle">
            <thead><tr><th>Type</th><th>Points</th><th>Balance</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): ?>
              <tr>
                <td class="small"><?= e(ucwords(str_replace('_', ' ', $h['type']))) ?></td>
                <td class="small <?= (int)$h['points'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= (int)$h['points'] >= 0 ? '+' : '' ?><?= (int)$h['points'] ?></td>
                <td class="small"><?= (int)$h['balance_after'] ?></td>
                <td class="small"><?= e(date('M j, Y', strtotime((string)$h['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card-ex p-4">
      <h6 class="fw-bold mb-3">Payment History</h6>
      <?php if (empty($payments)): ?>
        <p class="text-ex-muted mb-0 small">No payments yet.</p>
      <?php else: ?>
        <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
          <table class="table table-sm align-middle">
            <thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($payments as $p): ?>
              <tr>
                <td class="small"><?= e($p['reference']) ?></td>
                <td class="small">&#8358;<?= number_format((float)$p['amount']) ?></td>
                <td><span class="badge bg-<?= $p['status'] === 'successful' ? 'success' : ($p['status'] === 'pending' ? 'warning text-dark' : 'secondary') ?>"><?= e(ucfirst($p['status'])) ?></span></td>
                <td class="small"><?= e(date('M j, Y', strtotime((string)$p['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Buy Points modal -->
<div class="modal fade" id="buyPointsModal" tabindex="-1" aria-labelledby="buyPointsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="buyPointsModalLabel">Buy Points</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="text-ex-muted small mb-3">
          <?= number_format($pointsStep) ?> points = &#8358;<?= number_format($pointsStep * $pointsRate) ?>
          (&#8358;<?= number_format($pointsRate) ?> per point)
        </p>

        <label for="pointsInput" class="form-label small fw-bold">Number of points</label>
        <div class="input-group mb-2">
          <button class="btn btn-outline-secondary" type="button" id="pointsMinus">&minus;</button>
          <input
            type="number"
            id="pointsInput"
            class="form-control text-center"
            value="<?= (int)$pointsStep ?>"
            min="<?= (int)$pointsStep ?>"
            step="<?= (int)$pointsStep ?>">
          <button class="btn btn-outline-secondary" type="button" id="pointsPlus">+</button>
        </div>
        <div class="small text-ex-muted mb-3">In steps of <?= number_format($pointsStep) ?> points</div>

        <div class="d-flex justify-content-between align-items-center border-top pt-3">
          <span class="fw-bold">Total</span>
          <span class="fw-bold h5 mb-0" id="pointsTotal">&#8358;0</span>
        </div>

        <div id="buyPointsError" class="text-danger small mt-2" style="display:none"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-ex-green" id="buyPointsBtn">Buy Points</button>
      </div>
    </div>
  </div>
</div>

<script>
// Buy Points modal: local price is for display only — buy-points.php
// recomputes and enforces the real price server-side.
(function () {
  var STEP = <?= (int)$pointsStep ?>;
  var RATE = <?= (float)$pointsRate ?>;

  var input   = document.getElementById('pointsInput');
  var totalEl = document.getElementById('pointsTotal');
  var buyBtn  = document.getElementById('buyPointsBtn');
  var errorEl = document.getElementById('buyPointsError');
  var minusBtn = document.getElementById('pointsMinus');
  var plusBtn  = document.getElementById('pointsPlus');

  function clampToStep(val) {
    if (isNaN(val)) val = STEP;
    return Math.max(STEP, Math.round(val / STEP) * STEP);
  }

  function recalcTotal() {
    var points = clampToStep(parseInt(input.value, 10));
    input.value = points;
    totalEl.textContent = '₦' + Math.round(points * RATE).toLocaleString('en-NG');
  }

  minusBtn.addEventListener('click', function () {
    input.value = clampToStep(parseInt(input.value, 10) - STEP);
    recalcTotal();
  });
  plusBtn.addEventListener('click', function () {
    input.value = clampToStep(parseInt(input.value, 10) + STEP);
    recalcTotal();
  });
  input.addEventListener('input', recalcTotal);
  input.addEventListener('change', recalcTotal);
  recalcTotal();

  buyBtn.addEventListener('click', async function () {
    var points = clampToStep(parseInt(input.value, 10));
    errorEl.style.display = 'none';

    var originalText = buyBtn.textContent;
    buyBtn.disabled = true;
    buyBtn.textContent = 'Redirecting…';

    try {
      var res = await fetch('buy-points.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ points: points }),
      });

      // Session expired mid-modal -> Auth::requireRole() redirected;
      // send the whole page there instead of trying to parse it as JSON.
      if (res.redirected) {
        window.location.href = res.url;
        return;
      }

      var data = await res.json();

      if (data.status === 'success' && data.link) {
        document.body.classList.add('page-fade-out');
        setTimeout(function () { window.location.href = data.link; }, 200);
      } else {
        errorEl.textContent = data.message || 'Something went wrong, please try again.';
        errorEl.style.display = 'block';
        buyBtn.disabled = false;
        buyBtn.textContent = originalText;
      }
    } catch (err) {
      console.error('Buy points request failed:', err);
      errorEl.textContent = 'Network error, please try again.';
      errorEl.style.display = 'block';
      buyBtn.disabled = false;
      buyBtn.textContent = originalText;
    }
  });
})();
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>