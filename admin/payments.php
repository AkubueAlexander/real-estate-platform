<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PaymentAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Payment';
$adminActive = 'payments.php';

$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';

$filters = [
    'keyword' => trim((string)($_GET['q'] ?? '')),
    'status'  => (string)($_GET['status'] ?? ''),
    'purpose' => (string)($_GET['purpose'] ?? ''),
    'gateway' => (string)($_GET['gateway'] ?? ''),
    'from'    => $validDate((string)($_GET['from'] ?? '')),
    'to'      => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to']) {
    [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
}

$perPage  = 20;
$total    = PaymentAdmin::adminCount($filters);
$pages    = max(1, (int)ceil($total / $perPage));
$page     = min($pages, max(1, (int)($_GET['page'] ?? 1)));   // clamp to a real page
$payments = PaymentAdmin::adminList($filters, $page, $perPage);
$stats    = PaymentAdmin::statusStats($filters);

// Summary figures (naira only, ignoring the status filter so each card keeps its own number)
$revenue     = $stats['successful']['amount'];
$attempts    = array_sum(array_column($stats, 'count'));
$successRate = $attempts > 0 ? round($stats['successful']['count'] / $attempts * 100, 1) : 0.0;
$avgPayment  = $stats['successful']['ngn_count'] > 0 ? $revenue / $stats['successful']['ngn_count'] : 0.0;
$successText = rtrim(rtrim(number_format($successRate, 1), '0'), '.');

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$statusVariant = static fn(string $s): string => match ($s) {
    'successful' => 'success',
    'pending' => 'warning',
    'failed' => 'danger',
    default => 'secondary',
};
$money = static fn(float $n, string $cur = 'NGN'): string => ($cur === 'NGN' ? '₦' : $cur . ' ') . number_format($n, $n == floor($n) ? 0 : 2);

// Amounts render blurred; clicking one reveals it (see the script below).
$amt = static fn(string $text): string =>
    '<span class="amt" tabindex="0" role="button" title="Click to reveal">' . e($text) . '</span>';

// Card / export links keep the other filters and swap or drop only what they need.
$base = array_filter($filters, static fn($v) => $v !== '');
$cardUrl = static function (string $status) use ($base): string {
    $q = $base;
    unset($q['status']);
    if ($status !== '') {
        $q['status'] = $status;
    }
    // array_filter keeps the keyword under 'keyword'; the page reads it from 'q'.
    if (isset($q['keyword'])) {
        $q['q'] = $q['keyword'];
        unset($q['keyword']);
    }
    return 'payments.php' . ($q ? '?' . http_build_query($q) : '');
};
$exportQ = $base;
if (isset($exportQ['keyword'])) {
    $exportQ['q'] = $exportQ['keyword'];
    unset($exportQ['keyword']);
}
$exportUrl = 'payments-export.php' . ($exportQ ? '?' . http_build_query($exportQ) : '');

// Status cards: clicking one filters the table to that status (click again to clear).
$statusCards = [
    'successful' => ['Revenue',  'bi-cash-coin',          '#12b76a'],
    'pending'    => ['Pending',  'bi-hourglass-split',    '#f79009'],
    'failed'     => ['Failed',   'bi-x-circle',           '#f04438'],
    'refunded'   => ['Refunded', 'bi-arrow-counterclockwise', '#98a2b3'],
];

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
  .uv-grid{display:grid;grid-template-columns:1fr 1fr;gap:.9rem 1rem}
  .uv-grid dt{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin:0}
  .uv-grid dd{margin:0;font-size:.9rem;color:#1d2939;word-break:break-word}
  .uv-msg{background:#f8fafc;border-radius:12px;padding:.8rem 1rem;font-size:.875rem;color:#1d2939;white-space:pre-wrap;word-break:break-word}
  .uv-pre{background:#0f172a;color:#e2e8f0;border-radius:12px;padding:.8rem 1rem;font-size:.75rem;max-height:220px;overflow:auto;margin:0;white-space:pre-wrap;word-break:break-word}
  .modal-content.ux{border:0;border-radius:18px;box-shadow:0 24px 60px rgba(16,24,40,.25)}
  .mono{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.78rem}

  /* ---------- Stat cards ---------- */
  .stat-card{display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.9rem 1rem;height:100%;color:inherit;text-decoration:none;transition:.15s}
  .stat-card .n{font-size:1.45rem;font-weight:700;line-height:1.1;color:#1d2939;white-space:nowrap}
  .stat-card .l{font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin-top:.2rem}
  .stat-card .s{font-size:.75rem;color:#667085;margin-top:.1rem}
  .stat-card .i{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;flex:none;background:color-mix(in srgb,var(--c) 14%,#fff);color:var(--c)}
  a.stat-card{border-left:4px solid var(--c)}
  a.stat-card:hover{box-shadow:0 6px 18px rgba(16,24,40,.08);color:inherit}
  a.stat-card.on{background:color-mix(in srgb,var(--c) 8%,#fff)}
  .stat-card .meter{height:4px;border-radius:99px;background:color-mix(in srgb,var(--c) 15%,#fff);overflow:hidden;margin-top:.55rem}
  .stat-card .meter span{display:block;height:100%;background:var(--c);border-radius:99px}

  /* ---------- Amounts: blurred until clicked ---------- */
  .amt{filter:blur(8px);cursor:pointer;user-select:none;transition:filter .15s;display:inline-block}
  .amt.revealed,
  .amts-shown .amt{filter:none;user-select:auto;cursor:inherit}
</style>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1">Payment</h1>
    <p class="text-ex-muted small mb-0">Every checkout attempt and its outcome. <?= number_format($total) ?> found.</p>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-outline-secondary btn-sm" id="toggleAmts" aria-pressed="false" title="Show or hide all amounts"><i class="bi bi-eye"></i> Show amounts</button>
    <a href="<?= e($exportUrl) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> Export CSV</a>
  </div>
</div>

<div id="uxToasts" aria-live="polite"></div>

<!-- ================= STATS ================= -->
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3" id="statsRow">
  <?php foreach ($statusCards as $key => [$lbl, $ico, $clr]): ?>
    <?php $isOn = $filters['status'] === $key; $cnt = $stats[$key]['count']; ?>
    <div class="col">
      <a href="<?= e($cardUrl($isOn ? '' : $key)) ?>" class="admin-card stat-card <?= $isOn ? 'on' : '' ?>" style="--c:<?= e($clr) ?>" title="<?= $isOn ? 'Clear filter' : 'Show ' . e(strtolower($label($key))) . ' payments' ?>">
        <div>
          <div class="n"><?= $amt($money($stats[$key]['amount'])) ?></div>
          <div class="l"><?= e($lbl) ?></div>
          <div class="s"><?= number_format($cnt) ?> payment<?= $cnt === 1 ? '' : 's' ?></div>
        </div>
        <span class="i"><i class="bi <?= e($ico) ?>"></i></span>
      </a>
    </div>
  <?php endforeach; ?>

  <div class="col">
    <div class="admin-card stat-card" style="--c:#0f766e">
      <div>
        <div class="n"><?= number_format($attempts) ?></div>
        <div class="l">Total Payment</div>
      </div>
      <span class="i"><i class="bi bi-receipt"></i></span>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#2e90fa">
      <div>
        <div class="n"><?= $amt($money($avgPayment)) ?></div>
        <div class="l">Avg. payment</div>
      </div>
      <span class="i"><i class="bi bi-graph-up"></i></span>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card d-block" style="--c:#7a5af8">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="n"><?= e($successText) ?>%</div>
          <div class="l">Success rate</div>
        </div>
        <span class="i"><i class="bi bi-percent"></i></span>
      </div>
      <div class="meter"><span style="width:<?= (float)$successRate ?>%"></span></div>
    </div>
  </div>
</div>

<!-- ================= FILTERS ================= -->
<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-2">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Reference, user or email" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-2 col-6">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All</option>
        <?php foreach (PaymentAdmin::STATUSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 col-6">
      <label class="form-label small mb-1">Purpose</label>
      <select name="purpose" class="form-select form-select-sm">
        <option value="">All</option>
        <?php foreach (PaymentAdmin::PURPOSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['purpose'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 col-6">
      <label class="form-label small mb-1">Gateway</label>
      <select name="gateway" class="form-select form-select-sm">
        <option value="">All</option>
        <?php foreach (PaymentAdmin::GATEWAYS as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['gateway'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 col-6">
      <label class="form-label small mb-1" for="fFrom">Start date</label>
      <input type="date" name="from" id="fFrom" class="form-control form-control-sm" value="<?= e($filters['from']) ?>">
    </div>
    <div class="col-md-2 col-6">
      <label class="form-label small mb-1" for="fTo">End date</label>
      <input type="date" name="to" id="fTo" class="form-control form-control-sm" value="<?= e($filters['to']) ?>">
    </div>
    <div class="col-12 text-end">
      <a href="payments.php" class="btn btn-light btn-sm">Reset</a>
      <button class="btn btn-ex-green btn-sm" type="submit"><i class="bi bi-search"></i> Filter</button>
    </div>
  </form>
</div>

<!-- ================= TABLE ================= -->
<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Reference</th><th>User</th><th>Purpose</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Date</th><th style="width:60px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
        <?php
          $pid = (int)$p['id'];
          $sv = $statusVariant($p['status']);
        ?>
        <tr>
          <td class="mono"><?= e($p['reference']) ?></td>
          <td>
            <div class="fw-semibold small"><?= e($p['user_name'] ?: 'Unknown') ?></div>
            <div class="text-ex-muted small"><?= e($p['user_email'] ?: '—') ?></div>
          </td>
          <td class="small"><?= e($label($p['purpose'])) ?></td>
          <td class="small fw-semibold"><?= $amt($money((float)$p['amount'], (string)$p['currency'])) ?></td>
          <td class="small"><?= e($label($p['gateway'])) ?></td>
          <td><span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e($label($p['status'])) ?></span></td>
          <td class="small"><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td>
          <td>
            <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $pid ?>" title="View"><i class="bi bi-eye"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($payments)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No Payment found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'payments') ?>
  <p class="small text-ex-muted mb-0 mt-2"><i class="bi bi-info-circle"></i> Amounts are naira only and follow the search, purpose, gateway and date filters (the status filter only picks which payments the table lists). Payments are read-only here.</p>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Payment details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewBody">
        <div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- ================= CONFIRM MODAL (kept for the shared toast/confirm script) ================= -->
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
window.__flash = {notice: null, error: null};

document.addEventListener('DOMContentLoaded', function () {
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
  const ENDPOINT = 'payments-ajax.php';

  /* ---------- Amounts: blurred by default, click to reveal ---------- */
  const amtBtn = $('#toggleAmts');
  const root = document.documentElement;

  function renderAmtBtn() {
    const shown = root.classList.contains('amts-shown');
    amtBtn.innerHTML = shown
      ? '<i class="bi bi-eye-slash"></i> Hide amounts'
      : '<i class="bi bi-eye"></i> Show amounts';
    amtBtn.setAttribute('aria-pressed', shown ? 'true' : 'false');
  }

  // "Show amounts" reveals everything; "Hide amounts" re-blurs everything, including single reveals.
  amtBtn.addEventListener('click', function () {
    const shown = root.classList.toggle('amts-shown');
    if (!shown) document.querySelectorAll('.amt.revealed').forEach(a => a.classList.remove('revealed'));
    renderAmtBtn();
  });
  renderAmtBtn();

  function revealAmt(e) {
    const a = e.target.closest('.amt');
    if (!a || root.classList.contains('amts-shown') || a.classList.contains('revealed')) return;
    e.preventDefault();      // don't follow the stat-card link on the revealing click
    e.stopPropagation();
    a.classList.add('revealed');
    a.removeAttribute('title');
  }
  document.addEventListener('click', revealAmt, true);   // capture: runs before link navigation
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' || e.key === ' ') revealAmt(e);
  });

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

  /* ---------- View modal ---------- */
  const statusV = s => ({successful:'success', pending:'warning', failed:'danger'}[s] || 'secondary');

  function renderView(p) {
    $('#viewBody').innerHTML =
      '<div class="text-center mb-4">'
      + '<div class="h3 fw-bold mb-1"><span class="amt" tabindex="0" role="button" title="Click to reveal">' + esc(p.amount) + '</span></div>'
      + '<span class="badge bg-' + statusV(p.status) + '-subtle text-' + statusV(p.status) + '">' + esc(p.status_label) + '</span></div>'
      + '<dl class="uv-grid mb-3">'
      + '<div style="grid-column:1/-1"><dt>Reference</dt><dd class="mono">' + esc(p.reference) + '</dd></div>'
      + '<div style="grid-column:1/-1"><dt>Gateway reference</dt><dd class="mono">' + esc(p.gateway_reference || '—') + '</dd></div>'
      + '<div><dt>User</dt><dd>' + esc(p.user_name || 'Unknown') + '<div class="small text-ex-muted">' + esc(p.user_email || '') + '</div></dd></div>'
      + '<div><dt>Phone</dt><dd>' + esc(p.user_phone || '—') + '</dd></div>'
      + '<div><dt>Purpose</dt><dd>' + esc(p.purpose) + '</dd></div>'
      + '<div><dt>Related to</dt><dd>' + esc(p.related || '—') + '</dd></div>'
      + '<div><dt>Gateway</dt><dd>' + esc(p.gateway) + '</dd></div>'
      + '<div><dt>Created</dt><dd>' + esc(p.created_at || '—') + '</dd></div>'
      + '<div><dt>Verified</dt><dd>' + esc(p.verified_at || 'Not verified') + '</dd></div>'
      + '</dl>'
      + '<div class="small text-uppercase text-ex-muted mb-1" style="font-size:.7rem;letter-spacing:.04em">Metadata</div>'
      + (p.metadata ? '<pre class="uv-pre">' + esc(p.metadata) + '</pre>' : '<div class="uv-msg"><span class="text-ex-muted">No metadata.</span></div>');
  }

  async function openView(id) {
    $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
    modal('viewModal').show();
    try {
      const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load payment.');
      renderView(json.payment);
    } catch (err) { modal('viewModal').hide(); toast(err.message, 'error'); }
  }

  /* ---------- Wiring ---------- */
  document.addEventListener('click', function (e) {
    const v = e.target.closest('.js-view');
    if (v) openView(v.dataset.id);
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>