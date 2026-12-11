<?php
/**
 * Admin sidebar navigation, included by admin-header.php inside <aside class="admin-sidebar">.
 * Uses the existing .admin-nav-label / .admin-nav styles from site.css.
 *
 * Expects $adminActive (current page file name, e.g. 'users.php') and $adminUser.
 * A link is live only if its page file exists in /admin; otherwise it shows as "Soon",
 * so the menu fills in by itself as pages are built.
 */

$navIsSuper = (($adminUser['role'] ?? '') === 'super_admin');
$navActive = $adminActive ?? '';
$navDir = dirname(__DIR__); // the /admin folder

// 'also' lists detail/action pages that should keep the parent link highlighted.
$navMenu = [
    ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'file' => 'dashboard.php'],

    ['label' => 'Users', 'icon' => 'bi-people', 'items' => [
        ['label' => 'All Users', 'file' => 'users.php', 'also' => ['user-view.php', 'user-edit.php']],
        ['label' => 'Agents', 'file' => 'agents.php', 'also' => ['agent-view.php', 'agent-verify.php']],
        ['label' => 'Agencies', 'file' => 'agencies.php', 'also' => ['agency-view.php', 'agency-edit.php']],
    ]],

    ['label' => 'Properties', 'icon' => 'bi-buildings', 'items' => [
        ['label' => 'All Listings', 'file' => 'properties.php', 'also' => ['property-view.php', 'property-edit.php', 'property-create.php', 'property-verify.php']],
      
    ]],

    ['label' => 'Catalogue', 'icon' => 'bi-tags', 'items' => [
        ['label' => 'Property Types', 'file' => 'property-types.php'],        
        ['label' => 'Commercial Categories', 'file' => 'commercial-categories.php'],      
        ['label' => 'States', 'file' => 'states.php'],
        ['label' => 'LGAs', 'file' => 'lgas.php'],
        ['label' => 'Areas', 'file' => 'areas.php'],
    ]],

    ['label' => 'Engagement', 'icon' => 'bi-chat-square-text', 'items' => [
        ['label' => 'Leads', 'file' => 'leads.php', 'also' => ['lead-view.php']],
        ['label' => 'Inspections', 'file' => 'inspections.php', 'also' => ['inspection-view.php']],
        ['label' => 'Reviews', 'file' => 'reviews.php', 'also' => ['review-view.php']],
    ]],

    ['label' => 'Money', 'icon' => 'bi-cash-stack', 'items' => [
        ['label' => 'Plans', 'file' => 'plans.php', 'also' => ['plan-edit.php']],
        ['label' => 'Subscriptions', 'file' => 'subscriptions.php', 'also' => ['subscription-view.php']],
        ['label' => 'Payments', 'file' => 'payments.php', 'also' => ['payment-view.php', 'payment-verify.php', 'payment-refund.php']],       
       ['label' => 'Revenue', 'file' => 'revenue.php'],      
        ['label' => 'Home Ads', 'file' => 'home-ads.php'],
        ['label' => 'Listing Ads', 'file' => 'listing-ads.php'],
        ['label' => 'Wallets', 'file' => 'wallets.php', 'also' => ['wallet-view.php', 'point-adjust.php']],
        ['label' => 'Point Transactions', 'file' => 'point-transactions.php'],
    ]],

    ['label' => 'Operations', 'icon' => 'bi-gear', 'items' => [
        ['label' => 'Notifications', 'file' => 'notifications.php', 'also' => ['notification-send.php']],
        ['label' => 'Audit Logs', 'file' => 'audit-logs.php', 'also' => ['audit-detail.php']],
        ['label' => 'Settings', 'file' => 'settings.php'],
    ]],

    ['label' => 'Admin Access', 'icon' => 'bi-shield-lock', 'super' => true, 'items' => [
        ['label' => 'Admin Users', 'file' => 'admin-users.php', 'also' => ['admin-user-create.php', 'admin-user-edit.php']],
    ]],
];

$navIsActive = static fn(array $i): bool =>
    $navActive === $i['file'] || in_array($navActive, $i['also'] ?? [], true);

$navIsLive = static fn(array $i): bool => is_file($navDir . '/' . $i['file']);
?>
<style>
  .ax-summary { cursor: pointer; list-style: none; display: flex; align-items: center; gap: .5rem; }
  .ax-summary::-webkit-details-marker { display: none; }
  .ax-summary::after { content: '\203A'; margin-left: auto; transition: transform .15s; }
  details[open] > .ax-summary::after { transform: rotate(90deg); }
  .ax-soon { opacity: .4; pointer-events: none; }
  .ax-soon small { margin-left: auto; font-size: .6rem; text-transform: uppercase; letter-spacing: .04em; }
</style>

<?php foreach ($navMenu as $entry): ?>
  <?php if (!empty($entry['super']) && !$navIsSuper) { continue; } ?>

  <?php if (isset($entry['file'])): ?>
    <ul class="admin-nav">
      <li>
        <a class="<?= $navIsActive($entry) ? 'active' : '' ?>" href="<?= e($entry['file']) ?>">
          <i class="bi <?= e($entry['icon']) ?>"></i> <span><?= e($entry['label']) ?></span>
        </a>
      </li>
    </ul>

  <?php else: ?>
    <?php
      $groupOpen = false;
      foreach ($entry['items'] as $i) {
          if ($navIsActive($i)) { $groupOpen = true; break; }
      }
    ?>
    <details <?= $groupOpen ? 'open' : '' ?>>
      <summary class="admin-nav-label ax-summary"><i class="bi <?= e($entry['icon']) ?>"></i> <?= e($entry['label']) ?></summary>
      <ul class="admin-nav">
        <?php foreach ($entry['items'] as $i): ?>
          <?php if ($navIsLive($i)): ?>
            <li>
              <a class="<?= $navIsActive($i) ? 'active' : '' ?>" href="<?= e($i['file']) ?>">
                <i class="bi bi-dot"></i> <span><?= e($i['label']) ?></span>
              </a>
            </li>
          <?php else: ?>
            <li>
              <a class="ax-soon" href="#" tabindex="-1" aria-disabled="true" title="Not built yet">
                <i class="bi bi-dot"></i> <span><?= e($i['label']) ?></span> <small>Soon</small>
              </a>
            </li>
          <?php endif; ?>
        <?php endforeach; ?>
      </ul>
    </details>
  <?php endif; ?>
<?php endforeach; ?>