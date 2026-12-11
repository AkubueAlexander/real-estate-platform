<?php
declare(strict_types=1);

final class Security
{
    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . self::e(self::csrfToken()) . '">';
    }

    public static function verifyCsrf(?string $token): bool
    {
        return is_string($token) && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $token);
    }

    /** Escape output for safe HTML rendering. */
    public static function e(?string $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function randomToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /** Basic login rate limiting keyed by identifier (email/IP) using DB-backed counters. */
    public static function tooManyAttempts(string $key, int $maxAttempts = 5, int $decayMinutes = 15): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE attempt_key = ? AND created_at > (NOW() - INTERVAL ? MINUTE)');
        $stmt->execute([$key, $decayMinutes]);
        return (int)$stmt->fetchColumn() >= $maxAttempts;
    }

    public static function recordAttempt(string $key): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('INSERT INTO login_attempts (attempt_key, ip_address, created_at) VALUES (?, ?, NOW())');
        $stmt->execute([$key, $_SERVER['REMOTE_ADDR'] ?? '']);
    }

    public static function clearAttempts(string $key): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key = ?');
        $stmt->execute([$key]);
    }
}
