<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/ReviewAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Reviews';
$adminActive = 'reviews.php';

$me = Auth::user();
$isSuper = ($me['role'] ?? '') === 'super_admin';

$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';

$filters = [
    'keyword'   => trim((string)($_GET['q'] ?? '')),
    'status'    => (string)($_GET['status'] ?? ''),
    'rating'    => (string)($_GET['rating'] ?? ''),
    'date_from' => $validDate((string)($_GET['from'] ?? '')),
    'date_to'   => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] && $filters['date_to'] && $filters['date_from'] > $filters['date_to']) {
    [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}

$perPage = 20;
$total   = ReviewAdmin::adminCount($filters);
$pages   = max(1, (int)ceil($total / $perPage));
$page    = min($pages, max(1, (int)($_GET['page'] ?? 1)));   // clamp to a real page
$reviews = ReviewAdmin::adminList($filters, $page, $perPage);
$stats   = ReviewAdmin::stats($filters);
$counts  = ReviewAdmin::statusCounts($filters);
$avgText = $stats['avg_rating'] !== null ? number_format($stats['avg_rating'], 1) : '—';

$notices = [
    'hidden' => 'Review hidden. The agent’s rating has been recalculated.',
    'shown' => 'Review is visible again. The agent’s rating has been recalculated.',
    'deleted' => 'Review deleted. The agent’s rating has been recalculated.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'Review not found.',
    'forbidden' => 'You do not have permission to do that.',
    'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$statusVariant = static fn(string $s): string => $s === 'visible' ? 'success' : 'secondary';

$stars = static function (int $n): string {
    $n = max(0, min(5, $n));
    return '<span class="stars" title="' . $n . ' / 5">' . str_repeat('★', $n) . '<span class="off">' . str_repeat('★', 5 - $n) . '</span></span>';
};

$returnQuery = (string)($_SERVER['QUERY_STRING'] ?? '');

$chipUrl = static function (string $status) use ($filters): string {
    $q = array_filter([
        'q'      => $filters['keyword'],
        'rating' => $filters['rating'],
        'from'   => $filters['date_from'],
        'to'     => $filters['date_to'],
        'status' => $status,
    ], static fn($v) => $v !== '');
    return 'reviews.php' . ($q ? '?' . http_build_query($q) : '');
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
    return '<form method="post" action="reviews-action.php" class="d-inline"' . $attrs . '>'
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
  .stars{color:#f79009;letter-spacing:1px;white-space:nowrap}
  .stars .off{color:#d0d5dd}
  .rb{display:flex;justify-content:space-between;align-items:center;font-size:.85rem;padding:.35rem 0;border-bottom:1px dashed #eaecf0}
  .rb:last-child{border-bottom:0}
  .cmt{max-width:260px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
</style>

<h1 class="h4 fw-bold text-ex-navy mb-1">Reviews</h1>
<p class="text-ex-muted small mb-3">Buyer reviews of agents. Hide or remove abusive ones; agent ratings update automatically. <?= number_format($total) ?> found.</p>

<div id="uxToasts" aria-live="polite"></div>

<?php
$statCards = [
    ['Total reviews',  number_format($stats['total']),     'bi-chat-square-text', '#0f766e'],
    ['Visible',        number_format($stats['visible']),   'bi-eye',              '#12b76a'],
    ['Hidden',         number_format($stats['hidden']),    'bi-eye-slash',        '#667085'],
    ['Avg rating',     $avgText . ($stats['avg_rating'] !== null ? ' ★' : ''), 'bi-star-half', '#f79009'],
    ['5-star',         number_format($stats['five_star']), 'bi-stars',            '#7a5af8'],
    ['1–2 star',       number_format($stats['low_star']),  'bi-hand-thumbs-down', '#f04438'],
];
?>
<div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-3" id="statsRow">
  <?php foreach ($statCards as [$lbl, $num, $ico, $clr]): ?>
    <div class="col">
      <div class="admin-card stat-card d-flex align-items-center justify-content-between" style="--c:<?= e($clr) ?>">
        <div>
          <div class="n"><?= e($num) ?></div>
          <div class="l"><?= e($lbl) ?></div>
        </div>
        <span class="i"><i class="bi <?= e($ico) ?>"></i></span>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="pipe">
  <a href="<?= e($chipUrl('')) ?>" class="<?= $filters['status'] === '' ? 'on' : '' ?>">All <b><?= number_format(array_sum($counts)) ?></b></a>
  <?php foreach (ReviewAdmin::STATUSES as $s): ?>
    <a href="<?= e($chipUrl($s)) ?>" class="<?= $filters['status'] === $s ? 'on' : '' ?>"><?= e($label($s)) ?> <b><?= number_format($counts[$s]) ?></b></a>
  <?php endforeach; ?>
</div>

<div class="admin-card p-3 mb-3">
 <form class="row g-2 align-items-end" method="get">
  <div class="col-md-4">
    <label class="form-label small mb-1">Search</label>
    <input type="text" name="q" class="form-control form-control-sm" placeholder="Reviewer, agent, property or comment" value="<?= e($filters['keyword']) ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1">Status</label>
    <select name="status" class="form-select form-select-sm">
      <option value="">All Statuses</option>
      <?php foreach (ReviewAdmin::STATUSES as $s): ?>
        <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1">Rating</label>
    <select name="rating" class="form-select form-select-sm">
      <option value="">All Ratings</option>
      <?php foreach (ReviewAdmin::RATINGS as $n): ?>
        <option value="<?= $n ?>" <?= $filters['rating'] === (string)$n ? 'selected' : '' ?>><?= $n ?> star<?= $n === 1 ? '' : 's' ?></option>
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
  <div class="col-12 d-flex gap-2">
    <button class="btn btn-ex-green btn-sm" type="submit"><i class="bi bi-search"></i> Filter</button>
    <a class="btn btn-light btn-sm" href="reviews.php">Reset</a>
  </div>
</form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Reviewer</th><th>Agent</th><th>Property</th><th>Rating</th><th>Comment</th><th>Status</th><th>Date</th><th style="width:140px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($reviews as $r): ?>
        <?php
          $rid = (int)$r['id'];
          $sv = $statusVariant($r['status']);
          $hidden = $r['status'] === 'hidden';
        ?>
        <tr>
          <td class="small fw-semibold"><?= e($r['reviewer_name'] ?: 'Unknown') ?></td>
          <td class="small"><?= e($r['agent_name'] ?: '—') ?></td>
          <td class="small"><?= e($r['property_title'] ?: '—') ?></td>
          <td class="small"><?= $stars((int)$r['rating']) ?></td>
          <td class="small"><div class="cmt" title="<?= e((string)$r['comment']) ?>"><?= e($r['comment'] ?: '—') ?></div></td>
          <td><span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e($label($r['status'])) ?></span></td>
          <td class="small"><?= e(date('M j, Y', strtotime($r['created_at']))) ?></td>
          <td>
            <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $rid ?>" title="View"><i class="bi bi-eye"></i></button>
            <?php if ($hidden): ?>
              <?= $actionForm($rid, 'show', 'bi-eye', 'btn-outline-success', 'Make visible', [
                  'title' => 'Make review visible?',
                  'message' => 'This review will show on the agent’s profile and count toward their rating again.',
                  'ok' => 'Yes, show it', 'tone' => 'success']) ?>
            <?php else: ?>
              <?= $actionForm($rid, 'hide', 'bi-eye-slash', 'btn-outline-warning', 'Hide', [
                  'title' => 'Hide review?',
                  'message' => 'This review will be removed from the agent’s profile and no longer count toward their rating. You can show it again later.',
                  'ok' => 'Yes, hide it', 'tone' => 'warning']) ?>
            <?php endif; ?>
            <?php if ($isSuper): ?>
              <?= $actionForm($rid, 'delete', 'bi-trash', 'btn-outline-danger', 'Delete', [
                  'title' => 'Delete review?',
                  'message' => 'This review will be permanently deleted. This cannot be undone.',
                  'ok' => 'Yes, delete', 'tone' => 'danger']) ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($reviews)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No reviews found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'reviews') ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Review details</h2>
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
  const ENDPOINT = 'reviews-ajax.php';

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
  async function loadReview(id) {
    const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
    const json = await res.json().catch(() => ({}));
    if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load review.');
    return json.review;
  }
  const stars = n => '<span class="stars">' + '★'.repeat(n) + '<span class="off">' + '★'.repeat(5 - n) + '</span></span>';
  const statusV = s => s === 'visible' ? 'success' : 'secondary';

  /* ---------- View modal ---------- */
  function renderView(r) {
    const initials = (r.reviewer || '').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase() || '?';
    $('#viewBody').innerHTML =
      '<div class="d-flex align-items-center gap-3 mb-4">'
      + '<div class="uv-avatar">' + esc(initials) + '</div>'
      + '<div><div class="fw-bold">' + esc(r.reviewer || 'Unknown') + '</div>'
      + '<div class="small text-ex-muted">' + esc(r.reviewer_email || '—') + '</div>'
      + '<div class="mt-1">' + stars(r.rating) + ' <span class="small fw-semibold">' + r.rating + '/5</span></div></div></div>'
      + '<dl class="uv-grid mb-3">'
      + '<div><dt>Agent</dt><dd>' + esc(r.agent || '—') + '</dd></div>'
      + '<div><dt>Property</dt><dd>' + esc(r.property || '—') + '</dd></div>'
      + '<div><dt>Status</dt><dd><span class="badge bg-' + statusV(r.status) + '-subtle text-' + statusV(r.status) + '">' + esc(r.status_label) + '</span></dd></div>'
      + '<div><dt>Posted</dt><dd>' + esc(r.created_at || '—') + '</dd></div>'
      + '</dl>'
      + '<div class="small text-uppercase text-ex-muted mb-1" style="font-size:.7rem;letter-spacing:.04em">Breakdown</div>'
      + '<div class="mb-3">' + r.breakdown.map(b => '<div class="rb"><span>' + esc(b.label) + '</span>' + stars(b.value) + '</div>').join('') + '</div>'
      + '<div class="small text-uppercase text-ex-muted mb-1" style="font-size:.7rem;letter-spacing:.04em">Comment</div>'
      + '<div class="uv-msg">' + (r.comment ? esc(r.comment) : '<span class="text-ex-muted">No comment left.</span>') + '</div>';
  }

  async function openView(id) {
    $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
    modal('viewModal').show();
    try { renderView(await loadReview(id)); }
    catch (err) { modal('viewModal').hide(); toast(err.message, 'error'); }
  }

  /* ---------- Wiring ---------- */
  document.addEventListener('click', function (e) {
    const v = e.target.closest('.js-view');
    if (v) openView(v.dataset.id);
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>