<?php
require_once __DIR__ . '/../core/bootstrap.php';
date_default_timezone_set('Africa/Lagos');

$pdo = Database::connection();
$pdo->beginTransaction();

try {
    // Lock matching rows so a second, overlapping cron run can't double-process them.
    $stmt = $pdo->prepare(
        "SELECT id FROM properties
         WHERE status = 'scheduled' AND scheduled_at <= UTC_TIMESTAMP()
         FOR UPDATE"
    );
    $stmt->execute();
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if ($ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $update = $pdo->prepare(
            "UPDATE properties
             SET status = 'published', published_at = NOW(), scheduled_at = NULL
             WHERE id IN ($placeholders)"
        );
        $update->execute($ids);
    }

    $pdo->commit();
    echo count($ids) . " listing(s) published at " . date('Y-m-d H:i:s') . "\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('[cron:publish_scheduled_listings] ' . $e->getMessage());
    echo "Error — see error log\n";
    exit(1);
}