<?php

/** Expects $pageTitle and $adminActive to be set by the including page. Requires an authenticated staff user. */
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/Admin.php';
Auth::requireRole($allowedRoles ?? STAFF_ROLES);

$adminUser = Auth::user();
$adminUserId = (int)$adminUser['id'];
$unreadNotifCount = Notification::unreadCount($adminUserId);
$adminNav = $navItems ?? [];
$roleLabels = [
  'super_admin' => 'Super Administrator',
  'admin' => 'Administrator',
  'operations_manager' => 'Operations Manager',
  'verification_officer' => 'Verification Officer',
  'finance_officer' => 'Finance Officer',
  'support_staff' => 'Support Staff',
  'agent' => 'Property Agent',
  'agency_owner' => 'Agency Owner',
  'influencer' => 'Influencer Partner',
];




?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'Admin') ?> | EstateXchange</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="<?= asset('css/site.css') ?>" rel="stylesheet">

  <style>
    .admin-sidebar-brand {
      display: block;
      padding: 1rem 1.25rem;
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }

    .admin-logo-card {
      display: block;
      background: #fff;
      border-radius: 12px;
      padding: 10px 14px;
      max-width: 210px;
      margin: 0 auto;
    }

    .admin-logo-crop {
      display: block;
      position: relative;
      overflow: hidden;
      aspect-ratio: 314 / 196;
    }

    .admin-logo-crop img {
      position: absolute;
      max-width: none;
      width: 159.2%;
      left: -29.9%;
      top: -84.2%;
    }

    /* Topbar (search removed) */
    .admin-topbar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
    }

    .admin-topbar-title {
      font-family: 'Fraunces', serif;
      font-weight: 600;
      font-size: 1.15rem;
      color: #0A2647;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      min-width: 0;
    }

    .admin-topbar-right {
      margin-left: auto;
      display: flex;
      align-items: center;
      gap: .75rem;
    }
  </style>
</head>

<body class="admin-body">
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <div class="admin-sidebar-brand">
        <div>
          <div class="admin-sidebar-brand">
            <a href="<?= url() ?>" class="admin-logo-card">
              <span class="admin-logo-crop">
                <img src="<?= asset('images/logo.png') ?>" alt="Estate Xchange">
              </span>
            </a>
          </div>
          <div class="admin-brand-sub">Real Estate Platform</div>
        </div>
      </div>
      <div class="admin-sidebar-user">
        <img src="<?= $adminUser['profile_photo']
                    ? 'uploads/profile-pictures/' . $adminUser['profile_photo']
                    : 'https://ui-avatars.com/api/?name=' . urlencode($adminUser['full_name']) . '&background=0A2647&color=fff';
                  ?>" alt="">
        <div>
          <div class="fw-semibold text-white small"><?= e($adminUser['full_name']) ?></div>
          <div class="admin-brand-sub"><?= e($roleLabels[$adminUser['role']] ?? ucwords(str_replace('_', ' ', $adminUser['role']))) ?></div>
          <div class="admin-online"><span></span> Online</div>
        </div>
      </div>
      <div class="admin-nav-label">Main Navigation</div>
      <ul class="admin-nav">
        <?php foreach ($adminNav as [$href, $icon, $label]): ?>
          <li>
            <a class="<?= ($adminActive ?? '') === $href ? 'active' : '' ?>" href="<?= url($href) ?>">
              <i class="bi <?= $icon ?>"></i> <span><?= e($label) ?></span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
      <div class="admin-sidebar-cta">
        <div class="fw-semibold text-white small mb-1">Grow your Real Estate Business</div>
        <p class="small mb-2">List more properties and reach thousands of buyers.</p>
        <a href="<?= url() ?>" class="btn btn-ex-green btn-sm w-100">View Website <i class="bi bi-box-arrow-up-right"></i></a>
      </div>
    </aside>

    <div class="admin-main">
      <header class="admin-topbar">
        <button class="admin-hamburger d-lg-none" type="button" aria-label="Toggle menu"><i class="bi bi-list"></i></button>
        <div class="admin-topbar-title d-none d-md-block"><?= e($pageTitle ?? 'Admin') ?></div>
        <div class="admin-topbar-right">
          <?php if ($adminUser['role'] === 'agent' || $adminUser['role'] === 'agency_owner'): ?>
            <?php require_once __DIR__ . '/../models/PointWallet.php'; ?>
            <a href="<?= url('billing.php') ?>" class="btn btn-warning btn-sm fw-semibold d-flex align-items-center gap-1">
              <i class="bi bi-coin"></i> <?= (int)PointWallet::balanceFor($adminUserId) ?> pts
            </a>
          <?php endif; ?>
          <a href="<?= url() ?>" class="admin-icon-btn d-lg-none"><i class="bi bi-box-arrow-up-right"></i></a>
          <a href="#" class="admin-icon-btn position-relative">
            <i class="bi bi-bell"></i>
            <?php if ($unreadNotifCount > 0): ?><span class="admin-badge"><?= $unreadNotifCount ?></span><?php endif; ?>
          </a>
          <a href="<?= url('messages.php') ?>" class="admin-icon-btn position-relative d-none d-sm-inline-flex">
            <i class="bi bi-envelope"></i>
          </a>
          <a href="<?= url('logout.php') ?>" class="btn btn-ex-green btn-sm fw-semibold d-flex align-items-center gap-1">
            <i class="bi bi-box-arrow-right"></i> <span>Logout</span>
          </a>
        </div>
      </header>
      <main class="admin-content">
        <?php $adminFlashSuccess = Session::flash('success');
        $adminFlashError = Session::flash('error'); ?>
        <?php if ($adminFlashSuccess): ?><div class="alert alert-success alert-dismissible fade show"><?= e($adminFlashSuccess) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
        <?php if ($adminFlashError): ?><div class="alert alert-danger alert-dismissible fade show"><?= e($adminFlashError) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>