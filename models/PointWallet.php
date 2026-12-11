<?php
declare(strict_types=1);

final class PointWallet
{
    public static function balanceFor(int $userId): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT balance FROM point_wallets WHERE user_id = ?');
        $stmt->execute([$userId]);
        $balance = $stmt->fetchColumn();
        if ($balance === false) {
            $pdo->prepare('INSERT IGNORE INTO point_wallets (user_id, balance) VALUES (?, 0)')->execute([$userId]);
            return 0;
        }
        return (int)$balance;
    }

    public static function credit(int $userId, int $points, string $type, ?int $paymentId = null, ?string $description = null): int
    {
        self::balanceFor($userId); // ensure wallet row exists
        $pdo = Database::connection();
        $pdo->prepare('UPDATE point_wallets SET balance = balance + ? WHERE user_id = ?')->execute([$points, $userId]);
        $newBalance = self::balanceFor($userId);

        $stmt = $pdo->prepare(
            'INSERT INTO point_transactions (user_id, type, points, balance_after, payment_id, description)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $type, $points, $newBalance, $paymentId, $description]);

        return $newBalance;
    }

    /** Debits points inside its own transaction with a row lock. Returns false without side effects if balance is insufficient. */
    public static function debit(int $userId, int $points, string $type, ?string $relatedType = null, ?int $relatedId = null, ?string $description = null): bool
    {
        $pdo = Database::connection();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) Database::beginTransaction();

        try {
            $pdo->prepare('INSERT IGNORE INTO point_wallets (user_id, balance) VALUES (?, 0)')->execute([$userId]);
            $stmt = $pdo->prepare('SELECT balance FROM point_wallets WHERE user_id = ? FOR UPDATE');
            $stmt->execute([$userId]);
            $balance = (int)$stmt->fetchColumn();

            if ($balance < $points) {
                if ($ownTransaction) Database::rollBack();
                return false;
            }

            $newBalance = $balance - $points;
            $pdo->prepare('UPDATE point_wallets SET balance = ? WHERE user_id = ?')->execute([$newBalance, $userId]);
            $pdo->prepare(
                'INSERT INTO point_transactions (user_id, type, points, balance_after, related_type, related_id, description)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$userId, $type, -$points, $newBalance, $relatedType, $relatedId, $description]);

            if ($ownTransaction) Database::commit();
            return true;
        } catch (Throwable $e) {
            if ($ownTransaction) Database::rollBack();
            throw $e;
        }
    }

    public static function history(int $userId, int $limit = 20): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM point_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT ?'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
