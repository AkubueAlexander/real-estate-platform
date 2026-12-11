<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Users';
$adminActive = 'users.php';

$me = Auth::user(); // expects an array with 'id' and 'role'
$myId = (int)($me['id'] ?? 0);
$iAmSuper = ($me['role'] ?? '') === 'super_admin';


$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';

$filters = [
    'keyword'   => trim((string)($_GET['q'] ?? '')),
    'role'      => (string)($_GET['role'] ?? ''),
    'status'    => (string)($_GET['status'] ?? ''),
    'deleted'   => !empty($_GET['deleted']),
    'date_from' => $validDate((string)($_GET['from'] ?? '')),
    'date_to'   => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] && $filters['date_to'] && $filters['date_from'] > $filters['date_to']) {
    [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}

$perPage = 20;
$total   = UserAdmin::adminCount($filters);
$pages   = max(1, (int)ceil($total / $perPage));
$page    = min($pages, max(1, (int)($_GET['page'] ?? 1)));   // clamp to a real page
$users   = UserAdmin::adminList($filters, $page, $perPage);
$stats   = UserAdmin::stats($filters);

/** Backend pagination: builds links from the current query string so filters are kept. */
function users_pagination(int $page, int $total, int $perPage): string
{
    $pages = (int)ceil($total / $perPage);
    if ($pages <= 1) {
        return $total > 0 ? '<div class="small text-ex-muted pt-2">Showing all ' . number_format($total) . ' users</div>' : '';
    }

    $q = $_GET;
    unset($q['notice'], $q['error']);
    $url = static function (int $p) use ($q): string {
        $q['page'] = $p;
        return '?' . http_build_query($q);
    };

    // 1 … (page-2 … page+2) … last
    $show = array_unique(array_filter([1, $pages, $page - 2, $page - 1, $page, $page + 1, $page + 2],
        static fn($n) => $n >= 1 && $n <= $pages));
    sort($show);

    $from = ($page - 1) * $perPage + 1;
    $to   = min($total, $page * $perPage);

    $html  = '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2">';
    $html .= '<div class="small text-ex-muted">Showing ' . number_format($from) . '–' . number_format($to) . ' of ' . number_format($total) . '</div>';
    $html .= '<nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0">';

    $html .= '<li class="page-item' . ($page <= 1 ? ' disabled' : '') . '"><a class="page-link" href="' . e($url(max(1, $page - 1))) . '" aria-label="Previous">&laquo;</a></li>';
    $prev = 0;
    foreach ($show as $n) {
        if ($n - $prev > 1) {
            $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        }
        $html .= '<li class="page-item' . ($n === $page ? ' active' : '') . '"><a class="page-link" href="' . e($url($n)) . '">' . $n . '</a></li>';
        $prev = $n;
    }
    $html .= '<li class="page-item' . ($page >= $pages ? ' disabled' : '') . '"><a class="page-link" href="' . e($url(min($pages, $page + 1))) . '" aria-label="Next">&raquo;</a></li>';

    return $html . '</ul></nav></div>';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$users = UserAdmin::adminList($filters, $page, $perPage);
$total = UserAdmin::adminCount($filters);

$notices = [
    'suspended' => 'User suspended.',
    'activated' => 'User activated.',
    'deleted' => 'User moved to trash.',
    'restored' => 'User restored.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'User not found.',
    'forbidden' => 'You do not have permission to do that.',
    'self' => 'You cannot do that to your own account.',
    'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));

$roleVariant = static fn(string $r): string => match ($r) {
    'super_admin' => 'danger',
    'admin' => 'warning',
    'agent', 'agency_owner', 'agency_manager' => 'primary',
    'buyer' => 'secondary',
    default => 'info',
};
$statusVariant = static fn(string $s): string => match ($s) {
    'active' => 'success',
    'suspended' => 'danger',
    'pending' => 'warning',
    default => 'secondary',
};

$returnQuery = (string)($_SERVER['QUERY_STRING'] ?? '');

/**
 * Action form. $confirm (optional) = ['title' =>, 'message' =>, 'ok' =>, 'tone' => warning|danger|success]
 * The custom confirm dialog (JS below) intercepts forms carrying data-confirm.
 */
$actionForm = static function (int $id, string $action, string $icon, string $btn, string $title, ?array $confirm = null) use ($returnQuery): string {
    $attrs = '';
    if ($confirm) {
        $attrs = ' data-confirm="1"'
            . ' data-confirm-title="' . e($confirm['title']) . '"'
            . ' data-confirm-message="' . e($confirm['message']) . '"'
            . ' data-confirm-ok="' . e($confirm['ok']) . '"'
            . ' data-confirm-tone="' . e($confirm['tone'] ?? 'warning') . '"';
    }
    return '<form method="post" action="users-action.php" class="d-inline"' . $attrs . '>'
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
  .modal-content.ux{border:0;border-radius:18px;box-shadow:0 24px 60px rgba(16,24,40,.25)}
</style>

<h1 class="h4 fw-bold text-ex-navy mb-1">Users</h1>
<p class="text-ex-muted small mb-4">All accounts on the platform. <?= number_format($total) ?> <?= $filters['deleted'] ? 'in trash' : 'found' ?>.</p>

<div id="uxToasts" aria-live="polite"></div>

<?php
$statCards = [
    ['Total users',   $stats['total'],         'bi-people',         '#0f766e'],
    ['Verified',      $stats['verified'],      'bi-patch-check',    '#12b76a'],
    ['Unverified',    $stats['unverified'],    'bi-patch-question', '#f79009'],
    ['Free plan',     $stats['plan_free'],     'bi-gift',           '#667085'],
    ['Regular plan',  $stats['plan_regular'],  'bi-star',           '#2e90fa'],
    ['Standard plan', $stats['plan_standard'], 'bi-gem',            '#7a5af8'],
    ['No plan',       $stats['plan_none'],     'bi-dash-circle',    '#98a2b3'],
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
</div>

<div class="admin-card p-3 mb-3">
 <form class="row g-2 align-items-end" method="get">
  <div class="col-md-3">
    <label class="form-label small mb-1">Search</label>
    <input type="text" name="q" class="form-control form-control-sm" placeholder="Name, email or phone" value="<?= e($filters['keyword']) ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1">Role</label>
    <select name="role" class="form-select form-select-sm">
      <option value="">All Roles</option>
      <?php foreach (UserAdmin::ROLES as $r): ?>
        <option value="<?= e($r) ?>" <?= $filters['role'] === $r ? 'selected' : '' ?>><?= e($label($r)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label small mb-1">Status</label>
    <select name="status" class="form-select form-select-sm">
      <option value="">All Statuses</option>
      <?php foreach (UserAdmin::STATUSES as $s): ?>
        <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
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
  <div class="col-md-1">
    <div class="form-check small mb-1">
      <input class="form-check-input" type="checkbox" name="deleted" value="1" id="showDeleted" <?= $filters['deleted'] ? 'checked' : '' ?>>
      <label class="form-check-label" for="showDeleted">Trash</label>
    </div>
  </div>
  <div class="col-12 d-flex gap-2">
    <button class="btn btn-ex-green btn-sm" type="submit"><i class="bi bi-search"></i> Filter</button>
    <a class="btn btn-light btn-sm" href="users.php">Reset</a>
  </div>
</form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>User</th><th>Phone</th><th>Role</th><th>Status</th><th>Joined</th><th>Last Login</th><th style="width:170px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <?php
          $uid = (int)$u['id'];
          $isSelf = $uid === $myId;
          $targetIsSuper = $u['role'] === 'super_admin';
          $canManage = !$isSelf && ($iAmSuper || !$targetIsSuper);
        ?>
        <tr>
          <td>
            <div class="fw-semibold small">
              <?= e($u['full_name']) ?>
              <?php if ($u['is_demo']): ?><span class="badge bg-secondary-subtle text-secondary ms-1">Demo</span><?php endif; ?>
              <?php if ($isSelf): ?><span class="badge bg-primary-subtle text-primary ms-1">You</span><?php endif; ?>
            </div>
            <div class="text-ex-muted small">
              <?= e($u['email']) ?>
              <?php if ($u['email_verified']): ?><i class="bi bi-patch-check-fill text-success" title="Email verified"></i><?php endif; ?>
            </div>
          </td>
          <td class="small"><?= e($u['phone'] ?: '—') ?></td>
          <td><?php $rv = $roleVariant($u['role']); ?><span class="badge bg-<?= $rv ?>-subtle text-<?= $rv ?>"><?= e($label($u['role'])) ?></span></td>
          <td><?php $sv = $statusVariant($u['status']); ?><span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e($label($u['status'])) ?></span></td>
          <td class="small"><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
          <td class="small"><?= $u['last_login_at'] ? e(date('M j, Y g:i A', strtotime($u['last_login_at']))) : '—' ?></td>
          <td>
            <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $uid ?>" title="View"><i class="bi bi-eye"></i></button>
            <?php if ($canManage): ?>
              <?php if ($u['deleted_at']): ?>
                <?= $actionForm($uid, 'restore', 'bi-arrow-counterclockwise', 'btn-outline-success', 'Restore', [
                    'title' => 'Restore user?',
                    'message' => 'Restore ' . $u['full_name'] . ' and set the account back to active?',
                    'ok' => 'Yes, restore', 'tone' => 'success']) ?>
              <?php else: ?>
                <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $uid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
                <?php if ($u['status'] === 'suspended'): ?>
                  <?= $actionForm($uid, 'activate', 'bi-check-circle', 'btn-outline-success', 'Activate', [
                      'title' => 'Activate user?',
                      'message' => $u['full_name'] . ' will be able to sign in again.',
                      'ok' => 'Yes, activate', 'tone' => 'success']) ?>
                <?php else: ?>
                  <?= $actionForm($uid, 'suspend', 'bi-slash-circle', 'btn-outline-warning', 'Suspend', [
                      'title' => 'Suspend user?',
                      'message' => $u['full_name'] . ' will no longer be able to sign in until you activate the account again.',
                      'ok' => 'Yes, suspend', 'tone' => 'warning']) ?>
                <?php endif; ?>
                <?= $actionForm($uid, 'delete', 'bi-trash', 'btn-outline-danger', 'Move to trash', [
                    'title' => 'Move to trash?',
                    'message' => $u['full_name'] . ' will be moved to trash. You can restore the account later.',
                    'ok' => 'Yes, move to trash', 'tone' => 'danger']) ?>
              <?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($users)): ?>
        <tr><td colspan="7" class="text-center text-ex-muted py-4">No users found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= users_pagination($page, $total, $perPage) ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">User details</h2>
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
        <h2 class="h6 fw-bold mb-0">Edit user</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small mb-1" for="fName">Full name</label>
          <input type="text" class="form-control form-control-sm" name="full_name" id="fName" maxlength="120" required>
          <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
          <label class="form-label small mb-1" for="fEmail">Email</label>
          <input type="email" class="form-control form-control-sm" name="email" id="fEmail" maxlength="190" required>
          <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
          <label class="form-label small mb-1" for="fPhone">Phone</label>
          <input type="text" class="form-control form-control-sm" name="phone" id="fPhone" maxlength="20">
          <div class="invalid-feedback"></div>
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="fRole">Role</label>
            <select class="form-select form-select-sm" name="role" id="fRole">
              <?php foreach (UserAdmin::ROLES as $r): ?>
                <?php if ($r === 'super_admin' && !$iAmSuper) continue; ?>
                <option value="<?= e($r) ?>"><?= e($label($r)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="fStatus">Status</label>
            <select class="form-select form-select-sm" name="status" id="fStatus">
              <?php foreach (UserAdmin::STATUSES as $s): ?>
                <option value="<?= e($s) ?>"><?= e($label($s)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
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
  const ENDPOINT = 'users-ajax.php';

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

  // Flash messages from users-action.php redirects -> toast, then clean the URL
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
      const okBtn = $('#confirmOk');
      okBtn.onclick = () => { accepted = true; modal('confirmModal').hide(); };
      el.addEventListener('hidden.bs.modal', () => resolve(accepted), {once: true});
      modal('confirmModal').show();
    });
  }

  document.addEventListener('submit', async function (e) {
    const form = e.target.closest('form[data-confirm]');
    if (!form) return;
    e.preventDefault();
    const d = form.dataset;
    const yes = await confirmBox({title: d.confirmTitle, message: d.confirmMessage, ok: d.confirmOk, tone: d.confirmTone});
    if (yes) form.submit(); // native submit() does not re-fire this listener
  });

  /* ---------- Helpers ---------- */
  async function loadUser(id) {
    const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
    const json = await res.json().catch(() => ({}));
    if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load user.');
    return json.user;
  }
  const roleV = r => ({super_admin:'danger', admin:'warning', agent:'primary', agency_owner:'primary', agency_manager:'primary', buyer:'secondary'}[r] || 'info');
  const statusV = s => ({active:'success', suspended:'danger', pending:'warning'}[s] || 'secondary');

  /* ---------- View modal ---------- */
  function renderView(u) {
    const initials = u.full_name.trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase() || '?';
    $('#viewBody').innerHTML =
      '<div class="d-flex align-items-center gap-3 mb-4">'
      + '<div class="uv-avatar">' + esc(initials) + '</div>'
      + '<div><div class="fw-bold">' + esc(u.full_name)
      + (u.is_demo ? ' <span class="badge bg-secondary-subtle text-secondary">Demo</span>' : '')
      + (u.is_self ? ' <span class="badge bg-primary-subtle text-primary">You</span>' : '') + '</div>'
      + '<div class="small text-ex-muted">' + esc(u.email)
      + (u.email_verified ? ' <i class="bi bi-patch-check-fill text-success" title="Email verified"></i>' : '') + '</div></div></div>'
      + '<dl class="uv-grid mb-0">'
      + '<div><dt>Role</dt><dd><span class="badge bg-' + roleV(u.role) + '-subtle text-' + roleV(u.role) + '">' + esc(u.role_label) + '</span></dd></div>'
      + '<div><dt>Status</dt><dd><span class="badge bg-' + statusV(u.status) + '-subtle text-' + statusV(u.status) + '">' + esc(u.status_label) + '</span>'
      + (u.in_trash ? ' <span class="badge bg-dark-subtle text-dark">In trash</span>' : '') + '</dd></div>'
      + '<div><dt>Phone</dt><dd>' + esc(u.phone || '—') + '</dd></div>'
      + '<div><dt>Email verified</dt><dd>' + (u.email_verified ? 'Yes' : 'No') + '</dd></div>'
      + '<div><dt>Joined</dt><dd>' + esc(u.created_at || '—') + '</dd></div>'
      + '<div><dt>Last login</dt><dd>' + esc(u.last_login_at || '—') + '</dd></div>'
      + '</dl>';
    $('#viewFooter').innerHTML = u.can_manage
      ? '<button type="button" class="btn btn-outline-primary btn-sm" id="viewToEdit" data-id="' + u.id + '"><i class="bi bi-pencil"></i> Edit user</button>'
        + '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>'
      : '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>';
  }

  async function openView(id) {
    $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
    $('#viewFooter').innerHTML = '';
    modal('viewModal').show();
    try { renderView(await loadUser(id)); }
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
      const u = await loadUser(id);
      if (!u.can_manage) { toast('You do not have permission to edit this user.', 'error'); return; }
      clearErrors();
      form.elements.id.value = u.id;
      form.elements.full_name.value = u.full_name;
      form.elements.email.value = u.email;
      form.elements.phone.value = u.phone;
      form.elements.role.value = u.role;
      form.elements.status.value = u.status;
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