<?php

require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Subscription.php';


Auth::requireRole(['agent', 'agency_owner']);

$pageTitle = 'EstateXchange Plans';

$plans = Subscription::allPlans();?>


<?php include __DIR__ . '/includes/header.php'; ?>

<style>
  :root {
    --navy: #14213D;
    --navy-deep: #0D1729;
    --cream: #F7F4EE;
    --gold: #C89B3C;
    --gold-deep: #A87F2C;
    --brick: #B65C38;
    --slate: #34394A;
    --slate-soft: #6B7280;
    --green: #2F7A4F;
    --line: #E4DFD3;
    --card: #FFFFFF;
  }

  * {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
  }

  body {
    background: var(--cream);
    color: var(--slate);
    font-family: 'Inter', sans-serif;
    line-height: 1.5;
    -webkit-font-smoothing: antialiased;
  }

  body {
    transition: opacity .3s ease;
  }

  body.page-fade-out {
    opacity: 0;
  }

  .cta.is-loading {
    opacity: .7;
    cursor: wait;
  }

  .mono {
    font-family: 'IBM Plex Mono', monospace;
  }

  h1,
  h2,
  h3 {
    font-family: 'Fraunces', serif;
    color: var(--navy);
  }

  .wrap {
    max-width: 1180px;
    margin: 0 auto;
    padding: 0 28px;
  }

  /* HERO */
  .hero {
    background: linear-gradient(180deg, var(--navy) 0%, var(--navy-deep) 100%);
    color: var(--cream);
    padding: 76px 0 64px;
    position: relative;
    overflow: hidden;
  }

  .hero::after {
    content: "";
    position: absolute;
    right: -120px;
    top: -120px;
    width: 420px;
    height: 420px;
    border: 1px solid rgba(200, 155, 60, 0.18);
    border-radius: 50%;
  }

  .hero::before {
    content: "";
    position: absolute;
    right: -40px;
    top: -40px;
    width: 280px;
    height: 280px;
    border: 1px solid rgba(200, 155, 60, 0.28);
    border-radius: 50%;
  }

  .eyebrow {
    font-family: 'IBM Plex Mono', monospace;
    letter-spacing: .14em;
    text-transform: uppercase;
    font-size: 12.5px;
    color: var(--gold);
    margin-bottom: 18px;
  }

  .hero h1 {
    font-size: 44px;
    font-weight: 600;
    line-height: 1.12;
    max-width: 760px;
    color: #fff;
  }

  .hero h1 em {
    font-style: italic;
    color: var(--gold);
    font-weight: 500;
  }

  .hero p.lede {
    font-size: 17px;
    color: #C9CEDB;
    max-width: 560px;
    margin-top: 18px;
  }

  .stat-strip {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1px;
    background: rgba(255, 255, 255, 0.12);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 14px;
    margin-top: 44px;
    overflow: hidden;
    max-width: 820px;
  }

  .stat {
    background: rgba(255, 255, 255, 0.03);
    padding: 22px 24px;
  }

  .stat .num {
    font-family: 'IBM Plex Mono', monospace;
    font-size: 26px;
    color: var(--gold);
    font-weight: 600;
  }

  .stat .lbl {
    font-size: 12.5px;
    color: #A9AFC0;
    margin-top: 6px;
  }

  /* SECTION HEADERS */
  .section {
    padding: 64px 0;
  }

  .section-head {
    max-width: 640px;
    margin-bottom: 40px;
  }

  .section-head .eyebrow {
    color: var(--brick);
  }

  .section-head h2 {
    font-size: 30px;
    font-weight: 600;
  }

  .section-head p {
    color: var(--slate-soft);
    margin-top: 10px;
    font-size: 15px;
  }

  .legend {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 14px;
    margin-top: 22px;
    margin-bottom: 22px;
  }

  .legend div {
    background: var(--card);
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 12px 14px;
    font-size: 12.5px;
    color: var(--slate-soft);
  }

  .legend b {
    display: block;
    color: var(--navy);
    font-family: 'IBM Plex Mono', monospace;
    font-size: 11.5px;
    letter-spacing: .02em;
    margin-bottom: 4px;
  }

  /* BILLING TOGGLE */
  .billing-toggle-row {
    display: flex;
    justify-content: center;
    margin: 8px 0 32px;
  }

  .billing-toggle {
    display: inline-flex;
    background: var(--card);
    border: 1px solid var(--line);
    border-radius: 999px;
    padding: 5px;
    gap: 4px;
    box-shadow: 0 6px 18px -12px rgba(20, 33, 61, 0.25);
  }

  .billing-toggle button {
    appearance: none;
    border: none;
    background: transparent;
    font-family: 'IBM Plex Mono', monospace;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--slate-soft);
    padding: 10px 16px;
    border-radius: 999px;
    cursor: pointer;
    transition: background .15s ease, color .15s ease;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 7px;
  }

  .billing-toggle button:hover {
    color: var(--navy);
  }

  .billing-toggle button.active {
    background: var(--navy);
    color: #fff;
  }

  .save-badge {
    display: inline-block;
    background: var(--green);
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 20px;
    letter-spacing: .01em;
  }

  .billing-toggle button.active .save-badge {
    background: var(--gold);
    color: var(--navy-deep);
  }

  /* PRICING GRID */
  .plans {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
  }

  .plan {
    background: var(--card);
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 26px 22px 24px;
    display: flex;
    flex-direction: column;
    position: relative;
  }

  .plan.premium {
    border: 1px solid var(--gold);
    box-shadow: 0 18px 40px -18px rgba(200, 155, 60, 0.45);
  }

  .plan.premium::before {
    content: "MOST UPGRADED TO";
    font-family: 'IBM Plex Mono', monospace;
    font-size: 10.5px;
    letter-spacing: .1em;
    background: var(--gold);
    color: var(--navy-deep);
    padding: 5px 10px;
    border-radius: 20px;
    position: absolute;
    top: -13px;
    left: 22px;
    font-weight: 600;
  }

  .plan-name {
    font-family: 'Fraunces', serif;
    font-size: 20px;
    color: var(--navy);
    font-weight: 600;
  }

  .plan-tag {
    font-size: 12.5px;
    color: var(--slate-soft);
    margin-top: 3px;
    min-height: 32px;
  }

  .gauge-row {
    display: flex;
    align-items: center;
    gap: 14px;
    margin: 16px 0 14px;
  }

  .gauge {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    flex: none;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
  }

  .gauge .hole {
    width: 46px;
    height: 46px;
    background: var(--card);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
  }

  .gauge .pct {
    font-family: 'IBM Plex Mono', monospace;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--navy);
  }

  .gauge-label {
    font-size: 11.5px;
    color: var(--slate-soft);
    line-height: 1.35;
  }

  .gauge-label b {
    color: var(--slate);
    display: block;
    font-size: 12px;
  }

  .price-row {
    margin: 6px 0 2px;
    display: flex;
    align-items: baseline;
    gap: 8px;
    flex-wrap: wrap;
  }

  .price {
    font-family: 'IBM Plex Mono', monospace;
    font-size: 30px;
    font-weight: 600;
    color: var(--navy);
  }

  .price .per {
    font-size: 13px;
    color: var(--slate-soft);
    font-family: 'Inter', sans-serif;
  }

  .price-original {
    font-family: 'IBM Plex Mono', monospace;
    font-size: 14px;
    color: var(--slate-soft);
    text-decoration: line-through;
  }

  .price-meta {
    font-size: 12px;
    color: var(--slate-soft);
    margin-bottom: 16px;
    min-height: 16px;
  }

  .price-meta .save-inline {
    color: var(--green);
    font-weight: 600;
  }

  .vs-npc {
    font-size: 12px;
    color: var(--green);
    margin-bottom: 16px;
    font-weight: 600;
  }

  .feat-list {
    list-style: none;
    margin: 6px 0 20px;
    flex: 1;
  }

  .feat-list li {
    font-size: 13.5px;
    padding: 7px 0;
    border-top: 1px solid var(--line);
    display: flex;
    justify-content: space-between;
    gap: 10px;
  }

  .feat-list li:first-child {
    border-top: none;
  }

  .feat-list li span:first-child {
    color: var(--slate-soft);
  }

  .feat-list li span:last-child {
    font-weight: 600;
    color: var(--navy);
    font-family: 'IBM Plex Mono', monospace;
    font-size: 13px;
  }

  .cta {
    display: block;
    text-align: center;
    padding: 12px 0;
    border-radius: 9px;
    font-weight: 600;
    font-size: 14px;
    text-decoration: none;
    border: 1px solid var(--navy);
    color: var(--navy);
  }

  .plan.premium .cta {
    background: var(--gold);
    border-color: var(--gold);
    color: var(--navy-deep);
  }

  .upgrade-note {
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px dashed var(--line);
    font-size: 12.5px;
    color: var(--slate-soft);
  }

  .upgrade-note b {
    color: var(--brick);
    display: block;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .06em;
    margin-bottom: 4px;
    font-family: 'IBM Plex Mono', monospace;
  }

  /* COMPARISON TABLE */
  .compare {
    background: var(--navy);
    border-radius: 18px;
    padding: 40px 36px;
    color: var(--cream);
  }

  .compare h2 {
    color: #fff;
    font-size: 26px;
    margin-bottom: 6px;
  }

  .compare p.sub {
    color: #A9AFC0;
    font-size: 14.5px;
    margin-bottom: 26px;
    max-width: 520px;
  }

  table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
  }

  th {
    font-family: 'IBM Plex Mono', monospace;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--gold);
    text-align: left;
    padding: 10px 12px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.18);
  }

  td {
    padding: 12px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  }

  tr td:first-child {
    color: #fff;
    font-weight: 600;
  }

  .npc-col {
    color: #8B93A8;
  }

  .win {
    color: var(--gold);
    font-weight: 600;
    font-family: 'IBM Plex Mono', monospace;
  }

  /* FOOTER CTA */
  .final {
    text-align: center;
    padding: 70px 0 90px;
  }

  .final h2 {
    font-size: 32px;
    max-width: 640px;
    margin: 0 auto 14px;
  }

  .final p {
    color: var(--slate-soft);
    max-width: 480px;
    margin: 0 auto 26px;
  }

  .final .cta {
    display: inline-block;
    background: var(--navy);
    color: #fff;
    border-color: var(--navy);
    padding: 14px 34px;
    font-size: 15px;
  }

  @media(max-width:980px) {
    .plans {
      grid-template-columns: repeat(2, 1fr);
    }

    .stat-strip {
      grid-template-columns: 1fr;
    }

    .hero h1 {
      font-size: 32px;
    }

    table {
      font-size: 12px;
    }
  }

  @media(max-width:600px) {
    .plans {
      grid-template-columns: 1fr;
    }

    .compare {
      padding: 26px 18px;
    }

    .billing-toggle {
      flex-wrap: wrap;
      justify-content: center;
    }
  }
</style>

<section class="hero">
  <div class="wrap">
    <div class="eyebrow">EstateXchange · Agent Subscriptions</div>
    <h1>Every listing deserves a chance to be seen. <em>On EstateXchange, they all get one.</em></h1>

  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head">
      <div class="eyebrow">Plans</div>

      <p>Each ring shows the share of your active listings that can be boosted that month.</p>

    </div>

    <div class="legend">
        <div><b>Not rated</b>Clients can't leave you a rating yet</div>
        <div><b>Private</b>Clients can rate you, but only you see the score</div>
        <div><b>Public</b>Your rating is visible to clients and investors browsing the platform</div>
      </div>

    <!-- Billing cycle selector: recalculates prices client-side via billing-toggle script below -->
    <div class="billing-toggle-row">
      <div class="billing-toggle" role="tablist" aria-label="Billing cycle">
        <button type="button" data-billing="monthly" class="active">Monthly</button>
        <button type="button" data-billing="quarterly">3 Months <span class="save-badge">-5%</span></button>
        <button type="button" data-billing="semiannual">6 Months <span class="save-badge">-10%</span></button>
        <button type="button" data-billing="yearly">Yearly <span class="save-badge">-15%</span></button>
      </div>
    </div>

    <div class="plans">

      <?php foreach ($plans as $plan): ?>

        <!-- Plan card: data-* attributes are read by assets/js/plan-payment.js
             data-plan-amount       = base MONTHLY price (unchanged, used as the source of truth)
             data-plan-charge-amount = amount to actually charge for the currently selected billing
                                       cycle (kept in sync by the billing-toggle script below) -->
        <div class="plan"
          data-plan-id="<?php echo htmlspecialchars($plan['id'] ?? '') ?>"
          data-plan-name="<?php echo htmlspecialchars($plan['name']) ?>"
          data-plan-amount="<?php echo (float) ($plan['price'] ?? 0) ?>"
          data-plan-charge-amount="<?php echo (float) ($plan['price'] ?? 0) ?>"
          data-billing-months="1">

          <div class="plan-name"><?php echo $plan['name'] ?>
            <span class="text-ex-green">- <span data-multiply data-base="<?php echo (int) $plan['points'] ?>"><?php echo $plan['points'] ?></span> Points</span>
          </div>
          <div class="plan-tag"><?php echo $plan['descriptions'] ?></div>

          <div class="gauge-row">
            <?php
            $percent = (int) round(($plan['boosts'] / $plan['active_listings']) * 100);
            $deg = (int) round(($percent / 100) * 360);
            if ($deg <= 0) {
              $gaugeStyle = "background: conic-gradient(var(--line) 0deg 360deg);";
            } elseif ($deg >= 360) {
              $gaugeStyle = "background: conic-gradient(var(--gold) 0deg 360deg);";
            } else {
              $gaugeStyle = "background: conic-gradient(var(--gold) 0deg {$deg}deg, var(--line) {$deg}deg 360deg);";
            }
            ?>
            <div class="gauge" style="<?= $gaugeStyle ?>">
              <div class="hole">
                <span class="pct"><?php echo $percent; ?>%</span>
              </div>
            </div>
            <div class="gauge-label"><b>
              <span data-multiply data-base="<?php echo (int) $plan['boosts'] ?>"><?php echo $plan['boosts'] ?></span> of
              <span data-multiply data-base="<?php echo (int) $plan['active_listings'] ?>"><?php echo $plan['active_listings'] ?></span>
            </b>listings boostable</div>
          </div>

          <div class="price-row">
            <span class="price-original" data-price-original style="display:none"></span>
            <span class="price" data-price-display>₦<?php echo number_format($plan['price'] ?? 0) ?></span>
            <span class="per">/mo</span>
          </div>
          <div style="font-size: 1rem;" class="price-meta" data-price-meta></div>

          <ul class="feat-list">
            <li><span>Active listings</span>
                <span data-multiply data-base="<?php echo (int) $plan['active_listings'] ?>"><?php echo $plan['active_listings']; ?></span></li>
            <li><span data-boost-label>Boosts/mo</span>
                <span data-multiply data-base="<?php echo (int) $plan['boosts'] ?>"><?php echo $plan['boosts']; ?></span></li>
            <li><span>Agent ratings</span><span><?php echo $plan['agent_ratings']; ?></span></li>
          </ul>

          <!-- href="#" removed on purpose: plan-payment.js intercepts the click -->
          <a class="cta btn btn-ex-green" href="#"><?php echo $plan['submit_text']; ?></a>

          <?php if ($plan['why_upgrade'] !== ''): ?>
            <div class="upgrade-note">
              <b>Why upgrade</b> <?php echo $plan['why_upgrade']  ?>
            </div>
          <?php endif ?>

        </div>

      <?php endforeach ?>

    </div>




  </div>
</section>

<script>
  // Billing cycle pricing: monthly / 3-month (-5%) / 6-month (-10%) / yearly (-15%)
  // Points, active listings and boosts are multiplied by the number of months.
  (function () {
    var BILLING_OPTIONS = {
      monthly:    { months: 1,  discount: 0,    label: 'Monthly' },
      quarterly:  { months: 3,  discount: 0.05, label: '3 Months' },
      semiannual: { months: 6,  discount: 0.10, label: '6 Months' },
      yearly:     { months: 12, discount: 0.15, label: 'Yearly' }
    };

    function formatNaira(n) {
      return '₦' + Math.round(n).toLocaleString('en-NG');
    }

    function applyBilling(key) {
      var opt = BILLING_OPTIONS[key];
      if (!opt) return;

      document.querySelectorAll('.billing-toggle button').forEach(function (btn) {
        btn.classList.toggle('active', btn.dataset.billing === key);
      });

      document.querySelectorAll('.plan').forEach(function (card) {
        var base = parseFloat(card.dataset.planAmount || '0'); // base monthly price
        var fullPrice = base * opt.months;
        var total = fullPrice * (1 - opt.discount);
        var perMonth = total / opt.months;

        // Keep the charge-ready total in sync for plan-payment.js
        card.dataset.billingMonths = opt.months;
        card.dataset.planChargeAmount = total.toFixed(2);

        var priceEl = card.querySelector('[data-price-display]');
        var originalEl = card.querySelector('[data-price-original]');
        var metaEl = card.querySelector('[data-price-meta]');

        if (priceEl) priceEl.textContent = formatNaira(perMonth);

        if (originalEl) {
          if (opt.discount > 0) {
            originalEl.textContent = formatNaira(base);
            originalEl.style.display = 'inline';
          } else {
            originalEl.style.display = 'none';
          }
        }

        if (metaEl) {
          if (opt.months === 1) {
            metaEl.innerHTML = '';
          } else {
            var savings = fullPrice - total;
            metaEl.innerHTML = 'Billed ' + formatNaira(total) + ' every ' + opt.months + ' months &middot; ' +
              '<span class="save-inline">Save ' + formatNaira(savings) + ' (' + Math.round(opt.discount * 100) + '%)</span>';
          }
        }

        // Multiply points, active listings and boosts by the selected duration
        card.querySelectorAll('[data-multiply]').forEach(function (el) {
          var baseVal = parseInt(el.dataset.base || '0', 10);
          el.textContent = (baseVal * opt.months).toLocaleString('en-NG');
        });

        var boostLabel = card.querySelector('[data-boost-label]');
        if (boostLabel) {
          boostLabel.textContent = opt.months === 1 ? 'Boosts/mo' : 'Boosts (' + opt.months + ' mo)';
        }
      });
    }

    document.addEventListener('DOMContentLoaded', function () {
      document.querySelectorAll('.billing-toggle button').forEach(function (btn) {
        btn.addEventListener('click', function () {
          applyBilling(btn.dataset.billing);
        });
      });
      applyBilling('monthly');
    });
  })();
</script>

<script src="assets/js/plan-payment.js" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>