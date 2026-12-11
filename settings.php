<?php
require_once __DIR__ . '/core/bootstrap.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user = Auth::user();

// ---- flash/session messaging ----
$success = $_GET['success'] ?? null; // 'profile' or 'password'
$errors  = $_SESSION['errors'] ?? [];
unset($_SESSION['errors']);

$avatarUrl = !empty($user['profile_photo'])
    ? 'uploads/profile-pictures/' . $user['profile_photo']
    : 'https://ui-avatars.com/api/?name=' . urlencode($user['full_name']) . '&background=0A2647&color=fff';

if (!function_exists('oldd')) {
    function oldd($field, $user) {
        return htmlspecialchars($_SESSION['oldd'][$field] ?? $user[$field] ?? '', ENT_QUOTES);
    }
}

// ---- Sidebar layout ----
$pageTitle     = 'Account Settings';
$adminActive   = 'setting.php'; // match the sidebar link's filename
$allowedRoles  = ['agent', 'agency_owner', 'agency_manager', 'developer'];

$dashboard = $user['role'] == 'agent' ? 'dashboard-agent' : 'dashboard-agency';

$navItems = [
  [$dashboard, 'bi-speedometer2', 'Dashboard'],
  ['my-listings.php', 'bi-buildings', 'My Listings'],
  ['property-form.php', 'bi-plus-circle', 'Add Property'],
  ['inspections.php', 'bi-calendar-check', 'Inspections'],
  ['home-ads.php', 'bi-megaphone', 'Homepage Ads'],
  ['listing-ads.php', 'bi-badge-ad', 'Listing Page Ads'],
  ['billing.php', 'bi-coin', 'Billing & Points'],
  ['messages.php', 'bi-chat-dots', 'Messages'],
  ['settings.php', 'bi-gear', 'Settings'],
];
include __DIR__ . '/includes/admin-header.php';
?>

<style>
.settings-card { border-radius: 14px; }
.ex-btn-primary {
  background: var(--ex-navy);
  border-color: var(--ex-navy);
  color: #fff;
}
.ex-btn-primary:hover {
  background: var(--ex-green);
  border-color: var(--ex-green);
  color: #fff;
}
.ex-btn-outline {
  border: 1px solid var(--ex-navy);
  color: var(--ex-navy);
  background: transparent;
}
.ex-btn-outline:hover {
  background: var(--ex-navy);
  color: #fff;
}
.ex-badge-verified {
  background: var(--ex-green-light);
  color: var(--ex-green);
}
.ex-badge-pending {
  background: #fdf3e0;
  color: var(--ex-emerald);
}
.form-label { font-weight: 500; color: var(--ex-navy); }
.form-control:focus {
  border-color: var(--ex-green);
  box-shadow: 0 0 0 0.2rem rgba(18, 128, 92, 0.15);
}
</style>

<div class="mb-4">
  <h4 class="fw-bold mb-1">Account Settings</h4>
  <p class="text-ex-muted mb-0">Manage your profile information and password.</p>
</div>

<?php if ($success === 'profile'): ?>
  <div class="alert alert-success d-flex align-items-center gap-2" role="alert">
    <i class="bi bi-check-circle-fill"></i> Your profile was updated successfully.
  </div>
<?php elseif ($success === 'password'): ?>
  <div class="alert alert-success d-flex align-items-center gap-2" role="alert">
    <i class="bi bi-check-circle-fill"></i> Your password was changed successfully.
  </div>
<?php endif; ?>

<div class="row g-4">

  <!-- ================= PROFILE INFO ================= -->
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm settings-card">
      <div class="card-body p-4">
        <h6 class="fw-bold mb-4" style="color:var(--ex-navy)">
          <i class="bi bi-person-circle me-1"></i> Profile Information
        </h6>

        <form action="setting" method="POST" enctype="multipart/form-data" novalidate>
          <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

          <!-- Avatar -->
          <div class="d-flex align-items-center gap-3 mb-4">
            <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="Profile photo"
                 class="rounded-circle border" width="72" height="72" style="object-fit:cover">
            <div>
              <label class="btn btn-sm ex-btn-outline mb-1" for="profile_photo">
                <i class="bi bi-upload me-1"></i> Change photo
              </label>
              <input class="form-control d-none" type="file" id="profile_photo"
                     name="profile_photo" accept="image/png,image/jpeg,image/webp">
              <div class="form-text mb-0">JPG, PNG or WEBP. Max 5MB.</div>
              <?php if (!empty($errors['profile_photo'])): ?>
                <div class="text-danger small mt-1"><?= htmlspecialchars($errors['profile_photo']) ?></div>
              <?php endif; ?>
            </div>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="full_name">Full Name</label>
              <input type="text" class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>"
                     id="full_name" name="full_name" maxlength="150"
                     value="<?= oldd('full_name', $user) ?>" required>
              <?php if (!empty($errors['full_name'])): ?>
                <div class="invalid-feedback"><?= htmlspecialchars($errors['full_name']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label class="form-label" for="email">
                Email
                <?php if (!empty($user['email_verified'])): ?>
                  <span class="badge rounded-pill ex-badge-verified ms-1"><i class="bi bi-patch-check-fill"></i> Verified</span>
                <?php else: ?>
                  <span class="badge rounded-pill ex-badge-pending ms-1">Unverified</span>
                <?php endif; ?>
              </label>
              <input type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                     id="email" name="email" maxlength="190"
                     value="<?= oldd('email', $user) ?>" required>
              <?php if (!empty($errors['email'])): ?>
                <div class="invalid-feedback"><?= htmlspecialchars($errors['email']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label class="form-label" for="phone">Phone Number</label>
              <input type="tel" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                     id="phone" name="phone" maxlength="20"
                     value="<?= oldd('phone', $user) ?>" placeholder="+234 801 000 0000">
              <?php if (!empty($errors['phone'])): ?>
                <div class="invalid-feedback"><?= htmlspecialchars($errors['phone']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label class="form-label" for="whatsapp">WhatsApp Number</label>
              <input type="tel" class="form-control <?= isset($errors['whatsapp']) ? 'is-invalid' : '' ?>"
                     id="whatsapp" name="whatsapp" maxlength="20"
                     value="<?= oldd('whatsapp', $user) ?>" placeholder="Optional, if different from phone">
              <?php if (!empty($errors['whatsapp'])): ?>
                <div class="invalid-feedback"><?= htmlspecialchars($errors['whatsapp']) ?></div>
              <?php endif; ?>
            </div>
          </div>

          <div class="text-end mt-4">
            <button type="submit" class="btn ex-btn-primary px-4" name="profileUpdate">
              <i class="bi bi-check2 me-1"></i> Save Changes
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ================= PASSWORD ================= -->
    <div class="card border-0 shadow-sm settings-card mt-4">
      <div class="card-body p-4">
        <h6 class="fw-bold mb-4" style="color:var(--ex-navy)">
          <i class="bi bi-shield-lock me-1"></i> Change Password
        </h6>

        <form action="setting" method="POST" novalidate>
          <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

          <div class="row g-3">
            <div class="col-12">
              <label class="form-label" for="current_password">Current Password</label>
              <input type="password" class="form-control <?= isset($errors['current_password']) ? 'is-invalid' : '' ?>"
                     id="current_password" name="current_password" required>
              <?php if (!empty($errors['current_password'])): ?>
                <div class="invalid-feedback"><?= htmlspecialchars($errors['current_password']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label class="form-label" for="new_password">New Password</label>
              <input type="password" class="form-control <?= isset($errors['new_password']) ? 'is-invalid' : '' ?>"
                     id="new_password" name="new_password" minlength="8" required>
              <?php if (!empty($errors['new_password'])): ?>
                <div class="invalid-feedback"><?= htmlspecialchars($errors['new_password']) ?></div>
              <?php endif; ?>
            </div>

            <div class="col-md-6">
              <label class="form-label" for="new_password_confirmation">Confirm New Password</label>
              <input type="password" class="form-control"
                     id="new_password_confirmation" name="new_password_confirmation" minlength="8" required>
            </div>
          </div>

          <div class="text-end mt-4">
            <button type="submit" class="btn ex-btn-primary px-4" name="updatePasssword">
              <i class="bi bi-key me-1"></i> Update Password
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ================= ACCOUNT INFO (read-only) ================= -->
  <div class="col-lg-4">
    <div class="card border-0 shadow-sm settings-card">
      <div class="card-body p-4">
        <h6 class="fw-bold mb-4" style="color:var(--ex-navy)">
          <i class="bi bi-info-circle me-1"></i> Account Info
        </h6>

        <ul class="list-unstyled mb-0 ex-info-list">
          <li class="d-flex justify-content-between py-2 border-bottom">
            <span class="text-muted">Role</span>
            <span class="fw-semibold text-capitalize"><?= htmlspecialchars(str_replace('_', ' ', $user['role'])) ?></span>
          </li>
          <li class="d-flex justify-content-between py-2 border-bottom">
            <span class="text-muted">Status</span>
            <span class="badge rounded-pill <?= $user['status'] === 'active' ? 'ex-badge-verified' : 'ex-badge-pending' ?> text-capitalize">
              <?= htmlspecialchars($user['status']) ?>
            </span>
          </li>
          <li class="d-flex justify-content-between py-2 border-bottom">
            <span class="text-muted">Member Since</span>
            <span class="fw-semibold"><?= date('M j, Y', strtotime($user['created_at'])) ?></span>
          </li>
          <li class="d-flex justify-content-between py-2">
            <span class="text-muted">Last Login</span>
            <span class="fw-semibold">
              <?= !empty($user['last_login_at']) ? date('M j, Y g:ia', strtotime($user['last_login_at'])) : '—' ?>
            </span>
          </li>
        </ul>

        <p class="text-muted small mt-3 mb-0">
          <i class="bi bi-lock-fill me-1"></i> Role and status are managed by an administrator and can't be changed here.
        </p>
      </div>
    </div>
  </div>

</div>

<script>
  // Live avatar preview on file select
  document.getElementById('profile_photo')?.addEventListener('change', function (e) {
    const file = e.target.files[0];
    if (!file) return;
    const img = document.querySelector('img[alt="Profile photo"]');
    if (img) img.src = URL.createObjectURL(file);
  });
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>