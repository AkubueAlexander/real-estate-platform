<?php
declare(strict_types=1);

class PointTransactionAdmin
{
    public const TYPES = ['credit_purchase', 'debit_upload', 'debit_featured', 'debit_boost', 'admin_adjustment'];
    public const DIRECTIONS = ['credit', 'debit'];
    public const EXPORT_LIMIT = 5000;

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

    private const FROM = "FROM point_transactions pt
        JOIN users u ON u.id = pt.user_id
        LEFT JOIN payments pay ON pay.id = pt.payment_id";

    private const COLUMNS = "pt.id, pt.user_id, pt.type, pt.points, pt.balance_after, pt.related_type, pt.related_id,
                       pt.payment_id, pt.description, pt.created_at,
                       u.full_name, u.email, u.role,
                       pay.reference AS pay_reference, pay.amount AS pay_amount, pay.currency AS pay_currency,
                       pay.status AS pay_status, pay.gateway AS pay_gateway";

    /** Returns a valid Y-m-d string or ''. */
    public static function cleanDate(string $v): string
    {
        $d = DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : '';
    }

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(u.full_name LIKE :k1 OR u.email LIKE :k2 OR pt.description LIKE :k3 OR pay.reference LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            $p[':k1'] = $p[':k2'] = $p[':k3'] = $p[':k4'] = $like;
        }
        if (in_array($f['type'] ?? '', self::TYPES, true)) {
            $w[] = 'pt.type = :type';
            $p[':type'] = $f['type'];
        }
        if (($f['direction'] ?? '') === 'credit') {
            $w[] = 'pt.points > 0';
        } elseif (($f['direction'] ?? '') === 'debit') {
            $w[] = 'pt.points < 0';
        }
        if ((int)($f['user'] ?? 0) > 0) {
            $w[] = 'pt.user_id = :uid';
            $p[':uid'] = (int)$f['user'];
        }
        if (($from = self::cleanDate((string)($f['from'] ?? ''))) !== '') {
            $w[] = 'pt.created_at >= :from';
            $p[':from'] = $from . ' 00:00:00';
        }
        if (($to = self::cleanDate((string)($f['to'] ?? ''))) !== '') {
            $w[] = 'pt.created_at < :to';
            $p[':to'] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
        }
        return [implode(' AND ', $w), $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        return self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . "
             WHERE $where
             ORDER BY pt.created_at DESC, pt.id DESC
             LIMIT :limit OFFSET :offset",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Count plus credited/debited totals for the filtered set. */
    public static function summary(array $filters): array
    {
        [$where, $p] = self::where($filters);
        $r = self::run(
            "SELECT COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN pt.points > 0 THEN pt.points END), 0) AS credited,
                    COALESCE(SUM(CASE WHEN pt.points < 0 THEN -pt.points END), 0) AS debited
             " . self::FROM . " WHERE $where",
            $p
        )->fetch(PDO::FETCH_ASSOC);
        return [
            'count' => (int)($r['n'] ?? 0),
            'credited' => (int)($r['credited'] ?? 0),
            'debited' => (int)($r['debited'] ?? 0),
        ];
    }

        public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    public static function stats(array $filters): array
    {
        [$where, $p] = self::where($filters);
        $r = self::run(
            "SELECT COALESCE(SUM(CASE WHEN pt.points > 0 THEN pt.points END), 0) AS credited,
                    COALESCE(SUM(CASE WHEN pt.points < 0 THEN -pt.points END), 0) AS debited,
                    COUNT(DISTINCT pt.user_id) AS users
             " . self::FROM . " WHERE $where",
            $p
        )->fetch(PDO::FETCH_ASSOC);

        $credited = (int)($r['credited'] ?? 0);
        $debited = (int)($r['debited'] ?? 0);
        return [
            'credited' => $credited,
            'debited' => $debited,
            'net' => $credited - $debited,
            'users' => (int)($r['users'] ?? 0),
        ];
    }
    

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE pt.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    



    public static function forExport(array $filters): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = self::EXPORT_LIMIT;
        return self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . "
             WHERE $where
             ORDER BY pt.created_at DESC, pt.id DESC
             LIMIT :limit",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function userLabel(int $userId): ?string
    {
        $r = self::run("SELECT full_name, email FROM users WHERE id = :id LIMIT 1", [':id' => $userId])->fetch(PDO::FETCH_ASSOC);
        return $r ? $r['full_name'] . ' (' . $r['email'] . ')' : null;
    }

    public static function audit(int $adminId, string $action, ?array $new): void
    {
        try {
            self::pdo()->prepare(
                "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value)
                 VALUES (?, ?, 'point_transactions', 'point_transaction', NULL, ?, NULL, ?)"
            )->execute([
                $adminId,
                $action,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                $new !== null ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable $e) {
            error_log('PointTransactionAdmin::audit failed: ' . $e->getMessage());
        }
    }
}