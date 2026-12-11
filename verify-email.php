<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/EmailVerification.php';

$result = EmailVerification::verify((string)($_GET['token'] ?? ''));
if ($result === 'ok') Session::remove('pending_verify_email');

$content = [
  'ok'      => ['success', 'bi-check-circle-fill', 'Email verified', 'Your account is active. You can log in now.'],
  'expired' => ['warning', 'bi-clock-history',     'Link expired',   'This verification link has expired. Request a new one below.'],
  'invalid' => ['danger',  'bi-x-circle-fill',     'Invalid link',   'This link is invalid or has already been used. Try logging in, or request a new link.'],
][$result];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Verify Email - EstateXchange</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?= asset('css/site.css') ?>" rel="stylesheet">
</head>
<body class="auth-page">
<div class="auth-split">
  <div class="auth-right w-100">
    <div class="auth-card text-center">
      <i class="bi <?= $content[1] ?> text-<?= $content[0] ?>" style="font-size:3rem"></i>
      <h4 class="fw-bold text-ex-navy mt-3 mb-2"><?= e($content[2]) ?></h4>
      <p class="text-ex-muted small mb-4"><?= e($content[3]) ?></p>
      <?php if ($result === 'ok'): ?>
        <a href="<?= url('login.php') ?>" class="btn btn-ex-green w-100 py-2 fw-semibold">Go to Login</a>
      <?php else: ?>
        <a href="<?= url('login.php') ?>" class="btn btn-ex-green w-100 py-2 fw-semibold mb-2">Back to Login</a>
      <?php endif; ?>
    </div>
  </div>
</div>
</body></html>