<?php
require_once __DIR__ . '/core/bootstrap.php';

if (Auth::check()) redirect('index.php');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$ok, $msg] = Auth::attempt($_POST['email'] ?? '', $_POST['password'] ?? '');
    if ($ok) {
        redirect($_GET['redirect'] ?? 'index.php');
    }
    // Correct password but email not verified -> send them to the resend page.
    if (Session::get('login_unverified')) {
        Session::remove('login_unverified');
        redirect('verify-notice.php');
    }
    $error = $msg;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - EstateXchange</title>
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
      <div class="auth-eyebrow mb-2">
        <a href="properties.php?purpose=buy" style="color: inherit; text-decoration: none;">Find.</a>
          <a href="properties.php?purpose=buy" style="color: inherit; text-decoration: none;">Buy.</a>
          <a href="properties.php?purpose=rent" style="color: inherit; text-decoration: none;">Rent.</a>
      </div>
      <h1 class="auth-headline mb-3">Properties <span class="text-ex-green">Without Borders</span></h1>
      <p class="auth-left-text mb-5">Discover verified properties for sale or rent. List your properties and reach serious buyers and tenants.</p>
      <div class="row g-3">
        <div class="col-6">
          <div class="auth-feature"><i class="bi bi-house-check"></i><span>Verified Agents</span></div>
        </div>
        <div class="col-6">
          <div class="auth-feature"><i class="bi bi-shield-check"></i><span>Trusted Agents</span></div>
        </div>
        <div class="col-6">
          <div class="auth-feature"><i class="bi bi-hand-thumbs-up"></i><span>Secure Transactions</span></div>
        </div>
        <div class="col-6">
          <div class="auth-feature"><i class="bi bi-graph-up-arrow"></i><span>Growing Communities</span></div>
        </div>
      </div>
      <div class="auth-left-footer">
        <i class="bi bi-geo-alt-fill text-ex-green"></i> Making Real Estate Simple globally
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
        <h4 class="fw-bold text-ex-navy mb-1">Welcome Back!</h4>
        <p class="text-ex-muted small mb-0">Login to your EstateXchange account</p>
      </div>

      <?php if ($error): ?><div class="alert alert-danger small"><?= e($error) ?></div><?php endif; ?>

      <form method="post" novalidate>
        <?= Security::csrfField() ?>
        <div class="auth-input-group mb-3">
          <i class="bi bi-envelope"></i>
          <input type="email" name="email" class="form-control" placeholder="Email Address" required autofocus>
        </div>
        <div class="auth-input-group mb-2 position-relative">
          <i class="bi bi-lock"></i>
          <input type="password" name="password" id="authPassword" class="form-control" placeholder="Password" required>
          <button type="button" class="auth-toggle-pw" aria-label="Show password"><i class="bi bi-eye-slash"></i></button>
        </div>
        <div class="text-end mb-3">
          <a href="<?= url('forgot-password.php') ?>" class="small fw-semibold text-decoration-none">Forgot Password?</a>
        </div>
        <button class="btn btn-ex-green w-100 py-2 fw-semibold" type="submit">Login <i class="bi bi-arrow-right"></i></button>
      </form>

      <div class="auth-divider"><span>or</span></div>

      <button type="button" class="auth-social-btn mb-2" disabled title="Coming soon">
        <img src="https://www.google.com/favicon.ico" alt="" width="18" height="18"> Continue with Google
      </button>
      <button type="button" class="auth-social-btn" disabled title="Coming soon">
        <i class="bi bi-facebook text-primary"></i> Continue with Facebook
      </button>

      <p class="text-center small text-ex-muted mt-4 mb-0">
        Don't have an account? <a href="<?= url('register.php') ?>" class="fw-semibold text-decoration-none">Register</a>
      </p>

     
    </div>
  </div>
</div>
<script>
document.querySelector('.auth-toggle-pw')?.addEventListener('click', function () {
  var input = document.getElementById('authPassword');
  var icon = this.querySelector('i');
  var show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  icon.classList.toggle('bi-eye-slash', !show);
  icon.classList.toggle('bi-eye', show);
});
</script>
</body></html>