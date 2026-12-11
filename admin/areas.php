<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/LocationAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$lgaId = (int)($_GET['lga'] ?? 0);
$lga = $lgaId > 0 ? LocationAdmin::lga($lgaId) : null;
if (!$lga) {
    header('Location: states.php');
    exit;
}

$pageTitle = $lga['name'] . ' · Areas';
$adminActive = 'states.php';

$keyword = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$areas = LocationAdmin::areas($lgaId, $keyword, $page, $perPage);
$total = LocationAdmin::areaCount($lgaId, $keyword);

$notices = [
    'deleted' => 'Area deleted.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'Area not found.',
    'inuse' => 'This area cannot be deleted because listings or estates still use it (including trashed listings).',
    'failed' => 'Nothing was changed.',
];
$uxFlash = [
    'notice' => $notices[$_GET['notice'] ?? ''] ?? null,
    'error' => $errors[$_GET['error'] ?? ''] ?? null,
];

$returnQuery = (string)($_SERVER['QUERY_STRING'] ?? '');

include __DIR__ . '/includes/admin-header.php';
?>

<a href="lgas.php?state=<?= (int)$lga['state_id'] ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> <?= e($lga['state_name']) ?> LGAs</a>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-4 mt-1">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1"><?= e($lga['name']) ?> <span class="text-ex-muted fs-6 fw-normal">areas</span></h1>
    <p class="text-ex-muted small mb-0"><?= e($lga['state_name']) ?> · <?= number_format($total) ?> <?= $keyword !== '' ? 'matching' : 'total' ?>.</p>
  </div>
  <button type="button" class="btn btn-ex-green btn-sm js-add"><i class="bi bi-plus-lg"></i> Add area</button>
</div>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <input type="hidden" name="lga" value="<?= $lgaId ?>">
    <div class="col-md-9">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Area name or slug" value="<?= e($keyword) ?>">
    </div>
    <div class="col-md-3">
      <button class="btn btn-ex-green btn-sm w-100" type="submit"><i class="bi bi-search"></i> Filter</button>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead><tr><th>Area</th><th>Listings</th><th style="width:110px;">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($areas as $a): ?>
        <?php $aid = (int)$a['id']; $inUse = (int)$a['listings'] > 0; ?>
        <tr>
          <td>
            <div class="fw-semibold small"><?= e($a['name']) ?></div>
            <div class="text-ex-muted small"><?= e($a['slug']) ?></div>
          </td>
          <td class="small"><a href="properties.php?area=<?= $aid ?>" class="text-decoration-none"><?= number_format((int)$a['listings']) ?></a></td>
          <td class="text-nowrap">
            <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $aid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
            <form method="post" action="areas-action.php" class="d-inline"
                  data-confirm="1"
                  data-confirm-title="Delete area?"
                  data-confirm-message="<?= e($a['name'] . ' will be permanently deleted. This cannot be undone.') ?>"
                  data-confirm-ok="Yes, delete"
                  data-confirm-tone="danger">
              <?= Security::csrfField() ?>
              <input type="hidden" name="lga" value="<?= $lgaId ?>">
              <input type="hidden" name="id" value="<?= $aid ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="return" value="<?= e($returnQuery) ?>">
              <button type="submit" class="btn btn-outline-danger btn-sm"
                      title="<?= $inUse ? 'In use by listings, cannot delete' : 'Delete' ?>"
                      <?= $inUse ? 'disabled' : '' ?>><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$areas): ?>
        <tr><td colspan="3" class="text-center text-ex-muted py-4">No areas found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($page, $total, $perPage) ?>
</div>

<!-- ================= ADD / EDIT MODAL ================= -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content ux" id="editForm" novalidate>
      <?= Security::csrfField() ?>
      <input type="hidden" name="lga" value="<?= $lgaId ?>">
      <input type="hidden" name="id" value="0">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0" id="editTitle">Add area</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small mb-1" for="fName">Name</label>
          <input type="text" class="form-control form-control-sm" name="name" id="fName" maxlength="120" required>
          <div class="invalid-feedback"></div>
        </div>
        <div>
          <label class="form-label small mb-1" for="fSlug">Slug</label>
          <input type="text" class="form-control form-control-sm" name="slug" id="fSlug" maxlength="120" placeholder="auto from name">
          <div class="invalid-feedback"></div>
          <div class="form-text d-none" id="slugWarn">Changing the slug may break existing URLs and filters.</div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-ex-green btn-sm" id="editSave"><i class="bi bi-check2"></i> <span id="editSaveLabel">Add area</span></button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/includes/ux.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const {$, modal, toast, slugify, formHelpers, submitForm} = UX;
  const ENDPOINT = 'areas-ajax.php';
  const LGA_ID = <?= $lgaId ?>;
  const form = document.getElementById('editForm');
  const fh = formHelpers(form);
  let slugTouched = false;

  function setMode(editing) {
    $('#editTitle').textContent = editing ? 'Edit area' : 'Add area';
    $('#editSaveLabel').textContent = editing ? 'Save changes' : 'Add area';
    $('#slugWarn').classList.toggle('d-none', !editing);
  }

  function openAdd() {
    fh.clearErrors();
    form.reset();
    form.elements.id.value = 0;
    slugTouched = false;
    setMode(false);
    modal('editModal').show();
  }

  async function openEdit(id) {
    try {
      const url = ENDPOINT + '?id=' + encodeURIComponent(id) + '&lga=' + LGA_ID;
      const res = await fetch(url, {headers: {'Accept': 'application/json'}});
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load area.');
      fh.clearErrors();
      form.elements.id.value = json.area.id;
      form.elements.name.value = json.area.name;
      form.elements.slug.value = json.area.slug;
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

  form.addEventListener('submit', e => {
    e.preventDefault();
    submitForm(form, ENDPOINT, $('#editSave'), 'editModal');
  });

  document.addEventListener('click', function (e) {
    if (e.target.closest('.js-add')) return openAdd();
    const ed = e.target.closest('.js-edit');
    if (ed) return openEdit(ed.dataset.id);
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>