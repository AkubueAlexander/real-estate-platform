<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/SettingAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Settings';
$adminActive = 'settings.php';

$all = SettingAdmin::all();
$custom = array_diff_key($all, SettingAdmin::FIELDS);

$val = static fn(string $k): string => (string)($all[$k]['value'] ?? '');
$fmtD = static fn(?string $d): string => $d ? date('M j, Y g:i A', strtotime($d)) : '—';

/** Latest change among the fields of one group. */
$groupUpdated = static function (string $group) use ($all): ?string {
    $latest = null;
    foreach (SettingAdmin::FIELDS as $k => $f) {
        if ($f['group'] === $group && isset($all[$k]) && ($latest === null || $all[$k]['updated_at'] > $latest)) {
            $latest = $all[$k]['updated_at'];
        }
    }
    return $latest;
};

$renderField = static function (string $key, array $f) use ($val): string {
    $id = 'f_' . $key;
    $v = $val($key);
    $help = !empty($f['help']) ? '<div class="form-text small">' . e($f['help']) . '</div>' : '';

    if ($f['type'] === 'toggle') {
        return '<div class="col-12"><div class="form-check form-switch">'
            . '<input class="form-check-input" type="checkbox" role="switch" name="' . e($key) . '" id="' . $id . '" value="1"'
            . ($v !== '' && $v !== '0' ? ' checked' : '') . ' data-initial="' . ($v !== '' && $v !== '0' ? '1' : '0') . '">'
            . '<label class="form-check-label fw-semibold small" for="' . $id . '">' . e($f['label']) . '</label></div>'
            . $help . '<div class="invalid-feedback d-block"></div></div>';
    }

    if ($f['type'] === 'currency') {
        $opts = SettingAdmin::CURRENCIES;
        if ($v !== '' && !in_array($v, $opts, true)) {
            array_unshift($opts, $v);
        }
        $html = '<select class="form-select form-select-sm" name="' . e($key) . '" id="' . $id . '">';
        foreach ($opts as $c) {
            $html .= '<option value="' . e($c) . '"' . ($c === $v ? ' selected' : '') . '>' . e($c) . '</option>';
        }
        $html .= '</select>';
        return '<div class="col-md-6"><label class="form-label small mb-1" for="' . $id . '">' . e($f['label']) . '</label>'
            . $html . $help . '<div class="invalid-feedback"></div></div>';
    }

    $type = match ($f['type']) {
        'email' => 'email',
        default => 'text',
    };
    $extra = in_array($f['type'], ['percent', 'money'], true) ? ' inputmode="decimal"' : '';
    $max = $f['type'] === 'text' ? (int)($f['max'] ?? 190) : ($f['type'] === 'email' ? 190 : 20);
    $placeholder = match ($f['type']) {
        'percent' => 'e.g. 5',
        'money' => 'e.g. 5000',
        default => '',
    };
    return '<div class="col-md-6"><label class="form-label small mb-1" for="' . $id . '">' . e($f['label']) . '</label>'
        . '<input type="' . $type . '" class="form-control form-control-sm" name="' . e($key) . '" id="' . $id . '" value="' . e($v) . '" maxlength="' . $max . '"' . $extra
        . ($placeholder !== '' ? ' placeholder="' . e($placeholder) . '"' : '') . '>'
        . $help . '<div class="invalid-feedback"></div></div>';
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
  .set-head{display:flex;align-items:center;gap:.6rem;margin-bottom:1rem}
  .set-head .ic{width:34px;height:34px;border-radius:10px;display:grid;place-items:center;background:#ecfdf3;color:#0f766e;font-size:1rem}
  .set-save{position:sticky;bottom:1rem;z-index:5;box-shadow:0 10px 30px rgba(16,24,40,.15)}
  .cs-val{max-width:360px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
</style>

<h1 class="h4 fw-bold text-ex-navy mb-1">Settings</h1>
<p class="text-ex-muted small mb-4">Site-wide values stored in the settings table. Every change is recorded in the audit log.</p>

<div id="uxToasts" aria-live="polite"></div>

<form id="settingsForm" novalidate>
  <?= Security::csrfField() ?>
  <input type="hidden" name="action" value="save">

  <?php foreach (SettingAdmin::GROUPS as $gKey => $g): ?>
    <?php $upd = $groupUpdated($gKey); ?>
    <div class="admin-card p-3 p-md-4 mb-3">
      <div class="set-head">
        <div class="ic"><i class="bi <?= e($g['icon']) ?>"></i></div>
        <div>
          <div class="fw-bold"><?= e($g['label']) ?></div>
          <div class="text-ex-muted small">Last changed <?= e($fmtD($upd)) ?></div>
        </div>
      </div>
      <div class="row g-3">
        <?php foreach (SettingAdmin::FIELDS as $key => $f): if ($f['group'] !== $gKey) continue; ?>
          <?= $renderField($key, $f) ?>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <div class="admin-card p-3 mb-4 set-save d-flex justify-content-between align-items-center gap-2">
    <span class="small text-ex-muted" id="dirtyNote">No unsaved changes.</span>
    <button type="submit" class="btn btn-ex-green btn-sm" id="saveBtn" disabled><i class="bi bi-check2"></i> Save changes</button>
  </div>
</form>

<div class="admin-card p-3 p-md-4">
  <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
    <div>
      <div class="fw-bold">Custom settings</div>
      <div class="text-ex-muted small">Extra keys your site or code reads. Values that look like secrets are hidden.</div>
    </div>
    <button type="button" class="btn btn-outline-primary btn-sm" id="addCustom"><i class="bi bi-plus-lg"></i> Add setting</button>
  </div>
  <div class="table-responsive">
    <table class="table admin-table mb-0">
      <thead><tr><th>Key</th><th>Value</th><th>Updated</th><th style="width:100px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($custom as $k => $row): $sens = SettingAdmin::isSensitive($k); ?>
        <tr>
          <td><code><?= e($k) ?></code></td>
          <td class="small cs-val"><?= $sens ? '<span class="text-ex-muted">••••••••</span>' : e((string)$row['value'] !== '' ? $row['value'] : '—') ?></td>
          <td class="small"><?= e($fmtD($row['updated_at'])) ?></td>
          <td>
            <button type="button" class="btn btn-outline-primary btn-sm js-cedit" title="Edit"
              data-key="<?= e($k) ?>" data-sensitive="<?= $sens ? '1' : '0' ?>" <?= $sens ? '' : 'data-value="' . e((string)$row['value']) . '"' ?>><i class="bi bi-pencil"></i></button>
            <button type="button" class="btn btn-outline-danger btn-sm js-cdelete" title="Delete" data-key="<?= e($k) ?>"><i class="bi bi-trash"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$custom): ?>
        <tr><td colspan="4" class="text-center text-ex-muted py-4">No custom settings.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= CUSTOM SETTING MODAL ================= -->
<div class="modal fade" id="customModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content ux" id="customForm" novalidate>
      <?= Security::csrfField() ?>
      <input type="hidden" name="action" value="custom_save">
      <input type="hidden" name="mode" id="cMode" value="add">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0" id="customTitle">Add setting</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small mb-1" for="cKey">Key</label>
          <input type="text" class="form-control form-control-sm" name="key" id="cKey" maxlength="100" placeholder="e.g. support_whatsapp" autocomplete="off">
          <div class="form-text small">Lowercase letters, numbers and underscores.</div>
          <div class="invalid-feedback"></div>
        </div>
        <div>
          <label class="form-label small mb-1" for="cValue">Value</label>
          <textarea class="form-control form-control-sm" name="value" id="cValue" rows="3" maxlength="<?= SettingAdmin::CUSTOM_VALUE_MAX ?>"></textarea>
          <div class="form-text small" id="cValueHelp"></div>
          <div class="invalid-feedback"></div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-ex-green btn-sm" id="customSave"><i class="bi bi-check2"></i> Save</button>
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
document.addEventListener('DOMContentLoaded', function () {
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
  const ENDPOINT = 'settings-ajax.php';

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

  /* ---------- Shared form helpers ---------- */
  const clearErrors = f => {
    f.querySelectorAll('.is-invalid').forEach(i => i.classList.remove('is-invalid'));
    f.querySelectorAll('.invalid-feedback').forEach(i => i.textContent = '');
  };
  const showErrors = (f, errs) => Object.entries(errs || {}).forEach(([name, msg]) => {
    const input = f.elements[name];
    if (!input) return;
    input.classList.add('is-invalid');
    const wrap = input.closest('.col-md-6, .col-12, .mb-3, div');
    const fb = wrap && wrap.querySelector('.invalid-feedback');
    if (fb) fb.textContent = msg;
  });
  async function post(formData) {
    const res = await fetch(ENDPOINT, {method: 'POST', body: formData, headers: {'Accept': 'application/json'}});
    const json = await res.json().catch(() => ({}));
    return {ok: res.ok && json.ok, json};
  }

  /* ---------- Main settings form ---------- */
  const form = document.getElementById('settingsForm');
  const saveBtn = $('#saveBtn');
  const snapshot = () => JSON.stringify([...new FormData(form).entries()].filter(([k]) => k !== 'csrf_token'));
  let initial = snapshot();

  function updateDirty() {
    const dirty = snapshot() !== initial;
    saveBtn.disabled = !dirty;
    $('#dirtyNote').textContent = dirty ? 'You have unsaved changes.' : 'No unsaved changes.';
  }
  form.addEventListener('input', updateDirty);
  form.addEventListener('change', updateDirty);

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    clearErrors(form);

    const maint = form.elements.maintenance_mode;
    if (maint && maint.checked && maint.dataset.initial === '0') {
      const yes = await confirmBox({
        title: 'Turn on maintenance mode?',
        message: 'If your site honours this flag, public pages may become unavailable to visitors until you turn it off.',
        ok: 'Yes, turn it on', tone: 'warning'
      });
      if (!yes) return;
    }

    const original = saveBtn.innerHTML;
    saveBtn.disabled = true;
    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving…';
    try {
      const {ok, json} = await post(new FormData(form));
      if (ok) {
        toast(json.message, 'success');
        if (json.changed) setTimeout(() => location.reload(), 900);
        else { saveBtn.innerHTML = original; updateDirty(); }
        return;
      }
      showErrors(form, json.errors);
      toast(json.message || 'Could not save settings.', 'error');
    } catch (err) {
      toast('Network error. Please try again.', 'error');
    }
    saveBtn.innerHTML = original;
    updateDirty();
  });

  /* ---------- Custom settings ---------- */
  const cForm = document.getElementById('customForm');

  function openCustom(mode, key = '', value = '', sensitive = false) {
    clearErrors(cForm);
    cForm.elements.mode.value = mode;
    cForm.elements.key.value = key;
    cForm.elements.key.readOnly = mode === 'edit';
    cForm.elements.value.value = value;
    cForm.elements.value.placeholder = sensitive ? 'Hidden. Type a new value to replace it.' : '';
    $('#cValueHelp').textContent = sensitive ? 'Leave blank to keep the current value.' : '';
    $('#customTitle').textContent = mode === 'edit' ? 'Edit setting' : 'Add setting';
    modal('customModal').show();
  }

  $('#addCustom').addEventListener('click', () => openCustom('add'));

  cForm.addEventListener('submit', async function (e) {
    e.preventDefault();
    clearErrors(cForm);
    const btn = $('#customSave');
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving…';
    try {
      const {ok, json} = await post(new FormData(cForm));
      if (ok) {
        modal('customModal').hide();
        toast(json.message, 'success');
        setTimeout(() => location.reload(), 900);
        return;
      }
      showErrors(cForm, json.errors);
      toast(json.message || 'Could not save.', 'error');
    } catch (err) {
      toast('Network error. Please try again.', 'error');
    }
    btn.disabled = false;
    btn.innerHTML = original;
  });

  document.addEventListener('click', async function (e) {
    const ed = e.target.closest('.js-cedit');
    if (ed) return openCustom('edit', ed.dataset.key, ed.dataset.value || '', ed.dataset.sensitive === '1');

    const del = e.target.closest('.js-cdelete');
    if (del) {
      const key = del.dataset.key;
      const yes = await confirmBox({
        title: 'Delete setting?',
        message: '“' + key + '” will be removed. Anything that reads it will get no value. This cannot be undone.',
        ok: 'Yes, delete', tone: 'danger'
      });
      if (!yes) return;
      const fd = new FormData();
      fd.append('csrf_token', form.elements.csrf_token.value);
      fd.append('action', 'custom_delete');
      fd.append('key', key);
      try {
        const {ok, json} = await post(fd);
        if (ok) { toast(json.message, 'success'); setTimeout(() => location.reload(), 900); }
        else toast(json.message || 'Could not delete.', 'error');
      } catch (err) { toast('Network error. Please try again.', 'error'); }
    }
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>