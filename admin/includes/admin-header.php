<?php

/** Expects $pageTitle and $adminActive to be set by the including page. Requires an authenticated admin or super_admin. */
require_once __DIR__ . '/../../models/Notification.php';
Auth::requireRole($allowedRoles ?? ['admin', 'super_admin']);

$adminUser = Auth::user();
$adminUserId = (int)$adminUser['id'];
$unreadNotifCount = Notification::unreadCount($adminUserId);
$roleLabels = [
  'super_admin' => 'Super Administrator',
  'admin' => 'Administrator',
];
$adminPhoto = !empty($adminUser['profile_photo'])
  ? url('uploads/profile-pictures/' . $adminUser['profile_photo'])
  : 'https://ui-avatars.com/api/?name=' . urlencode($adminUser['full_name']) . '&background=0A2647&color=fff';

?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= e($pageTitle ?? 'Admin') ?> | EstateXchange</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="<?= asset('css/site.css') ?>" rel="stylesheet">

  <style>
    /* ---------- Brand / logo ---------- */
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

    /* ---------- Topbar ---------- */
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

    /* ---------- Shared layout safety ---------- */
    .admin-main { min-width: 0; flex: 1 1 auto; }
    .admin-content img,
    .admin-content video { max-width: 100%; height: auto; }

    .admin-sidebar {
      display: flex;
      flex-direction: column;
      overflow-y: auto;
      overscroll-behavior: contain;
    }
    .admin-sidebar-cta { margin-top: auto; flex-shrink: 0; }

    /* Nav is now several blocks (a <ul> per entry plus <details> groups).
       Stop any of them from stretching to fill spare height; only the CTA pushes to the bottom. */
    .admin-sidebar > * { flex-shrink: 0; }
    .admin-sidebar > .admin-nav,
    .admin-sidebar > details,
    .admin-sidebar > details > .admin-nav {
      flex: 0 0 auto !important;
      margin-top: 0;
      margin-bottom: 0;
    }
    .admin-sidebar > .admin-nav { padding-bottom: 0; }

    .admin-sidebar::-webkit-scrollbar { width: 6px; }
    .admin-sidebar::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, .15); border-radius: 3px; }

    /* ---------- Desktop: sticky sidebar ---------- */
    @media (min-width: 992px) {
      .admin-sidebar {
        position: sticky;
        top: 0;
        align-self: flex-start;
        height: 100vh;
      }
      .admin-bottom-nav { display: none !important; }
    }

    /* ---------- Mobile / tablet (< 992px) ---------- */
    @media (max-width: 991.98px) {

      /* Off-canvas sidebar */
      .admin-sidebar {
        position: fixed;
        top: 0;
        left: 0;
        bottom: 0;
        width: 280px;
        max-width: 85vw;
        height: 100vh;
        height: 100dvh;
        z-index: 1050;
        transform: translateX(-100%);
        transition: transform .25s ease;
        box-shadow: none;
      }
      .admin-shell.admin-sidebar-open .admin-sidebar {
        transform: translateX(0);
        box-shadow: 0 0 30px rgba(0, 0, 0, .35);
      }

      /* Dim overlay (click closes sidebar via footer JS) */
      .admin-shell::after {
        content: "";
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, .45);
        opacity: 0;
        pointer-events: none;
        transition: opacity .25s ease;
        z-index: 1040;
      }
      .admin-shell.admin-sidebar-open::after {
        opacity: 1;
        pointer-events: auto;
      }

      /* Topbar */
      .admin-topbar {
        position: sticky;
        top: 0;
        z-index: 1030;
        padding: .6rem .85rem;
        background: #fff;
        border-bottom: 1px solid rgba(0, 0, 0, .06);
      }
      .admin-hamburger {
        background: none;
        border: 0;
        font-size: 1.6rem;
        line-height: 1;
        padding: .25rem .5rem;
        color: #0A2647;
      }
      .admin-topbar-right { gap: .5rem; }
      .admin-topbar .btn span { display: none; } /* logout becomes icon-only */

      /* Content spacing; leave room for the bottom nav */
      .admin-content { padding: 1rem .85rem 5.5rem; }

      /* Bottom nav */
      .admin-bottom-nav {
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 1030;
        display: flex;
        justify-content: space-around;
        align-items: stretch;
        background: #fff;
        border-top: 1px solid rgba(0, 0, 0, .08);
        padding-bottom: env(safe-area-inset-bottom);
      }
      .admin-bottom-nav a {
        flex: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 2px;
        padding: .5rem .25rem;
        font-size: .68rem;
        color: #6c757d;
        text-decoration: none;
      }
      .admin-bottom-nav a i { font-size: 1.25rem; }
      .admin-bottom-nav a.active { color: #198754; font-weight: 600; }

      /* Generic fixes that help every page */
      .admin-content h1,
      .admin-content .h4 { font-size: 1.25rem; }
      .admin-card { overflow-x: auto; }
      .admin-table th,
      .admin-table td { white-space: nowrap; }
      .admin-content .btn-toolbar,
      .admin-content .d-flex.justify-content-between { flex-wrap: wrap; gap: .5rem; }
      .modal-dialog { margin: .5rem; }
      .admin-content .form-control,
      .admin-content .form-select { font-size: 16px; } /* stops iOS zoom on focus */
    }

    @media (max-width: 575.98px) {
      .admin-content .table-responsive { margin: 0 -.25rem; }
      .admin-content .btn-group { flex-wrap: wrap; }
    }
  </style>
</head>

<body class="admin-body">
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <div class="admin-sidebar-brand">
        <a href="<?= url() ?>" class="admin-logo-card">
          <span class="admin-logo-crop">
            <img src="<?= asset('images/logo.png') ?>" alt="Estate Xchange">
          </span>
        </a>
        <div class="admin-brand-sub text-center mt-1">Real Estate Platform</div>
      </div>

      <div class="admin-sidebar-user">
        <img src="<?= e($adminPhoto) ?>" alt="">
        <div>
          <div class="fw-semibold text-white small"><?= e($adminUser['full_name']) ?></div>
          <div class="admin-brand-sub"><?= e($roleLabels[$adminUser['role']] ?? ucwords(str_replace('_', ' ', $adminUser['role']))) ?></div>
          <div class="admin-online"><span></span> Online</div>
        </div>
      </div>

      <?php include __DIR__ . '/admin-sidebar.php'; ?>

      <div class="admin-sidebar-cta">
        <div class="fw-semibold text-white small mb-1">Grow your Real Estate Business</div>
        <p class="small mb-2">List more properties and reach thousands of buyers.</p>
        <a href="<?= url() ?>" class="btn btn-ex-green btn-sm w-100">View Website <i class="bi bi-box-arrow-up-right"></i></a>
      </div>
    </aside>

    <div class="admin-main">
      <header class="admin-topbar">
        <button class="admin-hamburger d-lg-none" type="button" aria-label="Toggle menu" aria-expanded="false"><i class="bi bi-list"></i></button>
        <div class="admin-topbar-title d-none d-md-block"><?= e($pageTitle ?? 'Admin') ?></div>
        <div class="admin-topbar-right">
          <a href="<?= url() ?>" class="admin-icon-btn d-lg-none" aria-label="View website"><i class="bi bi-box-arrow-up-right"></i></a>
          <a href="notifications.php" class="admin-icon-btn position-relative" aria-label="Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unreadNotifCount > 0): ?><span class="admin-badge"><?= $unreadNotifCount ?></span><?php endif; ?>
          </a>
          <a href="<?= url('logout.php') ?>" class="btn btn-ex-green btn-sm fw-semibold d-flex align-items-center gap-1" aria-label="Logout">
            <i class="bi bi-box-arrow-right"></i> <span>Logout</span>
          </a>
        </div>
      </header>
      <main class="admin-content">
        <?php $adminFlashSuccess = Session::flash('success');
        $adminFlashError = Session::flash('error'); ?>
        <?php if ($adminFlashSuccess): ?><div class="alert alert-success alert-dismissible fade show"><?= e($adminFlashSuccess) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
        <?php if ($adminFlashError): ?><div class="alert alert-danger alert-dismissible fade show"><?= e($adminFlashError) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>