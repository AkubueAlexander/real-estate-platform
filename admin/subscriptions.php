<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/SubscriptionAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Subscriptions';
$adminActive = 'subscriptions.php';

$me = Auth::user();
$isSuper = ($me['role'] ?? '') === 'super_admin';

$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';

$filters = [
    'keyword'   => trim((string)($_GET['q'] ?? '')),
    'status'    => (string)($_GET['status'] ?? ''),
    'plan'      => (string)($_GET['plan'] ?? ''),
    'date_from' => $validDate((string)($_GET['from'] ?? '')),
    'date_to'   => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] && $filters['date_to'] && $filters['date_from'] > $filters['date_to']) {
    [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}

$perPage = 20;
$total   = SubscriptionAdmin::adminCount($filters);
$pages   = max(1, (int)ceil($total / $perPage));
$page    = min($pages, max(1, (int)($_GET['page'] ?? 1)));   // clamp to a real page
$subs    = SubscriptionAdmin::adminList($filters, $page, $perPage);
$stats   = SubscriptionAdmin::stats($filters);
$counts  = SubscriptionAdmin::statusCounts($filters);
$plans   = SubscriptionAdmin::plans();
$activeRate = rtrim(rtrim(number_format((float)$stats['active_rate'], 1), '0'), '.');

$notices = [
    'cancelled' => 'Subscription cancelled.',
    'activated' => 'Subscription reactivated.',
    'deleted' => 'Subscription deleted.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'Subscription not found.',
    'forbidden' => 'You do not have permission to do that.',
    'ended' => 'This subscription has already ended. Edit it and set a new end date to reactivate.',
    'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$statusVariant = static fn(string $s): string => match ($s) {
    'active' => 'success',
    'cancelled' => 'danger',
    default => 'secondary',
};
$endLabel = static fn(string $d): string => (int)date('Y', strtotime($d)) >= 2100 ? 'No expiry' : date('M j, Y', strtotime($d));

$returnQuery = (string)($_SERVER['QUERY_STRING'] ?? '');

$chipUrl = static function (string $status) use ($filters): string {
    $q = array_filter([
        'q'      => $filters['keyword'],
        'plan'   => $filters['plan'],
        'from'   => $filters['date_from'],
        'to'     => $filters['date_to'],
        'status' => $status,
    ], static fn($v) => $v !== '');
    return 'subscriptions.php' . ($q ? '?' . http_build_query($q) : '');
};

$actionForm = static function (int $id, string $action, string $icon, string $btn, string $title, ?array $confirm = null) use ($returnQuery): string {
    $attrs = '';
    if ($confirm) {
        $attrs = ' data-confirm="1"'
            . ' data-confirm-title="' . e($confirm['title']) . '"'
            . ' data-confirm-message="' . e($confirm['message']) . '"'
            . ' data-confirm-ok="' . e($confirm['ok']) . '"'
            . ' data-confirm-tone="' . e($confirm['tone'] ?? 'warning') . '"';
    }
    return '<form method="post" action="subscriptions-action.php" class="d-inline"' . $attrs . '>'
        . Security::csrfField()
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="return" value="' . e($returnQuery) . '">'
        . '<button type="submit" class="btn ' . $btn . ' btn-sm" title="' . e($title) . '"><i class="bi ' . $icon . '"></i></button>'
        . '</form>';
};

include __DIR__ . '/includes/admin-header.php';
?>

<style>
  /* ---------- Toasts ---------- */
  #uxToasts{position:fixed;top:1rem;right:1rem;z-index:2000;display:flex;flex-direction:column;gap:.6rem;width:min(360px,calc(100vw - 2rem))}
  .ux-toast{display:flex;align-items:flex-start;gap:.75rem;background:#fff;border-radius:14px;padding:.85rem 1rem;box-shadow:0 10px 30px rgba(16,24,40,.18);border-left:4px solid var(--c);position:relative;overflow:hidden;animation:uxIn .3s cubic-bezier(.2,.9,.3,1.2)}
  .ux-toast.out{animation:uxOut .25s forwards}
  .ux-toast .ico{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:color-mix(in srgb,var(--c) 14%,#fff);color:var(--c);flex:none;font-size:1.05rem}
  .ux-toast .msg{font-size:.875rem;line-height:1.35;color:#1d2939;padding-top:.3rem;flex:1}
  .ux-toast .x{border:0;background:none;color:#98a2b3;font-size:1.1rem;line-height:1;padding:0}
  .ux-toast .bar{position:absolute;left:0;bottom:0;height:3px;background:var(--c);width:100%;animation:uxBar 4s linear forwards}
  .ux-toast.success{--c:#12b76a}.ux-toast.error{--c:#f04438}.ux-toast.info{--c:#2e90fa}
  @keyframes uxIn{from{opacity:0;transform:translateX(30px) scale(.96)}to{opacity:1;transform:none}}
  @keyframes uxOut{to{opacity:0;transform:translateX(30px)}}
  @keyframes uxBar{to{width:0}}

  .stat-card{padding:.9rem 1rem;height:100%}
.stat-card .n{font-size:1.6rem;font-weight:700;line-height:1.1;color:#1d2939}
.stat-card .l{font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin-top:.2rem}
.stat-card .i{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;background:color-mix(in srgb,var(--c) 14%,#fff);color:var(--c)}
.stat-card .meter{height:4px;border-radius:99px;background:color-mix(in srgb,var(--c) 15%,#fff);overflow:hidden;margin-top:.55rem}
.stat-card .meter span{display:block;height:100%;background:var(--c);border-radius:99px}

  /* ---------- Confirm dialog ---------- */
  #confirmModal .modal-content{border:0;border-radius:20px;box-shadow:0 24px 60px rgba(16,24,40,.3);overflow:hidden}
  #confirmModal.modal.fade .modal-dialog{transform:scale(.9) translateY(10px);transition:transform .25s cubic-bezier(.2,.9,.3,1.3)}
  #confirmModal.modal.show .modal-dialog{transform:none}
  .cf-ico{width:68px;height:68px;border-radius:50%;display:grid;place-items:center;margin:0 auto 1rem;font-size:1.9rem;color:var(--c);background:color-mix(in srgb,var(--c) 13%,#fff);box-shadow:0 0 0 8px color-mix(in srgb,var(--c) 7%,#fff)}
  .cf-warning{--c:#f79009}.cf-danger{--c:#f04438}.cf-success{--c:#12b76a}
  #confirmOk{background:var(--c);border-color:var(--c);color:#fff;border-radius:10px;padding:.5rem 1.2rem}
  #confirmOk:hover{filter:brightness(.92)}
  #confirmModal .btn-light{border-radius:10px;padding:.5rem 1.2rem}

  /* ---------- View modal ---------- */
  .uv-avatar{width:64px;height:64px;border-radius:50%;display:grid;place-items:center;font-size:1.5rem;font-weight:700;color:#fff;background:linear-gradient(135deg,#0f766e,#14b8a6)}
  .uv-grid{display:grid;grid-template-columns:1fr 1fr;gap:.9rem 1rem}
  .uv-grid dt{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin:0}
  .uv-grid dd{margin:0;font-size:.9rem;color:#1d2939;word-break:break-word}
  .uv-msg{background:#f8fafc;border-radius:12px;padding:.8rem 1rem;font-size:.875rem;color:#1d2939;white-space:pre-wrap;word-break:break-word}
  .modal-content.ux{border:0;border-radius:18px;box-shadow:0 24px 60px rgba(16,24,40,.25)}

  /* ---------- Pipeline chips ---------- */
  .pipe{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem}
  .pipe a{display:inline-flex;align-items:center;gap:.45rem;padding:.4rem .85rem;border-radius:999px;background:#fff;border:1px solid #eaecf0;color:#475467;font-size:.8rem;text-decoration:none;transition:.15s}
  .pipe a b{background:#f2f4f7;border-radius:999px;padding:.05rem .5rem;font-size:.72rem;color:#344054}
  .pipe a:hover{border-color:#14b8a6;color:#0f766e}
  .pipe a.on{background:#0f766e;border-color:#0f766e;color:#fff}
  .pipe a.on b{background:rgba(255,255,255,.2);color:#fff}
</style>

<h1 class="h4 fw-bold text-ex-navy mb-1">Subscriptions</h1>
<p class="text-ex-muted small mb-3">Who is on which plan, and for how long. <?= number_format($total) ?> found.</p>

<div id="uxToasts" aria-live="polite"></div>

<?php
$statCards = [
    ['Total',          $stats['total'],         'bi-card-list',    '#0f766e'],
    ['Active',         $stats['active'],        'bi-check-circle', '#12b76a'],
    ['Expired',        $stats['expired'],       'bi-hourglass-bottom', '#667085'],
    ['Cancelled',      $stats['cancelled'],     'bi-slash-circle', '#f04438'],
    ['Free plan',      $stats['plan_free'],     'bi-gift',         '#98a2b3'],
    ['Regular plan',   $stats['plan_regular'],  'bi-star',         '#2e90fa'],
    ['Standard plan',  $stats['plan_standard'], 'bi-gem',          '#7a5af8'],
];
?>
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3" id="statsRow">
  <?php foreach ($statCards as [$lbl, $num, $ico, $clr]): ?>
    <div class="col">
      <div class="admin-card stat-card d-flex align-items-center justify-content-between" style="--c:<?= e($clr) ?>">
        <div>
          <div class="n"><?= number_format($num) ?></div>
          <div class="l"><?= e($lbl) ?></div>
        </div>
        <span class="i"><i class="bi <?= e($ico) ?>"></i></span>
      </div>
    </div>
  <?php endforeach; ?>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#14b8a6">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="n"><?= e($activeRate) ?>%</div>
          <div class="l">Active rate</div>
        </div>
        <span class="i"><i class="bi bi-percent"></i></span>
      </div>
      <div class="meter"><span style="width:<?= (float)$stats['active_rate'] ?>%"></span></div>
    </div>
  </div>
</div>

<div class="pipe">
  <a href="<?= e($chipUrl('')) ?>" class="<?= $filters['status'] === '' ? 'on' : '' ?>">All <b><?= number_format(array_sum($counts)) ?></b></a>
  <?php foreach (SubscriptionAdmin::STATUSES as $s): ?>
    <a href="<?= e($chipUrl($s)) ?>" class="<?= $filters['status'] === $s ? 'on' : '' ?>"><?= e($label($s)) ?> <b><?= number_format($counts[$s]) ?></b></a>
  <?php endforeach; ?>
</div>

<div class="admin-card p-3 mb-3">
 <form class="row g-2 align-items-end" method="get">
  <div class="col-md-3">
    <label class="form-label small mb-1">Search</label>
    <input type="text" name="q" class="form-control form-control-sm" placeholder="Subscriber name, email, phone or plan" value="<?= e($filters['keyword']) ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1">Status</label>
    <select name="status" class="form-select form-select-sm">
      <option value="">All Statuses</option>
      <?php foreach (SubscriptionAdmin::STATUSES as $s): ?>
        <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1">Plan</label>
    <select name="plan" class="form-select form-select-sm">
      <option value="">All Plans</option>
      <?php foreach ($plans as $pl): ?>
        <option value="<?= (int)$pl['id'] ?>" <?= $filters['plan'] === (string)$pl['id'] ? 'selected' : '' ?>><?= e($pl['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1" for="fFrom">Start date</label>
    <input type="date" name="from" id="fFrom" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1" for="fTo">End date</label>
    <input type="date" name="to" id="fTo" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
  </div>
  <div class="col-md-1 d-flex gap-2">
    <button class="btn btn-ex-green btn-sm flex-grow-1" type="submit" title="Filter"><i class="bi bi-search"></i></button>
    <a class="btn btn-light btn-sm" href="subscriptions.php" title="Reset"><i class="bi bi-x-lg"></i></a>
  </div>
</form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Subscriber</th><th>Plan</th><th>Started</th><th>Ends</th><th>Boosts left</th><th>Payment</th><th>Status</th><th style="width:170px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($subs as $s): ?>
        <?php
          $sid = (int)$s['id'];
          $eff = (string)$s['effective_status'];
          $sv = $statusVariant($eff);
          $isActive = $eff === 'active';
          $canReactivate = !$isActive && !empty($s['is_future']) && $s['status'] !== 'active';
          $name = $s['user_name'] ?: 'this user';
        ?>
        <tr>
          <td>
            <div class="fw-semibold small"><?= e($s['user_name'] ?: 'Unknown') ?></div>
            <div class="text-ex-muted small"><?= e($s['user_email'] ?: '—') ?></div>
          </td>
          <td class="small">
            <div class="fw-semibold"><?= e(trim((string)$s['plan_name']) ?: '—') ?></div>
            <div class="text-ex-muted"><?= e($label((string)$s['billing_cycle'])) ?></div>
          </td>
          <td class="small"><?= e(date('M j, Y', strtotime($s['starts_at']))) ?></td>
          <td class="small"><?= e($endLabel((string)$s['ends_at'])) ?></td>
          <td class="small"><?= (int)$s['boost_remaining'] ?><span class="text-ex-muted"> / <?= (int)$s['boostable'] ?></span></td>
          <td class="small">
            <?php if ($s['payment_id'] !== null): ?>
              ₦<?= e(number_format((float)$s['pay_amount'])) ?>
              <div class="text-ex-muted"><?= e($label((string)$s['pay_status'])) ?></div>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td>
            <span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e($label($eff)) ?></span>
            <?php if ($eff === 'expired' && $s['status'] === 'active'): ?>
              <div class="text-ex-muted" style="font-size:.7rem">Past end date</div>
            <?php endif; ?>
          </td>
          <td>
            <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $sid ?>" title="View"><i class="bi bi-eye"></i></button>
            <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $sid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
            <?php if ($isActive): ?>
              <?= $actionForm($sid, 'cancel', 'bi-slash-circle', 'btn-outline-warning', 'Cancel', [
                  'title' => 'Cancel subscription?',
                  'message' => $name . '’s subscription will be marked as cancelled.',
                  'ok' => 'Yes, cancel it', 'tone' => 'warning']) ?>
            <?php elseif ($canReactivate): ?>
              <?= $actionForm($sid, 'activate', 'bi-check-circle', 'btn-outline-success', 'Reactivate', [
                  'title' => 'Reactivate subscription?',
                  'message' => $name . '’s subscription will be active again until its end date.',
                  'ok' => 'Yes, reactivate', 'tone' => 'success']) ?>
            <?php endif; ?>
            <?php if ($isSuper): ?>
              <?= $actionForm($sid, 'delete', 'bi-trash', 'btn-outline-danger', 'Delete', [
                  'title' => 'Delete subscription?',
                  'message' => 'This subscription record will be permanently deleted. The payment record is kept. This cannot be undone.',
                  'ok' => 'Yes, delete', 'tone' => 'danger']) ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($subs)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No subscriptions found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'subscriptions') ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Subscription details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewBody">
        <div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>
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
        <h2 class="h6 fw-bold mb-0">Edit subscription</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="small text-ex-muted mb-3" id="editWho"></p>
        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="fPlan">Plan</label>
            <select class="form-select form-select-sm" name="plan_id" id="fPlan">
              <?php foreach ($plans as $pl): ?>
                <option value="<?= (int)$pl['id'] ?>"><?= e($pl['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="fStatus">Status</label>
            <select class="form-select form-select-sm" name="status" id="fStatus">
              <?php foreach (SubscriptionAdmin::STATUSES as $s): ?>
                <option value="<?= e($s) ?>"><?= e($label($s)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="fStart">Starts</label>
            <input type="datetime-local" class="form-control form-control-sm" name="starts_at" id="fStart" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="fEnd">Ends</label>
            <input type="datetime-local" class="form-control form-control-sm" name="ends_at" id="fEnd" required>
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div>
          <label class="form-label small mb-1" for="fBoost">Boosts remaining</label>
          <input type="number" class="form-control form-control-sm" name="boost_remaining" id="fBoost" min="0" step="1">
          <div class="form-text" id="boostHint"></div>
          <div class="invalid-feedback"></div>
        </div>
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

document.addEventListener('DOMContentLoaded', function () {
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
  const ENDPOINT = 'subscriptions-ajax.php';

  /* ---------- Toasts ---------- */
  const icons = {success: 'bi-check-circle-fill', error: 'bi-x-circle-fill', info: 'bi-info-circle-fill'};
  function toast(message, type = 'success') {
    const el = document.createElement('div');
    el.className = 'ux-toast ' + type;
    el.innerHTML = '<span class="ico"><i class="bi ' + icons[type] + '"></i></span>'
      + '<div class="msg">' + esc(message) + '</div>'
      + '<button class="x" aria-label="Close">&times;</button><span class="bar"></span>';
    const close = () => { el.classList.add('out'); setTimeout(() => el.remove(), 250); };
    el.querySelector('.x').onclick = close;
    $('#uxToasts').appendChild(el);
    setTimeout(close, 4000);
  }

  if (window.__flash.notice) toast(window.__flash.notice, 'success');
  if (window.__flash.error) toast(window.__flash.error, 'error');
  if (window.__flash.notice || window.__flash.error) {
    const u = new URL(location.href);
    u.searchParams.delete('notice'); u.searchParams.delete('error');
    history.replaceState(null, '', u.pathname + (u.search || ''));
  }

  /* ---------- Custom confirm ---------- */
  const tones = {warning: 'bi-exclamation-triangle', danger: 'bi-trash3', success: 'bi-check2-circle'};
  function confirmBox({title, message, ok = 'Confirm', tone = 'warning'}) {
    return new Promise(resolve => {
      const el = document.getElementById('confirmModal');
      $('#confirmBox').className = 'modal-content cf-' + tone;
      $('#confirmIcon').className = 'bi ' + (tones[tone] || tones.warning);
      $('#confirmTitle').textContent = title;
      $('#confirmMsg').textContent = message;
      $('#confirmOk').textContent = ok;
      let accepted = false;
      $('#confirmOk').onclick = () => { accepted = true; modal('confirmModal').hide(); };
      el.addEventListener('hidden.bs.modal', () => resolve(accepted), {once: true});
      modal('confirmModal').show();
    });
  }

  document.addEventListener('submit', async function (e) {
    const f = e.target.closest('form[data-confirm]');
    if (!f) return;
    e.preventDefault();
    const d = f.dataset;
    const yes = await confirmBox({title: d.confirmTitle, message: d.confirmMessage, ok: d.confirmOk, tone: d.confirmTone});
    if (yes) f.submit();
  });

  /* ---------- Helpers ---------- */
  async function loadSub(id) {
    const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
    const json = await res.json().catch(() => ({}));
    if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load subscription.');
    return json.subscription;
  }
  const statusV = s => ({active:'success', cancelled:'danger'}[s] || 'secondary');

  /* ---------- View modal ---------- */
  function renderView(s) {
    const initials = (s.user_name || '').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase() || '?';
    const left = s.days_left !== null ? ' <span class="text-ex-muted">(' + s.days_left + ' day' + (s.days_left === 1 ? '' : 's') + ' left)</span>' : '';
    const pay = s.payment
      ? esc(s.payment.reference) + '<div class="text-ex-muted small">₦' + esc(s.payment.amount) + ' · ' + esc(s.payment.status) + ' · ' + esc(s.payment.gateway) + '</div>'
      : '<span class="text-ex-muted">No payment on record (free or manual)</span>';
    $('#viewBody').innerHTML =
      '<div class="d-flex align-items-center gap-3 mb-4">'
      + '<div class="uv-avatar">' + esc(initials) + '</div>'
      + '<div><div class="fw-bold">' + esc(s.user_name || 'Unknown') + '</div>'
      + '<div class="small text-ex-muted">' + esc(s.user_email || '—') + '</div>'
      + '<div class="small text-ex-muted">' + esc(s.user_phone || '') + '</div></div></div>'
      + '<dl class="uv-grid mb-3">'
      + '<div><dt>Plan</dt><dd>' + esc(s.plan_name || '—') + ' <span class="text-ex-muted">(' + esc(s.billing_cycle) + ')</span></dd></div>'
      + '<div><dt>Status</dt><dd><span class="badge bg-' + statusV(s.effective_status) + '-subtle text-' + statusV(s.effective_status) + '">' + esc(s.effective_label) + '</span></dd></div>'
      + '<div><dt>Started</dt><dd>' + esc(s.starts_label || '—') + '</dd></div>'
      + '<div><dt>Ends</dt><dd>' + esc(s.ends_label) + left + '</dd></div>'
      + '<div><dt>Boosts left</dt><dd>' + s.boost_remaining + ' / ' + s.boostable + '</dd></div>'
      + '<div><dt>Created</dt><dd>' + esc(s.created_at || '—') + '</dd></div>'
      + '</dl>'
      + '<div class="small text-uppercase text-ex-muted mb-1" style="font-size:.7rem;letter-spacing:.04em">Payment</div>'
      + '<div class="uv-msg">' + pay + '</div>';
    $('#viewFooter').innerHTML =
      '<button type="button" class="btn btn-outline-primary btn-sm" id="viewToEdit" data-id="' + s.id + '"><i class="bi bi-pencil"></i> Edit subscription</button>'
      + '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>';
  }

  async function openView(id) {
    $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
    $('#viewFooter').innerHTML = '';
    modal('viewModal').show();
    try { renderView(await loadSub(id)); }
    catch (err) { modal('viewModal').hide(); toast(err.message, 'error'); }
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

  async function openEdit(id) {
    try {
      const s = await loadSub(id);
      clearErrors();
      form.elements.id.value = s.id;
      form.elements.plan_id.value = s.plan_id;
      form.elements.status.value = s.status;
      form.elements.starts_at.value = s.starts_local;
      form.elements.ends_at.value = s.ends_local;
      form.elements.boost_remaining.value = s.boost_remaining;
      $('#editWho').textContent = (s.user_name || 'Unknown') + ' · ' + (s.user_email || '');
      $('#boostHint').textContent = 'This plan period included ' + s.boostable + ' boost' + (s.boostable === 1 ? '' : 's') + '.';
      modal('editModal').show();
    } catch (err) { toast(err.message, 'error'); }
  }

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    clearErrors();
    const btn = $('#editSave');
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving…';
    try {
      const res = await fetch(ENDPOINT, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}});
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
  document.addEventListener('click', function (e) {
    const v = e.target.closest('.js-view');
    if (v) return openView(v.dataset.id);
    const ed = e.target.closest('.js-edit');
    if (ed) return openEdit(ed.dataset.id);
    const toEdit = e.target.closest('#viewToEdit');
    if (toEdit) {
      const id = toEdit.dataset.id;
      const vm = document.getElementById('viewModal');
      vm.addEventListener('hidden.bs.modal', () => openEdit(id), {once: true});
      modal('viewModal').hide();
    }
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>