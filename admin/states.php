<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/LocationAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'States';
$adminActive = 'states.php';

$states = LocationAdmin::states();

$notices = [
    'deleted' => 'State deleted.',
];
$errors = [
    'invalid' => 'That request could not be processed. Please try again.',
    'notfound' => 'State not found.',
    'inuse' => 'This state cannot be deleted because listings or estates still use it (including trashed listings).',
    'failed' => 'Nothing was changed.',
];
$uxFlash = [
    'notice' => $notices[$_GET['notice'] ?? ''] ?? null,
    'error' => $errors[$_GET['error'] ?? ''] ?? null,
];

include __DIR__ . '/includes/admin-header.php';
?>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1">States</h1>
    <p class="text-ex-muted small mb-0">Top level of the location catalogue. Manage each state's LGAs from its row. <?= count($states) ?> total.</p>
  </div>
  <button type="button" class="btn btn-ex-green btn-sm js-add"><i class="bi bi-plus-lg"></i> Add state</button>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-0">
      <thead><tr><th>State</th><th>LGAs</th><th>Listings</th><th style="width:110px;">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($states as $s): ?>
        <?php $sid = (int)$s['id']; $inUse = (int)$s['listings'] > 0; ?>
        <tr>
          <td>
            <div class="fw-semibold small"><?= e($s['name']) ?></div>
            <div class="text-ex-muted small"><?= e($s['slug']) ?></div>
          </td>
          <td class="small"><a href="lgas.php?state=<?= $sid ?>" class="text-decoration-none"><?= (int)$s['lga_count'] ?> manage</a></td>
          <td class="small"><a href="properties.php?state=<?= $sid ?>" class="text-decoration-none"><?= number_format((int)$s['listings']) ?></a></td>
          <td class="text-nowrap">
            <button type="button" class="btn btn-outline-primary btn-sm js-edit" data-id="<?= $sid ?>" title="Edit"><i class="bi bi-pencil"></i></button>
            <form method="post" action="states-action.php" class="d-inline"
                  data-confirm="1"
                  data-confirm-title="Delete state?"
                  data-confirm-message="<?= e($s['name'] . ' and its ' . (int)$s['lga_count'] . ' LGA(s), with all their areas, will be permanently deleted. This cannot be undone.') ?>"
                  data-confirm-ok="Yes, delete"
                  data-confirm-tone="danger">
              <?= Security::csrfField() ?>
              <input type="hidden" name="id" value="<?= $sid ?>">
              <input type="hidden" name="action" value="delete">
              <button type="submit" class="btn btn-outline-danger btn-sm"
                      title="<?= $inUse ? 'In use by listings, cannot delete' : 'Delete' ?>"
                      <?= $inUse ? 'disabled' : '' ?>><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$states): ?>
        <tr><td colspan="4" class="text-center text-ex-muted py-4">No states yet.</td></tr>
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
        <h2 class="h6 fw-bold mb-0" id="editTitle">Add state</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small mb-1" for="fName">Name</label>
          <input type="text" class="form-control form-control-sm" name="name" id="fName" maxlength="100" required>
          <div class="invalid-feedback"></div>
        </div>
        <div>
          <label class="form-label small mb-1" for="fSlug">Slug</label>
          <input type="text" class="form-control form-control-sm" name="slug" id="fSlug" maxlength="100" placeholder="auto from name">
          <div class="invalid-feedback"></div>
          <div class="form-text d-none" id="slugWarn">Changing the slug may break existing URLs and filters.</div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-ex-green btn-sm" id="editSave"><i class="bi bi-check2"></i> <span id="editSaveLabel">Add state</span></button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/includes/ux.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const {$, modal, toast, slugify, formHelpers, submitForm} = UX;
  const ENDPOINT = 'states-ajax.php';
  const form = document.getElementById('editForm');
  const fh = formHelpers(form);
  let slugTouched = false;

  function setMode(editing) {
    $('#editTitle').textContent = editing ? 'Edit state' : 'Add state';
    $('#editSaveLabel').textContent = editing ? 'Save changes' : 'Add state';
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
      const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load state.');
      fh.clearErrors();
      form.elements.id.value = json.state.id;
      form.elements.name.value = json.state.name;
      form.elements.slug.value = json.state.slug;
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