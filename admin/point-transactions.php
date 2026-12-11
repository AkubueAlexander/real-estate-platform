<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PointTransactionAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Point Transactions';
$adminActive = 'point-transactions.php';

$filters = [
    'keyword'   => trim((string)($_GET['q'] ?? '')),
    'type'      => (string)($_GET['type'] ?? ''),
    'direction' => (string)($_GET['direction'] ?? ''),
    'user'      => (int)($_GET['user'] ?? 0),
    'from'      => PointTransactionAdmin::cleanDate((string)($_GET['from'] ?? '')),
    'to'        => PointTransactionAdmin::cleanDate((string)($_GET['to'] ?? '')),
];
if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) {
    [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
}

$perPage  = 25;
$total    = PointTransactionAdmin::adminCount($filters);
$pages    = max(1, (int)ceil($total / $perPage));
$page     = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$rows     = PointTransactionAdmin::adminList($filters, $page, $perPage);
$stats    = PointTransactionAdmin::stats($filters);
$userChip = $filters['user'] > 0 ? PointTransactionAdmin::userLabel($filters['user']) : null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$typeVariant = static fn(string $t): string => match ($t) {
    'credit_purchase'  => 'success',
    'admin_adjustment' => 'primary',
    'debit_featured'   => 'warning',
    'debit_boost'      => 'info',
    default            => 'secondary',
};

// Export link keeps the active filters but not the page number.
parse_str((string)($_SERVER['QUERY_STRING'] ?? ''), $qs);
unset($qs['page']);
$exportUrl = 'point-transactions-export.php' . ($qs ? '?' . http_build_query($qs) : '');

// "Clear user filter" link keeps everything except the user filter.
$clearQs = $qs;
unset($clearQs['user']);
$clearUrl = 'point-transactions.php' . ($clearQs ? '?' . http_build_query($clearQs) : '');

$netSign = $stats['net'] > 0 ? '+' : ($stats['net'] < 0 ? '−' : '');

include __DIR__ . '/includes/admin-header.php';
?>

<style>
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

  .modal-content.ux{border:0;border-radius:18px;box-shadow:0 24px 60px rgba(16,24,40,.25)}
  .uv-grid{display:grid;grid-template-columns:1fr 1fr;gap:.9rem 1rem}
  .uv-grid dt{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin:0}
  .uv-grid dd{margin:0;font-size:.9rem;color:#1d2939;word-break:break-word}
  .tx-big{font-size:2rem;font-weight:800;line-height:1.1}
  .tx-big.pos{color:#12b76a}.tx-big.neg{color:#f04438}

  .stat-card{padding:.9rem 1rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem}
  .stat-card .n{font-size:1.45rem;font-weight:800;line-height:1.1;color:#1d2939}
  .stat-card .l{font-size:.75rem;color:#667085;margin-top:.15rem}
  .stat-card .i{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;font-size:1.15rem;color:var(--c);background:color-mix(in srgb,var(--c) 13%,#fff);flex:none}
  .pt-desc{max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1">Point Transactions</h1>
    <p class="text-ex-muted small mb-0"><?= number_format($total) ?> found</p>
  </div>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e($exportUrl) ?>"><i class="bi bi-download"></i> Export CSV</a>
</div>
<p class="text-ex-muted small mb-4">
  Every credit and debit on user point wallets, newest first. Read-only; use Wallets to make an adjustment.
  Export includes up to <?= number_format(PointTransactionAdmin::EXPORT_LIMIT) ?> rows of the current filter.
</p>

<div id="uxToasts" aria-live="polite"></div>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-3" id="statsRow">
  <div class="col"><div class="admin-card stat-card" style="--c:#12b76a">
    <div><div class="n">+<?= number_format($stats['credited']) ?></div><div class="l">Points credited</div></div>
    <div class="i"><i class="bi bi-arrow-down-circle"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#f04438">
    <div><div class="n">−<?= number_format($stats['debited']) ?></div><div class="l">Points debited</div></div>
    <div class="i"><i class="bi bi-arrow-up-circle"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#0f766e">
    <div><div class="n"><?= $netSign . number_format(abs($stats['net'])) ?></div><div class="l">Net points</div></div>
    <div class="i"><i class="bi bi-plus-slash-minus"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#2e90fa">
    <div><div class="n"><?= number_format($stats['users']) ?></div><div class="l">Users involved</div></div>
    <div class="i"><i class="bi bi-people"></i></div></div></div>
</div>

<div class="admin-card p-3 mb-3">
  <?php if ($userChip): ?>
    <div class="mb-2 small">
      <span class="badge bg-primary-subtle text-primary">User: <?= e($userChip) ?></span>
      <a class="ms-1 small" href="<?= e($clearUrl) ?>">Clear</a>
    </div>
  <?php endif; ?>
  <form class="row g-2 align-items-end" method="get">
    <?php if ($filters['user'] > 0): ?><input type="hidden" name="user" value="<?= (int)$filters['user'] ?>"><?php endif; ?>
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="User, description or payment ref" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label small mb-1">Type</label>
      <select name="type" class="form-select form-select-sm">
        <option value="">All Types</option>
        <?php foreach (PointTransactionAdmin::TYPES as $t): ?>
          <option value="<?= e($t) ?>" <?= $filters['type'] === $t ? 'selected' : '' ?>><?= e(PointTransactionAdmin::TYPE_LABELS[$t]) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label small mb-1">Direction</label>
      <select name="direction" class="form-select form-select-sm">
        <option value="">Credits &amp; debits</option>
        <option value="credit" <?= $filters['direction'] === 'credit' ? 'selected' : '' ?>>Credits only</option>
        <option value="debit" <?= $filters['direction'] === 'debit' ? 'selected' : '' ?>>Debits only</option>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Start date</label>
      <input type="date" name="from" class="form-control form-control-sm" value="<?= e($filters['from']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">End date</label>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= e($filters['to']) ?>">
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button class="btn btn-ex-green btn-sm flex-fill" type="submit"><i class="bi bi-search"></i> Filter</button>
      <a href="point-transactions.php" class="btn btn-light btn-sm flex-fill">Reset</a>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr>
          <th>#</th><th>User</th><th>Type</th><th>Points</th><th>Balance after</th>
          <th>Description</th><th>Date</th><th style="width:60px;">View</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r):
          $pts = (int)$r['points'];
          $tv  = $typeVariant($r['type']);
        ?>
        <tr>
          <td class="small text-ex-muted"><?= (int)$r['id'] ?></td>
          <td>
            <div class="fw-semibold small"><?= e($r['full_name']) ?></div>
            <div class="text-ex-muted small"><?= e($r['email']) ?></div>
          </td>
          <td><span class="badge bg-<?= $tv ?>-subtle text-<?= $tv ?>"><?= e(PointTransactionAdmin::TYPE_LABELS[$r['type']] ?? $label($r['type'])) ?></span></td>
          <td class="fw-bold <?= $pts > 0 ? 'text-success' : 'text-danger' ?>"><?= ($pts > 0 ? '+' : '') . number_format($pts) ?></td>
          <td class="small"><?= number_format((int)$r['balance_after']) ?></td>
          <td class="small pt-desc" title="<?= e($r['description'] ?? '') ?>"><?= e($r['description'] ?: '—') ?></td>
          <td class="small"><?= e(date('M j, Y g:i A', strtotime($r['created_at']))) ?></td>
          <td><button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= (int)$r['id'] ?>" title="View"><i class="bi bi-eye"></i></button></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No transactions found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'transactions') ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Transaction details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewBody">
        <div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>
      </div>
      <div class="modal-footer border-0 pt-0" id="viewFooter"></div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
  const ENDPOINT = 'point-transactions-ajax.php';
  const SPINNER = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';

  function toast(message, type = 'error') {
    const icons = {success: 'bi-check-circle-fill', error: 'bi-x-circle-fill', info: 'bi-info-circle-fill'};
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

  async function loadTx(id) {
    const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
    const json = await res.json().catch(() => ({}));
    if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load transaction.');
    return json.tx;
  }

  function renderView(t) {
    const pay = t.payment
      ? '<div style="grid-column:1/-1"><dt>Payment</dt><dd><code>' + esc(t.payment.reference) + '</code><br>'
        + '<span class="text-ex-muted small">' + esc(t.payment.amount) + ' · ' + esc(t.payment.status) + ' · ' + esc(t.payment.gateway) + '</span></dd></div>'
      : '';
    $('#viewBody').innerHTML =
      '<div class="d-flex justify-content-between align-items-start gap-3 mb-4">'
      + '<div><div class="fw-bold">' + esc(t.full_name) + '</div>'
      + '<div class="small text-ex-muted">' + esc(t.email) + '</div>'
      + '<div class="small text-ex-muted">' + esc(t.role_label) + '</div></div>'
      + '<div class="text-end"><div class="tx-big ' + (t.positive ? 'pos' : 'neg') + '">' + esc(t.points_label) + '</div>'
      + '<div class="small text-ex-muted">points</div></div></div>'
      + '<dl class="uv-grid mb-0">'
      + '<div><dt>Type</dt><dd>' + esc(t.type_label) + '</dd></div>'
      + '<div><dt>Balance after</dt><dd>' + esc(t.balance_after) + '</dd></div>'
      + '<div style="grid-column:1/-1"><dt>Description</dt><dd>' + esc(t.description || '—') + '</dd></div>'
      + '<div><dt>Related to</dt><dd>' + esc(t.related) + '</dd></div>'
      + '<div><dt>Date</dt><dd>' + esc(t.created_at) + '</dd></div>'
      + pay
      + '<div><dt>Transaction ID</dt><dd>#' + esc(t.id) + '</dd></div>'
      + '</dl>';
    $('#viewFooter').innerHTML =
      '<a class="btn btn-outline-primary btn-sm" href="point-transactions.php?user=' + encodeURIComponent(t.user_id) + '"><i class="bi bi-funnel"></i> All for this user</a>'
      + '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>';
  }

  async function openView(id) {
    $('#viewBody').innerHTML = SPINNER;
    $('#viewFooter').innerHTML = '';
    modal('viewModal').show();
    try {
      renderView(await loadTx(id));
    } catch (err) {
      modal('viewModal').hide();
      toast(err.message, 'error');
    }
  }

  document.addEventListener('click', function (e) {
    const v = e.target.closest('.js-view');
    if (v) openView(v.dataset.id);
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>