<?php
declare(strict_types=1);

class StaffAdmin
{
    public const ROLES = ['super_admin', 'admin'];
    public const STATUSES = ['active', 'suspended', 'deactivated', 'pending'];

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

    /** Safe to inline: built only from the constant list above. */
    private static function roleList(): string
    {
        return "'" . implode("','", self::ROLES) . "'";
    }

    private const COLUMNS = "u.id, u.full_name, u.email, u.phone, u.role, u.status, u.email_verified,
                       u.is_demo, u.created_at, u.last_login_at, u.deleted_at";

    private static function where(array $f): array
    {
        $w = ['u.role IN (' . self::roleList() . ')'];
        $p = [];

        $w[] = !empty($f['deleted']) ? 'u.deleted_at IS NOT NULL' : 'u.deleted_at IS NULL';

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(u.full_name LIKE :k1 OR u.email LIKE :k2 OR u.phone LIKE :k3)';
            $like = '%' . $f['keyword'] . '%';
            $p[':k1'] = $p[':k2'] = $p[':k3'] = $like;
        }
        if (in_array($f['status'] ?? '', self::STATUSES, true)) {
            $w[] = 'u.status = :status';
            $p[':status'] = $f['status'];
        }
        if (in_array($f['role'] ?? '', self::ROLES, true)) {
            $w[] = 'u.role = :role';
            $p[':role'] = $f['role'];
        }
        return [implode(' AND ', $w), $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        $sql = "SELECT " . self::COLUMNS . "
                FROM users u
                WHERE $where
                ORDER BY u.created_at DESC, u.id DESC
                LIMIT :limit OFFSET :offset";

        return self::run($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) FROM users u WHERE $where", $p)->fetchColumn();
    }

    /** One staff account (staff roles only), including trashed ones. */
    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " FROM users u
             WHERE u.id = :id AND u.role IN (" . self::roleList() . ") LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(array $d): ?int
    {
        try {
            $st = self::pdo()->prepare(
                "INSERT INTO users (role, full_name, email, phone, password_hash, status, email_verified)
                 VALUES (?, ?, ?, ?, ?, ?, 1)"
            );
            $st->execute([
                $d['role'],
                $d['full_name'],
                $d['email'],
                $d['phone'] !== '' ? $d['phone'] : null,
                password_hash($d['password'], PASSWORD_DEFAULT),
                $d['status'],
            ]);
            return (int)self::pdo()->lastInsertId();
        } catch (Throwable $e) {
            error_log('StaffAdmin::create failed: ' . $e->getMessage());
            return null;
        }
    }

    public static function updateStaff(int $id, array $d): bool
    {
        try {
            $st = self::pdo()->prepare(
                "UPDATE users
                 SET full_name = ?, email = ?, phone = ?, role = ?, status = ?, updated_at = NOW()
                 WHERE id = ? AND role IN (" . self::roleList() . ") AND deleted_at IS NULL"
            );
            $st->execute([
                $d['full_name'],
                $d['email'],
                $d['phone'] !== '' ? $d['phone'] : null,
                $d['role'],
                $d['status'],
                $id,
            ]);
            return true;
        } catch (Throwable $e) {
            error_log('StaffAdmin::updateStaff failed: ' . $e->getMessage());
            return false;
        }
    }
}