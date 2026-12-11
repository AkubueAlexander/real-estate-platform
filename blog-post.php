<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Blog.php';

$slug = trim((string)($_GET['slug'] ?? ''));
$post = $slug !== '' ? Blog::findBySlug($slug) : null;
if (!$post) {
    http_response_code(404);
    $pageTitle = 'Article Not Found';
    include __DIR__ . '/includes/header.php';
    echo '<div class="container py-5 text-center"><h1>404</h1><p>This article does not exist or has been unpublished.</p><a href="'.url('blog.php').'" class="btn btn-ex-green">Back to Blog</a></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

$pageTitle = $post['seo_title'] ?: $post['title'];
$pageDescription = $post['seo_description'] ?: ($post['excerpt'] ?? '');
include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
  <div class="row justify-content-center">
    <div class="col-lg-8">
      <nav aria-label="breadcrumb" class="small mb-3">
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?= url() ?>">Home</a></li>
          <li class="breadcrumb-item"><a href="<?= url('blog.php') ?>">Blog</a></li>
          <li class="breadcrumb-item active"><?= e($post['title']) ?></li>
        </ol>
      </nav>

      <?php if (!empty($post['category_name'])): ?><span class="badge bg-light text-ex-green border mb-2"><?= e($post['category_name']) ?></span><?php endif; ?>
      <h1 class="h3 mb-2"><?= e($post['title']) ?></h1>
      <div class="text-ex-muted small mb-4"><?= e($post['author_name']) ?> &middot; <?= time_ago($post['published_at']) ?></div>

      <?php if (!empty($post['cover_image'])): ?>
        <img src="<?= e(url($post['cover_image'])) ?>" class="w-100 rounded-3 mb-4" style="max-height:420px;object-fit:cover" alt="<?= e($post['title']) ?>">
      <?php endif; ?>

      <div class="blog-content">
        <?= $post['body'] ?>
      </div>

      <div class="mt-5">
        <a href="<?= url('blog.php') ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-arrow-left"></i> Back to Blog</a>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
