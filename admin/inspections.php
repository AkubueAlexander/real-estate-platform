<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/InspectionAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Inspections';
$adminActive = 'inspections.php';

$me = Auth::user();
$isSuper = ($me['role'] ?? '') === 'super_admin';

$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';

$filters = [
    'keyword' => trim((string)($_GET['q'] ?? '')),
    'status'  => (string)($_GET['status'] ?? ''),
    'from'    => $validDate((string)($_GET['from'] ?? '')),
    'to'      => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to']) {
    [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
}

$perPage     = 20;
$total       = InspectionAdmin::adminCount($filters);
$pages       = max(1, (int)ceil($total / $perPage));
$page        = min($pages, max(1, (int)($_GET['page'] ?? 1)));   // clamp to a real page
$inspections = InspectionAdmin::adminList($filters, $page, $perPage);
$stats       = InspectionAdmin::stats($filters);
$counts      = InspectionAdmin::statusCounts($filters);
$compRate    = rtrim(rtrim(number_format((float)$stats['completion'], 1), '0'), '.');

$notices = [
    'status' => 'Inspection status updated.',
    'deleted' => 'Inspection deleted.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'Inspection not found.',
    'forbidden' => 'You do not have permission to do that.',
    'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));

$statusVariant = static fn(string $s): string => match ($s) {
    'requested' => 'primary',
    'accepted' => 'info',
    'rescheduled' => 'warning',
    'completed' => 'success',
    'rejected', 'cancelled' => 'danger',
    default => 'secondary',
};

$returnQuery = (string)($_SERVER['QUERY_STRING'] ?? '');

// Pipeline chip link: keeps search + dates, swaps status.
$chipUrl = static function (string $status) use ($filters): string {
    $q = array_filter([
        'q' => $filters['keyword'], 'from' => $filters['from'], 'to' => $filters['to'], 'status' => $status,
    ], static fn($v) => $v !== '');
    return 'inspections.php' . ($q ? '?' . http_build_query($q) : '');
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
    return '<form method="post" action="inspections-action.php" class="d-inline"' . $attrs . '>'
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

<h1 class="h4 fw-bold text-ex-navy mb-1">Inspections</h1>
<p class="text-ex-muted small mb-3">Property viewing bookings. <?= number_format($total) ?> found.</p>

<div id="uxToasts" aria-live="polite"></div>

<?php
$statCards = [
    ['Total bookings', $stats['total'],     'bi-calendar-check', '#0f766e'],
    ['Requested',      $stats['requested'], 'bi-hourglass-split','#2e90fa'],
    ['Accepted',       $stats['accepted'],  'bi-hand-thumbs-up', '#06aed4'],
    ['Completed',      $stats['completed'], 'bi-check2-circle',  '#12b76a'],
    ['Declined',       $stats['declined'],  'bi-x-circle',       '#f04438'],
    ['Visitors',       $stats['visitors'],  'bi-people',         '#667085'],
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
    <div class="admin-card stat-card" style="--c:#7a5af8">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="n"><?= e($compRate) ?>%</div>
          <div class="l">Completion rate</div>
        </div>
        <span class="i"><i class="bi bi-percent"></i></span>
      </div>
      <div class="meter"><span style="width:<?= (float)$stats['completion'] ?>%"></span></div>
    </div>
  </div>
</div>

<div class="pipe">
  <a href="<?= e($chipUrl('')) ?>" class="<?= $filters['status'] === '' ? 'on' : '' ?>">All <b><?= number_format(array_sum($counts)) ?></b></a>
  <?php foreach (InspectionAdmin::STATUSES as $s): ?>
    <a href="<?= e($chipUrl($s)) ?>" class="<?= $filters['status'] === $s ? 'on' : '' ?>"><?= e($label($s)) ?> <b><?= number_format($counts[$s]) ?></b></a>
  <?php endforeach; ?>
</div>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
  <div class="col-md-4">
    <label class="form-label small mb-1">Search</label>
    <input type="text" name="q" class="form-control form-control-sm" placeholder="Visitor, phone, property or agent" value="<?= e($filters['keyword']) ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1">Status</label>
    <select name="status" class="form-select form-select-sm">
      <option value="">All Statuses</option>
      <?php foreach (InspectionAdmin::STATUSES as $s): ?>
        <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1" for="fFrom">Start date</label>
    <input type="date" name="from" id="fFrom" class="form-control form-control-sm" value="<?= e($filters['from']) ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1" for="fTo">End date</label>
    <input type="date" name="to" id="fTo" class="form-control form-control-sm" value="<?= e($filters['to']) ?>">
  </div>
  <div class="col-md-2 d-flex gap-2">
    <button class="btn btn-ex-green btn-sm flex-grow-1" type="submit"><i class="bi bi-search"></i> Filter</button>
    <a class="btn btn-light btn-sm" href="inspections.php">Reset</a>
  </div>
</form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Visitor</th><th>Property</th><th>Agent</th><th>Scheduled</th><th>Guests</th><th>Status</th><th>Booked</th><th style="width:140px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($inspections as $r): ?>
        <?php
          $rid = (int)$r['id'];
          $sv = $statusVariant($r['status']);
          $guest = empty($r['buyer_user_id']);
          $n = (int)$r['attendee_count'];
        ?>
        <tr>
          <td>
            <div class="fw-semibold small">
              <?= e($r['visitor_name'] ?: 'Unknown') ?>
              <?php if ($guest): ?><span class="badge bg-secondary-subtle text-secondary ms-1">Guest</span><?php endif; ?>
            </div>
            <div class="text-ex-muted small"><?= e($r['visitor_phone'] ?: '—') ?></div>
          </td>
          <td class="small"><?= e($r['property_title'] ?: '—') ?></td>
          <td class="small"><?= e($r['agent_name'] ?: '—') ?></td>
          <td class="small">
            <div class="fw-semibold"><?= e(date('M j, Y', strtotime($r['scheduled_date']))) ?></div>
            <div class="text-ex-muted"><?= e(date('g:i A', strtotime($r['scheduled_time']))) ?></div>
          </td>
          <td class="small"><?= $n ?></td>
          <td><span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e($label($r['status'])) ?></span></td>
          <td class="small"><?= e(date('M j, Y', strtotime($r['created_at']))) ?></td>
          <td>
            <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $rid ?>" title="View"><i class="bi bi-eye"></i></button>
            <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $rid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
            <?php if ($isSuper): ?>
              <?= $actionForm($rid, 'delete', 'bi-trash', 'btn-outline-danger', 'Delete', [
                  'title' => 'Delete inspection?',
                  'message' => 'The inspection booked by ' . ($r['visitor_name'] ?: 'this visitor') . ' will be permanently deleted. This cannot be undone.',
                  'ok' => 'Yes, delete', 'tone' => 'danger']) ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($inspections)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No inspections found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'inspections') ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Inspection details</h2>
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
        <h2 class="h6 fw-bold mb-0">Edit inspection</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small mb-1" for="fStatus">Status</label>
          <select class="form-select form-select-sm" name="status" id="fStatus">
            <?php foreach (InspectionAdmin::STATUSES as $s): ?>
              <option value="<?= e($s) ?>"><?= e($label($s)) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="invalid-feedback"></div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-4">
            <label class="form-label small mb-1" for="fDate">Date</label>
            <input type="date" class="form-control form-control-sm" name="scheduled_date" id="fDate" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-4">
            <label class="form-label small mb-1" for="fTime">Time</label>
            <input type="time" class="form-control form-control-sm" name="scheduled_time" id="fTime" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-4">
            <label class="form-label small mb-1" for="fGuests">Guests</label>
            <input type="number" class="form-control form-control-sm" name="attendee_count" id="fGuests" min="1" max="50" step="1">
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small mb-1" for="fNotes">Agent notes</label>
          <textarea class="form-control form-control-sm" name="agent_notes" id="fNotes" rows="2" maxlength="255"></textarea>
          <div class="invalid-feedback"></div>
        </div>

        <div id="guestFields">
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label small mb-1" for="fName">Guest name</label>
              <input type="text" class="form-control form-control-sm" name="guest_name" id="fName" maxlength="150">
              <div class="invalid-feedback"></div>
            </div>
            <div class="col-6">
              <label class="form-label small mb-1" for="fPhone">Guest phone</label>
              <input type="text" class="form-control form-control-sm" name="guest_phone" id="fPhone" maxlength="20">
              <div class="invalid-feedback"></div>
            </div>
          </div>
        </div>
        <p class="small text-ex-muted mb-0 mt-2 d-none" id="buyerNote"><i class="bi bi-info-circle"></i> This booking belongs to a registered buyer, so visitor details come from their profile.</p>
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
  const ENDPOINT = 'inspections-ajax.php';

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
  async function loadItem(id) {
    const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
    const json = await res.json().catch(() => ({}));
    if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load inspection.');
    return json.inspection;
  }
  const statusV = s => ({requested:'primary', accepted:'info', rescheduled:'warning', completed:'success', rejected:'danger', cancelled:'danger'}[s] || 'secondary');

  /* ---------- View modal ---------- */
  function renderView(r) {
    const initials = (r.visitor || '').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase() || '?';
    $('#viewBody').innerHTML =
      '<div class="d-flex align-items-center gap-3 mb-4">'
      + '<div class="uv-avatar">' + esc(initials) + '</div>'
      + '<div><div class="fw-bold">' + esc(r.visitor || 'Unknown')
      + (r.is_guest ? ' <span class="badge bg-secondary-subtle text-secondary">Guest</span>' : ' <span class="badge bg-primary-subtle text-primary">Registered</span>') + '</div>'
      + '<div class="small text-ex-muted">' + esc(r.phone || r.email || '—') + '</div></div></div>'
      + '<dl class="uv-grid mb-3">'
      + '<div><dt>Status</dt><dd><span class="badge bg-' + statusV(r.status) + '-subtle text-' + statusV(r.status) + '">' + esc(r.status_label) + '</span></dd></div>'
      + '<div><dt>Guests</dt><dd>' + esc(r.attendee_label) + '</dd></div>'
      + '<div><dt>Date</dt><dd>' + esc(r.date_label || '—') + '</dd></div>'
      + '<div><dt>Time</dt><dd>' + esc(r.time_label || '—') + '</dd></div>'
      + '<div><dt>Property</dt><dd>' + esc(r.property || '—') + '</dd></div>'
      + '<div><dt>Agent</dt><dd>' + esc(r.agent || '—') + '</dd></div>'
      + '<div><dt>Email</dt><dd>' + esc(r.email || '—') + '</dd></div>'
      + '<div><dt>Linked lead</dt><dd>' + (r.lead_id ? '#' + r.lead_id : '—') + '</dd></div>'
      + '<div><dt>Booked</dt><dd>' + esc(r.created_at || '—') + '</dd></div>'
      + '<div><dt>Last updated</dt><dd>' + esc(r.updated_at || '—') + '</dd></div>'
      + '</dl>'
      + '<div class="small text-uppercase text-ex-muted mb-1" style="font-size:.7rem;letter-spacing:.04em">Agent notes</div>'
      + '<div class="uv-msg">' + (r.agent_notes ? esc(r.agent_notes) : '<span class="text-ex-muted">No notes.</span>') + '</div>';
    $('#viewFooter').innerHTML =
      '<button type="button" class="btn btn-outline-primary btn-sm" id="viewToEdit" data-id="' + r.id + '"><i class="bi bi-pencil"></i> Edit inspection</button>'
      + '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>';
  }

  async function openView(id) {
    $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
    $('#viewFooter').innerHTML = '';
    modal('viewModal').show();
    try { renderView(await loadItem(id)); }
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
      const r = await loadItem(id);
      clearErrors();
      form.elements.id.value = r.id;
      form.elements.status.value = r.status;
      form.elements.scheduled_date.value = r.date;
      form.elements.scheduled_time.value = r.time;
      form.elements.attendee_count.value = r.attendee_count;
      form.elements.agent_notes.value = r.agent_notes;
      form.elements.guest_name.value = r.guest_name;
      form.elements.guest_phone.value = r.guest_phone;
      $('#guestFields').classList.toggle('d-none', !r.is_guest);
      $('#buyerNote').classList.toggle('d-none', r.is_guest);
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