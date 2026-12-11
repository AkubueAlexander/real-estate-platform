<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/EmailVerification.php';

if (Auth::check()) redirect('index.php');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = Validator::make($_POST)
        ->required('full_name')->max('full_name', 150)
        ->required('email')->email('email')
        ->required('password')->min('password', 8)
        ->matches('password_confirm', 'password', 'Passwords')
        ->required('role')->in('role', ['buyer', 'agent', 'developer', 'influencer', 'agency_owner']);

    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $pdo = Database::connection();
        $emailNorm = strtolower(trim($_POST['email']));
        $stmt = $pdo->prepare('SELECT id, email_verified FROM users WHERE email = ? AND deleted_at IS NULL');
        $stmt->execute([$emailNorm]);
        $existing = $stmt->fetch();

        if ($existing && (int)$existing['email_verified'] === 0) {
            // Registered earlier but never verified: send them to the resend page.
            Session::set('pending_verify_email', $emailNorm);
            redirect('verify-notice.php');
        } elseif ($existing) {
            $errors['email'][] = 'An account with this email already exists.';
        } else {
            $pdo->beginTransaction();
            try {
                // email_verified = 0: account stays locked until the link is clicked
                $stmt = $pdo->prepare('INSERT INTO users (role, full_name, email, phone, password_hash, status, email_verified) VALUES (?,?,?,?,?,?,0)');
                $stmt->execute([
                    $_POST['role'],
                    trim($_POST['full_name']),
                    $emailNorm,
                    trim($_POST['phone'] ?? ''),
                    password_hash($_POST['password'], PASSWORD_DEFAULT),
                    'active',
                ]);
                $userId = (int)$pdo->lastInsertId();

                if ($_POST['role'] === 'agent' || $_POST['role'] === 'agency_owner') {
                    $pdo->prepare('INSERT INTO agent_profiles (user_id, verification_level) VALUES (?, "registered")')->execute([$userId]);
                }
                $pdo->prepare('INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address) VALUES (?,?,?,?,?,?)')
                    ->execute([$userId, 'register', 'auth', 'users', $userId, $_SERVER['REMOTE_ADDR'] ?? '']);

                // Welcome bonus is now credited in EmailVerification::verify()
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                $errors['general'][] = 'Something went wrong. Please try again.';
            }

            if (empty($errors['general'])) {
                // No auto-login. Send the verification link, then show the "check your email" page.
                Session::set('pending_verify_email', $emailNorm);
                EmailVerification::send($userId);   // if mail fails, they can hit "Resend"
                redirect('verify-notice.php');
            }
        }
    }
    $_SESSION['_old'] = $_POST;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register - EstateXchange</title>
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
        <a href="properties.php?purpose=sale" style="color: inherit; text-decoration: none;">Find.</a>
          <a href="properties.php?purpose=sale" style="color: inherit; text-decoration: none;">Buy.</a>
          <a href="properties.php?purpose=rent" style="color: inherit; text-decoration: none;">Rent.</a>
      </div>
      <h1 class="auth-headline mb-3">Your Perfect <span class="text-ex-green">Property Awaits</span></h1>
      <p class="auth-left-text mb-5">Discover verified properties for sale or rent. List your properties and reach serious buyers and tenants.</p>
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
    <div class="auth-card auth-card-wide">
      <div class="text-center mb-4">
        <div class="d-inline-flex align-items-center gap-2 d-lg-none mb-3">
          <span class="navbar-brand-mark"><i class="bi bi-house-door-fill"></i></span>
          <span class="fw-bold fs-5">Estate<span class="text-ex-green">Xchange</span></span>
        </div>
        <h4 class="fw-bold text-ex-navy mb-1">Create Your Account</h4>
        <p class="text-ex-muted small mb-0">Join EstateXchange to buy, rent, or list properties.</p>
      </div>

      <?php if (!empty($errors['general'])): ?><div class="alert alert-danger small"><?= e($errors['general'][0]) ?></div><?php endif; ?>

      <form method="post" novalidate>
        <?= Security::csrfField() ?>
        <div class="row g-3">
          <div class="col-md-6">
            <div class="auth-input-group">
              <i class="bi bi-person"></i>
              <input type="text" name="full_name" class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>" placeholder="Full Name" value="<?= old('full_name') ?>">
            </div>
            <?php if (isset($errors['full_name'])): ?><div class="text-danger small mt-1"><?= e($errors['full_name'][0]) ?></div><?php endif; ?>
          </div>
          <div class="col-md-6">
            <div class="auth-input-group">
              <i class="bi bi-telephone"></i>
              <input type="text" name="phone" class="form-control" placeholder="Phone Number" value="<?= old('phone') ?>">
            </div>
          </div>
          <div class="col-12">
            <div class="auth-input-group">
              <i class="bi bi-envelope"></i>
              <input type="email" name="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" placeholder="Email Address" value="<?= old('email') ?>">
            </div>
            <?php if (isset($errors['email'])): ?><div class="text-danger small mt-1"><?= e($errors['email'][0]) ?></div><?php endif; ?>
          </div>
          <div class="col-12">
            <div class="auth-input-group">
              <i class="bi bi-briefcase"></i>
              <select name="role" class="form-select">

              <option value="agent">Agent</option>
                
                <option value="buyer">Buyer / Renter</option>
                
                <option value="agency_owner">Agency / Developer</option>
               
              </select>
            </div>
          </div>
          <div class="col-md-6">
            <div class="auth-input-group position-relative">
              <i class="bi bi-lock"></i>
              <input type="password" name="password" id="pw1" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" placeholder="Password">
              <button type="button" class="auth-toggle-pw" data-target="pw1" aria-label="Show password"><i class="bi bi-eye-slash"></i></button>
            </div>
            <?php if (isset($errors['password'])): ?><div class="text-danger small mt-1"><?= e($errors['password'][0]) ?></div><?php endif; ?>
          </div>
          <div class="col-md-6">
            <div class="auth-input-group position-relative">
              <i class="bi bi-lock"></i>
              <input type="password" name="password_confirm" id="pw2" class="form-control <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>" placeholder="Confirm Password">
              <button type="button" class="auth-toggle-pw" data-target="pw2" aria-label="Show password"><i class="bi bi-eye-slash"></i></button>
            </div>
            <?php if (isset($errors['password_confirm'])): ?><div class="text-danger small mt-1"><?= e($errors['password_confirm'][0]) ?></div><?php endif; ?>
          </div>
        </div>
        <button class="btn btn-ex-green w-100 py-2 fw-semibold mt-4" type="submit">Create Account <i class="bi bi-arrow-right"></i></button>
      </form>

      <p class="text-center small text-ex-muted mt-4 mb-0">
        Already have an account? <a href="<?= url('login.php') ?>" class="fw-semibold text-decoration-none">Login</a>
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
<?php unset($_SESSION['_old']); ?>