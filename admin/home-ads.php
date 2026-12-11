<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/HomeAdAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Home Ads';
$adminActive = 'home-ads.php';

$validDate = static fn(string $d): string =>
preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';
$filters = [
  'keyword' => trim((string)($_GET['q'] ?? '')),
  'spot' => (string)($_GET['spot'] ?? ''),
  'status' => (string)($_GET['status'] ?? ''),
  'date_from' => $validDate((string)($_GET['from'] ?? '')),
  'date_to' => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_from'] > $filters['date_to']) {
  [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}
$perPage = 20;
$total = HomeAdAdmin::adminCount($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$ads = HomeAdAdmin::adminList($filters, $page, $perPage);
$liveBySpot = HomeAdAdmin::liveBySpot();
$queuedBySpot = HomeAdAdmin::queuedBySpot();
$stats = HomeAdAdmin::stats($filters);

$notices = [
  'activated' => 'Ad is now live.',
  'expired' => 'Ad ended and the spot is free.',
];
$errors = [
  'invalid' => 'That request could not be processed. Please try again.',
  'notfound' => 'Ad not found.',
  'spot_taken' => 'This spot has no free slot for the whole period. Check its queue first.',
  'state' => 'This ad cannot be activated from its current status.',
  'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$fmtD = static fn(?string $d, string $f = 'M j, Y'): string => $d ? date($f, strtotime($d)) : '—';
$daysLeft = static function (?string $end): int {
  if (!$end) {
    return 0;
  }
  $s = strtotime($end) - time();
  return $s > 0 ? (int)ceil($s / 86400) : 0;
};

$statusVariant = static fn(string $s): string => match ($s) {
  'active' => 'success',
  'pending' => 'warning',
  'queued' => 'primary',
  'failed' => 'danger',
  'refund_due' => 'info',
  default => 'secondary',
};
$spotVariant = static fn(string $s): string => match ($s) {
  'a' => 'primary',
  'b' => 'info',
  default => 'secondary',
};

$returnQuery = (string)($_SERVER['QUERY_STRING'] ?? '');

$actionForm = static function (int $id, string $action, string $icon, string $btn, string $title, ?array $confirm = null) use ($returnQuery): string {
  $attrs = '';
  if ($confirm) {
    $attrs = ' data-confirm="1"'
      . ' data-confirm-title="' . e($confirm['title']) . '"'
      . ' data-confirm-message="' . e($confirm['message']) . '"'
      . ' data-confirm-ok="' . e($confirm['ok']) . '"'
      . ' data-confirm-tone="' . e($confirm['tone'] ?? 'warning') . '"';
  }
  return '<form method="post" action="home-ads-action.php" class="d-inline"' . $attrs . '>'
    . Security::csrfField()
    . '<input type="hidden" name="id" value="' . $id . '">'
    . '<input type="hidden" name="action" value="' . e($action) . '">'
    . '<input type="hidden" name="return" value="' . e($returnQuery) . '">'
    . '<button type="submit" class="btn ' . $btn . ' btn-sm" title="' . e($title) . '"><i class="bi ' . $icon . '"></i></button>'
    . '</form>';
};

include __DIR__ . '/includes/admin-header.php';
?>


<script>
  try {
    if (localStorage.payAmountsHidden === '1') document.documentElement.classList.add('amts-hidden');
  } catch (e) {}
</script>


<style>
  /* ---------- Toasts ---------- */
  #uxToasts {
    position: fixed;
    top: 1rem;
    right: 1rem;
    z-index: 2000;
    display: flex;
    flex-direction: column;
    gap: .6rem;
    width: min(360px, calc(100vw - 2rem))
  }

  .ux-toast {
    display: flex;
    align-items: flex-start;
    gap: .75rem;
    background: #fff;
    border-radius: 14px;
    padding: .85rem 1rem;
    box-shadow: 0 10px 30px rgba(16, 24, 40, .18);
    border-left: 4px solid var(--c);
    position: relative;
    overflow: hidden;
    animation: uxIn .3s cubic-bezier(.2, .9, .3, 1.2)
  }

  .ux-toast.out {
    animation: uxOut .25s forwards
  }

  .ux-toast .ico {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: color-mix(in srgb, var(--c) 14%, #fff);
    color: var(--c);
    flex: none;
    font-size: 1.05rem
  }

  .ux-toast .msg {
    font-size: .875rem;
    line-height: 1.35;
    color: #1d2939;
    padding-top: .3rem;
    flex: 1
  }

  .ux-toast .x {
    border: 0;
    background: none;
    color: #98a2b3;
    font-size: 1.1rem;
    line-height: 1;
    padding: 0
  }

  .ux-toast .bar {
    position: absolute;
    left: 0;
    bottom: 0;
    height: 3px;
    background: var(--c);
    width: 100%;
    animation: uxBar 4s linear forwards
  }

  .ux-toast.success {
    --c: #12b76a
  }

  .ux-toast.error {
    --c: #f04438
  }

  .ux-toast.info {
    --c: #2e90fa
  }

  @keyframes uxIn {
    from {
      opacity: 0;
      transform: translateX(30px) scale(.96)
    }

    to {
      opacity: 1;
      transform: none
    }
  }

  @keyframes uxOut {
    to {
      opacity: 0;
      transform: translateX(30px)
    }
  }

  @keyframes uxBar {
    to {
      width: 0
    }
  }

  /* ---------- Stat cards ---------- */
  .stat-card {
    padding: .9rem 1rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem
  }

  .stat-card .n {
    font-size: 1.45rem;
    font-weight: 800;
    line-height: 1.1;
    color: #1d2939
  }

  .stat-card .l {
    font-size: .75rem;
    color: #667085;
    margin-top: .15rem
  }

  .stat-card .i {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 1.15rem;
    color: var(--c);
    background: color-mix(in srgb, var(--c) 13%, #fff);
    flex: none
  }

  .amts-hidden .amt {
    filter: blur(8px);
    user-select: none;
    pointer-events: none
  }

  /* ---------- Confirm dialog ---------- */
  #confirmModal .modal-content {
    border: 0;
    border-radius: 20px;
    box-shadow: 0 24px 60px rgba(16, 24, 40, .3);
    overflow: hidden
  }

  #confirmModal.modal.fade .modal-dialog {
    transform: scale(.9) translateY(10px);
    transition: transform .25s cubic-bezier(.2, .9, .3, 1.3)
  }

  #confirmModal.modal.show .modal-dialog {
    transform: none
  }

  .cf-ico {
    width: 68px;
    height: 68px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    margin: 0 auto 1rem;
    font-size: 1.9rem;
    color: var(--c);
    background: color-mix(in srgb, var(--c) 13%, #fff);
    box-shadow: 0 0 0 8px color-mix(in srgb, var(--c) 7%, #fff)
  }

  .cf-warning {
    --c: #f79009
  }

  .cf-danger {
    --c: #f04438
  }

  .cf-success {
    --c: #12b76a
  }

  #confirmOk {
    background: var(--c);
    border-color: var(--c);
    color: #fff;
    border-radius: 10px;
    padding: .5rem 1.2rem
  }

  #confirmOk:hover {
    filter: brightness(.92)
  }

  #confirmModal .btn-light {
    border-radius: 10px;
    padding: .5rem 1.2rem
  }

  /* ---------- View modal ---------- */
  .uv-avatar {
    width: 64px;
    height: 64px;
    border-radius: 16px;
    display: grid;
    place-items: center;
    font-size: 1.6rem;
    font-weight: 800;
    color: #fff;
    background: linear-gradient(135deg, #0f766e, #14b8a6)
  }

  .uv-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: .9rem 1rem
  }

  .uv-grid dt {
    font-size: .7rem;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #98a2b3;
    margin: 0
  }

  .uv-grid dd {
    margin: 0;
    font-size: .9rem;
    color: #1d2939;
    word-break: break-word
  }

  .modal-content.ux {
    border: 0;
    border-radius: 18px;
    box-shadow: 0 24px 60px rgba(16, 24, 40, .25)
  }

  /* ---------- Spot cards ---------- */
  .spot-card {
    border: 1px solid #eaecf0;
    border-radius: 14px;
    padding: .85rem 1rem;
    height: 100%;
    background: #fff
  }

  .spot-card.live {
    border-color: #a6f4c5;
    background: #f6fef9
  }

  .spot-tag {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-weight: 800;
    color: #fff;
    background: #0f766e;
    flex: none
  }
</style>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1">Home Ads</h1>
    <p class="text-ex-muted small mb-0">Paid homepage spots. <?= number_format($total) ?> found</p>
  </div>
  <button type="button" class="btn btn-outline-secondary btn-sm" id="amtToggle" title="Show or hide amounts">
    <i class="bi bi-eye-slash"></i> <span>Hide amounts</span>
  </button>
</div>

<div id="uxToasts" aria-live="polite"></div>

<div class="row row-cols-2 row-cols-md-5 g-3 mb-3" id="statsRow">
  <div class="col">
    <div class="admin-card stat-card" style="--c:#12b76a">
      <div>
        <div class="n"><?= number_format($stats['live']) ?></div>
        <div class="l">Live now</div>
      </div>
      <div class="i"><i class="bi bi-broadcast"></i></div>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#0f766e">
      <div>
        <div class="n amt">₦<?= number_format($stats['revenue']) ?></div>
        <div class="l">Revenue collected</div>
      </div>
      <div class="i"><i class="bi bi-cash-coin"></i></div>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#f79009">
      <div>
        <div class="n"><?= number_format($stats['pending']) ?></div>
        <div class="l">Pending</div>
      </div>
      <div class="i"><i class="bi bi-hourglass-split"></i></div>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#2e90fa">
      <div>
        <div class="n"><?= number_format($stats['queued']) ?></div>
        <div class="l">Queued</div>
      </div>
      <div class="i"><i class="bi bi-hourglass-top"></i></div>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#f04438">
      <div>
        <div class="n"><?= number_format($stats['refunds']) ?></div>
        <div class="l">Refund due</div>
      </div>
      <div class="i"><i class="bi bi-arrow-counterclockwise"></i></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <?php foreach (HomeAdAdmin::SPOTS as $s): $live = $liveBySpot[$s] ?? null; $q = $queuedBySpot[$s] ?? null; ?>
    <div class="col-md-4">
      <div class="spot-card <?= $live ? 'live' : '' ?>">
        <div class="d-flex align-items-center gap-3">
          <div class="spot-tag"><?= e(strtoupper($s)) ?></div>
          <div class="min-w-0">
            <?php if ($live): ?>
              <div class="fw-semibold small text-truncate"><?= e($live['property_title'] ?? 'Listing removed') ?></div>
              <div class="text-ex-muted small text-truncate">
                <?= e($live['advertiser_name']) ?> · <?= $daysLeft($live['ends_at']) ?> day<?= $daysLeft($live['ends_at']) === 1 ? '' : 's' ?> left
              </div>
            <?php else: ?>
              <div class="fw-semibold small text-ex-muted">Vacant</div>
              <div class="text-ex-muted small">Spot <?= e(strtoupper($s)) ?> is available to book.</div>
            <?php endif; ?>
            <?php if ($q): ?>
              <div class="small text-primary"><?= (int)$q['n'] ?> queued · next starts <?= e($fmtD($q['next_start'])) ?></div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="admin-card p-3 mb-3">
    <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Property, advertiser, email or reference" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Spot</label>
      <select name="spot" class="form-select form-select-sm">
        <option value="">All Spots</option>
        <?php foreach (HomeAdAdmin::SPOTS as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['spot'] === $s ? 'selected' : '' ?>>Spot <?= e(strtoupper($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <option value="live" <?= $filters['status'] === 'live' ? 'selected' : '' ?>>Live now</option>
        <?php foreach (HomeAdAdmin::STATUSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3"></div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Start date</label>
      <input type="date" name="from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">End date</label>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button class="btn btn-ex-green btn-sm flex-fill" type="submit"><i class="bi bi-search"></i> Filter</button>
      <a href="home-ads.php" class="btn btn-light btn-sm flex-fill">Reset</a>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr>
          <th>Property</th>
          <th>Advertiser</th>
          <th>Spot</th>
          <th>Amount</th>
          <th>Period</th>
          <th>Status</th>
          <th>Created</th>
          <th style="width:150px;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($ads as $a): ?>
          <?php
          $aid = (int)$a['id'];
          $isLive = !empty($a['is_live']);
          $isLapsed = $a['status'] === 'active' && !$isLive;
          $sv = $statusVariant($a['status']);
          $pv = $spotVariant($a['spot']);
          $title = (string)($a['property_title'] ?? 'Listing removed');
          $canActivate = in_array($a['status'], HomeAdAdmin::ACTIVATABLE, true);
          $left = $daysLeft($a['ends_at']);
          ?>
          <tr>
            <td>
              <div class="fw-semibold small"><?= e($title) ?></div>
              <div class="text-ex-muted small">Listing: <?= e($a['property_status'] ? $label($a['property_status']) : '—') ?></div>
            </td>
            <td>
              <div class="small"><?= e($a['advertiser_name']) ?></div>
              <div class="text-ex-muted small"><?= e($a['advertiser_email']) ?></div>
            </td>
            <td><span class="badge bg-<?= $pv ?>-subtle text-<?= $pv ?>">Spot <?= e(strtoupper($a['spot'])) ?></span></td>
            <td class="small">
               <span class="amt">₦<?= number_format((float)$a['amount']) ?></span>
              <div class="text-ex-muted"><?= (int)$a['duration_days'] ?> days<?= $a['paid_at'] ? '' : ' · unpaid' ?></div>
            </td>
            <td class="small">
              <?php if ($a['starts_at'] && $a['ends_at']): ?>
                <?= e($fmtD($a['starts_at'])) ?> – <?= e($fmtD($a['ends_at'])) ?>
                <div class="text-ex-muted"><?= $isLive ? $left . ' day' . ($left === 1 ? '' : 's') . ' left' : ($a['status'] === 'queued' ? 'Queued, starts ' . e($fmtD($a['starts_at'])) : 'Ended') ?></div>
                <?php else: ?>—<?php endif; ?>
            </td>
            <td>
              <span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e($label($a['status'])) ?></span>
              <?php if ($isLapsed): ?><span class="badge bg-warning-subtle text-warning ms-1" title="End date has passed">Lapsed</span><?php endif; ?>
            </td>
            <td class="small"><?= e($fmtD($a['created_at'])) ?></td>
            <td>
              <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $aid ?>" title="View"><i class="bi bi-eye"></i></button>
              <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $aid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
              <?php if ($a['status'] === 'active'): ?>
                <?= $actionForm($aid, 'expire', 'bi-stop-circle', 'btn-outline-warning', 'End now', [
                  'title' => 'End this ad now?',
                  'message' => '"' . $title . '" will come off Spot ' . strtoupper($a['spot']) . ' immediately and the spot will be free for others.',
                  'ok' => 'Yes, end it',
                  'tone' => 'warning'
                ]) ?>
              <?php elseif ($canActivate): ?>
                <?= $actionForm($aid, 'activate', 'bi-play-circle', 'btn-outline-success', 'Activate', [
                  'title' => 'Activate this ad?',
                  'message' => $a['paid_at']
                    ? '"' . $title . '" will go live on Spot ' . strtoupper($a['spot']) . ' for ' . (int)$a['duration_days'] . ' days, starting now.'
                    : 'This ad has NOT been paid for. Activating it will run "' . $title . '" free on Spot ' . strtoupper($a['spot']) . ' for ' . (int)$a['duration_days'] . ' days.',
                  'ok' => 'Yes, activate',
                  'tone' => $a['paid_at'] ? 'success' : 'warning'
                ]) ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($ads)): ?>
          <tr>
            <td colspan="8" class="text-center text-ex-muted py-4">No home ads found.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
    <?= admin_pagination($page, $total, $perPage, 'ads') ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Home ad details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewBody">
        <div class="text-center text-ex-muted py-4">
          <div class="spinner-border spinner-border-sm"></div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0" id="viewFooter"></div>
    </div>
  </div>
</div>

<!-- ================= EDIT MODAL ================= -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content ux" id="editForm" novalidate>
      <?= Security::csrfField() ?>
      <input type="hidden" name="id" id="editId">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Edit home ad</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="bg-light rounded-3 p-2 px-3 mb-3 small" id="editSummary"></div>
        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="fSpot">Spot</label>
            <select class="form-select form-select-sm" name="spot" id="fSpot">
              <?php foreach (HomeAdAdmin::SPOTS as $s): ?>
                <option value="<?= e($s) ?>">Spot <?= e(strtoupper($s)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="fStatus">Status</label>
            <select class="form-select form-select-sm" name="status" id="fStatus">
              <?php foreach (HomeAdAdmin::STATUSES as $s): ?>
                <option value="<?= e($s) ?>"><?= e($label($s)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small mb-1" for="fDays">Duration (days)</label>
          <input type="number" class="form-control form-control-sm" name="duration_days" id="fDays" min="<?= HomeAdAdmin::MIN_DAYS ?>" max="<?= HomeAdAdmin::MAX_DAYS ?>" step="1" required>
          <div class="invalid-feedback"></div>
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="fStart">Starts at</label>
            <input type="datetime-local" class="form-control form-control-sm" name="starts_at" id="fStart">
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="fEnd">Ends at</label>
            <input type="datetime-local" class="form-control form-control-sm" name="ends_at" id="fEnd">
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div class="form-text small mt-2">Changing the start or duration recalculates the end date. Amount and payment details can’t be edited.</div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-ex-green btn-sm" id="editSave"><i class="bi bi-check2"></i> Save changes</button>
      </div>
    </form>
  </div>
</div>

<!-- ================= CONFIRM MODAL ================= -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content cf-warning" id="confirmBox">
      <div class="modal-body text-center p-4">
        <div class="cf-ico"><i class="bi bi-exclamation-triangle" id="confirmIcon"></i></div>
        <h2 class="h5 fw-bold mb-2" id="confirmTitle">Are you sure?</h2>
        <p class="text-secondary small mb-4" id="confirmMsg"></p>
        <div class="d-flex gap-2 justify-content-center">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn" id="confirmOk">Confirm</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  window.__flash = <?= json_encode(['notice' => $notice, 'error' => $error], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  document.addEventListener('DOMContentLoaded', function() {
    const $ = (s, r = document) => r.querySelector(s);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    } [c]));
    const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    const ENDPOINT = 'home-ads-ajax.php';

    /* ---------- Toasts ---------- */
    const icons = {
      success: 'bi-check-circle-fill',
      error: 'bi-x-circle-fill',
      info: 'bi-info-circle-fill'
    };

    function toast(message, type = 'success') {
      const el = document.createElement('div');
      el.className = 'ux-toast ' + type;
      el.innerHTML = '<span class="ico"><i class="bi ' + icons[type] + '"></i></span>' +
        '<div class="msg">' + esc(message) + '</div>' +
        '<button class="x" aria-label="Close">&times;</button><span class="bar"></span>';
      const close = () => {
        el.classList.add('out');
        setTimeout(() => el.remove(), 250);
      };
      el.querySelector('.x').onclick = close;
      $('#uxToasts').appendChild(el);
      setTimeout(close, 4000);
    }

    if (window.__flash.notice) toast(window.__flash.notice, 'success');
    if (window.__flash.error) toast(window.__flash.error, 'error');
    if (window.__flash.notice || window.__flash.error) {
      const u = new URL(location.href);
      u.searchParams.delete('notice');
      u.searchParams.delete('error');
      history.replaceState(null, '', u.pathname + (u.search || ''));
    }

    /* ---------- Custom confirm ---------- */
    const tones = {
      warning: 'bi-exclamation-triangle',
      danger: 'bi-trash3',
      success: 'bi-check2-circle'
    };

    function confirmBox({
      title,
      message,
      ok = 'Confirm',
      tone = 'warning'
    }) {
      return new Promise(resolve => {
        const el = document.getElementById('confirmModal');
        $('#confirmBox').className = 'modal-content cf-' + tone;
        $('#confirmIcon').className = 'bi ' + (tones[tone] || tones.warning);
        $('#confirmTitle').textContent = title;
        $('#confirmMsg').textContent = message;
        $('#confirmOk').textContent = ok;
        let accepted = false;
        $('#confirmOk').onclick = () => {
          accepted = true;
          modal('confirmModal').hide();
        };
        el.addEventListener('hidden.bs.modal', () => resolve(accepted), {
          once: true
        });
        modal('confirmModal').show();
      });
    }

    document.addEventListener('submit', async function(e) {
      const f = e.target.closest('form[data-confirm]');
      if (!f) return;
      e.preventDefault();
      const d = f.dataset;
      const yes = await confirmBox({
        title: d.confirmTitle,
        message: d.confirmMessage,
        ok: d.confirmOk,
        tone: d.confirmTone
      });
      if (yes) f.submit();
    });

    /* ---------- Helpers ---------- */
    async function loadAd(id) {
      const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {
        headers: {
          'Accept': 'application/json'
        }
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load ad.');
      return json.ad;
    }
    const statusV = s => ({
      active: 'success',
      pending: 'warning',
      queued: 'primary',
      failed: 'danger',
      refund_due: 'info'
    } [s] || 'secondary');

    /* ---------- View modal ---------- */
    function renderView(a) {
      const sv = statusV(a.status);
      const period = a.starts_at && a.ends_at ?
        esc(a.starts_at) + ' → ' + esc(a.ends_at) + (a.is_live ? ' <span class="text-ex-muted">(' + a.days_left + ' day' + (a.days_left === 1 ? '' : 's') + ' left)</span>' : '') :
        '—';
      $('#viewBody').innerHTML =
        '<div class="d-flex align-items-center gap-3 mb-4">' +
        '<div class="uv-avatar">' + esc(a.spot.toUpperCase()) + '</div>' +
        '<div><div class="fw-bold">' + esc(a.property_title) + '</div>' +
        '<div class="small text-ex-muted">' + esc(a.advertiser_name) + ' · ' + esc(a.advertiser_email) + '</div></div></div>' +
        '<dl class="uv-grid mb-0">' +
        '<div><dt>Status</dt><dd><span class="badge bg-' + sv + '-subtle text-' + sv + '">' + esc(a.status_label) + '</span>' +
        (a.is_lapsed ? ' <span class="badge bg-warning-subtle text-warning">Lapsed</span>' : '') + '</dd></div>' +
        '<div><dt>Spot</dt><dd>' + esc(a.spot_label) + '</dd></div>' +
        '<div><dt>Amount</dt><dd><span class="amt">' + esc(a.amount) + '</span></dd></div>' +
        '<div><dt>Duration</dt><dd>' + a.duration_days + ' days</dd></div>' +
        '<div style="grid-column:1/-1"><dt>Running period</dt><dd>' + period + '</dd></div>' +
        '<div><dt>Paid</dt><dd>' + (a.paid ? esc(a.paid_at) : '<span class="text-danger">Not paid</span>') + '</dd></div>' +
        '<div><dt>Listing status</dt><dd>' + esc(a.property_status_label) + '</dd></div>' +
        '<div style="grid-column:1/-1"><dt>Reference</dt><dd><code>' + esc(a.tx_ref) + '</code></dd></div>' +
        '<div style="grid-column:1/-1"><dt>Flutterwave transaction ID</dt><dd>' + esc(a.flw_transaction_id || '—') + '</dd></div>' +
        '<div><dt>Created</dt><dd>' + esc(a.created_at || '—') + '</dd></div>' +
        '</dl>';
      $('#viewFooter').innerHTML =
        '<button type="button" class="btn btn-outline-primary btn-sm" id="viewToEdit" data-id="' + a.id + '"><i class="bi bi-pencil"></i> Edit ad</button>' +
        '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>';
    }

    async function openView(id) {
      $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
      $('#viewFooter').innerHTML = '';
      modal('viewModal').show();
      try {
        renderView(await loadAd(id));
      } catch (err) {
        modal('viewModal').hide();
        toast(err.message, 'error');
      }
    }

    /* ---------- Edit modal ---------- */
    const form = document.getElementById('editForm');
    const clearErrors = () => {
      form.querySelectorAll('.is-invalid').forEach(i => i.classList.remove('is-invalid'));
      form.querySelectorAll('.invalid-feedback').forEach(i => i.textContent = '');
    };
    const showErrors = errs => Object.entries(errs || {}).forEach(([name, msg]) => {
      const input = form.elements[name];
      if (!input) return;
      input.classList.add('is-invalid');
      const fb = input.parentElement.querySelector('.invalid-feedback');
      if (fb) fb.textContent = msg;
    });

    // starts_at + duration -> ends_at (user can still override the end afterwards)
    const pad = n => String(n).padStart(2, '0');
    const toInput = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());

    function syncEnd() {
      const s = form.elements.starts_at.value;
      const n = parseInt(form.elements.duration_days.value, 10);
      if (!s || !n || n < 1) return;
      const d = new Date(s);
      if (isNaN(d)) return;
      d.setDate(d.getDate() + n);
      form.elements.ends_at.value = toInput(d);
    }
    form.elements.starts_at.addEventListener('change', syncEnd);
    form.elements.duration_days.addEventListener('change', syncEnd);

    async function openEdit(id) {
      try {
        const a = await loadAd(id);
        clearErrors();
        $('#editSummary').innerHTML = '<strong>' + esc(a.property_title) + '</strong><br><span class="text-ex-muted">' +
          esc(a.advertiser_name) + ' · <span class="amt">' + esc(a.amount) + '</span>' + (a.paid ? '' : ' · unpaid') + '</span>';
        form.elements.id.value = a.id;
        form.elements.spot.value = a.spot;
        form.elements.status.value = a.status;
        form.elements.duration_days.value = a.duration_days;
        form.elements.starts_at.value = a.starts_input || '';
        form.elements.ends_at.value = a.ends_input || '';
        modal('editModal').show();
      } catch (err) {
        toast(err.message, 'error');
      }
    }

    form.addEventListener('submit', async function(e) {
      e.preventDefault();
      clearErrors();
      const btn = $('#editSave');
      const original = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving…';
      try {
        const res = await fetch(ENDPOINT, {
          method: 'POST',
          body: new FormData(form),
          headers: {
            'Accept': 'application/json'
          }
        });
        const json = await res.json().catch(() => ({}));
        if (json.ok) {
          modal('editModal').hide();
          toast(json.message, 'success');
          setTimeout(() => location.reload(), 900);
          return;
        }
        showErrors(json.errors);
        toast(json.message || 'Could not save changes.', 'error');
      } catch (err) {
        toast('Network error. Please try again.', 'error');
      }
      btn.disabled = false;
      btn.innerHTML = original;
    });

    /* ---------- Wiring ---------- */
      /* ---------- Amount privacy ---------- */
  const amtBtn = $('#amtToggle');
  const paintAmt = () => {
    const hidden = document.documentElement.classList.contains('amts-hidden');
    amtBtn.querySelector('i').className = 'bi ' + (hidden ? 'bi-eye' : 'bi-eye-slash');
    amtBtn.querySelector('span').textContent = hidden ? 'Show amounts' : 'Hide amounts';
  };
  amtBtn.addEventListener('click', () => {
    const hidden = document.documentElement.classList.toggle('amts-hidden');
    try { localStorage.payAmountsHidden = hidden ? '1' : '0'; } catch (e) {}
    paintAmt();
  });
  paintAmt();
  
    document.addEventListener('click', function(e) {
      const v = e.target.closest('.js-view');
      if (v) return openView(v.dataset.id);
      const ed = e.target.closest('.js-edit');
      if (ed) return openEdit(ed.dataset.id);
      const toEdit = e.target.closest('#viewToEdit');
      if (toEdit) {
        const id = toEdit.dataset.id;
        const vm = document.getElementById('viewModal');
        vm.addEventListener('hidden.bs.modal', () => openEdit(id), {
          once: true
        });
        modal('viewModal').hide();
      }
    });
  });
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>