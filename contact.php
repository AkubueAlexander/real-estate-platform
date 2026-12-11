<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/core/Validator.php';
require_once __DIR__ . '/core/Security.php';
require_once __DIR__ . '/models/ContactMessage.php';

$pageTitle = 'Contact Us';
$success = false;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_submit'])) {
  $v = Validator::make($_POST)
    ->required('name')
    ->required('email')->email('email')
    ->required('phone')->phone('phone')
    ->required('message');

  if ($v->fails()) {
    $errors = $v->errors();
  } else {
    ContactMessage::create([
      'user_id' => Auth::check() ? Auth::user()['id'] : null,
      'name' => trim((string)$_POST['name']),
      'email' => trim((string)$_POST['email']),
      'phone' => trim((string)$_POST['phone']),
      'message' => trim((string)$_POST['message']),
    ]);
    $success = true;
  }
}

include __DIR__ . '/includes/header.php';
?>

<section class="bg-ex-navy py-4">
  <div class="container">
    <h1 class="h3 text-white mb-0">Contact Us</h1>
    <p class="text-white-50 mb-0 small">We will love to hear from you</p>
  </div>
</section>

<div class="container py-5">
  <div class="row g-5">
    <div class="col-lg-5">
      <h5 class="fw-bold mb-3">Get in Touch</h5>
      <p class="text-ex-muted">Have a question about a property, need help with your account, or want to partner with us? Reach out and our team will respond promptly.</p>
      <ul class="list-unstyled text-ex-muted">
        <li class="mb-3">
          <i class="bi bi-envelope text-ex-green me-2"></i>
          <a href="mailto:estatexchangeinfo@gmail.com" class="text-decoration-none text-reset" target="_blank">estatexchangeinfo@gmail.com</a>
        </li>
        <li class="mb-3">
          <i class="bi bi-telephone text-ex-green me-2"></i>
          <a href="tel:08125831413" class="text-decoration-none text-reset" target="_blank">08125831413</a>
        </li>
        <li class="mb-3"><i class="bi bi-geo-alt text-ex-green me-2"></i> Nigeria</li>
      </ul>
    </div>
    <div class="col-lg-7">
      <div class="card-ex p-4">
        <?php if ($success): ?>
          <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> Thank you — your message has been sent. We'll get back to you shortly.</div>
        <?php else: ?>
          <?php if (!empty($errors)): ?>
            <div class="alert alert-danger small">
              <ul class="mb-0">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
          <form method="post" action="<?= url('contact.php') ?>">
            <?= Security::csrfField() ?>
            <input type="hidden" name="contact_submit" value="1">
            <div class="mb-3">
              <label class="form-label small fw-semibold">Full Name</label>
              <input type="text" name="name" class="form-control" value="<?= e($_POST['name'] ?? (Auth::check() ? Auth::user()['full_name'] : '')) ?>" required>
            </div>
            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label small fw-semibold">Email</label>
                <input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? (Auth::check() ? Auth::user()['email'] : '')) ?>" required>
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label small fw-semibold">Phone</label>
                <input type="text" name="phone" class="form-control" value="<?= e($_POST['phone'] ?? '') ?>" required>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label small fw-semibold">Message</label>
              <textarea name="message" rows="5" class="form-control" required><?= e($_POST['message'] ?? '') ?></textarea>
            </div>
            <button type="submit" class="btn btn-ex-green px-4">Send Message</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>