<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/NotificationAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Notifications';
$adminActive = 'notifications.php';

$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';
$filters = [
    'keyword' => trim((string)($_GET['q'] ?? '')),
    'type' => (string)($_GET['type'] ?? ''),
    'read' => (string)($_GET['read'] ?? ''),
    'channel' => (string)($_GET['channel'] ?? ''),
    'date_from' => $validDate((string)($_GET['from'] ?? '')),
    'date_to' => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_from'] > $filters['date_to']) {
    [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}
$perPage = 20;
$total = NotificationAdmin::adminCount($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$rows = NotificationAdmin::adminList($filters, $page, $perPage);
$stats = NotificationAdmin::stats($filters);
$types = NotificationAdmin::types();

$notices = [
    'deleted' => 'Notification deleted.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'Notification not found.',
    'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$typeVariant = static fn(string $t): string => match (true) {
    $t === NotificationAdmin::ANNOUNCEMENT_TYPE => 'primary',
    str_contains($t, 'suspend') => 'danger',
    str_contains($t, 'verif'), str_contains($t, 'accepted'), str_contains($t, 'completed') => 'success',
    str_contains($t, 'message'), str_contains($t, 'review') => 'info',
    str_contains($t, 'request') => 'warning',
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
    return '<form method="post" action="notifications-action.php" class="d-inline"' . $attrs . '>'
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

  #confirmModal .modal-content{border:0;border-radius:20px;box-shadow:0 24px 60px rgba(16,24,40,.3);overflow:hidden}
  #confirmModal.modal.fade .modal-dialog{transform:scale(.9) translateY(10px);transition:transform .25s cubic-bezier(.2,.9,.3,1.3)}
  #confirmModal.modal.show .modal-dialog{transform:none}
  .cf-ico{width:68px;height:68px;border-radius:50%;display:grid;place-items:center;margin:0 auto 1rem;font-size:1.9rem;color:var(--c);background:color-mix(in srgb,var(--c) 13%,#fff);box-shadow:0 0 0 8px color-mix(in srgb,var(--c) 7%,#fff)}
  .cf-warning{--c:#f79009}.cf-danger{--c:#f04438}.cf-success{--c:#12b76a}
  #confirmOk{background:var(--c);border-color:var(--c);color:#fff;border-radius:10px;padding:.5rem 1.2rem}
  #confirmOk:hover{filter:brightness(.92)}
  #confirmModal .btn-light{border-radius:10px;padding:.5rem 1.2rem}

  .modal-content.ux{border:0;border-radius:18px;box-shadow:0 24px 60px rgba(16,24,40,.25)}
  .uv-grid{display:grid;grid-template-columns:1fr 1fr;gap:.9rem 1rem}
  .uv-grid dt{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin:0}
  .uv-grid dd{margin:0;font-size:.9rem;color:#1d2939;word-break:break-word}
  .nt-preview{border:1px solid #eaecf0;border-radius:14px;padding:.85rem 1rem;background:#f9fafb}

  .stat-card{padding:.9rem 1rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem}
  .stat-card .n{font-size:1.45rem;font-weight:800;line-height:1.1;color:#1d2939}
  .stat-card .l{font-size:.75rem;color:#667085;margin-top:.15rem}
  .stat-card .i{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;font-size:1.15rem;color:var(--c);background:color-mix(in srgb,var(--c) 13%,#fff);flex:none}
  .stat-card .meter{height:5px;border-radius:3px;background:#eaecf0;margin-top:.45rem;overflow:hidden;width:110px;max-width:100%}
  .stat-card .meter>span{display:block;height:100%;background:var(--c)}
  .nt-text{max-width:320px}
  .nt-text .b{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
  <h1 class="h4 fw-bold text-ex-navy mb-0">Notifications</h1>
  <button type="button" class="btn btn-ex-green btn-sm" id="openCompose"><i class="bi bi-megaphone"></i> Send announcement</button>
</div>
<p class="text-ex-muted small mb-4">Everything delivered to users, plus announcements you send from here. <?= number_format($total) ?> found.</p>

<div id="uxToasts" aria-live="polite"></div>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-3" id="statsRow">
  <div class="col"><div class="admin-card stat-card" style="--c:#f79009">
    <div><div class="n"><?= number_format($stats['unread']) ?></div><div class="l">Unread</div></div>
    <div class="i"><i class="bi bi-bell"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#12b76a">
    <div><div class="n"><?= $stats['read_rate'] ?>%</div><div class="l">Read rate</div>
      <div class="meter"><span style="width:<?= (float)$stats['read_rate'] ?>%"></span></div></div>
    <div class="i"><i class="bi bi-check2-all"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#2e90fa">
    <div><div class="n"><?= number_format($stats['announcements']) ?></div><div class="l">Announcements</div></div>
    <div class="i"><i class="bi bi-megaphone"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#7a5af8">
    <div><div class="n"><?= number_format($stats['week']) ?></div><div class="l">Last 7 days</div></div>
    <div class="i"><i class="bi bi-clock-history"></i></div></div></div>
</div>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-3">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Title, message or user" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Type</label>
      <select name="type" class="form-select form-select-sm">
        <option value="">All Types</option>
        <?php foreach ($types as $t): ?>
          <option value="<?= e($t) ?>" <?= $filters['type'] === $t ? 'selected' : '' ?>><?= e($label($t)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Status</label>
      <select name="read" class="form-select form-select-sm">
        <option value="">Read &amp; unread</option>
        <option value="unread" <?= $filters['read'] === 'unread' ? 'selected' : '' ?>>Unread</option>
        <option value="read" <?= $filters['read'] === 'read' ? 'selected' : '' ?>>Read</option>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Channel</label>
      <select name="channel" class="form-select form-select-sm">
        <option value="">All Channels</option>
        <?php foreach (NotificationAdmin::CHANNELS as $key => $c): ?>
          <option value="<?= e($key) ?>" <?= $filters['channel'] === $key ? 'selected' : '' ?>><?= e($c['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Start date</label>
      <input type="date" name="from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">End date</label>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
    </div>
    <div class="col-md-3">
      <div class="d-flex gap-2">
        <button class="btn btn-ex-green btn-sm flex-fill" type="submit"><i class="bi bi-search"></i> Filter</button>
        <a href="notifications.php" class="btn btn-light btn-sm flex-fill">Reset</a>
      </div>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Recipient</th><th>Type</th><th>Notification</th><th>Channels</th><th>Status</th><th>Sent</th><th style="width:110px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $n): ?>
        <?php $nid = (int)$n['id']; $tv = $typeVariant($n['type']); ?>
        <tr>
          <td>
            <div class="fw-semibold small"><?= e($n['full_name']) ?></div>
            <div class="text-ex-muted small"><?= e($n['email']) ?></div>
          </td>
          <td><span class="badge bg-<?= $tv ?>-subtle text-<?= $tv ?>"><?= e($label($n['type'])) ?></span></td>
          <td class="nt-text">
            <div class="fw-semibold small"><?= e($n['title']) ?></div>
            <div class="text-ex-muted small b"><?= e($n['body'] ?: '—') ?></div>
          </td>
          <td class="small">
            <?php foreach (NotificationAdmin::CHANNELS as $c): if (!empty($n[$c['col']])): ?>
              <i class="bi <?= $c['icon'] ?> me-1" title="<?= e($c['label']) ?>"></i>
            <?php endif; endforeach; ?>
          </td>
          <td>
            <?php if ($n['is_read']): ?>
              <span class="badge bg-secondary-subtle text-secondary">Read</span>
            <?php else: ?>
              <span class="badge bg-warning-subtle text-warning">Unread</span>
            <?php endif; ?>
          </td>
          <td class="small"><?= e(date('M j, Y g:i A', strtotime($n['created_at']))) ?></td>
          <td>
            <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $nid ?>" title="View"><i class="bi bi-eye"></i></button>
            <?= $actionForm($nid, 'delete', 'bi-trash', 'btn-outline-danger', 'Delete', [
                'title' => 'Delete notification?',
                'message' => '"' . $n['title'] . '" will be removed from ' . $n['full_name'] . '\'s inbox. This cannot be undone.',
                'ok' => 'Yes, delete', 'tone' => 'danger']) ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
        <tr><td colspan="7" class="text-center text-ex-muted py-4">No notifications found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'notifications') ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Notification details</h2>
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

<!-- ================= COMPOSE MODAL ================= -->
<div class="modal fade" id="composeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content ux" id="composeForm" novalidate>
      <?= Security::csrfField() ?>
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Send announcement</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="cAudience">Send to</label>
            <select class="form-select form-select-sm" name="audience" id="cAudience">
              <option value="all">All active users</option>
              <option value="role">A role</option>
              <option value="user">One user</option>
            </select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6" id="roleWrap" hidden>
            <label class="form-label small mb-1" for="cRole">Role</label>
            <select class="form-select form-select-sm" name="role" id="cRole">
              <?php foreach (NotificationAdmin::ROLES as $r): ?>
                <option value="<?= e($r) ?>"><?= e($label($r)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6" id="emailWrap" hidden>
            <label class="form-label small mb-1" for="cEmail">User email</label>
            <input type="email" class="form-control form-control-sm" name="email" id="cEmail" maxlength="190" placeholder="name@example.com">
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div class="small mb-3" id="cCount"></div>
        <div class="mb-3">
          <label class="form-label small mb-1" for="cTitle">Title</label>
          <input type="text" class="form-control form-control-sm" name="title" id="cTitle" maxlength="<?= NotificationAdmin::TITLE_MAX ?>" required>
          <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
          <label class="form-label small mb-1" for="cBody">Message</label>
          <textarea class="form-control form-control-sm" name="body" id="cBody" rows="3" maxlength="<?= NotificationAdmin::BODY_MAX ?>" required></textarea>
          <div class="invalid-feedback"></div>
        </div>
        <div>
          <label class="form-label small mb-1" for="cLink">Link <span class="text-ex-muted">(optional)</span></label>
          <input type="text" class="form-control form-control-sm" name="link" id="cLink" maxlength="255" placeholder="https://… or dashboard.php">
          <div class="invalid-feedback"></div>
        </div>
        <div class="form-text small mt-2">Delivered in-app only. Email, SMS and WhatsApp aren’t sent from here.</div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-ex-green btn-sm" id="composeSend"><i class="bi bi-send"></i> Send</button>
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
  const ENDPOINT = 'notifications-ajax.php';
  const nf = n => Number(n).toLocaleString();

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
  const typeV = t => t === 'admin_announcement' ? 'primary' : 'secondary';
  async function openView(id) {
    $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
    modal('viewModal').show();
    try {
      const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load notification.');
      const n = json.notification;
      $('#viewBody').innerHTML =
        '<div class="nt-preview mb-3"><div class="fw-bold mb-1">' + esc(n.title) + '</div>'
        + '<div class="small">' + esc(n.body || '—') + '</div></div>'
        + '<dl class="uv-grid mb-0">'
        + '<div><dt>Recipient</dt><dd>' + esc(n.full_name) + '<div class="text-ex-muted small">' + esc(n.email) + '</div></dd></div>'
        + '<div><dt>Role</dt><dd>' + esc(n.role_label) + '</dd></div>'
        + '<div><dt>Type</dt><dd><span class="badge bg-' + typeV(n.type_label) + '-subtle text-' + typeV(n.type_label) + '">' + esc(n.type_label) + '</span></dd></div>'
        + '<div><dt>Status</dt><dd>' + (n.is_read ? 'Read' : '<span class="text-warning fw-semibold">Unread</span>') + '</dd></div>'
        + '<div><dt>Channels</dt><dd>' + esc(n.channels.join(', ') || '—') + '</dd></div>'
        + '<div><dt>Sent</dt><dd>' + esc(n.created_at) + '</dd></div>'
        + '<div style="grid-column:1/-1"><dt>Link</dt><dd>' + (n.link ? '<code>' + esc(n.link) + '</code>' : '—') + '</dd></div>'
        + '</dl>';
    } catch (err) { modal('viewModal').hide(); toast(err.message, 'error'); }
  }

  /* ---------- Compose modal ---------- */
  const form = document.getElementById('composeForm');
  let recipients = 0;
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

  function syncAudience() {
    const a = form.elements.audience.value;
    $('#roleWrap').hidden = a !== 'role';
    $('#emailWrap').hidden = a !== 'user';
    refreshCount();
  }

  let countTimer;
  function refreshCount() {
    clearTimeout(countTimer);
    countTimer = setTimeout(async () => {
      const el = $('#cCount');
      const a = form.elements.audience.value;
      if (a === 'user' && !form.elements.email.value.trim()) { recipients = 0; el.textContent = ''; return; }
      const q = new URLSearchParams({count: 1, audience: a, role: form.elements.role.value, email: form.elements.email.value});
      try {
        const res = await fetch(ENDPOINT + '?' + q, {headers: {'Accept': 'application/json'}});
        const json = await res.json();
        recipients = json.count || 0;
        if (json.hint) { el.className = 'small text-danger'; el.textContent = json.hint; }
        else { el.className = 'small fw-semibold text-success'; el.textContent = 'This will reach ' + nf(recipients) + ' user' + (recipients === 1 ? '' : 's') + '.'; }
      } catch (e) { el.textContent = ''; }
    }, 300);
  }
  form.elements.audience.addEventListener('change', syncAudience);
  form.elements.role.addEventListener('change', refreshCount);
  form.elements.email.addEventListener('input', refreshCount);

  $('#openCompose').addEventListener('click', () => {
    clearErrors();
    form.reset();
    syncAudience();
    modal('composeModal').show();
  });

  async function submitCompose() {
    const btn = $('#composeSend');
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Sending…';
    try {
      const res = await fetch(ENDPOINT, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}});
      const json = await res.json().catch(() => ({}));
      if (json.ok) {
        modal('composeModal').hide();
        toast(json.message, 'success');
        setTimeout(() => location.reload(), 900);
        return;
      }
      showErrors(json.errors);
      toast(json.message || 'Could not send.', 'error');
    } catch (err) {
      toast('Network error. Please try again.', 'error');
    }
    btn.disabled = false;
    btn.innerHTML = original;
  }

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    clearErrors();
    // Bulk sends can't be undone, so ask first when more than one person will get it.
    if (recipients > 1) {
      const composeEl = document.getElementById('composeModal');
      const yes = await new Promise(resolve => {
        modal('composeModal').hide();
        composeEl.addEventListener('hidden.bs.modal', async () => {
          const ok = await confirmBox({
            title: 'Send to ' + nf(recipients) + ' users?',
            message: 'Announcements go straight to each inbox and can’t be recalled.',
            ok: 'Yes, send', tone: 'warning'
          });
          if (ok) { modal('composeModal').show(); }
          resolve(ok);
        }, {once: true});
      });
      if (!yes) { modal('composeModal').show(); return; }
      // give the compose modal a moment to finish re-opening before posting
      await new Promise(r => setTimeout(r, 350));
    }
    submitCompose();
  });

  document.addEventListener('click', function (e) {
    const v = e.target.closest('.js-view');
    if (v) openView(v.dataset.id);
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>