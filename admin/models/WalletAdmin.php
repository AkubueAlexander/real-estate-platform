<?php

declare(strict_types=1);

class WalletAdmin
{
    public const ROLES = [
        'super_admin',
        'admin',
        'operations_manager',
        'verification_officer',
        'finance_officer',
        'support_staff',
        'agency_owner',
        'agency_manager',
        'agent',
        'developer',
        'influencer',
        'buyer',
    ];
    public const BALANCE_FILTERS = ['positive', 'zero'];
    public const SORTS = ['recent', 'balance'];
    public const MAX_ADJUST = 100000;
    public const MAX_REASON = 180;

    public const TYPE_LABELS = [
        'credit_purchase' => 'Credit',
        'debit_upload' => 'Listing upload',
        'debit_featured' => 'Featured listing',
        'debit_boost' => 'Boost',
        'admin_adjustment' => 'Admin adjustment',
    ];

    private static function pdo(): PDO
    {
        return Database::connection();
    }

    private static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $st->execute();
        return $st;
    }

    private const FROM = "FROM point_wallets w
        JOIN users u ON u.id = w.user_id
        LEFT JOIN (
            SELECT user_id,
                   SUM(CASE WHEN points > 0 THEN points ELSE 0 END) AS earned,
                   SUM(CASE WHEN points < 0 THEN -points ELSE 0 END) AS spent,
                   MAX(created_at) AS last_tx
            FROM point_transactions
            GROUP BY user_id
        ) t ON t.user_id = w.user_id";

    private const COLUMNS = "w.user_id, w.balance, w.updated_at,
                       u.full_name, u.email, u.phone, u.role, u.status, u.is_demo, u.deleted_at,
                       COALESCE(t.earned, 0) AS earned, COALESCE(t.spent, 0) AS spent, t.last_tx";

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(u.full_name LIKE :k1 OR u.email LIKE :k2 OR u.phone LIKE :k3)';
            $like = '%' . $f['keyword'] . '%';
            $p[':k1'] = $p[':k2'] = $p[':k3'] = $like;
        }
        if (in_array($f['role'] ?? '', self::ROLES, true)) {
            $w[] = 'u.role = :role';
            $p[':role'] = $f['role'];
        }
        if (($f['balance'] ?? '') === 'zero') {
            $w[] = 'w.balance = 0';
        } elseif (($f['balance'] ?? '') === 'positive') {
            $w[] = 'w.balance > 0';
        }

        if (($f['date_from'] ?? '') !== '') {
            $w[] = 'COALESCE(t.last_tx, w.updated_at) >= :date_from';
            $p[':date_from'] = $f['date_from'] . ' 00:00:00';
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 'COALESCE(t.last_tx, w.updated_at) < :date_to';
            $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00';
        }
        return [implode(' AND ', $w), $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        $order = ($filters['sort'] ?? '') === 'balance'
            ? 'w.balance DESC, w.user_id DESC'
            : 'COALESCE(t.last_tx, w.updated_at) DESC, w.user_id DESC';

        $sql = "SELECT " . self::COLUMNS . "
                " . self::FROM . "
                WHERE $where
                ORDER BY $order
                LIMIT :limit OFFSET :offset";

        return self::run($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    public static function find(int $userId): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE w.user_id = :id LIMIT 1",
            [':id' => $userId]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function recentTransactions(int $userId, int $limit = 15): array
    {
        return self::run(
            "SELECT id, type, points, balance_after, description, created_at
             FROM point_transactions
             WHERE user_id = :id
             ORDER BY created_at DESC, id DESC
             LIMIT :limit",
            [':id' => $userId, ':limit' => $limit]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function stats(array $filters): array
    {
        [$where, $p] = self::where($filters);
        $r = self::run(
            "SELECT COUNT(*) AS wallets,
                    COALESCE(SUM(w.balance), 0) AS points,
                    COALESCE(SUM(w.balance = 0), 0) AS empty_wallets
             " . self::FROM . " WHERE $where",
            $p
        )->fetch(PDO::FETCH_ASSOC);

        $wallets = (int)($r['wallets'] ?? 0);
        $points = (int)($r['points'] ?? 0);
        $empty = (int)($r['empty_wallets'] ?? 0);
        return [
            'wallets' => $wallets,
            'points' => $points,
            'empty' => $empty,
            'avg' => $wallets > 0 ? round($points / $wallets, 1) : 0.0,
            'empty_rate' => $wallets > 0 ? round($empty / $wallets * 100, 1) : 0.0,
        ];
    }

    /**
     * Adds ($delta > 0) or removes ($delta < 0) points. Locks the wallet row, updates the balance and
     * writes the ledger entry in one transaction.
     * @return array{ok:bool, field?:string, message?:string, old?:int, new?:int}
     */
    public static function adjust(int $userId, int $delta, string $reason, int $adminId): array
    {
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare("SELECT balance FROM point_wallets WHERE user_id = ? FOR UPDATE");
            $st->execute([$userId]);
            $balance = $st->fetchColumn();
            if ($balance === false) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Wallet not found.'];
            }

            $old = (int)$balance;
            $new = $old + $delta;
            if ($new < 0) {
                $pdo->rollBack();
                return ['ok' => false, 'field' => 'points', 'message' => 'This wallet only has ' . number_format($old) . ' points.'];
            }

            $pdo->prepare("UPDATE point_wallets SET balance = ? WHERE user_id = ?")->execute([$new, $userId]);
            $pdo->prepare(
                "INSERT INTO point_transactions (user_id, type, points, balance_after, related_type, related_id, description)
                 VALUES (?, 'admin_adjustment', ?, ?, 'admin_user', ?, ?)"
            )->execute([$userId, $delta, $new, $adminId, mb_substr('Admin adjustment: ' . $reason, 0, 255)]);

            $pdo->commit();
            return ['ok' => true, 'old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('WalletAdmin::adjust failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Nothing was changed.'];
        }
    }

    public static function audit(int $adminId, string $action, int $userId, ?array $old, ?array $new): void
    {
        try {
            self::pdo()->prepare(
                "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value)
                 VALUES (?, ?, 'wallets', 'point_wallet', ?, ?, ?, ?)"
            )->execute([
                $adminId,
                $action,
                $userId,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                $old !== null ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
                $new !== null ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable $e) {
            error_log('WalletAdmin::audit failed: ' . $e->getMessage());
        }
    }
}
