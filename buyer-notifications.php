<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/BuyerDashboard.php';
require_once __DIR__ . '/models/BuyerNotification.php';

Auth::requireRole(['buyer']);

$user   = Auth::user();
$userId = (int)$user['id'];

// CSRF token shared by all buyer pages
if (empty($_SESSION['csrf_buyer'])) {
    $_SESSION['csrf_buyer'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_buyer'];

// ---- Data ---------------------------------------------------------------
$tab = (string)($_GET['tab'] ?? 'all');
if (!in_array($tab, ['all', 'unread'], true)) {
    $tab = 'all';
}

$counts = BuyerNotification::counts($userId);
$result = BuyerNotification::search($userId, $tab, (int)($_GET['page'] ?? 1));
$rows   = $result['rows'];
$readCount = $counts['all'] - $counts['unread'];

$pageUrl = function (int $n) use ($tab): string {
    $qs = array_filter(['tab' => $tab !== 'all' ? $tab : '', 'page' => $n > 1 ? $n : ''], static fn($v) => $v !== '');
    return url('buyer-notifications.php' . ($qs ? '?' . http_build_query($qs) : ''));
};

// ---- Layout -------------------------------------------------------------
$pageTitle    = 'Notifications';
$adminActive  = 'buyer-notifications.php';
$allowedRoles = ['buyer'];
$navItems = [
    ['dashboard-buyer.php', 'bi-speedometer2', 'Dashboard'],
    ['buyer-favorites.php', 'bi-heart', 'Saved Properties'],
    ['buyer-enquiries.php', 'bi-chat-left-text', 'Enquiries'],
    ['buyer-inspections.php', 'bi-calendar-check', 'Inspections'],
    ['messages.php', 'bi-chat-dots', 'Messages'],
    ['buyer-notifications.php', 'bi-bell', 'Notifications'],
    // more buyer pages get added here as they're built
];
include __DIR__ . '/includes/admin-header.php';
include __DIR__ . '/includes/buyer-styles.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h4 class="fw-bold mb-1 bx-card-title">Notifications</h4>
    <p class="text-ex-muted mb-0">
      <?= $counts['unread'] > 0 ? (int)$counts['unread'] . ' unread' : "You're all caught up" ?>
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($counts['unread'] > 0): ?>
      <button type="button" class="bx-btn bx-btn-primary js-mark-all"><i class="bi bi-check2-all"></i> Mark all as read</button>
    <?php endif; ?>
    <?php if ($readCount > 0): ?>
      <button type="button" class="bx-btn bx-btn-soft-danger js-clear-read"><i class="bi bi-trash3"></i> Clear read</button>
    <?php endif; ?>
  </div>
</div>

<ul class="nav nav-pills mb-3 gap-1">
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'all' ? 'active' : '' ?>" href="<?= url('buyer-notifications.php') ?>">
      All <span class="badge bg-secondary ms-1"><?= (int)$counts['all'] ?></span>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $tab === 'unread' ? 'active' : '' ?>" href="<?= url('buyer-notifications.php?tab=unread') ?>">
      Unread <span class="badge bg-secondary ms-1"><?= (int)$counts['unread'] ?></span>
    </a>
  </li>
</ul>

<?php if (empty($rows)): ?>
  <div class="card-ex p-4">
    <div class="text-center py-5">
      <div class="bx-empty-icon mb-3"><i class="bi <?= $tab === 'unread' ? 'bi-check2-all' : 'bi-bell-slash' ?>"></i></div>
      <h5 class="fw-bold bx-card-title"><?= $tab === 'unread' ? 'Nothing unread' : 'No notifications yet' ?></h5>
      <p class="text-ex-muted mb-0">
        <?= $tab === 'unread' ? "You've read everything." : "Updates about your inspections, enquiries and messages will show up here." ?>
      </p>
    </div>
  </div>
<?php else: ?>
  <div class="card-ex p-0 overflow-hidden">
    <?php $lastGroup = null; ?>
    <?php foreach ($rows as $n): ?>
      <?php
        $group  = BuyerNotification::group((string)$n['created_at']);
        [$icon, $tone] = BuyerNotification::meta((string)$n['type']);
        $href   = BuyerNotification::safeLink($n['link'] ?? null);
        $unread = !(int)$n['is_read'];
      ?>
      <?php if ($group !== $lastGroup): ?>
        <div class="bx-group-label"><?= e($group) ?></div>
        <?php $lastGroup = $group; ?>
      <?php endif; ?>

      <div class="bx-notif d-flex gap-3 p-3 <?= $unread ? 'is-unread' : '' ?>">
        <div class="bx-icon <?= e($tone) ?>"><i class="bi <?= e($icon) ?>"></i></div>

        <div class="flex-grow-1" style="min-width:0;">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <div class="<?= $unread ? 'fw-semibold bx-card-title' : 'text-ex-muted fw-semibold' ?>">
              <?php if ($href): ?>
                <a href="<?= e($href) ?>" class="text-reset text-decoration-none js-notif-link" data-id="<?= (int)$n['id'] ?>" data-unread="<?= $unread ? '1' : '0' ?>"><?= e($n['title']) ?></a>
              <?php else: ?>
                <?= e($n['title']) ?>
              <?php endif; ?>
            </div>
            <div class="small text-ex-muted text-nowrap" title="<?= e(date('M j, Y g:i A', strtotime((string)$n['created_at']))) ?>">
              <?= e(BuyerNotification::timeAgo((string)$n['created_at'])) ?>
            </div>
          </div>
          <?php if (!empty($n['body'])): ?>
            <div class="small text-ex-muted"><?= e($n['body']) ?></div>
          <?php endif; ?>
          <?php if ($href): ?>
            <a href="<?= e($href) ?>" class="bx-link small js-notif-link" data-id="<?= (int)$n['id'] ?>" data-unread="<?= $unread ? '1' : '0' ?>">View <i class="bi bi-arrow-right"></i></a>
          <?php endif; ?>
        </div>

        <div class="d-flex flex-column gap-1">
          <?php if ($unread): ?>
            <button type="button" class="bx-btn bx-btn-soft-green bx-btn-icon js-read" data-id="<?= (int)$n['id'] ?>" title="Mark as read" aria-label="Mark as read">
              <i class="bi bi-check2"></i>
            </button>
          <?php endif; ?>
          <button type="button" class="bx-btn bx-btn-soft-danger bx-btn-icon js-delete" data-id="<?= (int)$n['id'] ?>" data-title="<?= e($n['title']) ?>" title="Delete" aria-label="Delete">
            <i class="bi bi-trash3"></i>
          </button>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($result['pages'] > 1): ?>
    <nav class="mt-4 d-flex justify-content-center" aria-label="Notification pages">
      <ul class="pagination mb-0">
        <li class="page-item <?= $result['page'] <= 1 ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= $pageUrl(max(1, $result['page'] - 1)) ?>" aria-label="Previous"><i class="bi bi-chevron-left"></i></a>
        </li>
        <?php for ($i = max(1, $result['page'] - 2); $i <= min($result['pages'], $result['page'] + 2); $i++): ?>
          <li class="page-item <?= $i === $result['page'] ? 'active' : '' ?>"><a class="page-link" href="<?= $pageUrl($i) ?>"><?= $i ?></a></li>
        <?php endfor; ?>
        <li class="page-item <?= $result['page'] >= $result['pages'] ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= $pageUrl(min($result['pages'], $result['page'] + 1)) ?>" aria-label="Next"><i class="bi bi-chevron-right"></i></a>
        </li>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<!-- Confirm dialog -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content text-center">
      <div class="modal-body p-4">
        <div class="bx-empty-icon mb-3" style="background:rgba(192,57,43,.1);color:var(--bx-danger);"><i class="bi bi-trash3"></i></div>
        <h5 class="fw-bold bx-card-title" id="cfHeading"></h5>
        <p class="text-ex-muted small mb-4" id="cfText"></p>
        <div class="d-flex gap-2 justify-content-center">
          <button type="button" class="bx-btn bx-btn-ghost" data-bs-dismiss="modal">Keep</button>
          <button type="button" class="bx-btn bx-btn-danger" id="cfConfirm">Yes, delete</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Toast -->
<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index:1100;">
  <div id="pageToast" class="toast align-items-center border-0" role="alert" aria-live="assertive" aria-atomic="true">
    <div class="d-flex">
      <div class="toast-body fw-semibold" id="pageToastBody"></div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var CSRF = <?= json_encode($csrf) ?>;
  var ENDPOINT = <?= json_encode(url('buyer-notifications-action.php')) ?>;

  var $ = function (id) { return document.getElementById(id); };
  var confirmModal = new bootstrap.Modal($('confirmModal'));
  var toastEl = $('pageToast');

  function toast(message, ok) {
    toastEl.classList.remove('bx-toast-ok', 'bx-toast-err');
    toastEl.classList.add(ok ? 'bx-toast-ok' : 'bx-toast-err');
    $('pageToastBody').textContent = message;
    bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 3000 }).show();
  }

  function send(data, keepalive) {
    var fd = new FormData();
    fd.append('csrf_token', CSRF);
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(ENDPOINT, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      keepalive: !!keepalive,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) {
      return r.json().catch(function () {
        return { ok: false, message: 'Unexpected response. Please refresh and try again.' };
      });
    }).catch(function () {
      return { ok: false, message: 'Network error. Please try again.' };
    });
  }

  function done(res) {
    toast(res.message, res.ok);
    if (res.ok) setTimeout(function () { location.reload(); }, 600);
  }

  // Opening a notification marks it read (request survives the page navigation)
  document.querySelectorAll('.js-notif-link').forEach(function (a) {
    a.addEventListener('click', function () {
      if (a.dataset.unread === '1') send({ action: 'mark_read', id: a.dataset.id }, true);
    });
  });

  document.querySelectorAll('.js-read').forEach(function (b) {
    b.addEventListener('click', function () {
      b.disabled = true;
      send({ action: 'mark_read', id: b.dataset.id }).then(done);
    });
  });

  document.querySelectorAll('.js-mark-all').forEach(function (b) {
    b.addEventListener('click', function () {
      b.disabled = true;
      send({ action: 'mark_all_read' }).then(done);
    });
  });

  // ---- Delete / clear (confirm dialog) ----
  var pending = null;
  function ask(heading, text, payload) {
    pending = payload;
    $('cfHeading').textContent = heading;
    $('cfText').textContent = text;
    $('cfConfirm').disabled = false;
    confirmModal.show();
  }

  document.querySelectorAll('.js-delete').forEach(function (b) {
    b.addEventListener('click', function () {
      ask('Delete notification?', b.dataset.title, { action: 'delete', id: b.dataset.id });
    });
  });
  document.querySelectorAll('.js-clear-read').forEach(function (b) {
    b.addEventListener('click', function () {
      ask('Clear read notifications?', 'This permanently deletes every notification you have already read.', { action: 'clear_read' });
    });
  });

  $('cfConfirm').addEventListener('click', function () {
    if (!pending) return;
    var b = this;
    b.disabled = true;
    send(pending).then(function (res) {
      confirmModal.hide();
      if (!res.ok) b.disabled = false;
      done(res);
    });
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>