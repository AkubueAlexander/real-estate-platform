<?php
/**
 * BuyerInspection
 * Everything the buyer's inspections page needs: list, buckets, cancel, reschedule.
 * Uses the PDO from BuyerDashboard::db() so the Database adjustment lives in one place.
 */
class BuyerInspection
{
    public const OPEN = ['requested', 'accepted', 'rescheduled'];

    // ------------------------------------------------------------------
    // Reads
    // ------------------------------------------------------------------

    public static function forBuyer(int $buyerId): array
    {
        $st = BuyerDashboard::db()->prepare(
            'SELECT i.id, i.property_id, i.agent_user_id, i.scheduled_date, i.scheduled_time,
                    i.attendee_count, i.status, i.agent_notes, i.created_at,
                    p.title AS property_title, p.slug AS property_slug, p.address_line,
                    a.full_name AS agent_name, a.phone AS agent_phone, a.whatsapp AS agent_whatsapp
               FROM inspections i
               JOIN properties p ON p.id = i.property_id
               JOIN users a ON a.id = i.agent_user_id
              WHERE i.buyer_user_id = ?
              ORDER BY i.scheduled_date DESC, i.scheduled_time DESC'
        );
        $st->execute([$buyerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** upcoming | completed | closed */
    public static function bucket(array $i): string
    {
        if ($i['status'] === 'completed') {
            return 'completed';
        }
        if (in_array($i['status'], self::OPEN, true) && (string)$i['scheduled_date'] >= date('Y-m-d')) {
            return 'upcoming';
        }
        return 'closed'; // cancelled, rejected, or an open request whose date has passed
    }

    public static function canModify(array $i): bool
    {
        return self::bucket($i) === 'upcoming';
    }

    // ------------------------------------------------------------------
    // Writes (return ['ok' => bool, 'message' => string])
    // ------------------------------------------------------------------

    public static function cancel(int $id, int $buyerId): array
    {
        $pdo = BuyerDashboard::db();
        $pdo->beginTransaction();
        try {
            $row = self::lockOwned($pdo, $id, $buyerId);
            if (!$row) {
                $pdo->rollBack();
                return self::fail('Inspection not found.');
            }
            if (!self::canModify($row)) {
                $pdo->rollBack();
                return self::fail('This inspection can no longer be cancelled.');
            }

            $pdo->prepare("UPDATE inspections SET status = 'cancelled' WHERE id = ? AND buyer_user_id = ?")
                ->execute([$id, $buyerId]);

            self::notifyAgent(
                $pdo,
                (int)$row['agent_user_id'],
                'inspection_cancelled',
                'Inspection cancelled',
                $row['buyer_name'] . ' cancelled their inspection for "' . $row['title'] . '".'
            );

            $pdo->commit();
            return ['ok' => true, 'message' => 'Inspection cancelled.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BuyerInspection::cancel ' . $e->getMessage());
            return self::fail('Something went wrong. Please try again.');
        }
    }

    /** Buyer proposes a new slot; status goes back to "requested" so the agent must accept again. */
    public static function reschedule(int $id, int $buyerId, string $date, string $time): array
    {
        $when = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $time);
        $errs = DateTime::getLastErrors();
        if (!$when || ($errs && ($errs['warning_count'] || $errs['error_count']))) {
            return self::fail('Please choose a valid date and time.');
        }
        if ($when < new DateTime('+1 hour')) {
            return self::fail('Please choose a time at least one hour from now.');
        }
        if ($when > new DateTime('+90 days')) {
            return self::fail('Please choose a date within the next 90 days.');
        }

        $pdo = BuyerDashboard::db();
        $pdo->beginTransaction();
        try {
            $row = self::lockOwned($pdo, $id, $buyerId);
            if (!$row) {
                $pdo->rollBack();
                return self::fail('Inspection not found.');
            }
            if (!self::canModify($row)) {
                $pdo->rollBack();
                return self::fail('This inspection can no longer be rescheduled.');
            }
            if ($row['scheduled_date'] === $when->format('Y-m-d') && substr((string)$row['scheduled_time'], 0, 5) === $when->format('H:i')) {
                $pdo->rollBack();
                return self::fail('That is the same date and time as your current booking.');
            }

            $pdo->prepare("UPDATE inspections SET scheduled_date = ?, scheduled_time = ?, status = 'requested' WHERE id = ? AND buyer_user_id = ?")
                ->execute([$when->format('Y-m-d'), $when->format('H:i:s'), $id, $buyerId]);

            self::notifyAgent(
                $pdo,
                (int)$row['agent_user_id'],
                'inspection_reschedule_requested',
                'Reschedule requested',
                $row['buyer_name'] . ' asked to move their inspection for "' . $row['title'] . '" to '
                    . $when->format('M j, Y \a\t g:i A') . '.'
            );

            $pdo->commit();
            return ['ok' => true, 'message' => 'New time sent to the agent for approval.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BuyerInspection::reschedule ' . $e->getMessage());
            return self::fail('Something went wrong. Please try again.');
        }
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /** Loads (and row-locks) an inspection only if it belongs to this buyer. */
    private static function lockOwned(PDO $pdo, int $id, int $buyerId): ?array
    {
        $st = $pdo->prepare(
            'SELECT i.id, i.agent_user_id, i.status, i.scheduled_date, i.scheduled_time,
                    p.title, u.full_name AS buyer_name
               FROM inspections i
               JOIN properties p ON p.id = i.property_id
               JOIN users u ON u.id = i.buyer_user_id
              WHERE i.id = ? AND i.buyer_user_id = ?
              FOR UPDATE'
        );
        $st->execute([$id, $buyerId]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function notifyAgent(PDO $pdo, int $agentId, string $type, string $title, string $body): void
    {
        $pdo->prepare('INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)')
            ->execute([$agentId, $type, $title, mb_substr($body, 0, 255), url('dashboard.php')]);
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }
}