<?php
require_once __DIR__ . '/core/bootstrap.php';

if (Auth::check()) redirect('index.php');

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$email = $_GET['email'] ?? $_POST['email'] ?? '';

$pdo = Database::connection();
$reset = null;
if ($token !== '') {
    $stmt = $pdo->prepare(
        'SELECT pr.*, u.email, u.full_name FROM password_resets pr
         JOIN users u ON u.id = pr.user_id
         WHERE pr.token = ? AND u.email = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([$token, strtolower(trim($email))]);
    $reset = $stmt->fetch();
}

$errors = [];
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reset) {
    $v = Validator::make($_POST)
        ->required('password')->min('password', 8)
        ->matches('password_confirm', 'password', 'Passwords');

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($_POST['password'], PASSWORD_DEFAULT), $reset['user_id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([$reset['id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$reset['user_id']]);
            $pdo->prepare('INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address) VALUES (?,?,?,?,?,?)')
                ->execute([$reset['user_id'], 'password_reset', 'auth', 'users', $reset['user_id'], $_SERVER['REMOTE_ADDR'] ?? '']);
            $pdo->commit();
            $done = true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            $errors['general'][] = 'Something went wrong. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reset Password - EstateXchange</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?= asset('css/site.css') ?>" rel="stylesheet">
</head>
<body class="auth-page">
<div class="auth-split">
  <div class="auth-left d-none d-lg-flex">
    <div class="auth-left-inner">
      <div class="d-flex align-items-center gap-2 mb-5">
        <span class="navbar-brand-mark"><i class="bi bi-house-door-fill"></i></span>
        <div>
          <div class="fw-bold text-white fs-5">Estate<span class="text-ex-green">Xchange</span></div>
          <div class="auth-left-sub">Real Estate Platform</div>
        </div>
      </div>
      <div class="auth-eyebrow mb-2">Account Recovery</div>
      <h1 class="auth-headline mb-3">Choose a <span class="text-ex-green">New Password</span></h1>
      <p class="auth-left-text mb-5">Pick a strong password you don't use anywhere else to keep your account secure.</p>
      <div class="row g-3">
        <div class="col-6"><div class="auth-feature"><i class="bi bi-house-check"></i><span>Verified Agents</span></div></div>
        <div class="col-6"><div class="auth-feature"><i class="bi bi-shield-check"></i><span>Trusted Agents</span></div></div>
        <div class="col-6"><div class="auth-feature"><i class="bi bi-hand-thumbs-up"></i><span>Secure Transactions</span></div></div>
        <div class="col-6"><div class="auth-feature"><i class="bi bi-graph-up-arrow"></i><span>Growing Communities</span></div></div>
      </div>
      <div class="auth-left-footer">
        <i class="bi bi-geo-alt-fill text-ex-green"></i> Making Real Estate globally
      </div>
    </div>
  </div>

  <div class="auth-right">
    <div class="auth-card">
      <div class="text-center mb-4">
        <div class="d-inline-flex align-items-center gap-2 d-lg-none mb-3">
          <span class="navbar-brand-mark"><i class="bi bi-house-door-fill"></i></span>
          <span class="fw-bold fs-5">Estate<span class="text-ex-green">Xchange</span></span>
        </div>
        <div class="auth-icon-badge mb-3"><i class="bi bi-shield-lock"></i></div>
        <h4 class="fw-bold text-ex-navy mb-1">Reset Password</h4>
        <p class="text-ex-muted small mb-0">Create a new password for your account.</p>
      </div>

      <?php if (!$reset && !$done): ?>
        <div class="alert alert-danger small"><i class="bi bi-exclamation-triangle"></i> This reset link is invalid or has expired. Please request a new one.</div>
        <a href="<?= url('forgot-password.php') ?>" class="btn btn-ex-green w-100 py-2 fw-semibold">Request New Link</a>
      <?php elseif ($done): ?>
        <div class="alert alert-success small"><i class="bi bi-check-circle"></i> Your password has been reset successfully.</div>
        <a href="<?= url('login.php') ?>" class="btn btn-ex-green w-100 py-2 fw-semibold">Login Now <i class="bi bi-arrow-right"></i></a>
      <?php else: ?>
        <?php if (!empty($errors['general'])): ?><div class="alert alert-danger small"><?= e($errors['general'][0]) ?></div><?php endif; ?>
        <form method="post" novalidate>
          <?= Security::csrfField() ?>
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <input type="hidden" name="email" value="<?= e($email) ?>">
          <div class="auth-input-group mb-3">
            <i class="bi bi-lock"></i>
            <input type="password" name="password" id="pw1" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" placeholder="New Password" required>
            <button type="button" class="auth-toggle-pw" data-target="pw1" aria-label="Show password"><i class="bi bi-eye-slash"></i></button>
            <?php if (isset($errors['password'])): ?><div class="invalid-feedback"><?= e($errors['password'][0]) ?></div><?php endif; ?>
          </div>
          <div class="auth-input-group mb-3">
            <i class="bi bi-lock"></i>
            <input type="password" name="password_confirm" id="pw2" class="form-control <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>" placeholder="Confirm New Password" required>
            <button type="button" class="auth-toggle-pw" data-target="pw2" aria-label="Show password"><i class="bi bi-eye-slash"></i></button>
            <?php if (isset($errors['password_confirm'])): ?><div class="invalid-feedback"><?= e($errors['password_confirm'][0]) ?></div><?php endif; ?>
          </div>
          <button class="btn btn-ex-green w-100 py-2 fw-semibold" type="submit">Reset Password <i class="bi bi-arrow-right"></i></button>
        </form>
      <?php endif; ?>

      <p class="text-center small text-ex-muted mt-4 mb-0">
        <a href="<?= url('login.php') ?>" class="fw-semibold text-decoration-none"><i class="bi bi-arrow-left"></i> Back to Login</a>
      </p>
    </div>
  </div>
</div>
<script>
document.querySelectorAll('.auth-toggle-pw').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var input = document.getElementById(this.dataset.target);
    var icon = this.querySelector('i');
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    icon.classList.toggle('bi-eye-slash', !show);
    icon.classList.toggle('bi-eye', show);
  });
});
</script>
</body></html>
