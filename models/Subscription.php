<?php

declare(strict_types=1);

final class Subscription
{
    public static function activeFor(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT s.*, p.name AS plan_name, p.price AS plan_price, p.points AS plan_points,
                p.boosts
         FROM subscriptions s
         JOIN subscription_plans p ON p.id = s.plan_id
         WHERE s.user_id = ? AND s.status = 'active' AND s.ends_at >= NOW()
         ORDER BY p.price DESC, s.ends_at DESC
         LIMIT 1"
        );
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }



    /** Grants the agent Free plan + its points once, the first time a user has no subscription history at all. */
    public static function ensureFreePlan(int $userId): void
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT 1 FROM subscriptions s
         JOIN subscription_plans p ON p.id = s.plan_id
         WHERE s.user_id = ? AND p.price = 0 LIMIT 1'
        );
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn() !== false) {
            return;
        }

        $freePlan = $pdo->query('SELECT id FROM subscription_plans WHERE price = 0 ORDER BY id LIMIT 1')->fetch();
        if (!$freePlan) {
            return;
        }

        $pdo->prepare(
            "INSERT INTO subscriptions (user_id, plan_id, starts_at, ends_at, status)
         VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 100 YEAR), 'active')"
        )->execute([$userId, $freePlan['id']]);
    }


    public static function allPlans(): array
    {

        $pdo = Database::connection();
        $stmt = $pdo->prepare("SELECT s.* FROM subscription_plans s");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function getPlan(int $userId): array
    {
        $sub = self::activeFor($userId);
        return $sub ? (self::getPlanById((int) $sub['plan_id']) ?? []) : [];
    }

    public static function getPlanById(int $planId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM subscription_plans WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$planId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Records a pending plan payment together with the plan and the number of
     * months being paid for. completePlanPayment() reads these back after
     * Flutterwave verification.
     */
    public static function insertPlanPayment(int $userId, string $txRef, float $amount, int $planId, int $months): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO payments (
                user_id, reference, purpose, related_type,
                currency, amount, gateway, status, metadata, created_at
            ) VALUES (
                :user_id, :reference, :purpose, :related_type,
                :currency, :amount, :gateway, :status, :metadata, NOW()
            )'
        );

        $stmt->execute([
            ':user_id'      => $userId,
            ':reference'    => $txRef,
            ':purpose'      => 'other',             // change if your enum has a 'subscription' value
            ':related_type' => 'subscription_plan', // match your schema
            ':currency'     => 'NGN',
            ':amount'       => $amount,
            ':gateway'      => 'flutterwave',
            ':status'       => 'pending',
            ':metadata'     => json_encode(['plan_id' => $planId, 'months' => $months]),
        ]);
    }

    /**
     * Verifies the pending payment record, sets the subscription for the paid
     * number of months, and ADDS (plan points x months) to the wallet's existing
     * balance. Idempotent: a page refresh will not credit twice.
     */
    public static function completePlanPayment(string $txRef, int $userId, float $paidAmount): bool
    {
        $pdo = Database::connection();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT * FROM payments WHERE reference = :ref AND user_id = :uid FOR UPDATE');
            $stmt->execute([':ref' => $txRef, ':uid' => $userId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$payment) {
                throw new RuntimeException('No payment record for ' . $txRef);
            }

            // Already processed (e.g. page refresh): don't apply twice
            if ($payment['status'] === 'successful') {
                $pdo->commit();
                return true;
            }

            if ($payment['status'] !== 'pending') {
                throw new RuntimeException('Unexpected payment status ' . $payment['status']);
            }

            if (abs((float) $payment['amount'] - $paidAmount) > 0.01) {
                throw new RuntimeException("Amount mismatch for $txRef: expected {$payment['amount']}, got $paidAmount");
            }

            $meta   = json_decode((string) $payment['metadata'], true) ?: [];
            $planId = (int) ($meta['plan_id'] ?? 0);
            $months = (int) ($meta['months'] ?? 0);

            if ($planId <= 0 || $months <= 0) {
                throw new RuntimeException('Invalid plan/months in payment metadata');
            }

            $stmt = $pdo->prepare('SELECT points, boosts FROM subscription_plans WHERE id = ?');
            $stmt->execute([$planId]);
            $planRow = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$planRow) {
                throw new RuntimeException("Invalid plan_id $planId");
            }

            $newPoints = (int) $planRow['points'] * $months;
            $newBoosts = (int) $planRow['boosts'] * $months;

            // ---- Subscription: one row per subscription, history preserved ----
            // Housekeeping: mark lapsed rows as expired
            $pdo->prepare("UPDATE subscriptions SET status = 'expired' WHERE user_id = ? AND status = 'active' AND ends_at < NOW()")
                ->execute([$userId]);

            // Current PAID subscription only (the Free row is never touched)
            $stmt = $pdo->prepare(
                "SELECT s.* FROM subscriptions s
             JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.user_id = ? AND p.price > 0 AND s.status = 'active' AND s.ends_at >= NOW()
             ORDER BY s.ends_at DESC LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$userId]);
            $sub = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($sub && (int) $sub['plan_id'] === $planId) {
                // Same plan: stack months, add boosts on top of what's left
                $pdo->prepare(
                    'UPDATE subscriptions
                 SET ends_at = DATE_ADD(ends_at, INTERVAL ? MONTH),
                     payment_id = ?,
                     boostable = boostable + ?,
                     boost_remaining = boost_remaining + ?
                 WHERE id = ?'
                )->execute([$months, $payment['id'], $newBoosts, $newBoosts, $sub['id']]);
                $subscriptionId = (int) $sub['id'];
            } else {
                // Different plan: close the old paid row (kept as history), start a new one
                if ($sub) {
                    $pdo->prepare("UPDATE subscriptions SET status = 'cancelled' WHERE id = ?")
                        ->execute([$sub['id']]);
                }
                $pdo->prepare(
                    "INSERT INTO subscriptions
                    (user_id, plan_id, starts_at, ends_at, status, payment_id, boostable, boost_remaining)
                 VALUES (?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? MONTH), 'active', ?, ?, ?)"
                )->execute([$userId, $planId, $months, $payment['id'], $newBoosts, $newBoosts]);
                $subscriptionId = (int) $pdo->lastInsertId();
            }

            // ---- Wallet: existing balance + new points ----
            $stmt = $pdo->prepare('SELECT balance FROM point_wallets WHERE user_id = ? FOR UPDATE');
            $stmt->execute([$userId]);
            $balance = $stmt->fetchColumn();

            if ($balance === false) {
                $pdo->prepare('INSERT INTO point_wallets (user_id, balance, updated_at) VALUES (?, 0, NOW())')
                    ->execute([$userId]);
                $balance = 0;
            }

            $newBalance = (int) $balance + $newPoints;

            $pdo->prepare('UPDATE point_wallets SET balance = ?, updated_at = NOW() WHERE user_id = ?')
                ->execute([$newBalance, $userId]);

            $pdo->prepare(
                'INSERT INTO point_transactions
                (user_id, type, points, balance_after, related_type, related_id, payment_id, description, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            )->execute([
                $userId,
                'credit_purchase',
                $newPoints,
                $newBalance,
                'subscription_plan',
                $planId,
                $payment['id'],
                'Plan subscription (' . $months . ' month' . ($months > 1 ? 's' : '') . ')',
            ]);

            $pdo->prepare("UPDATE payments SET status = 'successful', verified_at = NOW(), subscription_id = ? WHERE id = ?")
                ->execute([$subscriptionId, $payment['id']]);

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Plan activation failed for ' . $txRef . ': ' . $e->getMessage());
            return false;
        }
    }

    public static function markPaymentFailed(string $txRef): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "UPDATE payments SET status = 'failed' WHERE reference = :reference AND status = 'pending'"
        );
        $stmt->execute([':reference' => $txRef]);
    }

    public static function buyPoints(string $txRef, float $paid_amount): void
    {
        $pdo = Database::connection();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT * FROM payments WHERE reference = :reference FOR UPDATE');
            $stmt->execute([':reference' => $txRef]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$payment) {
                throw new RuntimeException('No matching payment record for reference ' . $txRef);
            }

            // Already processed (e.g. page refresh): don't credit twice
            if ($payment['status'] === 'successful') {
                $pdo->commit();
                $_SESSION['success'] = 'Points Purchased Successfully';
                header('Location: billing.php');
                exit;
            }

            if ($payment['status'] !== 'pending') {
                throw new RuntimeException('Unexpected payment status "' . $payment['status'] . '" for reference ' . $txRef);
            }

            if (abs((float) $payment['amount'] - $paid_amount) > 0.01) {
                throw new RuntimeException('Amount mismatch for reference ' . $txRef . ': expected ' . $payment['amount'] . ', got ' . $paid_amount);
            }

            $meta   = json_decode((string) $payment['metadata'], true) ?: [];
            $points = (int) ($meta['points'] ?? 0);

            if ($points <= 0) {
                throw new RuntimeException('Invalid points value in payment meta for reference ' . $txRef);
            }

            // Mark the payment successful (payments has verified_at, not updated_at)
            $stmt = $pdo->prepare(
                "UPDATE payments SET status = 'successful', verified_at = NOW() WHERE reference = :reference"
            );
            $stmt->execute([':reference' => $txRef]);

            // Lock the wallet row; create it if the user doesn't have one yet
            $stmt = $pdo->prepare('SELECT balance FROM point_wallets WHERE user_id = :user_id FOR UPDATE');
            $stmt->execute([':user_id' => $payment['user_id']]);
            $row = $stmt->fetchColumn();

            if ($row === false) {
                $pdo->prepare('INSERT INTO point_wallets (user_id, balance, updated_at) VALUES (:user_id, 0, NOW())')
                    ->execute([':user_id' => $payment['user_id']]);
                $row = 0;
            }

            $currentBalance = (int) $row;
            $newBalance     = $currentBalance + $points;

            $stmt_u = $pdo->prepare(
                'UPDATE point_wallets SET balance = :balance, updated_at = NOW() WHERE user_id = :user_id'
            );
            $stmt_u->execute([
                ':balance' => $newBalance,
                ':user_id' => $payment['user_id'],
            ]);

            $stmt = $pdo->prepare(
                'INSERT INTO point_transactions (
                    user_id,
                    type,
                    points,
                    balance_after,
                    related_type,
                    related_id,
                    payment_id,
                    description,
                    created_at
                ) VALUES (
                    :user_id,
                    :type,
                    :points,
                    :balance_after,
                    :related_type,
                    :related_id,
                    :payment_id,
                    :description,
                    NOW()
                )'
            );

            $stmt->execute([
                ':user_id'       => $payment['user_id'],
                ':type'          => 'credit_purchase',
                ':points'        => $points,
                ':balance_after' => $newBalance,
                ':related_type'  => 'point_purchase',
                ':related_id'    => null,
                ':payment_id'    => $payment['id'],
                ':description'   => 'Points Purchase',
            ]);

            $pdo->commit();
            $_SESSION['success'] = 'Points Purchased Successfully';
            header('Location: billing.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Points purchase DB transaction failed for ' . $txRef . ': ' . $e->getMessage());
            header('Location: billing.php?points_purchase=error');
            exit;
        }
    }

    public static function insertPayment(int $userId, string $txRef, float $amount, int $points): void
    {
        try {
            $pdo = Database::connection();

            $stmt = $pdo->prepare(
                'INSERT INTO payments (
                user_id, reference, purpose, related_type,
                currency, amount, gateway, status, metadata, created_at
            ) VALUES (
                :user_id, :reference, :purpose, :related_type,
                :currency, :amount, :gateway, :status, :metadata, NOW()
            )'
            );

            $stmt->execute([
                ':user_id'      => $userId,
                ':reference'    => $txRef,
                ':purpose'      => 'other',
                ':related_type' => 'point_purchase',
                ':currency'     => 'NGN',
                ':amount'       => $amount,
                ':gateway'      => 'flutterwave',
                ':status'       => 'pending',
                ':metadata'     => json_encode(['points' => $points]),
            ]);
        } catch (Throwable $e) {
            error_log('Failed to record pending points payment: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Could not start payment, please try again']);
            exit;
        }
    }
}
