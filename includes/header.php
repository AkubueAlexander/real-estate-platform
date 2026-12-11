<?php

$siteName = 'EstateXchange';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? $siteName) ?> | <?= e($siteName) ?></title>
  <meta name="description" content="<?= e($pageDescription ?? 'Find verified properties for sale and rent across Nigeria. Buy, rent, and connect with trusted agents on EstateXchange.') ?>">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="<?= asset('css/site.css') ?>" rel="stylesheet">
</head>

<body>
  <nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top py-3">
    <div class="container">
      <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= url() ?>">
        <span class="navbar-brand-mark"><i class="bi bi-house-door-fill"></i></span>
        <span>Estate<span class="text-ex-green">Xchange</span></span>
      </a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" aria-controls="navMain" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="navMain">
        <ul class="navbar-nav mx-auto gap-lg-2">
          <li class="nav-item"><a class="nav-link" href="<?= url() ?>">Home</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= url('properties.php?purpose=sale') ?>">Buy</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= url('property-form.php') ?>">Sell</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= url('properties.php?purpose=rent') ?>">Rent</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= url('properties.php?purpose=lease') ?>">Lease</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= url('agents.php') ?>">Realtor</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= url('plans.php') ?>">Subscription</a></li>
        </ul>

        <div class="nav-auth d-flex flex-column flex-lg-row gap-2 mt-3 mt-lg-0 pb-2 pb-lg-0">
          <?php if (Auth::check()): ?>
            <a href="<?= url('dashboard.php') ?>" class="btn btn-ex-navy px-3">Dashboard</a>
            <a href="<?= url('logout.php') ?>" class="btn btn-ex-green px-3">Logout</a>
          <?php else: ?>
            <a href="<?= url('login.php') ?>" class="btn btn-ex-navy px-3">Login</a>
            <a href="<?= url('register.php') ?>" class="btn btn-ex-green px-3">Register</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>