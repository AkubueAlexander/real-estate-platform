<?php
declare(strict_types=1);

final class ContactMessage
{
    public static function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO contact_messages (user_id, name, email, phone, message) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['user_id'] ?? null,
            $data['name'],
            $data['email'],
            $data['phone'] ?? null,
            $data['message'],
        ]);
        return (int)Database::connection()->lastInsertId();
    }
}
