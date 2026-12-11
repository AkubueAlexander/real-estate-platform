<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/EmailVerification.php';

if (Auth::check()) redirect('index.php');

$email = Session::get('pending_verify_email');
if (!$email) redirect('login.php');

$message = null; $type = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key = 'verify_resend:' . strtolower($email);
    if (Security::tooManyAttempts($key)) {
        $message = 'Too many requests. Please try again later.'; $type = 'danger';
    } else {
        Security::recordAttempt($key);
        $stmt = Database::connection()->prepare('SELECT * FROM users WHERE email = ? AND email_verified = 0 AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([strtolower($email)]);
        $user = $stmt->fetch();

        if ($user && ($wait = EmailVerification::cooldownRemaining($user)) > 0) {
            $message = "Please wait {$wait}s before requesting another email."; $type = 'warning';
        } else {
            if ($user) EmailVerification::send((int)$user['id']);
            $message = 'If your account is awaiting verification, a new link is on its way.'; $type = 'success';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Check Your Email - EstateXchange</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?= asset('css/site.css') ?>" rel="stylesheet">
</head>
<body class="auth-page">
<div class="auth-split">
  <div class="auth-right w-100">
    <div class="auth-card text-center">
      <i class="bi bi-envelope-check text-ex-green" style="font-size:3rem"></i>
      <h4 class="fw-bold text-ex-navy mt-3 mb-2">Verify your email</h4>
      <p class="text-ex-muted small mb-4">
        We sent a verification link to <strong><?= e($email) ?></strong>.
        Click it to activate your account, then log in. Check your spam folder if you don't see it.
      </p>
      <?php if ($message): ?><div class="alert alert-<?= $type ?> small"><?= e($message) ?></div><?php endif; ?>
      <form method="post">
        <?= Security::csrfField() ?>
        <button class="btn btn-ex-green w-100 py-2 fw-semibold" type="submit">Resend verification email</button>
      </form>
      <p class="small text-ex-muted mt-4 mb-0"><a href="<?= url('login.php') ?>" class="fw-semibold text-decoration-none">Back to Login</a></p>
    </div>
  </div>
</div>
</body></html>