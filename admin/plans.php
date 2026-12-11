<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PlanAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Plans';
$adminActive = 'plans.php';

$me = Auth::user();
$isSuper = ($me['role'] ?? '') === 'super_admin';

$plans = PlanAdmin::adminList();
$totals = PlanAdmin::totals();

$notices = ['deleted' => 'Plan deleted.'];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'Plan not found.',
    'forbidden' => 'You do not have permission to do that.',
    'has_subs' => 'This plan has subscriptions on record and cannot be deleted. Edit it instead.',
    'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

$naira = static fn(int $n): string => $n === 0 ? 'Free' : '₦' . number_format($n);

$actionForm = static function (int $id, string $action, string $icon, string $btn, string $title, ?array $confirm = null): string {
    $attrs = '';
    if ($confirm) {
        $attrs = ' data-confirm="1"'
            . ' data-confirm-title="' . e($confirm['title']) . '"'
            . ' data-confirm-message="' . e($confirm['message']) . '"'
            . ' data-confirm-ok="' . e($confirm['ok']) . '"'
            . ' data-confirm-tone="' . e($confirm['tone'] ?? 'warning') . '"';
    }
    return '<form method="post" action="plans-action.php" class="d-inline"' . $attrs . '>'
        . Security::csrfField()
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="action" value="' . e($action) . '">'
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
  .pstat{display:flex;flex-wrap:wrap;gap:.75rem;margin-bottom:1rem}
  .pstat div{background:#fff;border:1px solid #eaecf0;border-radius:14px;padding:.7rem 1.1rem}
  .pstat b{display:block;font-size:1.25rem;color:#0f766e;line-height:1.2}
  .pstat span{font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3}
  .pdesc{max-width:240px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
</style>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1">Plans</h1>
    <p class="text-ex-muted small mb-0">Subscription plans agents can buy. Changes apply to new subscriptions and what the plan allows.</p>
  </div>
  <button type="button" class="btn btn-ex-green btn-sm js-add"><i class="bi bi-plus-lg"></i> Add plan</button>
</div>

<div id="uxToasts" aria-live="polite"></div>

<div class="pstat">
  <div><b><?= number_format($totals['plans']) ?></b><span>Plans</span></div>
  <div><b><?= number_format($totals['active_subs']) ?></b><span>Active subscriptions</span></div>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Plan</th><th>Price</th><th>Listings</th><th>Photos</th><th>Points</th><th>Boosts</th><th>Ratings</th><th>Active subs</th><th style="width:110px;">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($plans as $p): ?>
        <?php
          $pid = (int)$p['id'];
          $name = trim((string)$p['name']);
          $cycle = $p['billing_cycle'] === 'yearly' ? '/yr' : '/mo';
          $locked = (int)$p['total_subs'] > 0;
        ?>
        <tr>
          <td>
            <div class="fw-semibold small"><?= e($name) ?></div>
            <div class="text-ex-muted small pdesc" title="<?= e($p['descriptions']) ?>"><?= e($p['descriptions']) ?></div>
          </td>
          <td class="small fw-semibold"><?= e($naira((int)$p['price'])) ?><?php if ((int)$p['price'] > 0): ?><span class="text-ex-muted fw-normal"><?= $cycle ?></span><?php endif; ?></td>
          <td class="small"><?= number_format((int)$p['active_listings']) ?></td>
          <td class="small"><?= (int)$p['photo_upload_limit'] ?></td>
          <td class="small"><?= number_format((int)$p['points']) ?></td>
          <td class="small"><?= $p['boosts'] === null ? '<span title="Unlimited">∞</span>' : number_format((int)$p['boosts']) ?></td>
          <td class="small"><?= e($p['agent_ratings'] ?: '—') ?></td>
          <td class="small"><?= number_format((int)$p['active_subs']) ?></td>
          <td>
            <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $pid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
            <?php if ($isSuper && !$locked): ?>
              <?= $actionForm($pid, 'delete', 'bi-trash', 'btn-outline-danger', 'Delete', [
                  'title' => 'Delete plan?',
                  'message' => 'The “' . $name . '” plan will be permanently deleted. This cannot be undone.',
                  'ok' => 'Yes, delete', 'tone' => 'danger']) ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($plans)): ?>
        <tr><td colspan="9" class="text-center text-ex-muted py-4">No plans yet. Add your first one.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <p class="small text-ex-muted mb-0"><i class="bi bi-info-circle"></i> A plan that has any subscription on record can’t be deleted, only edited.</p>
</div>

<!-- ================= PLAN MODAL (add + edit) ================= -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
    <form class="modal-content ux" id="editForm" novalidate>
      <?= Security::csrfField() ?>
      <input type="hidden" name="id" id="editId" value="0">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0" id="planModalTitle">Add plan</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-warning small py-2 d-none" id="subsWarn"><i class="bi bi-exclamation-triangle"></i> <span></span></div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label small mb-1" for="fName">Plan name</label>
            <input type="text" class="form-control form-control-sm" name="name" id="fName" maxlength="60" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-3 col-6">
            <label class="form-label small mb-1" for="fPrice">Price (₦)</label>
            <input type="number" class="form-control form-control-sm" name="price" id="fPrice" min="0" step="1" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-3 col-6">
            <label class="form-label small mb-1" for="fCycle">Billing</label>
            <select class="form-select form-select-sm" name="billing_cycle" id="fCycle">
              <?php foreach (PlanAdmin::CYCLES as $c): ?>
                <option value="<?= e($c) ?>"><?= e(ucfirst($c)) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"></div>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-3 col-6">
            <label class="form-label small mb-1" for="fListings">Active listings</label>
            <input type="number" class="form-control form-control-sm" name="active_listings" id="fListings" min="0" step="1" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-3 col-6">
            <label class="form-label small mb-1" for="fPhotos">Photos per listing</label>
            <input type="number" class="form-control form-control-sm" name="photo_upload_limit" id="fPhotos" min="1" max="100" step="1" required>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-3 col-6">
            <label class="form-label small mb-1" for="fPoints">Points granted</label>
            <input type="number" class="form-control form-control-sm" name="points" id="fPoints" min="0" step="1">
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-3 col-6">
            <label class="form-label small mb-1" for="fBoosts">Boosts</label>
            <input type="number" class="form-control form-control-sm" name="boosts" id="fBoosts" min="0" step="1">
            <div class="form-check small mt-1">
              <input class="form-check-input" type="checkbox" name="boosts_unlimited" value="1" id="fUnlimited">
              <label class="form-check-label" for="fUnlimited">Unlimited</label>
            </div>
            <div class="invalid-feedback"></div>
          </div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label small mb-1" for="fRatings">Agent ratings</label>
            <input type="text" class="form-control form-control-sm" name="agent_ratings" id="fRatings" maxlength="60" list="ratingOpts" placeholder="Not rated, Private or Public">
            <datalist id="ratingOpts">
              <?php foreach (PlanAdmin::RATING_VISIBILITY as $o): ?><option value="<?= e($o) ?>"><?php endforeach; ?>
            </datalist>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-md-6">
            <label class="form-label small mb-1" for="fSubmit">Button text</label>
            <input type="text" class="form-control form-control-sm" name="submit_text" id="fSubmit" maxlength="30" placeholder="Choose Regular" required>
            <div class="invalid-feedback"></div>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label small mb-1" for="fDesc">Short description</label>
          <input type="text" class="form-control form-control-sm" name="descriptions" id="fDesc" maxlength="500" placeholder="For active solo agents" required>
          <div class="invalid-feedback"></div>
        </div>
        <div>
          <label class="form-label small mb-1" for="fWhy">Why upgrade <span class="text-ex-muted">(optional)</span></label>
          <textarea class="form-control form-control-sm" name="why_upgrade" id="fWhy" rows="3" maxlength="1000"></textarea>
          <div class="invalid-feedback"></div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-ex-green btn-sm" id="editSave"><i class="bi bi-check2"></i> Save plan</button>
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
  const ENDPOINT = 'plans-ajax.php';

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

  /* ---------- Plan modal ---------- */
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
  const syncBoosts = () => {
    const un = form.elements.boosts_unlimited.checked;
    form.elements.boosts.disabled = un;
    if (un) form.elements.boosts.value = '';
  };
  form.elements.boosts_unlimited.addEventListener('change', syncBoosts);

  function fill(p) {
    form.elements.id.value = p.id;
    form.elements.name.value = p.name;
    form.elements.price.value = p.price;
    form.elements.billing_cycle.value = p.billing_cycle;
    form.elements.active_listings.value = p.active_listings;
    form.elements.photo_upload_limit.value = p.photo_upload_limit;
    form.elements.points.value = p.points;
    form.elements.boosts.value = p.boosts;
    form.elements.boosts_unlimited.checked = p.boosts_unlimited;
    form.elements.agent_ratings.value = p.agent_ratings;
    form.elements.submit_text.value = p.submit_text;
    form.elements.descriptions.value = p.descriptions;
    form.elements.why_upgrade.value = p.why_upgrade;
    syncBoosts();
  }

  function openAdd() {
    clearErrors();
    fill({id: 0, name: '', price: 0, billing_cycle: 'monthly', active_listings: 0, photo_upload_limit: 1, points: 0,
          boosts: 0, boosts_unlimited: false, agent_ratings: 'Not rated', submit_text: '', descriptions: '', why_upgrade: ''});
    $('#planModalTitle').textContent = 'Add plan';
    $('#subsWarn').classList.add('d-none');
    modal('editModal').show();
  }

  async function openEdit(id) {
    try {
      const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load plan.');
      clearErrors();
      fill(json.plan);
      $('#planModalTitle').textContent = 'Edit plan';
      const w = $('#subsWarn');
      if (json.plan.total_subs > 0) {
        w.querySelector('span').textContent = json.plan.total_subs + ' subscription(s) use this plan. Price changes only affect future purchases.';
        w.classList.remove('d-none');
      } else {
        w.classList.add('d-none');
      }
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
      toast(json.message || 'Could not save the plan.', 'error');
    } catch (err) {
      toast('Network error. Please try again.', 'error');
    }
    btn.disabled = false;
    btn.innerHTML = original;
  });

  /* ---------- Wiring ---------- */
  document.addEventListener('click', function (e) {
    if (e.target.closest('.js-add')) return openAdd();
    const ed = e.target.closest('.js-edit');
    if (ed) openEdit(ed.dataset.id);
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>