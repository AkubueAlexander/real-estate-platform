<?php

declare(strict_types=1);

class AuditLogAdmin
{
    public const EXPORT_LIMIT = 5000;
    /** Keys whose values are never shown or exported. */
    private const SENSITIVE = '/pass(word)?|token|secret|hash|otp|pin|api[_-]?key|authorization/i';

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

    private const FROM = "FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id";

    private const LIST_COLUMNS = "a.id, a.user_id, a.action, a.module, a.record_type, a.record_id, a.ip_address, a.created_at,
                       u.full_name, u.email, u.role";

    private const FULL_COLUMNS = self::LIST_COLUMNS . ", a.old_value, a.new_value";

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
            $w[] = '(a.action LIKE :k1 OR a.module LIKE :k2 OR a.record_type LIKE :k3
                     OR u.full_name LIKE :k4 OR u.email LIKE :k5 OR a.ip_address LIKE :k6)';
            $like = '%' . $f['keyword'] . '%';
            foreach (['k1', 'k2', 'k3', 'k4', 'k5', 'k6'] as $k) {
                $p[':' . $k] = $like;
            }
        }
        if (($f['module'] ?? '') !== '') {
            $w[] = 'a.module = :module';
            $p[':module'] = $f['module'];
        }
        if ((int)($f['user'] ?? 0) > 0) {
            $w[] = 'a.user_id = :uid';
            $p[':uid'] = (int)$f['user'];
        }
        if (($f['record_type'] ?? '') !== '' && (int)($f['record_id'] ?? 0) > 0) {
            $w[] = '(a.record_type = :rt AND a.record_id = :rid)';
            $p[':rt'] = $f['record_type'];
            $p[':rid'] = (int)$f['record_id'];
        }
        if (($from = self::cleanDate((string)($f['from'] ?? ''))) !== '') {
            $w[] = 'a.created_at >= :from';
            $p[':from'] = $from . ' 00:00:00';
        }
        if (($to = self::cleanDate((string)($f['to'] ?? ''))) !== '') {
            $w[] = 'a.created_at < :to';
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
            "SELECT " . self::LIST_COLUMNS . " " . self::FROM . "
             WHERE $where
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :limit OFFSET :offset",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::FULL_COLUMNS . " " . self::FROM . " WHERE a.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function forExport(array $filters): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = self::EXPORT_LIMIT;
        return self::run(
            "SELECT " . self::FULL_COLUMNS . " " . self::FROM . "
             WHERE $where
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :limit",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function modules(): array
    {
        return self::run("SELECT DISTINCT module FROM audit_logs ORDER BY module")->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function stats(array $filters = []): array
    {
        [$where, $p] = self::where($filters);
        $r = self::run(
            "SELECT COALESCE(SUM(a.created_at >= (NOW() - INTERVAL 1 DAY)), 0) AS day,
                    COUNT(DISTINCT a.user_id) AS actors,
                    COUNT(DISTINCT a.module) AS modules,
                    COALESCE(SUM(a.user_id IS NULL), 0) AS sys_events
             " . self::FROM . " WHERE $where",
            $p
        )->fetch(PDO::FETCH_ASSOC);
        return [
            'day' => (int)($r['day'] ?? 0),
            'actors' => (int)($r['actors'] ?? 0),
            'modules' => (int)($r['modules'] ?? 0),
            'system' => (int)($r['sys_events'] ?? 0),
        ];
    }

    public static function userLabel(int $userId): ?string
    {
        $r = self::run("SELECT full_name, email FROM users WHERE id = :id LIMIT 1", [':id' => $userId])->fetch(PDO::FETCH_ASSOC);
        return $r ? $r['full_name'] . ' (' . $r['email'] . ')' : null;
    }

    /** Recursively masks sensitive values. */
    public static function redact(mixed $v): mixed
    {
        if (!is_array($v)) {
            return $v;
        }
        $out = [];
        foreach ($v as $k => $val) {
            $out[$k] = (is_string($k) && preg_match(self::SENSITIVE, $k)) ? '••• redacted' : self::redact($val);
        }
        return $out;
    }

    /** Decodes a stored JSON column. Returns [decoded, ok]. */
    public static function decode(?string $json): array
    {
        if ($json === null || $json === '') {
            return [null, true];
        }
        $d = json_decode($json, true);
        return json_last_error() === JSON_ERROR_NONE ? [self::redact($d), true] : [$json, false];
    }

    /** Writes an audit entry (used for the export action). */
    public static function audit(int $adminId, string $action, ?array $new): void
    {
        try {
            self::pdo()->prepare(
                "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value)
                 VALUES (?, ?, 'audit_logs', 'audit_log', NULL, ?, NULL, ?)"
            )->execute([
                $adminId,
                $action,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                $new !== null ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable $e) {
            error_log('AuditLogAdmin::audit failed: ' . $e->getMessage());
        }
    }
}
