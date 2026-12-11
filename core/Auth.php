<?php
declare(strict_types=1);

final class Auth
{
    public static function attempt(string $email, string $password): array
    {
        $key = 'login:' . strtolower($email);
        if (Security::tooManyAttempts($key)) {
            return [false, 'Too many login attempts. Please try again in 15 minutes.'];
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([strtolower(trim($email))]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            Security::recordAttempt($key);
            return [false, 'Invalid email or password.'];
        }

        if ($user['status'] === 'suspended') {
            return [false, 'Your account has been suspended. Contact support.'];
        }
        if ($user['status'] === 'deactivated') {
            return [false, 'Your account is deactivated. Contact support.'];
        }

        // Email verification guard (runs only after the password is confirmed correct).
        if ((int)$user['email_verified'] === 0) {
            Session::set('pending_verify_email', $user['email']);
            Session::set('login_unverified', true);   // login.php reads this to redirect
            return [false, 'Please verify your email address before logging in.'];
        }

        Security::clearAttempts($key);
        self::login($user);
        return [true, 'Welcome back.'];
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        Session::remove('_flash');
        Session::set('user_id', (int)$user['id']);
        Session::set('user_role', $user['role']);
        Session::set('user_name', $user['full_name']);

        $pdo = Database::connection();
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
         session_write_close();
        }

    public static function logout(): void
    {
        Session::destroy();
    }

    public static function check(): bool
    {
        return Session::has('user_id');
    }

    public static function id(): ?int
    {
        return Session::get('user_id');
    }

    public static function role(): ?string
    {
        return Session::get('user_role');
    }

    public static function user(): ?array
    {
        if (!self::check()) return null;
        static $cache = null;
        if ($cache === null) {
            $stmt = Database::connection()->prepare('SELECT * FROM users WHERE id = ?');
            $stmt->execute([self::id()]);
            $cache = $stmt->fetch() ?: null;
        }
        return $cache;
    }

    /** Check permission for the current session's role. */
    public static function can(string $permission): bool
    {
        if (!self::check()) return false;
        $map = require __DIR__ . '/../config/permissions.php';
        $perms = $map[self::role()] ?? [];
        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            Session::flash('error', 'Please login to continue.');
            header('Location: ' . rtrim(app_url(), '/') . '/login.php');
            exit;
        }
    }

    public static function requireRole(array $roles): void
    {
        self::requireLogin();
        if (!in_array(self::role(), $roles, true)) {
            http_response_code(403);
            echo '403 Forbidden - You do not have access to this resource.';
            exit;
        }
    }

    public static function requirePermission(string $permission): void
    {
        self::requireLogin();
        if (!self::can($permission)) {
            http_response_code(403);
            echo '403 Forbidden - You do not have permission to perform this action.';
            exit;
        }
    }
}

// Kept so any other code referencing the constant still works. The guard above no longer depends on it.
if (!defined('REQUIRE_EMAIL_VERIFICATION')) define('REQUIRE_EMAIL_VERIFICATION', true);