<?php
require_once __DIR__ . '/core/bootstrap.php';

if (Auth::check()) redirect('index.php');

$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['email'])) {
    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT id, full_name, email FROM users WHERE email = ? AND deleted_at IS NULL');
    $stmt->execute([strtolower(trim($_POST['email']))]);
    $user = $stmt->fetch();
    if ($user) {
        $token = Security::randomToken();
        $pdo->prepare('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))')
            ->execute([$user['id'], $token]);

        $resetUrl = url('reset-password.php?token=' . $token . '&email=' . urlencode($user['email']));
        $html = '<p>Hi ' . e($user['full_name']) . ',</p>'
            . '<p>We received a request to reset your EstateXchange password. This link expires in 60 minutes.</p>'
            . '<p><a href="' . e($resetUrl) . '">Reset your password</a></p>'
            . '<p>If you did not request this, you can safely ignore this email.</p>';
        Mailer::send($user['email'], $user['full_name'], 'Reset your EstateXchange password', $html);
    }
    $sent = true; // Always show success to avoid email enumeration.
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Forgot Password - EstateXchange</title>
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
      <h1 class="auth-headline mb-3">Let's Get You <span class="text-ex-green">Back In</span></h1>
      <p class="auth-left-text mb-5">Enter the email address linked to your account and we'll send you a secure link to reset your password.</p>
      <div class="row g-3">
        <div class="col-6"><div class="auth-feature"><i class="bi bi-house-check"></i><span>Verified Agents</span></div></div>
        <div class="col-6"><div class="auth-feature"><i class="bi bi-shield-check"></i><span>Trusted Agents</span></div></div>
        <div class="col-6"><div class="auth-feature"><i class="bi bi-hand-thumbs-up"></i><span>Secure Transactions</span></div></div>
        <div class="col-6"><div class="auth-feature"><i class="bi bi-graph-up-arrow"></i><span>Growing Communities</span></div></div>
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
        <div class="auth-icon-badge mb-3"><i class="bi bi-key"></i></div>
        <h4 class="fw-bold text-ex-navy mb-1">Forgot Password?</h4>
        <p class="text-ex-muted small mb-0">No worries, we'll send you reset instructions.</p>
      </div>

      <?php if ($sent): ?>
        <div class="alert alert-success small"><i class="bi bi-check-circle"></i> A reset link has been sent. It expires in 60 minutes.</div>
      <?php else: ?>
        <form method="post" novalidate>
          <?= Security::csrfField() ?>
          <div class="auth-input-group mb-3">
            <i class="bi bi-envelope"></i>
            <input type="email" name="email" class="form-control" placeholder="Email Address" required autofocus>
          </div>
          <button class="btn btn-ex-green w-100 py-2 fw-semibold" type="submit">Send Reset Link <i class="bi bi-arrow-right"></i></button>
        </form>
      <?php endif; ?>

      <p class="text-center small text-ex-muted mt-4 mb-0">
        <a href="<?= url('login.php') ?>" class="fw-semibold text-decoration-none"><i class="bi bi-arrow-left"></i> Back to Login</a>
      </p>
    </div>
  </div>
</div>
</body></html>
