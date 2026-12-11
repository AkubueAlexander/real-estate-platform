<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Blog.php';

$pageTitle = 'Real Estate Insights & Guides';
$categorySlug = trim((string)($_GET['category'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 9;

try {
    $categories = Blog::categories();
    $categoryId = null;
    foreach ($categories as $c) { if ($c['slug'] === $categorySlug) { $categoryId = (int)$c['id']; break; } }
    $posts = Blog::published($page, $perPage, $categoryId);
    $total = Blog::count($categoryId);
    $dbReady = true;
} catch (Throwable $e) {
    $categories = [];
    $posts = [];
    $total = 0;
    $dbReady = false;
}

include __DIR__ . '/includes/header.php';
?>

<section class="bg-ex-navy py-4">
  <div class="container">
    <h1 class="h3 text-white mb-0">Real Estate Insights & Guides</h1>
    <p class="text-white-50 mb-0 small">Tips, market trends, and guides for buyers, renters, and agents in Nigeria</p>
  </div>
</section>

<div class="container py-4">
  <?php if (!empty($categories)): ?>
  <div class="d-flex gap-2 flex-wrap mb-4">
    <a href="<?= url('blog.php') ?>" class="btn btn-sm <?= $categorySlug === '' ? 'btn-ex-green' : 'btn-outline-dark' ?>">All</a>
    <?php foreach ($categories as $c): ?>
      <a href="<?= url('blog.php?category=' . urlencode($c['slug'])) ?>" class="btn btn-sm <?= $categorySlug === $c['slug'] ? 'btn-ex-green' : 'btn-outline-dark' ?>"><?= e($c['name']) ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if (!$dbReady): ?>
    <div class="alert alert-warning small">Database not connected.</div>
  <?php elseif (empty($posts)): ?>
    <div class="text-center py-5"><i class="bi bi-journal-text fs-1 text-ex-muted"></i><h5 class="mt-3">No articles published yet</h5></div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($posts as $p): ?>
      <div class="col-sm-6 col-lg-4">
        <a href="<?= url('blog-post.php?slug=' . urlencode($p['slug'])) ?>" class="text-decoration-none text-dark">
          <div class="property-card">
            <div class="img-wrap">
              <?php if (!empty($p['cover_image'])): ?>
                <img src="<?= e(url($p['cover_image'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy">
              <?php else: ?>
                <div class="d-flex align-items-center justify-content-center h-100 bg-light text-ex-muted"><i class="bi bi-journal-text fs-1"></i></div>
              <?php endif; ?>
            </div>
            <div class="p-3">
              <?php if (!empty($p['category_name'])): ?><span class="badge bg-light text-ex-green border mb-2"><?= e($p['category_name']) ?></span><?php endif; ?>
              <div class="fw-semibold mb-1"><?= e($p['title']) ?></div>
              <p class="small text-ex-muted"><?= e($p['excerpt'] ?? '') ?></p>
              <div class="small text-ex-muted"><?= e($p['author_name']) ?> &middot; <?= time_ago($p['published_at']) ?></div>
            </div>
          </div>
        </a>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="mt-4"><?= render_pagination($page, $total, $perPage) ?></div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
