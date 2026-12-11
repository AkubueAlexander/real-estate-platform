<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';

$pageTitle = 'About EstateXchange';
try {
    $stats = Property::platformStats();
} catch (Throwable $e) {
    $stats = ['agents' => 0, 'properties' => 0, 'clients' => 0, 'cities' => 0];
}

include __DIR__ . '/includes/header.php';
?>

<section class="hero py-5">
  <div class="container py-4 text-center">
    <h1 class="display-6 mb-3">About <span class="text-ex-green">EstateXchange</span></h1>
    <p class="mx-auto" style="color:#c9d2dc;max-width:640px">We are building global most trusted platform for connecting property seekers with verified agents, agencies and developers.</p>
  </div>
</section>

<section class="container py-5">
  <div class="row g-5 align-items-center">
    <div class="col-lg-6">
      <h2 class="section-title mb-3">Our Mission</h2>
      <p class="text-ex-muted">Globally, real estate has long been plagued by fake listings, unverified agents and opaque transactions. EstateXchange exists to fix that by combining numerous property listings and rigorous agent verification with a smooth modern search experience for buyers, renters and investors.</p>
      <p class="text-ex-muted">We empower agents and agencies with tools to list, manage and promote their properties whilst giving every property seeker confidence that what they see is what is really available.</p>
    </div>
    <div class="col-lg-6">
      <div class="row g-3">
       <div class="col-6">
  <a style="color:#1c2733" href="agents.php" class="text-decoration-none text-ex-navy d-block">
    <div class="card-ex p-4 text-center"><div class="stat-num text-ex-navy"><?= number_format($stats['agents']) ?></div><div class="small text-ex-muted">Active Agents</div></div>
  </a>
</div>
<div class="col-6">
  <a style="color:#1c2733" href="properties.php" class="text-decoration-none text-ex-navy d-block">
    <div class="card-ex p-4 text-center"><div class="stat-num text-ex-navy"><?= number_format($stats['properties']) ?></div><div class="small text-ex-muted">Properties Listed</div></div>
  </a>
</div>
<div class="col-6">
  <a style="color:#1c2733" href="#" class="text-decoration-none text-ex-navy d-block">
    <div class="card-ex p-4 text-center"><div class="stat-num text-ex-navy"><?= number_format($stats['clients']) ?></div><div class="small text-ex-muted">Registered Users</div></div>
  </a>
</div>
<div class="col-6">
  <a style="color:#1c2733" href="#" class="text-decoration-none text-ex-navy d-block">
    <div class="card-ex p-4 text-center"><div class="stat-num text-ex-navy"><?= (int)$stats['cities'] ?></div><div class="small text-ex-muted">States Covered</div></div>
  </a>
</div>
      </div>
    </div>
  </div>
</section>

<section class="py-5 bg-white border-top border-bottom">
  <div class="container">
    <h2 class="text-center section-title mb-5">What We Stand For</h2>
    <div class="row g-4 text-center">
      <div class="col-md-3">
        <div class="why-icon mx-auto mb-3"><i class="bi bi-shield-check"></i></div>
        <h6 class="fw-bold">Verified Agents</h6>
        <p class="small text-ex-muted">Every property goes through a structured verification process before it can be marked verified.</p>
      </div>
      <div class="col-md-3">
        <div class="why-icon mx-auto mb-3"><i class="bi bi-person-workspace"></i></div>
        <h6 class="fw-bold">Agent Accountability</h6>
        <p class="small text-ex-muted">Agents build reputation through real reviews from verified transactions and inspections.</p>
      </div>
      <div class="col-md-3">
        <div class="why-icon mx-auto mb-3"><i class="bi bi-graph-up-arrow"></i></div>
        <h6 class="fw-bold">Transparent Data</h6>
        <p class="small text-ex-muted">No fabricated numbers every statistic you see on EstateXchange reflects real platform activity.</p>
      </div>
      <div class="col-md-3">
        <div class="why-icon mx-auto mb-3"><i class="bi bi-lock"></i></div>
        <h6 class="fw-bold">Secure by Design</h6>
        <p class="small text-ex-muted">Built with strict security practices to protect user accounts, data, and transactions.</p>
      </div>
    </div>
  </div>
</section>

<section class="container pb-5">
  <div class="cta-band p-5 text-center">
    <h3 class="fw-bold mb-2">Ready to find your next property?</h3>
    <p style="color:#c9d2dc" class="mb-4">Join thousands exploring verified listings across the world.</p>
    <a href="<?= url('properties.php') ?>" class="btn btn-ex-green px-4">Explore Properties <i class="bi bi-arrow-right"></i></a>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
