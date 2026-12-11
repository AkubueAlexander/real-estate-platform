<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PromotionAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Promotions';
$adminActive = 'promotions.php';

$filters = [
    'keyword' => trim((string)($_GET['q'] ?? '')),
    'type' => (string)($_GET['type'] ?? ''),
    'status' => (string)($_GET['status'] ?? ''),
];
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$promos = PromotionAdmin::adminList($filters, $page, $perPage);
$total = PromotionAdmin::adminCount($filters);

$notices = [
    'cancelled' => 'Promotion cancelled.',
    'activated' => 'Promotion reactivated.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'Promotion not found.',
    'ended' => 'This promotion has already ended. Edit it and extend the end date first.',
    'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));

$typeVariant = static fn(string $t): string => match ($t) {
    'homepage_featured' => 'primary',
    'top_of_search' => 'info',
    'social_promotion', 'influencer_campaign' => 'warning',
    default => 'success',
};
$statusVariant = static fn(string $s): string => match ($s) {
    'active' => 'success',
    'cancelled' => 'danger',
    default => 'secondary',
};
$payVariant = static fn(string $s): string => match ($s) {
    'successful' => 'success',
    'failed' => 'danger',
    'refunded' => 'warning',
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
    return '<form method="post" action="promotions-action.php" class="d-inline"' . $attrs . '>'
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
  .uv-icon{width:64px;height:64px;border-radius:50%;display:grid;place-items:center;font-size:1.6rem;color:#fff;background:linear-gradient(135deg,#0f766e,#14b8a6);flex:none}
  .uv-grid{display:grid;grid-template-columns:1fr 1fr;gap:.9rem 1rem}
  .uv-grid dt{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin:0}
  .uv-grid dd{margin:0;font-size:.9rem;color:#1d2939;word-break:break-word}
  .modal-content.ux{border:0;border-radius:18px;box-shadow:0 24px 60px rgba(16,24,40,.25)}
</style>

<h1 class="h4 fw-bold text-ex-navy mb-1">Promotions</h1>
<p class="text-ex-muted small mb-4">Paid and scheduled property promotions. <?= number_format($total) ?> found.</p>

<div id="uxToasts" aria-live="polite"></div>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Property, owner, email or payment ref" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Type</label>
      <select name="type" class="form-select form-select-sm">
        <option value="">All Types</option>
        <?php foreach (PromotionAdmin::TYPES as $t): ?>
          <option value="<?= e($t) ?>" <?= $filters['type'] === $t ? 'selected' : '' ?>><?= e($label($t)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <?php foreach (PromotionAdmin::STATUSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($label($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <button class="btn btn-ex-green btn-sm w-100" type="submit"><i class="bi bi-search"></i> Filter</button>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Property</th><th>Owner</th><th>Type</th><th>Period</th><th>Price paid</th><th>Payment</th><th>Status</th><th style="width:150px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($promos as $r): ?>
        <?php
          $pid = (int)$r['id'];
          $eff = (string)$r['effective_status'];
          $tv = $typeVariant($r['promotion_type']);
          $sv = $statusVariant($eff);
          $endTs = strtotime((string)$r['ends_at']);
          $daysLeft = $eff === 'active' ? max(0, (int)ceil(($endTs - time()) / 86400)) : null;
          $canCancel = $eff === 'active';
          $canActivate = $r['status'] === 'cancelled' && $endTs > time();
        ?>
        <tr>
          <td>
            <div class="fw-semibold small"><?= e($r['property_title']) ?></div>
            <div class="text-ex-muted small">#<?= (int)$r['property_id'] ?></div>
          </td>
          <td>
            <div class="small"><?= e($r['owner_name'] ?: '—') ?></div>
            <div class="text-ex-muted small"><?= e($r['owner_email'] ?: '') ?></div>
          </td>
          <td><span class="badge bg-<?= $tv ?>-subtle text-<?= $tv ?>"><?= e($label($r['promotion_type'])) ?></span></td>
          <td class="small">
            <?= e(date('M j, Y', strtotime($r['starts_at']))) ?> – <?= e(date('M j, Y', $endTs)) ?>
            <?php if ($daysLeft !== null): ?>
              <div class="text-ex-muted"><?= $daysLeft ?> day<?= $daysLeft === 1 ? '' : 's' ?> left</div>
            <?php endif; ?>
          </td>
          <td class="small"><?= $r['price_paid'] !== null ? '₦' . e(number_format((float)$r['price_paid'], 2)) : '—' ?></td>
          <td class="small">
            <?php if ($r['payment_reference']): ?>
              <div><?= e($r['payment_reference']) ?></div>
              <?php $pv = $payVariant((string)$r['payment_status']); ?>
              <span class="badge bg-<?= $pv ?>-subtle text-<?= $pv ?>"><?= e($label((string)$r['payment_status'])) ?></span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td><span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e($label($eff)) ?></span></td>
          <td>
            <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $pid ?>" title="View"><i class="bi bi-eye"></i></button>
            <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $pid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
            <?php if ($canCancel): ?>
              <?= $actionForm($pid, 'cancel', 'bi-slash-circle', 'btn-outline-danger', 'Cancel promotion', [
                  'title' => 'Cancel promotion?',
                  'message' => 'The ' . $label($r['promotion_type']) . ' promotion on "' . $r['property_title'] . '" will stop immediately. You can reactivate it later while its end date is still in the future.',
                  'ok' => 'Yes, cancel', 'tone' => 'danger']) ?>
            <?php elseif ($canActivate): ?>
              <?= $actionForm($pid, 'activate', 'bi-check-circle', 'btn-outline-success', 'Reactivate', [
                  'title' => 'Reactivate promotion?',
                  'message' => 'The promotion on "' . $r['property_title'] . '" will run again until ' . date('M j, Y', $endTs) . '.',
                  'ok' => 'Yes, reactivate', 'tone' => 'success']) ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($promos)): ?>
        <tr><td colspan="8" class="text-center text-ex-muted py-4">No promotions found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Promotion details</h2>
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
        <h2 class="h6 fw-bold mb-0">Edit promotion</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <div class="small text-ex-muted">Property</div>
          <div class="fw-semibold small" id="editProperty">—</div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="fType">Promotion type</label>
            <select class="form-select form-select-sm" name="promotion_type" id="fType">
              <?php foreach (PromotionAdmin::TYPES as $t): ?>
                <option value="<?= e($t) ?>"><?= e($label($t)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="fStatus">Status</label>
            <select class="form-select form-select-sm" name="status" id="fStatus">
              <?php foreach (PromotionAdmin::STATUSES as $s): ?>
                <option value="<?= e($s) ?>"><?= e($label($s)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="fStarts">Starts</label>
            <input type="datetime-local" class="form-control form-control-sm" name="starts_at" id="fStarts" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="fEnds">Ends</label>
            <input type="datetime-local" class="form-control form-control-sm" name="ends_at" id="fEnds" required>
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div>
          <label class="form-label small mb-1" for="fPrice">Price paid (₦)</label>
          <input type="number" class="form-control form-control-sm" name="price_paid" id="fPrice" min="0" step="0.01" placeholder="Leave empty if none">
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
  const ENDPOINT = 'promotions-ajax.php';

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
  async function loadPromo(id) {
    const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
    const json = await res.json().catch(() => ({}));
    if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load promotion.');
    return json.promotion;
  }
  const typeV = t => ({homepage_featured:'primary', top_of_search:'info', social_promotion:'warning', influencer_campaign:'warning'}[t] || 'success');
  const statusV = s => ({active:'success', cancelled:'danger'}[s] || 'secondary');
  const payV = s => ({successful:'success', failed:'danger', refunded:'warning'}[s] || 'secondary');

  /* ---------- View modal ---------- */
  function renderView(p) {
    const payment = p.payment_reference
      ? esc(p.payment_reference) + ' <span class="badge bg-' + payV(p.payment_status) + '-subtle text-' + payV(p.payment_status) + '">' + esc(p.payment_status_label) + '</span>'
      : '—';
    const left = p.days_left !== null ? ' <span class="text-ex-muted">(' + p.days_left + ' day' + (p.days_left === 1 ? '' : 's') + ' left)</span>' : '';
    $('#viewBody').innerHTML =
      '<div class="d-flex align-items-center gap-3 mb-4">'
      + '<div class="uv-icon"><i class="bi bi-megaphone"></i></div>'
      + '<div><div class="fw-bold">' + esc(p.property_title) + '</div>'
      + '<div class="small text-ex-muted">' + esc(p.owner_name || '—') + (p.owner_email ? ' · ' + esc(p.owner_email) : '') + '</div></div></div>'
      + '<dl class="uv-grid mb-0">'
      + '<div><dt>Type</dt><dd><span class="badge bg-' + typeV(p.promotion_type) + '-subtle text-' + typeV(p.promotion_type) + '">' + esc(p.type_label) + '</span></dd></div>'
      + '<div><dt>Status</dt><dd><span class="badge bg-' + statusV(p.effective_status) + '-subtle text-' + statusV(p.effective_status) + '">' + esc(p.status_label) + '</span></dd></div>'
      + '<div><dt>Starts</dt><dd>' + esc(p.starts_at || '—') + '</dd></div>'
      + '<div><dt>Ends</dt><dd>' + esc(p.ends_at || '—') + left + '</dd></div>'
      + '<div><dt>Price paid</dt><dd>' + esc(p.price_label) + '</dd></div>'
      + '<div><dt>Payment</dt><dd>' + payment + '</dd></div>'
      + '<div><dt>Property ID</dt><dd>#' + p.property_id + '</dd></div>'
      + '<div><dt>Created</dt><dd>' + esc(p.created_at || '—') + '</dd></div>'
      + '</dl>';
    $('#viewFooter').innerHTML =
      '<button type="button" class="btn btn-outline-primary btn-sm" id="viewToEdit" data-id="' + p.id + '"><i class="bi bi-pencil"></i> Edit promotion</button>'
      + '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>';
  }

  async function openView(id) {
    $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
    $('#viewFooter').innerHTML = '';
    modal('viewModal').show();
    try { renderView(await loadPromo(id)); }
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
      const p = await loadPromo(id);
      clearErrors();
      form.elements.id.value = p.id;
      $('#editProperty').textContent = p.property_title + ' (#' + p.property_id + ')';
      form.elements.promotion_type.value = p.promotion_type;
      form.elements.status.value = p.status;
      form.elements.starts_at.value = p.starts_input || '';
      form.elements.ends_at.value = p.ends_input || '';
      form.elements.price_paid.value = p.price_paid;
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