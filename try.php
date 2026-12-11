<?php


// Generate a fresh key (e.g. `openssl rand -hex 16`). Never paste it in chat.
const ACCESS_KEY = 'b20ce74f5811e837c7f569636f9defca';

if (ACCESS_KEY === 'CHANGE_ME'
    || !hash_equals(ACCESS_KEY, (string)($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/core/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');

$pdo   = Database::connection();
$table = 'listing_page_ads';

/** Does a column exist on the table? */
function columnExists(PDO $pdo, string $table, string $column): bool
{
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $st->execute([$table, $column]);
    return (int)$st->fetchColumn() > 0;
}

/** Does an index exist on the table? */
function indexExists(PDO $pdo, string $table, string $index): bool
{
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'
    );
    $st->execute([$table, $index]);
    return (int)$st->fetchColumn() > 0;
}

try {
    // 1. Add the 'queued' status (safe to re-run)
    $pdo->exec(
        "ALTER TABLE `listing_page_ads`
           MODIFY `status` ENUM('pending','queued','active','failed','refund_due')
           CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci
           NOT NULL DEFAULT 'pending'"
    );
    echo "[1] status enum updated (queued added)\n";

    // 2. Track the "your ad is live" email so it is sent only once
    if (columnExists($pdo, $table, 'live_notified_at')) {
        echo "[2] live_notified_at already exists - skipped\n";
    } else {
        $pdo->exec(
            "ALTER TABLE `listing_page_ads`
               ADD COLUMN `live_notified_at` DATETIME NULL DEFAULT NULL AFTER `ends_at`"
        );
        echo "[2] live_notified_at column added\n";
    }

    // 3. Speed up the activation check and the next-date lookup
    if (indexExists($pdo, $table, 'idx_lpa_queue')) {
        echo "[3] idx_lpa_queue already exists - skipped\n";
    } else {
        $pdo->exec(
            "ALTER TABLE `listing_page_ads`
               ADD INDEX `idx_lpa_queue` (`status`, `starts_at`, `ends_at`)"
        );
        echo "[3] idx_lpa_queue index added\n";
    }

    // 4. Optional: mark already-running ads as notified (no "live" email for them)
    if (($_GET['backfill'] ?? '') === '1') {
        $rows = $pdo->exec(
            "UPDATE `listing_page_ads`
                SET `live_notified_at` = COALESCE(`paid_at`, NOW())
              WHERE `status` = 'active' AND `live_notified_at` IS NULL"
        );
        echo "[4] backfill done - {$rows} active ad(s) marked as notified\n";
    } else {
        echo "[4] backfill skipped (add &backfill=1 to the URL to run it)\n";
    }

    echo "\nDone. Now delete this file from the server.";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Failed: ' . $e->getMessage();
}