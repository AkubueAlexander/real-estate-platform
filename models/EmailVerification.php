<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/Mailer.php';
require_once __DIR__ . '/PointWallet.php';

final class EmailVerification
{
    private const TTL_HOURS = 24;
    public  const COOLDOWN_SECONDS = 60;

    /** Seconds the user must still wait before another email can be sent (0 = can send now). */
    public static function cooldownRemaining(array $user): int
    {
        if (empty($user['email_verify_sent_at'])) return 0;
        $left = strtotime($user['email_verify_sent_at']) + self::COOLDOWN_SECONDS - time();
        return max(0, $left);
    }

    /** Generate a fresh token and email the link. Returns false if mail failed. */
    public static function send(int $userId): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id, full_name, email, email_verified FROM users WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user || (int)$user['email_verified'] === 1) return false;

        $token = bin2hex(random_bytes(32));           // raw token goes in the email only
        $pdo->prepare(
            'UPDATE users SET email_verify_token = ?, email_verify_sent_at = NOW(),
                              email_verify_expires_at = DATE_ADD(NOW(), INTERVAL ' . self::TTL_HOURS . ' HOUR)
             WHERE id = ?'
        )->execute([hash('sha256', $token), $userId]);   // only the hash is stored

        $link = rtrim(app_url(), '/') . '/verify-email.php?token=' . $token;
        $name = htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8');
        $hours = self::TTL_HOURS;

        $html = <<<HTML
<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;color:#1b2a41">
  <h2 style="margin-bottom:8px">Verify your email</h2>
  <p>Hi {$name}, welcome to EstateXchange. Confirm your email address to activate your account.</p>
  <p style="margin:28px 0">
    <a href="{$link}" style="background:#16a34a;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:bold">Verify Email</a>
  </p>
  <p style="font-size:13px;color:#667">This link expires in {$hours} hours. If the button doesn't work, paste this into your browser:<br>
  <span style="word-break:break-all">{$link}</span></p>
  <p style="font-size:13px;color:#667">If you didn't create an account, you can ignore this email.</p>
</div>
HTML;

        return Mailer::send($user['email'], $user['full_name'], 'Verify your EstateXchange email', $html);
    }

    /** @return string 'ok' | 'invalid' | 'expired' */
    public static function verify(string $token): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return 'invalid';

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id, email_verify_expires_at FROM users WHERE email_verify_token = ? AND email_verified = 0 AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([hash('sha256', $token)]);
        $user = $stmt->fetch();

        if (!$user) return 'invalid';
        if (empty($user['email_verify_expires_at']) || strtotime($user['email_verify_expires_at']) < time()) return 'expired';

        $userId = (int)$user['id'];
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare('UPDATE users SET email_verified = 1, email_verify_token = NULL,
                                  email_verify_expires_at = NULL WHERE id = ? AND email_verified = 0');
            $upd->execute([$userId]);

            if ($upd->rowCount() === 1) {   // guards against double-credit on double click
                $pdo->prepare('INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address) VALUES (?,?,?,?,?,?)')
                    ->execute([$userId, 'verify_email', 'auth', 'users', $userId, $_SERVER['REMOTE_ADDR'] ?? '']);
                PointWallet::credit($userId, 10, 'credit_purchase', null, 'Welcome bonus for verifying your email');
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            error_log('Email verify failed: ' . $e->getMessage());
            return 'invalid';
        }
        return 'ok';
    }
}