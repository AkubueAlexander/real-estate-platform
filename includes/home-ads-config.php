<?php
if (!defined('FLW_SECRET_KEY')) {
  define('FLW_SECRET_KEY', 'FLWSECK_TEST');
}

// Spot definitions: change price / slots / days here.
const HOME_AD_SPOTS = [
  'a' => ['name' => 'Grand Showcase',     'desc' => 'Large hero carousel on the homepage',   'price' => 5000, 'slots' => 6, 'days' => 30, 'icon' => 'bi-collection-play'],
  'b' => ['name' => 'Prime Banner Top',   'desc' => 'Upper side banner next to the showcase', 'price' => 6000, 'slots' => 4, 'days' => 30, 'icon' => 'bi-layout-sidebar-inset-reverse'],
  'c' => ['name' => 'Prime Banner Bottom','desc' => 'Lower side banner next to the showcase', 'price' => 6000, 'slots' => 4, 'days' => 30, 'icon' => 'bi-layout-sidebar-inset-reverse'],
];

/**
 * An ad is running when it has started and not ended. A 'queued' ad counts as running
 * once its start time passes, so it goes live on time without any cron job.
 * Use this fragment in WHERE clauses on home_page_ads (no table alias).
 */
const HOME_AD_LIVE_SQL = "status IN ('active','queued') AND starts_at <= NOW() AND ends_at > NOW()";

/** Ads running right now on a spot. */
function homeAdSlotsUsed(PDO $pdo, string $spot): int {
  $st = $pdo->prepare("SELECT COUNT(*) FROM home_page_ads WHERE spot = ? AND " . HOME_AD_LIVE_SQL);
  $st->execute([$spot]);
  return (int)$st->fetchColumn();
}


function homeAdNextStart(PDO $pdo, string $spot): array {
  $now   = (string)$pdo->query('SELECT NOW()')->fetchColumn();
  $slots = (int)HOME_AD_SPOTS[$spot]['slots'];

  $st = $pdo->prepare("SELECT ends_at FROM home_page_ads
    WHERE spot = ? AND status IN ('active','queued') AND ends_at > NOW() ORDER BY ends_at ASC");
  $st->execute([$spot]);
  $ends = $st->fetchAll(PDO::FETCH_COLUMN);

  $n = count($ends);
  return [$n < $slots ? $now : (string)$ends[$n - $slots], $now];
}

function homeAdsAbsUrl(string $path): string {
  $u = url($path);
  if (preg_match('#^https?://#i', $u)) return $u;
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  return $scheme . '://' . $_SERVER['HTTP_HOST'] . '/' . ltrim($u, '/');
}

/**
 * Called from the homepage (no cron). At most once a minute it:
 *  1. holds queued ads whose property is not published at start time (the clock restarts, no refund),
 *  2. flips due queued ads to 'active' and emails the advertiser once.
 */
function homeAdsActivateDue(PDO $pdo): void {
  $stamp = sys_get_temp_dir() . '/hpa_due_check';
  if (is_file($stamp) && time() - (int)@filemtime($stamp) < 60) return;
  @touch($stamp);

  try {
    // 1. Hold: property unpublished/removed when the ad was due to start
    $pdo->exec("UPDATE home_page_ads h
      LEFT JOIN properties p ON p.id = h.property_id
      SET h.starts_at = NOW(), h.ends_at = DATE_ADD(NOW(), INTERVAL h.duration_days DAY)
      WHERE h.status = 'queued' AND h.starts_at <= NOW() AND h.live_notified_at IS NULL
        AND (p.id IS NULL OR p.status <> 'published' OR p.deleted_at IS NOT NULL)");

    // 2. Go live + notify
    $due = $pdo->query("SELECT h.id, h.spot, h.ends_at, u.full_name, u.email, p.title, p.slug
      FROM home_page_ads h
      JOIN users u ON u.id = h.user_id
      JOIN properties p ON p.id = h.property_id AND p.status = 'published' AND p.deleted_at IS NULL
      WHERE h.status = 'queued' AND h.starts_at <= NOW() AND h.ends_at > NOW() AND h.live_notified_at IS NULL
      LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);

    $claim = $pdo->prepare("UPDATE home_page_ads SET status = 'active', live_notified_at = NOW()
      WHERE id = ? AND status = 'queued' AND live_notified_at IS NULL");

    foreach ($due as $r) {
      $claim->execute([$r['id']]);
      if ($claim->rowCount() < 1) continue;          // another visitor already handled it

      try {
        $spot = HOME_AD_SPOTS[$r['spot']]['name'] ?? 'Homepage';
        $html = '<p>Hi ' . e($r['full_name']) . ',</p>'
          . '<p>Good news: your homepage ad for <strong>' . e($r['title']) . '</strong> (' . e($spot) . ') is now live on EstateXchange.</p>'
          . '<p>It runs until <strong>' . e(date('M j, Y g:i A', strtotime($r['ends_at']))) . '</strong>.</p>'
          . '<p><a href="' . e(homeAdsAbsUrl('home-ads.php')) . '">View your ads</a></p>';
        Mailer::send($r['email'], $r['full_name'], 'Your homepage ad is now live', $html);
      } catch (Throwable $e) {
        error_log('homeAdsActivateDue mail failed (ad ' . $r['id'] . '): ' . $e->getMessage());
      }
    }
  } catch (Throwable $e) {
    error_log('homeAdsActivateDue failed: ' . $e->getMessage());
  }
}

// Uses your existing Database class
if (!function_exists('db')) {
  function db(): PDO {
    return Database::connection();
  }
}