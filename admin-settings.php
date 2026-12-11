<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Settings.php';

Auth::requireRole(STAFF_ROLES);

$pageTitle = 'Settings';
$adminActive = 'admin-settings.php';

$settings = Settings::all();

$knownKeys = [
    'site_name' => 'Site Name',
    'site_email' => 'Support Email',
    'site_phone' => 'Support Phone',
    'commission_rate_agent' => 'Default Agent Commission (%)',
    'commission_rate_platform' => 'Default Platform Commission (%)',
    'featured_listing_price' => 'Featured Listing Price (NGN)',
    'verification_fee' => 'Verification Fee (NGN)',
    'maintenance_mode' => 'Maintenance Mode (1/0)',
];

include __DIR__ . '/includes/admin-header.php';
?>

<h1 class="h4 fw-bold text-ex-navy mb-1">Settings</h1>
<p class="text-ex-muted small mb-4">Platform-wide configuration key/value pairs.</p>

<div class="admin-card p-3 mb-3">
  <h6 class="fw-bold mb-3">Known Settings</h6>
  <form method="post" action="<?= url('admin-settings-action.php') ?>">
    <?= Security::csrfField() ?>
    <input type="hidden" name="action" value="save_known">
    <div class="row g-3">
      <?php foreach ($knownKeys as $key => $label): ?>
      <div class="col-md-6">
        <label class="form-label small mb-1"><?= e($label) ?></label>
        <input type="text" name="settings[<?= e($key) ?>]" class="form-control form-control-sm" value="<?= e($settings[$key] ?? '') ?>">
      </div>
      <?php endforeach; ?>
    </div>
    <button class="btn btn-ex-green btn-sm mt-3" type="submit"><i class="bi bi-save"></i> Save Settings</button>
  </form>
</div>

<div class="admin-card p-3">
  <h6 class="fw-bold mb-3">All Settings</h6>
  <div class="table-responsive mb-3">
    <table class="table admin-table mb-0">
      <thead><tr><th>Key</th><th>Value</th><th style="width:80px;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($settings as $key => $value): ?>
        <tr>
          <td class="small font-monospace"><?= e($key) ?></td>
          <td class="small text-truncate" style="max-width:320px;display:table-cell;"><?= e($value) ?></td>
          <td>
            <form method="post" action="<?= url('admin-settings-action.php') ?>" onsubmit="return confirm('Delete this setting?');">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="key" value="<?= e($key) ?>">
              <button class="btn btn-outline-danger btn-sm" title="Delete"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($settings)): ?>
        <tr><td colspan="3" class="text-center text-ex-muted py-4">No settings configured yet.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <h6 class="fw-bold mb-2">Add New Setting</h6>
  <form class="row g-2 align-items-end" method="post" action="<?= url('admin-settings-action.php') ?>">
    <?= Security::csrfField() ?>
    <input type="hidden" name="action" value="add">
    <div class="col-md-4">
      <label class="form-label small mb-1">Key</label>
      <input type="text" name="key" class="form-control form-control-sm" required pattern="[a-z0-9_]+" placeholder="e.g. custom_setting_key">
    </div>
    <div class="col-md-6">
      <label class="form-label small mb-1">Value</label>
      <input type="text" name="value" class="form-control form-control-sm">
    </div>
    <div class="col-md-2">
      <button class="btn btn-outline-secondary btn-sm w-100" type="submit"><i class="bi bi-plus-lg"></i> Add</button>
    </div>
  </form>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
