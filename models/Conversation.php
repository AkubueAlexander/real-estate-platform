<?php
declare(strict_types=1);

final class Conversation
{
    public static function findOrCreate(int $buyerUserId, int $agentUserId, ?int $propertyId): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id FROM conversations WHERE buyer_user_id = ? AND agent_user_id = ? AND property_id <=> ? LIMIT 1'
        );
        $stmt->execute([$buyerUserId, $agentUserId, $propertyId]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO conversations (property_id, buyer_user_id, agent_user_id) VALUES (?, ?, ?)'
        );
        $stmt->execute([$propertyId, $buyerUserId, $agentUserId]);
        return (int)$pdo->lastInsertId();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, p.title AS property_title, p.slug AS property_slug,
                    b.full_name AS buyer_name, a.full_name AS agent_name
             FROM conversations c
             JOIN users b ON b.id = c.buyer_user_id
             JOIN users a ON a.id = c.agent_user_id
             LEFT JOIN properties p ON p.id = c.property_id
             WHERE c.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function forUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT c.*, p.title AS property_title, p.slug AS property_slug,
                    b.full_name AS buyer_name, a.full_name AS agent_name,
                    (SELECT body FROM messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message,
                    (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id AND m.is_read = 0 AND m.sender_user_id != ?) AS unread_count
             FROM conversations c
             JOIN users b ON b.id = c.buyer_user_id
             JOIN users a ON a.id = c.agent_user_id
             LEFT JOIN properties p ON p.id = c.property_id
             WHERE c.buyer_user_id = ? OR c.agent_user_id = ?
             ORDER BY COALESCE(c.last_message_at, c.created_at) DESC, c.id DESC"
        );
        $stmt->execute([$userId, $userId, $userId]);
        return $stmt->fetchAll();
    }

    /** Normalised rows for the sidebar list (used by page render and SSE). */
    public static function listItems(int $userId): array
    {
        $items = [];
        foreach (self::forUser($userId) as $c) {
            $isBuyer = (int)$c['buyer_user_id'] === $userId;
            $items[] = [
                'id'       => (int)$c['id'],
                'url'      => url('messages.php?id=' . (int)$c['id']),
                'name'     => (string)($isBuyer ? $c['agent_name'] : $c['buyer_name']),
                'property' => (string)($c['property_title'] ?? ''),
                'last'     => mb_substr((string)($c['last_message'] ?? ''), 0, 60),
                'unread'   => (int)$c['unread_count'],
            ];
        }
        return $items;
    }

    /** Cheap fingerprint: changes when a conversation/message is added or read state changes. */
    public static function listState(int $userId): string
    {
        $stmt = Database::connection()->prepare(
            'SELECT
                (SELECT COUNT(*) FROM conversations WHERE buyer_user_id = ? OR agent_user_id = ?) AS convs,
                COALESCE(MAX(m.id), 0) AS max_id,
                COALESCE(SUM(m.is_read = 0 AND m.sender_user_id != ?), 0) AS unread
             FROM messages m
             JOIN conversations c ON c.id = m.conversation_id
             WHERE c.buyer_user_id = ? OR c.agent_user_id = ?'
        );
        $stmt->execute([$userId, $userId, $userId, $userId, $userId]);
        $r = $stmt->fetch();
        return ($r['convs'] ?? 0) . ':' . ($r['max_id'] ?? 0) . ':' . ($r['unread'] ?? 0);
    }

    public static function messages(int $conversationId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.*, u.full_name AS sender_name FROM messages m
             JOIN users u ON u.id = m.sender_user_id
             WHERE m.conversation_id = ? ORDER BY m.id ASC'
        );
        $stmt->execute([$conversationId]);
        return $stmt->fetchAll();
    }

    public static function messagesAfter(int $conversationId, int $afterId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.*, u.full_name AS sender_name FROM messages m
             JOIN users u ON u.id = m.sender_user_id
             WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.id ASC'
        );
        $stmt->execute([$conversationId, $afterId]);
        return $stmt->fetchAll();
    }

    public static function sendMessage(int $conversationId, int $senderUserId, string $body): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO messages (conversation_id, sender_user_id, body) VALUES (?, ?, ?)'
        );
        $stmt->execute([$conversationId, $senderUserId, $body]);
        $messageId = (int)$pdo->lastInsertId();

        $upd = $pdo->prepare('UPDATE conversations SET last_message_at = NOW() WHERE id = ?');
        $upd->execute([$conversationId]);

        return $messageId;
    }

    /** How many of this sender's messages the other side has not read yet. */
    public static function unreadFromSender(int $conversationId, int $senderUserId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND sender_user_id = ? AND is_read = 0'
        );
        $stmt->execute([$conversationId, $senderUserId]);
        return (int)$stmt->fetchColumn();
    }

    public static function markRead(int $conversationId, int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE messages SET is_read = 1 WHERE conversation_id = ? AND sender_user_id != ? AND is_read = 0'
        );
        $stmt->execute([$conversationId, $userId]);
    }

    /**
     * Clears the bell notifications created for this conversation.
     * ASSUMES a `notifications` table with user_id, type, link, is_read.
     * Rename columns below if yours differ.
     */
    public static function clearNotifications(int $userId, int $conversationId): void
    {
        try {
            $stmt = Database::connection()->prepare(
                "UPDATE notifications SET is_read = 1
                 WHERE user_id = ? AND type = 'new_message' AND is_read = 0 AND link LIKE ?"
            );
            $stmt->execute([$userId, '%messages.php?id=' . $conversationId]);
        } catch (\PDOException $e) {
            // column names differ: adjust the query above
        }
    }

    public static function unreadTotalForUser(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM messages m
             JOIN conversations c ON c.id = m.conversation_id
             WHERE (c.buyer_user_id = ? OR c.agent_user_id = ?) AND m.sender_user_id != ? AND m.is_read = 0'
        );
        $stmt->execute([$userId, $userId, $userId]);
        return (int)$stmt->fetchColumn();
    }
}