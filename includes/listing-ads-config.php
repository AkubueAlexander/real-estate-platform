<?php

require_once __DIR__ . '/home-ads-config.php';

// ---- Pricing & capacity: change here ----------------------------------
const LISTING_AD_PRICE      = 5000;   // ₦ per month
const LISTING_AD_DAYS       = 30;     // days in one "month"
const LISTING_AD_MAX_MONTHS = 12;
const LISTING_AD_SLOTS      = 5;      // max live ads PER PURPOSE (sale / rent / lease / shortlet)
const LISTING_AD_PHONE      = '+234 800 000 0000';   // CHANGE ME: shown on the "Advertise here" slide

// Purpose values come from properties.listing_purpose
const LISTING_AD_PURPOSES = [
  'sale'     => ['label' => 'For Sale',  'badge' => 'FOR SALE',  'class' => 'bg-success'],
  'rent'     => ['label' => 'For Rent',  'badge' => 'FOR RENT',  'class' => 'bg-primary'],
  'lease'    => ['label' => 'For Lease', 'badge' => 'FOR LEASE', 'class' => 'bg-warning text-dark'],
  'shortlet' => ['label' => 'Short-let', 'badge' => 'SHORT-LET', 'class' => 'bg-info text-dark'],
];

/**
 * An ad is running when it has started and not ended. A paid 'queued' ad counts as running
 * the moment its start time passes, so it goes live on time even without a cron job.
 * $alias = table alias used in the query ('' for none).
 */
function listingAdLiveSql(string $alias = ''): string {
  $p = $alias === '' ? '' : $alias . '.';
  return "{$p}status IN ('active','queued') AND {$p}starts_at <= NOW() AND {$p}ends_at > NOW()";
}

/** Ads running right now for a purpose. Only PAID ads count (unpaid attempts never hold a slot). */
function listingAdSlotsUsed(PDO $pdo, string $purpose, int $excludeId = 0): int {
  $st = $pdo->prepare(
    "SELECT COUNT(*) FROM listing_page_ads l
       JOIN properties p ON p.id = l.property_id
      WHERE p.listing_purpose = ? AND l.id <> ? AND " . listingAdLiveSql('l')
  );
  $st->execute([$purpose, $excludeId]);
  return (int)$st->fetchColumn();
}

/**
 * When can a NEW ad for this purpose start?
 * Takes the end dates of every running + queued ad, sorted. With 5 slots the 6th ad starts when the
 * 1st ends, the 7th when the 2nd ends, and so on, so element [count - slots] is the next opening.
 * Returns [startDatetime, nowDatetime]; start == now when a slot is free.
 */
function listingAdNextStart(PDO $pdo, string $purpose, int $excludeId = 0): array {
  $now = (string)$pdo->query('SELECT NOW()')->fetchColumn();

  $st = $pdo->prepare(
    "SELECT l.ends_at FROM listing_page_ads l
       JOIN properties p ON p.id = l.property_id
      WHERE p.listing_purpose = ? AND l.id <> ?
        AND l.status IN ('active','queued') AND l.ends_at > NOW()
      ORDER BY l.ends_at ASC"
  );
  $st->execute([$purpose, $excludeId]);
  $ends = $st->fetchAll(PDO::FETCH_COLUMN);

  $n = count($ends);
  return [$n < LISTING_AD_SLOTS ? $now : (string)$ends[$n - LISTING_AD_SLOTS], $now];
}

/** Does this property already have a running or queued (paid) ad? */
function listingAdPropertyBusy(PDO $pdo, int $propertyId, int $excludeId = 0): bool {
  $st = $pdo->prepare(
    "SELECT 1 FROM listing_page_ads
      WHERE property_id = ? AND id <> ? AND status IN ('active','queued') AND ends_at > NOW() LIMIT 1"
  );
  $st->execute([$propertyId, $excludeId]);
  return (bool)$st->fetchColumn();
}

/** Per-purpose MySQL lock so two simultaneous payments can never be given the same slot. */
function listingAdLock(PDO $pdo, string $purpose, int $waitSeconds = 10): bool {
  $st = $pdo->prepare('SELECT GET_LOCK(?, ?)');
  $st->execute(['lpa_' . $purpose, $waitSeconds]);
  return (int)$st->fetchColumn() === 1;
}

function listingAdUnlock(PDO $pdo, string $purpose): void {
  try {
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['lpa_' . $purpose]);
  } catch (Throwable $e) { /* lock is released when the connection closes anyway */ }
}

/**
 * Called from the browse page and the advertiser page (no cron). At most once a minute it:
 *  1. holds queued ads whose property is not published at start time (clock restarts, no refund),
 *  2. flips due queued ads to 'active' and emails the agent once,
 *  3. closes queued ads whose whole run already passed unnoticed.
 */
function listingAdsActivateDue(PDO $pdo): void {
  $stamp = sys_get_temp_dir() . '/lpa_due_check';
  if (is_file($stamp) && time() - (int)@filemtime($stamp) < 60) return;
  @touch($stamp);

  try {
    // 1. Hold
    $pdo->exec(
      "UPDATE listing_page_ads l
         LEFT JOIN properties p ON p.id = l.property_id
          SET l.starts_at = NOW(), l.ends_at = DATE_ADD(NOW(), INTERVAL l.duration_days DAY)
        WHERE l.status = 'queued' AND l.starts_at <= NOW() AND l.live_notified_at IS NULL
          AND (p.id IS NULL OR p.status <> 'published' OR p.deleted_at IS NOT NULL)"
    );

    // 2. Go live + notify
    $due = $pdo->query(
      "SELECT l.id, l.ends_at, u.full_name, u.email, p.title, p.listing_purpose
         FROM listing_page_ads l
         JOIN users u ON u.id = l.user_id
         JOIN properties p ON p.id = l.property_id AND p.status = 'published' AND p.deleted_at IS NULL
        WHERE l.status = 'queued' AND l.starts_at <= NOW() AND l.ends_at > NOW() AND l.live_notified_at IS NULL
        LIMIT 20"
    )->fetchAll(PDO::FETCH_ASSOC);

    $claim = $pdo->prepare(
      "UPDATE listing_page_ads SET status = 'active', live_notified_at = NOW()
        WHERE id = ? AND status = 'queued' AND live_notified_at IS NULL"
    );

    foreach ($due as $r) {
      $claim->execute([$r['id']]);
      if ($claim->rowCount() < 1) continue;          // another visitor already handled it

      try {
        $label = LISTING_AD_PURPOSES[$r['listing_purpose']]['label'] ?? ucfirst((string)$r['listing_purpose']);
        $html = '<p>Hi ' . e($r['full_name']) . ',</p>'
          . '<p>Good news: your listing ad for <strong>' . e($r['title']) . '</strong> (' . e($label) . ') is now live on the EstateXchange Browse Properties page.</p>'
          . '<p>It runs until <strong>' . e(date('M j, Y g:i A', strtotime($r['ends_at']))) . '</strong>.</p>'
          . '<p><a href="' . e(homeAdsAbsUrl('listing-ads.php')) . '">View your ads</a></p>';
        Mailer::send($r['email'], $r['full_name'], 'Your listing ad is now live', $html);
      } catch (Throwable $e) {
        error_log('listingAdsActivateDue mail failed (ad ' . $r['id'] . '): ' . $e->getMessage());
      }
    }

    // 3. Whole run passed before anyone visited: close it quietly (no email)
    $pdo->exec(
      "UPDATE listing_page_ads SET status = 'active', live_notified_at = NOW()
        WHERE status = 'queued' AND ends_at <= NOW() AND live_notified_at IS NULL"
    );
  } catch (Throwable $e) {
    error_log('listingAdsActivateDue failed: ' . $e->getMessage());
  }
}

// Finds where property photos are stored (same detector used on the homepage)
function listingAdImageSql(PDO $pdo): ?string {
  $tables    = ['property_images', 'property_photos', 'property_media', 'property_gallery', 'listing_images', 'property_pictures', 'property_files'];
  $pathCols  = ['watermarked_path', 'image_path', 'file_path', 'path', 'image_url', 'photo_path', 'url', 'image', 'filename', 'file_name'];
  $orderCols = ['is_primary', 'is_cover', 'is_main', 'sort_order', 'position', 'id'];

  $in = implode(',', array_fill(0, count($tables), '?'));
  $st = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)");
  $st->execute($tables);
  $cols = [];
  foreach ($st->fetchAll(PDO::FETCH_NUM) as [$t, $c]) $cols[$t][] = $c;

  foreach ($tables as $t) {
    if (empty($cols[$t]) || !in_array('property_id', $cols[$t], true)) continue;
    foreach ($pathCols as $pc) {
      if (!in_array($pc, $cols[$t], true)) continue;
      $order = [];
      foreach ($orderCols as $oc) {
        if (in_array($oc, $cols[$t], true)) $order[] = "i.`{$oc}` " . (str_starts_with($oc, 'is_') ? 'DESC' : 'ASC');
      }
      $orderSql = $order ? 'ORDER BY ' . implode(', ', $order) : '';
      return "(SELECT i.`{$pc}` FROM `{$t}` i WHERE i.property_id = p.id {$orderSql} LIMIT 1)";
    }
  }
  return null;
}


function listingAdsPick(array $rows, int $limit): array {
  $groups = [];
  foreach ($rows as $r) {
    $groups[$r['listing_purpose']][] = $r;
  }

  foreach ($groups as &$g) {
    shuffle($g);
  }
  unset($g);

  $out = [];
  while (count($out) < $limit && array_filter($groups)) {
    $keys = array_keys($groups);
    shuffle($keys);                        // random purpose order each round
    foreach ($keys as $k) {
      if (!$groups[$k]) continue;
      $out[] = array_shift($groups[$k]);
      if (count($out) >= $limit) break;
    }
  }

  shuffle($out);                           // so slide 1 isn't always the same purpose
  return $out;
}

// Live, paid ads. $purpose = null shows ads of every purpose.
function listingAdsLoad(PDO $pdo, ?string $purpose, int $limit = 6): array {
  $imageSql = null;
  try { $imageSql = listingAdImageSql($pdo); } catch (Throwable $e) { $imageSql = null; }

  // Richest query first, then fall back so ads always show
  foreach ([[true, $imageSql], [false, $imageSql], [true, null], [false, null]] as [$withArea, $img]) {
    try {
      $extra = ($withArea ? ", a.name AS area_name" : ", NULL AS area_name")
             . ($img ? ", {$img} AS image" : ", NULL AS image");
      $join  = $withArea ? "LEFT JOIN areas a ON a.id = p.area_id" : "";
      $where = $purpose ? "AND p.listing_purpose = :purpose" : "";

      $st = $pdo->prepare(
        "SELECT p.id, p.title, p.agent_fee, p.caution_fee, p.slug, p.listing_purpose, p.price, p.price_period, p.bedrooms, p.bathrooms {$extra}
           FROM listing_page_ads l
           JOIN properties p ON p.id = l.property_id AND p.status = 'published' AND p.deleted_at IS NULL
           {$join}
          WHERE " . listingAdLiveSql('l') . " {$where}
          LIMIT 100"
      );
      if ($purpose) $st->bindValue(':purpose', $purpose);
      $st->execute();

      return listingAdsPick($st->fetchAll(PDO::FETCH_ASSOC), $limit);
    } catch (Throwable $e) { /* try next */ }
  }
  return [];
}