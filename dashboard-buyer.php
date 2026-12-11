<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/Lead.php';
require_once __DIR__ . '/models/Inspection.php';
require_once __DIR__ . '/models/BuyerDashboard.php';

Auth::requireRole(['buyer']);

$user   = Auth::user();
$userId = (int)$user['id'];

// ---- Data ---------------------------------------------------------------
$favorites   = Property::favoritesForUser($userId);
$enquiries   = Lead::forBuyer($userId);
$inspections = Inspection::forBuyer($userId);

$upcoming       = BuyerDashboard::upcomingInspections($inspections);
$unreadMessages = BuyerDashboard::unreadMessages($userId);
$notifications  = BuyerDashboard::notifications($userId, 5);
$unreadNotifs   = BuyerDashboard::unreadNotifications($userId);
$awaitingReview = BuyerDashboard::awaitingReview($userId, 3);

// Dashboard shows only the latest few of each list; full lists live on their own pages.
$favoritesPreview = array_slice($favorites, 0, 4);
$enquiriesPreview = array_slice($enquiries, 0, 4);
$upcomingPreview  = array_slice($upcoming, 0, 3);

// Reusable empty state: icon, message and an optional call-to-action button.
$emptyState = function (string $icon, string $text, ?string $btnLabel = null, ?string $btnHref = null): void { ?>
  <div class="text-center py-4">
    <div class="bx-empty-icon mb-3"><i class="bi <?= e($icon) ?>"></i></div>
    <p class="text-ex-muted mb-3"><?= e($text) ?></p>
    <?php if ($btnLabel && $btnHref): ?>
      <a href="<?= url($btnHref) ?>" class="bx-btn bx-btn-primary bx-btn-sm"><?= e($btnLabel) ?></a>
    <?php endif; ?>
  </div>
<?php };

// ---- Layout -------------------------------------------------------------
$pageTitle    = 'My Dashboard';
$adminActive  = 'dashboard-buyer.php';
$allowedRoles = ['buyer'];
$navItems = [
    ['dashboard-buyer.php', 'bi-speedometer2', 'Dashboard'],
    ['buyer-favorites.php', 'bi-heart', 'Saved Properties'],
    ['buyer-enquiries.php', 'bi-chat-left-text', 'Enquiries'],
    ['buyer-inspections.php', 'bi-calendar-check', 'Inspections'],
    ['messages.php', 'bi-chat-dots', 'Messages'],
    ['buyer-notifications.php', 'bi-bell', 'Notifications'],
    // more buyer pages get added here as they're built
];
include __DIR__ . '/includes/admin-header.php';
include __DIR__ . '/includes/buyer-styles.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h4 class="fw-bold mb-1 bx-card-title">Welcome back, <?= e($user['full_name']) ?></h4>
    <p class="text-ex-muted mb-0">Here's what's happening with your property search.</p>
  </div>
  <a href="<?= url('properties.php') ?>" class="bx-btn bx-btn-primary"><i class="bi bi-search"></i> Browse properties</a>
</div>

<?php foreach ($awaitingReview as $r): ?>
  <div class="alert alert-warning border-0 d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3" style="border-radius:12px;">
    <div>
      <i class="bi bi-star-fill me-1"></i>
      How was your inspection of <strong><?= e($r['property_title']) ?></strong>? Rate the agent to help other buyers.
    </div>
    <a href="<?= url('agent-profile.php?id=' . (int)$r['agent_user_id']) ?>" class="bx-btn bx-btn-primary bx-btn-sm">Leave a review</a>
  </div>
<?php endforeach; ?>

<!-- Stat cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <a href="<?= url('buyer-favorites.php') ?>" class="bx-stat">
      <div class="card-ex p-3 h-100 d-flex align-items-center gap-3">
        <div class="bx-icon bx-icon-green"><i class="bi bi-heart-fill"></i></div>
        <div>
          <div class="h4 fw-bold mb-0 bx-card-title"><?= count($favorites) ?></div>
          <div class="text-ex-muted small">Saved</div>
        </div>
      </div>
    </a>
  </div>
  <div class="col-6 col-lg-3">
    <a href="<?= url('buyer-enquiries.php') ?>" class="bx-stat">
      <div class="card-ex p-3 h-100 d-flex align-items-center gap-3">
        <div class="bx-icon bx-icon-teal"><i class="bi bi-chat-dots-fill"></i></div>
        <div>
          <div class="h4 fw-bold mb-0 bx-card-title"><?= count($enquiries) ?></div>
          <div class="text-ex-muted small">Enquiries</div>
        </div>
      </div>
    </a>
  </div>
  <div class="col-6 col-lg-3">
    <a href="<?= url('buyer-inspections.php') ?>" class="bx-stat">
      <div class="card-ex p-3 h-100 d-flex align-items-center gap-3">
        <div class="bx-icon bx-icon-navy"><i class="bi bi-calendar-check-fill"></i></div>
        <div>
          <div class="h4 fw-bold mb-0 bx-card-title"><?= count($upcoming) ?></div>
          <div class="text-ex-muted small">Upcoming inspections</div>
        </div>
      </div>
    </a>
  </div>
  <div class="col-6 col-lg-3">
    <a href="<?= url('messages.php') ?>" class="bx-stat">
      <div class="card-ex p-3 h-100 d-flex align-items-center gap-3">
        <div class="bx-icon bx-icon-gold"><i class="bi bi-envelope-fill"></i></div>
        <div>
          <div class="h4 fw-bold mb-0 bx-card-title"><?= $unreadMessages ?></div>
          <div class="text-ex-muted small">Unread messages</div>
        </div>
      </div>
    </a>
  </div>
</div>

<!-- Row 1: inspections + notifications -->
<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="card-ex p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="fw-bold mb-0 bx-card-title">Upcoming Inspections</h5>
        <?php if (!empty($inspections)): ?><a href="<?= url('buyer-inspections.php') ?>" class="bx-link small">View all</a><?php endif; ?>
      </div>
      <?php if (empty($upcomingPreview)): ?>
        <?php $emptyState('bi-calendar-x', 'No upcoming inspections. Request one from any property page.', 'Find a property', 'properties.php'); ?>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($upcomingPreview as $i): ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
              <div>
                <a href="<?= url('property.php?slug=' . urlencode($i['property_slug'])) ?>" class="fw-semibold bx-card-title text-decoration-none"><?= e($i['property_title']) ?></a>
                <div class="small text-ex-muted">
                  <i class="bi bi-calendar-event me-1"></i>
                  <?= e(date('D, M j, Y', strtotime((string)$i['scheduled_date']))) ?>
                  at <?= e(date('g:i A', strtotime((string)$i['scheduled_time']))) ?>
                </div>
              </div>
              <span class="badge bg-<?= BuyerDashboard::badgeClass('inspection', $i['status']) ?>">
                <?= e(BuyerDashboard::statusLabel($i['status'])) ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card-ex p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="fw-bold mb-0 bx-card-title">
          Notifications
          <?php if ($unreadNotifs > 0): ?><span class="badge bg-success ms-1"><?= $unreadNotifs ?></span><?php endif; ?>
        </h5>
        <?php if (!empty($notifications)): ?><a href="<?= url('buyer-notifications.php') ?>" class="bx-link small">View all</a><?php endif; ?>
      </div>
      <?php if (empty($notifications)): ?>
        <?php $emptyState('bi-bell-slash', "You're all caught up."); ?>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($notifications as $n): ?>
            <div class="list-group-item px-0">
              <div class="d-flex justify-content-between gap-2">
                <div class="<?= $n['is_read'] ? 'text-ex-muted' : 'fw-semibold bx-card-title' ?>">
                  <?php if (!empty($n['link'])): ?>
                    <a href="<?= e($n['link']) ?>" class="text-reset text-decoration-none"><?= e($n['title']) ?></a>
                  <?php else: ?>
                    <?= e($n['title']) ?>
                  <?php endif; ?>
                </div>
                <?php if (!$n['is_read']): ?><span class="badge bg-primary align-self-start">New</span><?php endif; ?>
              </div>
              <?php if (!empty($n['body'])): ?>
                <div class="small text-ex-muted"><?= e(mb_strimwidth((string)$n['body'], 0, 90, '...')) ?></div>
              <?php endif; ?>
              <div class="small text-ex-muted"><?= e(date('M j, g:i A', strtotime((string)$n['created_at']))) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Row 2: saved properties + enquiries -->
<div class="row g-4">
  <div class="col-lg-6">
    <div class="card-ex p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="fw-bold mb-0 bx-card-title">Saved Properties</h5>
        <?php if (!empty($favorites)): ?><a href="<?= url('buyer-favorites.php') ?>" class="bx-link small">View all (<?= count($favorites) ?>)</a><?php endif; ?>
      </div>
      <?php if (empty($favoritesPreview)): ?>
        <?php $emptyState('bi-heart', "You haven't saved any properties yet.", 'Browse properties', 'properties.php'); ?>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($favoritesPreview as $p): ?>
            <?php $gone = BuyerDashboard::isUnavailable((string)$p['status']); ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-center gap-3 <?= $gone ? 'text-ex-muted' : '' ?>">
              <div class="min-w-0">
                <a href="<?= url('property.php?slug=' . urlencode($p['slug'])) ?>" class="fw-semibold text-decoration-none <?= $gone ? 'text-reset' : 'bx-card-title' ?>"><?= e(mb_strimwidth((string)$p['title'], 0, 48, '...')) ?></a>
                <div class="small text-ex-muted">
                  <?= e($p['area_name'] ?? '') ?><?= !empty($p['lga_name']) ? ', ' . e($p['lga_name']) : '' ?>
                  &middot; <?= BuyerDashboard::priceLabel($p) ?>
                </div>
              </div>
              <span class="badge bg-<?= BuyerDashboard::badgeClass('property', (string)$p['status']) ?> flex-shrink-0">
                <?= $gone ? 'Unavailable' : e(BuyerDashboard::statusLabel((string)$p['status'])) ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card-ex p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="fw-bold mb-0 bx-card-title">My Enquiries</h5>
        <?php if (!empty($enquiries)): ?><a href="<?= url('buyer-enquiries.php') ?>" class="bx-link small">View all (<?= count($enquiries) ?>)</a><?php endif; ?>
      </div>
      <?php if (empty($enquiriesPreview)): ?>
        <?php $emptyState('bi-chat-left-text', "You haven't sent any enquiries yet.", 'Browse properties', 'properties.php'); ?>
      <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($enquiriesPreview as $l): ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-3">
              <div class="min-w-0">
                <a href="<?= url('property.php?slug=' . urlencode($l['property_slug'])) ?>" class="fw-semibold bx-card-title text-decoration-none"><?= e(mb_strimwidth((string)$l['property_title'], 0, 48, '...')) ?></a>
                <div class="small text-ex-muted"><?= e(mb_strimwidth((string)$l['message'], 0, 70, '...')) ?></div>
              </div>
              <div class="text-end flex-shrink-0">
                <span class="badge bg-<?= BuyerDashboard::badgeClass('lead', (string)$l['status']) ?>">
                  <?= e(BuyerDashboard::statusLabel((string)$l['status'])) ?>
                </span>
                <div class="small text-ex-muted mt-1"><?= e(date('M j', strtotime((string)$l['created_at']))) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>