<?php
/** Expects $pageTitle and $dashActive to be set by the including page. Requires an authenticated user. */
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/PointWallet.php';
require_once __DIR__ . '/../models/Subscription.php';
Auth::requireLogin();
$siteName = 'EstateXchange';
$role = Auth::role();
$navByRole = [
    'buyer' => [['dashboard-buyer.php', 'bi-speedometer2', 'Overview']],
    'agent' => [
        ['dashboard-agent.php', 'bi-speedometer2', 'Overview'],
        ['property-form.php', 'bi-plus-circle', 'Add Property'],
        ['billing.php', 'bi-coin', 'Billing & Points'],
    ],
    'agency_owner' => [
        ['dashboard-agency.php', 'bi-speedometer2', 'Overview'],
        ['property-form.php', 'bi-plus-circle', 'Add Property'],
    ],
    'agency_manager' => [
        ['dashboard-agency.php', 'bi-speedometer2', 'Overview'],
        ['property-form.php', 'bi-plus-circle', 'Add Property'],
    ],
    'developer' => [
        ['dashboard-developer.php', 'bi-speedometer2', 'Overview'],
        ['estate-form.php', 'bi-building-add', 'Add Estate'],
        ['property-form.php', 'bi-plus-circle', 'Add Unit'],
    ],
    'influencer' => [
        ['dashboard-influencer.php', 'bi-speedometer2', 'Overview'],
    ],
];
$navItems = $navByRole[$role] ?? [['dashboard.php', 'bi-speedometer2', 'Overview']];
$navItems[] = ['messages.php', 'bi-chat-dots', 'Messages'];
$dashUserId = (int)Auth::user()['id'];
if ($role === 'agent') {
    Subscription::ensureFreePlan($dashUserId);
}
$unreadNotifCount = Notification::unreadCount($dashUserId);
$unreadMsgCount = Conversation::unreadTotalForUser($dashUserId);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? $siteName) ?> | <?= e($siteName) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="<?= asset('css/site.css') ?>" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top py-2">
  <div class="container-fluid px-4">
    <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= url() ?>">
      <span class="navbar-brand-mark"><i class="bi bi-house-door-fill"></i></span>
      <span>Estate<span class="text-ex-green">Xchange</span></span>
    </a>
    <div class="d-flex align-items-center gap-3 ms-auto">
      <?php if ($role === 'agency_owner'): ?>
        <a href="<?= url('billing.php') ?>" class="btn btn-warning btn-sm d-flex align-items-center gap-1">
          <i class="bi bi-coin"></i> <?= (int)PointWallet::balanceFor($dashUserId) ?> pts
        </a>
      <?php endif; ?>
      <div class="dropdown">
        <a href="#" class="position-relative text-dark" data-bs-toggle="dropdown" aria-expanded="false">
          <i class="bi bi-bell fs-5"></i>
          <?php if ($unreadNotifCount > 0): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:.6rem;"><?= $unreadNotifCount ?></span><?php endif; ?>
        </a>
        <div class="dropdown-menu dropdown-menu-end p-0" style="width:320px;max-height:400px;overflow-y:auto;">
          <div class="p-2 border-bottom fw-bold small">Notifications</div>
          <?php $recentNotifs = Notification::forUser($dashUserId, 8); ?>
          <?php if (empty($recentNotifs)): ?>
            <div class="p-3 small text-ex-muted">No notifications yet.</div>
          <?php else: ?>
            <?php foreach ($recentNotifs as $n): ?>
              <a href="<?= e($n['link'] ?? '#') ?>" class="dropdown-item small py-2 <?= $n['is_read'] ? '' : 'bg-light' ?>">
                <div class="fw-semibold"><?= e($n['title']) ?></div>
                <?php if ($n['body']): ?><div class="text-ex-muted text-truncate"><?= e($n['body']) ?></div><?php endif; ?>
                <div class="text-ex-muted" style="font-size:.75rem;"><?= e(time_ago($n['created_at'])) ?></div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
      <span class="small text-ex-muted d-none d-sm-inline"><?= e(Auth::user()['full_name'] ?? '') ?> &middot; <?= e(ucwords(str_replace('_', ' ', $role ?? ''))) ?></span>
      <a href="<?= url() ?>" class="btn btn-outline-dark btn-sm">View Site</a>
      <a href="<?= url('logout.php') ?>" class="btn btn-ex-green btn-sm">Logout</a>
    </div>
  </div>
</nav>
<div class="container-fluid px-0">
  <div class="row g-0">
    <div class="col-lg-2 dash-sidebar border-end bg-white py-lg-4 px-3">
      <ul class="nav dash-nav gap-1">
        <?php foreach ($navItems as [$href, $icon, $label]): ?>
        <li class="nav-item">
          <a class="nav-link d-flex justify-content-between align-items-center <?= ($dashActive ?? '') === $href ? 'active bg-ex-green text-white' : 'text-dark' ?>" href="<?= url($href) ?>">
            <span><i class="bi <?= $icon ?>"></i> <?= e($label) ?></span>
            <?php if ($href === 'messages.php' && $unreadMsgCount > 0): ?><span class="badge bg-danger rounded-pill"><?= $unreadMsgCount ?></span><?php endif; ?>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="col-lg-10 py-4 px-3 px-lg-4">
      <?php $flashSuccess = Session::flash('success'); $flashError = Session::flash('error'); ?>
      <?php if ($flashSuccess): ?><div class="alert alert-success"><?= e($flashSuccess) ?></div><?php endif; ?>
      <?php if ($flashError): ?><div class="alert alert-danger"><?= e($flashError) ?></div><?php endif; ?>
