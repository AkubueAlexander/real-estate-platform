<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/BuyerDashboard.php';
require_once __DIR__ . '/models/BuyerInspection.php';

Auth::requireRole(['buyer']);

$user   = Auth::user();
$userId = (int)$user['id'];

// CSRF token shared by all buyer pages
if (empty($_SESSION['csrf_buyer'])) {
    $_SESSION['csrf_buyer'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_buyer'];

// ---- Data ---------------------------------------------------------------
$all = BuyerInspection::forBuyer($userId);

$counts = ['all' => count($all), 'upcoming' => 0, 'completed' => 0, 'closed' => 0];
foreach ($all as $i) {
    $counts[BuyerInspection::bucket($i)]++;
}

$tab = $_GET['tab'] ?? 'all';
if (!isset($counts[$tab])) {
    $tab = 'all';
}

$rows = $tab === 'all'
    ? $all
    : array_values(array_filter($all, static fn($i) => BuyerInspection::bucket($i) === $tab));

// Soonest first when viewing "upcoming"
if ($tab === 'upcoming') {
    usort($rows, static fn($a, $b) => strcmp($a['scheduled_date'] . $a['scheduled_time'], $b['scheduled_date'] . $b['scheduled_time']));
}

// Completed inspections the buyer hasn't reviewed yet
$needsReview = [];
foreach (BuyerDashboard::awaitingReview($userId, 100) as $r) {
    $needsReview[(int)$r['inspection_id']] = true;
}

$tabs = [
    'all'       => 'All',
    'upcoming'  => 'Upcoming',
    'completed' => 'Completed',
    'closed'    => 'Closed',
];

$emptyText = [
    'all'       => "You haven't requested any inspections yet.",
    'upcoming'  => 'No upcoming inspections.',
    'completed' => 'No completed inspections yet.',
    'closed'    => 'No cancelled or declined inspections.',
];

// ---- Layout -------------------------------------------------------------
$pageTitle    = 'My Inspections';
$adminActive  = 'buyer-inspections.php';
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
    <h4 class="fw-bold mb-1 bx-card-title">My Inspections</h4>
    <p class="text-ex-muted mb-0">Track, reschedule or cancel your property viewings.</p>
  </div>
  <a href="<?= url('properties.php') ?>" class="bx-btn bx-btn-primary"><i class="bi bi-search"></i> Browse properties</a>
</div>

<ul class="nav nav-pills mb-3 gap-1">
  <?php foreach ($tabs as $key => $label): ?>
    <li class="nav-item">
      <a class="nav-link <?= $tab === $key ? 'active' : '' ?>" href="<?= url('buyer-inspections.php?tab=' . $key) ?>">
        <?= e($label) ?> <span class="badge bg-secondary ms-1"><?= (int)$counts[$key] ?></span>
      </a>
    </li>
  <?php endforeach; ?>
</ul>

<div class="card-ex p-4">
  <?php if (empty($rows)): ?>
    <div class="text-center py-4">
      <div class="bx-empty-icon mb-3"><i class="bi bi-calendar-x"></i></div>
      <p class="text-ex-muted mb-3"><?= e($emptyText[$tab]) ?></p>
      <a href="<?= url('properties.php') ?>" class="bx-btn bx-btn-primary bx-btn-sm">Find a property</a>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table bx-table align-middle mb-0">
        <thead>
          <tr><th>Property</th><th>Date &amp; Time</th><th>Agent</th><th>Status</th><th class="text-end">Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $i): ?>
          <?php
            $canModify  = BuyerInspection::canModify($i);
            $reviewable = isset($needsReview[(int)$i['id']]);
            $dateLabel  = date('D, M j, Y', strtotime((string)$i['scheduled_date']));
            $timeLabel  = date('g:i A', strtotime((string)$i['scheduled_time']));
            $waDigits   = preg_replace('/\D+/', '', (string)($i['agent_whatsapp'] ?? ''));

            $payload = [
                'id'          => (int)$i['id'],
                'title'       => $i['property_title'],
                'propertyUrl' => url('property.php?slug=' . urlencode($i['property_slug'])),
                'address'     => $i['address_line'] ?? '',
                'date'        => $dateLabel,
                'time'        => $timeLabel,
                'attendees'   => (int)$i['attendee_count'],
                'status'      => BuyerDashboard::statusLabel((string)$i['status']),
                'badge'       => BuyerDashboard::badgeClass('inspection', (string)$i['status']),
                'agent'       => $i['agent_name'],
                'agentUrl'    => url('agent-profile.php?id=' . (int)$i['agent_user_id']),
                'phone'       => $i['agent_phone'] ?? '',
                'whatsapp'    => $waDigits,
                'notes'       => $i['agent_notes'] ?? '',
                'requested'   => date('M j, Y g:i A', strtotime((string)$i['created_at'])),
                'canModify'   => $canModify,
                'reviewable'  => $reviewable,
            ];
          ?>
          <tr>
            <td>
              <a href="<?= url('property.php?slug=' . urlencode($i['property_slug'])) ?>" class="fw-semibold bx-card-title text-decoration-none">
                <?= e(mb_strimwidth((string)$i['property_title'], 0, 50, '...')) ?>
              </a>
              <?php if (!empty($i['address_line'])): ?>
                <div class="small text-ex-muted"><?= e(mb_strimwidth((string)$i['address_line'], 0, 50, '...')) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <div><?= e($dateLabel) ?></div>
              <div class="small text-ex-muted"><?= e($timeLabel) ?></div>
            </td>
            <td>
              <a href="<?= url('agent-profile.php?id=' . (int)$i['agent_user_id']) ?>" class="text-reset text-decoration-none"><?= e($i['agent_name']) ?></a>
            </td>
            <td>
              <span class="badge bg-<?= BuyerDashboard::badgeClass('inspection', (string)$i['status']) ?>">
                <?= e(BuyerDashboard::statusLabel((string)$i['status'])) ?>
              </span>
              <?php if ($reviewable): ?>
                <div class="mt-1"><a href="<?= url('agent-profile.php?id=' . (int)$i['agent_user_id']) ?>" class="bx-link small"><i class="bi bi-star me-1"></i>Leave a review</a></div>
              <?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <button type="button" class="bx-btn bx-btn-soft bx-btn-sm js-view" data-inspection="<?= e(json_encode($payload)) ?>">
                <i class="bi bi-eye"></i> View
              </button>
              <?php if ($canModify): ?>
                <button type="button" class="bx-btn bx-btn-soft-green bx-btn-sm js-reschedule"
                        data-id="<?= (int)$i['id'] ?>"
                        data-title="<?= e($i['property_title']) ?>"
                        data-date="<?= e((string)$i['scheduled_date']) ?>"
                        data-time="<?= e(substr((string)$i['scheduled_time'], 0, 5)) ?>">
                  <i class="bi bi-calendar2-week"></i> Reschedule
                </button>
                <button type="button" class="bx-btn bx-btn-soft-danger bx-btn-sm js-cancel"
                        data-id="<?= (int)$i['id'] ?>"
                        data-title="<?= e($i['property_title']) ?>"
                        data-when="<?= e($dateLabel . ' at ' . $timeLabel) ?>">
                  <i class="bi bi-x-circle"></i> Cancel
                </button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- View modal -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Inspection details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <h6 class="fw-bold mb-1"><a href="#" id="vmTitle" class="bx-card-title text-decoration-none"></a></h6>
        <div class="small text-ex-muted mb-3" id="vmAddress"></div>

        <dl class="row mb-0 small">
          <dt class="col-4 text-ex-muted fw-normal">Status</dt>
          <dd class="col-8"><span class="badge" id="vmStatus"></span></dd>
          <dt class="col-4 text-ex-muted fw-normal">Date</dt>
          <dd class="col-8" id="vmDate"></dd>
          <dt class="col-4 text-ex-muted fw-normal">Time</dt>
          <dd class="col-8" id="vmTime"></dd>
          <dt class="col-4 text-ex-muted fw-normal">Attendees</dt>
          <dd class="col-8" id="vmAttendees"></dd>
          <dt class="col-4 text-ex-muted fw-normal">Agent</dt>
          <dd class="col-8"><a href="#" id="vmAgent" class="bx-link"></a></dd>
          <dt class="col-4 text-ex-muted fw-normal">Requested</dt>
          <dd class="col-8" id="vmRequested"></dd>
          <dt class="col-4 text-ex-muted fw-normal">Agent note</dt>
          <dd class="col-8" id="vmNotes"></dd>
        </dl>
      </div>
      <div class="modal-footer justify-content-between">
        <div id="vmContact" class="d-flex flex-wrap gap-2"></div>
        <button type="button" class="bx-btn bx-btn-ghost bx-btn-sm" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Reschedule modal -->
<div class="modal fade" id="rescheduleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="rescheduleForm" novalidate>
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Request a new time</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="small text-ex-muted">For <strong id="rsTitle"></strong>. The agent has to approve the new time before it's confirmed.</p>
        <div class="alert alert-danger py-2 small d-none" id="rsError"></div>
        <input type="hidden" id="rsId">
        <div class="row g-3">
          <div class="col-7">
            <label class="form-label small fw-semibold" for="rsDate">New date</label>
            <input type="date" class="form-control" id="rsDate" required>
          </div>
          <div class="col-5">
            <label class="form-label small fw-semibold" for="rsTime">New time</label>
            <input type="time" class="form-control" id="rsTime" required>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="bx-btn bx-btn-ghost" data-bs-dismiss="modal">Back</button>
        <button type="submit" class="bx-btn bx-btn-primary" id="rsSubmit"><i class="bi bi-send"></i> Send request</button>
      </div>
    </form>
  </div>
</div>

<!-- Confirm cancel dialog -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content text-center">
      <div class="modal-body p-4">
        <div class="bx-empty-icon mb-3" style="background:rgba(192,57,43,.1);color:var(--bx-danger);"><i class="bi bi-exclamation-triangle"></i></div>
        <h5 class="fw-bold bx-card-title">Cancel this inspection?</h5>
        <p class="text-ex-muted small mb-1" id="cfTitle"></p>
        <p class="text-ex-muted small mb-4" id="cfWhen"></p>
        <div class="d-flex gap-2 justify-content-center">
          <button type="button" class="bx-btn bx-btn-ghost" data-bs-dismiss="modal">Keep it</button>
          <button type="button" class="bx-btn bx-btn-danger" id="cfConfirm">Yes, cancel</button>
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
  var ENDPOINT = <?= json_encode(url('buyer-inspections-action.php')) ?>;

  var $ = function (id) { return document.getElementById(id); };
  var viewModal       = new bootstrap.Modal($('viewModal'));
  var rescheduleModal = new bootstrap.Modal($('rescheduleModal'));
  var confirmModal    = new bootstrap.Modal($('confirmModal'));
  var toastEl         = $('pageToast');

  function toast(message, ok) {
    toastEl.classList.remove('bx-toast-ok', 'bx-toast-err');
    toastEl.classList.add(ok ? 'bx-toast-ok' : 'bx-toast-err');
    $('pageToastBody').textContent = message;
    bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 3500 }).show();
  }

  function send(data) {
    var fd = new FormData();
    fd.append('csrf_token', CSRF);
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(ENDPOINT, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) {
      return r.json().catch(function () {
        return { ok: false, message: 'Unexpected response. Please refresh and try again.' };
      });
    }).catch(function () {
      return { ok: false, message: 'Network error. Please try again.' };
    });
  }

  function contactBtn(cls, href, html, external) {
    var a = document.createElement('a');
    a.className = 'bx-btn bx-btn-sm ' + cls;
    a.href = href;
    if (external) { a.target = '_blank'; a.rel = 'noopener'; }
    a.innerHTML = html;
    return a;
  }

  // ---- View ----
  document.querySelectorAll('.js-view').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var d = JSON.parse(btn.getAttribute('data-inspection'));
      $('vmTitle').textContent = d.title;
      $('vmTitle').href = d.propertyUrl;
      $('vmAddress').textContent = d.address;
      $('vmStatus').className = 'badge bg-' + d.badge;
      $('vmStatus').textContent = d.status;
      $('vmDate').textContent = d.date;
      $('vmTime').textContent = d.time;
      $('vmAttendees').textContent = d.attendees;
      $('vmAgent').textContent = d.agent;
      $('vmAgent').href = d.agentUrl;
      $('vmRequested').textContent = d.requested;
      $('vmNotes').textContent = d.notes || '-';

      var contact = $('vmContact');
      contact.innerHTML = '';
      if (d.phone)      contact.appendChild(contactBtn('bx-btn-outline', 'tel:' + d.phone, '<i class="bi bi-telephone"></i> Call'));
      if (d.whatsapp)   contact.appendChild(contactBtn('bx-btn-soft-green', 'https://wa.me/' + d.whatsapp, '<i class="bi bi-whatsapp"></i> WhatsApp', true));
      if (d.reviewable) contact.appendChild(contactBtn('bx-btn-primary', d.agentUrl, '<i class="bi bi-star"></i> Review'));
      viewModal.show();
    });
  });

  // ---- Reschedule ----
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  var today = new Date();
  $('rsDate').min = today.getFullYear() + '-' + pad(today.getMonth() + 1) + '-' + pad(today.getDate());

  document.querySelectorAll('.js-reschedule').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $('rsId').value = btn.dataset.id;
      $('rsTitle').textContent = btn.dataset.title;
      $('rsDate').value = btn.dataset.date;
      $('rsTime').value = btn.dataset.time;
      $('rsError').classList.add('d-none');
      $('rsSubmit').disabled = false;
      rescheduleModal.show();
    });
  });

  $('rescheduleForm').addEventListener('submit', function (ev) {
    ev.preventDefault();
    var err = $('rsError'), submit = $('rsSubmit');
    err.classList.add('d-none');
    if (!$('rsDate').value || !$('rsTime').value) {
      err.textContent = 'Please pick a date and time.';
      err.classList.remove('d-none');
      return;
    }
    submit.disabled = true;
    send({ action: 'reschedule', id: $('rsId').value, date: $('rsDate').value, time: $('rsTime').value })
      .then(function (res) {
        if (res.ok) {
          rescheduleModal.hide();
          toast(res.message, true);
          setTimeout(function () { location.reload(); }, 900);
        } else {
          err.textContent = res.message;
          err.classList.remove('d-none');
          submit.disabled = false;
        }
      });
  });

  // ---- Cancel (custom confirm dialog) ----
  var pendingCancel = null;
  document.querySelectorAll('.js-cancel').forEach(function (btn) {
    btn.addEventListener('click', function () {
      pendingCancel = btn.dataset.id;
      $('cfTitle').textContent = btn.dataset.title;
      $('cfWhen').textContent = btn.dataset.when;
      $('cfConfirm').disabled = false;
      confirmModal.show();
    });
  });

  $('cfConfirm').addEventListener('click', function () {
    if (!pendingCancel) return;
    var b = this;
    b.disabled = true;
    send({ action: 'cancel', id: pendingCancel }).then(function (res) {
      confirmModal.hide();
      toast(res.message, res.ok);
      if (res.ok) setTimeout(function () { location.reload(); }, 900);
      else b.disabled = false;
    });
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>