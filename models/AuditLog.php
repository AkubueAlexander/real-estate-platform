<?php
declare(strict_types=1);

final class AuditLog
{
    public static function record(int $userId, string $action, string $module, ?string $recordType = null, ?int $recordId = null, ?array $oldValue = null, ?array $newValue = null): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId, $action, $module, $recordType, $recordId,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $oldValue !== null ? json_encode($oldValue) : null,
            $newValue !== null ? json_encode($newValue) : null,
        ]);
    }

    public static function recent(int $limit = 50): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT al.*, u.full_name AS user_name FROM audit_logs al
             LEFT JOIN users u ON u.id = al.user_id
             ORDER BY al.created_at DESC LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
