<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/CommercialCatalogAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Commercial Categories';
$adminActive = 'commercial-categories.php';

$cats = CommercialCatalogAdmin::categories();

$notices = [
    'activated' => 'Category activated.',
    'deactivated' => 'Category deactivated.',
    'deleted' => 'Category and its subcategories deleted.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'Category not found.',
    'inuse' => 'This category cannot be deleted because listings use its subcategories. Deactivate it instead.',
    'failed' => 'Nothing was changed.',
];
$notice = $notices[$_GET['notice'] ?? ''] ?? null;
$error = $errors[$_GET['error'] ?? ''] ?? null;

/**
 * Action form. $confirm = ['title' =>, 'message' =>, 'ok' =>, 'tone' => warning|danger|success]
 * The custom confirm dialog (JS below) intercepts forms carrying data-confirm.
 */
$actionForm = static function (int $id, string $action, string $icon, string $btn, string $title, ?array $confirm = null, bool $disabled = false): string {
    $attrs = '';
    if ($confirm) {
        $attrs = ' data-confirm="1"'
            . ' data-confirm-title="' . e($confirm['title']) . '"'
            . ' data-confirm-message="' . e($confirm['message']) . '"'
            . ' data-confirm-ok="' . e($confirm['ok']) . '"'
            . ' data-confirm-tone="' . e($confirm['tone'] ?? 'warning') . '"';
    }
    return '<form method="post" action="commercial-categories-action.php" class="d-inline"' . $attrs . '>'
        . Security::csrfField()
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<button type="submit" class="btn ' . $btn . ' btn-sm" title="' . e($title) . '"' . ($disabled ? ' disabled' : '') . '><i class="bi ' . $icon . '"></i></button>'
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

  .modal-content.ux{border:0;border-radius:18px;box-shadow:0 24px 60px rgba(16,24,40,.25)}
</style>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1">Commercial Categories</h1>
    <p class="text-ex-muted small mb-0">Top-level categories for commercial listings. Manage their subcategories from each row. <?= count($cats) ?> total.</p>
  </div>
  <button type="button" class="btn btn-ex-green btn-sm js-add"><i class="bi bi-plus-lg"></i> Add category</button>
</div>

<div id="uxToasts" aria-live="polite"></div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-0">
      <thead><tr><th>Category</th><th>Sub</th><th>Listings</th><th>Order</th><th>Status</th><th style="width:170px;">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($cats as $c): ?>
        <?php $cid = (int)$c['id']; $active = !empty($c['is_active']); $inUse = (int)$c['listings'] > 0; ?>
        <tr>
          <td>
            <div class="fw-semibold small"><?= e($c['name']) ?></div>
            <div class="text-ex-muted small"><?= e($c['slug']) ?></div>
          </td>
          <td class="small"><a href="commercial-subcategories.php?category=<?= $cid ?>" class="text-decoration-none"><?= (int)$c['sub_count'] ?> manage</a></td>
          <td class="small"><?= number_format((int)$c['listings']) ?></td>
          <td class="small"><?= (int)$c['sort_order'] ?></td>
          <td>
            <span class="badge bg-<?= $active ? 'success' : 'secondary' ?>-subtle text-<?= $active ? 'success' : 'secondary' ?>"><?= $active ? 'Active' : 'Inactive' ?></span>
          </td>
          <td class="text-nowrap">
            <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $cid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
            <?php if ($active): ?>
              <?= $actionForm($cid, 'toggle', 'bi-toggle-on', 'btn-outline-warning', 'Deactivate', [
                  'title' => 'Deactivate category?',
                  'message' => $c['name'] . ' will be marked inactive. You can activate it again later.',
                  'ok' => 'Yes, deactivate', 'tone' => 'warning']) ?>
            <?php else: ?>
              <?= $actionForm($cid, 'toggle', 'bi-toggle-off', 'btn-outline-success', 'Activate', [
                  'title' => 'Activate category?',
                  'message' => $c['name'] . ' will be marked active again.',
                  'ok' => 'Yes, activate', 'tone' => 'success']) ?>
            <?php endif; ?>
            <?= $actionForm($cid, 'delete', 'bi-trash', 'btn-outline-danger',
                $inUse ? 'In use by listings, cannot delete' : 'Delete', [
                  'title' => 'Delete category?',
                  'message' => $c['name'] . ' and all its subcategories will be permanently deleted. This cannot be undone.',
                  'ok' => 'Yes, delete', 'tone' => 'danger'], $inUse) ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$cats): ?>
        <tr><td colspan="6" class="text-center text-ex-muted py-4">No categories yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= ADD / EDIT MODAL ================= -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content ux" id="editForm" novalidate>
      <?= Security::csrfField() ?>
      <input type="hidden" name="id" value="0">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0" id="editTitle">Add category</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small mb-1" for="fName">Name</label>
          <input type="text" class="form-control form-control-sm" name="name" id="fName" maxlength="120" required>
          <div class="invalid-feedback"></div>
        </div>
        <div class="mb-3">
          <label class="form-label small mb-1" for="fSlug">Slug</label>
          <input type="text" class="form-control form-control-sm" name="slug" id="fSlug" maxlength="140" placeholder="auto from name">
          <div class="invalid-feedback"></div>
          <div class="form-text d-none" id="slugWarn">Changing the slug may break existing URLs and filters.</div>
        </div>
        <div class="mb-3">
          <label class="form-label small mb-1" for="fSort">Sort order</label>
          <input type="number" class="form-control form-control-sm" name="sort_order" id="fSort" value="0" min="0" max="9999" step="1">
          <div class="invalid-feedback"></div>
        </div>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="is_active" id="fActive" value="1" checked>
          <label class="form-check-label small" for="fActive">Active</label>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-ex-green btn-sm" id="editSave"><i class="bi bi-check2"></i> <span id="editSaveLabel">Add category</span></button>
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
  const ENDPOINT = 'commercial-categories-ajax.php';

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

  /* ---------- Add / Edit modal ---------- */
  const form = document.getElementById('editForm');
  const slugify = s => s.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  let slugTouched = false;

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

  function setMode(editing) {
    $('#editTitle').textContent = editing ? 'Edit category' : 'Add category';
    $('#editSaveLabel').textContent = editing ? 'Save changes' : 'Add category';
    $('#slugWarn').classList.toggle('d-none', !editing);
  }

  function openAdd() {
    clearErrors();
    form.reset();
    form.elements.id.value = 0;
    form.elements.sort_order.value = 0;
    form.elements.is_active.checked = true;
    slugTouched = false;
    setMode(false);
    modal('editModal').show();
  }

  async function openEdit(id) {
    try {
      const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load category.');
      const c = json.category;
      clearErrors();
      form.elements.id.value = c.id;
      form.elements.name.value = c.name;
      form.elements.slug.value = c.slug;
      form.elements.sort_order.value = c.sort_order;
      form.elements.is_active.checked = c.is_active;
      slugTouched = true;
      setMode(true);
      modal('editModal').show();
    } catch (err) { toast(err.message, 'error'); }
  }

  // Auto-fill the slug from the name until the admin edits the slug by hand.
  form.elements.name.addEventListener('input', () => {
    if (!slugTouched) form.elements.slug.value = slugify(form.elements.name.value);
  });
  form.elements.slug.addEventListener('input', () => { slugTouched = true; });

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
    if (e.target.closest('.js-add')) return openAdd();
    const ed = e.target.closest('.js-edit');
    if (ed) return openEdit(ed.dataset.id);
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>