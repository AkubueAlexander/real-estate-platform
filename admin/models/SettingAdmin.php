<?php
declare(strict_types=1);

class SettingAdmin
{
    public const GROUPS = [
        'general' => ['label' => 'General', 'icon' => 'bi-building'],
        'money' => ['label' => 'Commission & fees', 'icon' => 'bi-cash-coin'],
        'system' => ['label' => 'System', 'icon' => 'bi-toggles'],
    ];

    /** Settings that get a proper field. Anything else in the table is a "custom" setting. */
    public const FIELDS = [
        'site_name' => ['group' => 'general', 'label' => 'Site name', 'type' => 'text', 'max' => 100, 'required' => true],
        'site_currency' => ['group' => 'general', 'label' => 'Currency', 'type' => 'currency', 'help' => 'Three-letter code, e.g. NGN.'],
        'contact_email' => ['group' => 'general', 'label' => 'Contact email', 'type' => 'email'],
        'contact_phone' => ['group' => 'general', 'label' => 'Contact phone', 'type' => 'phone'],
        'site_email' => ['group' => 'general', 'label' => 'Site email', 'type' => 'email', 'help' => 'Looks like a duplicate of Contact email. Keep both the same unless your site uses them differently.'],
        'site_phone' => ['group' => 'general', 'label' => 'Site phone', 'type' => 'phone', 'help' => 'Looks like a duplicate of Contact phone.'],

        'platform_commission_pct' => ['group' => 'money', 'label' => 'Platform commission (%)', 'type' => 'percent'],
        'commission_rate_platform' => ['group' => 'money', 'label' => 'Platform commission rate (%)', 'type' => 'percent', 'help' => 'Looks like a duplicate of Platform commission. Confirm which one your site reads.'],
        'commission_rate_agent' => ['group' => 'money', 'label' => 'Agent commission rate (%)', 'type' => 'percent'],
        'featured_listing_price' => ['group' => 'money', 'label' => 'Featured listing price', 'type' => 'money'],
        'verification_fee' => ['group' => 'money', 'label' => 'Verification fee', 'type' => 'money'],

        'maintenance_mode' => ['group' => 'system', 'label' => 'Maintenance mode', 'type' => 'toggle', 'help' => 'When on, your site may stop serving public pages, if it checks this flag.'],
    ];

    public const CURRENCIES = ['NGN', 'USD', 'GBP', 'EUR', 'GHS', 'KES', 'ZAR'];
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{1,99}$/';
    public const CUSTOM_VALUE_MAX = 2000;
    private const SENSITIVE = '/pass(word)?|token|secret|hash|otp|pin|api[_-]?key|authorization|private/i';

    private static function pdo(): PDO
    {
        return Database::connection();
    }

    /** @return array<string, array{value:?string, updated_at:string}> */
    public static function all(): array
    {
        $rows = self::pdo()->query("SELECT setting_key, setting_value, updated_at FROM settings ORDER BY setting_key")
            ->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[$r['setting_key']] = ['value' => $r['setting_value'], 'updated_at' => $r['updated_at']];
        }
        return $out;
    }

    public static function isSensitive(string $key): bool
    {
        return (bool)preg_match(self::SENSITIVE, $key);
    }

    public static function isKnown(string $key): bool
    {
        return isset(self::FIELDS[$key]);
    }

    /** Validates one known field. Returns [cleanValue, errorOrNull]. */
    private static function checkField(string $key, string $raw): array
    {
        $f = self::FIELDS[$key];
        $v = trim($raw);

        switch ($f['type']) {
            case 'text':
                $len = mb_strlen($v);
                if (($f['required'] ?? false) && $len < 2) {
                    return [$v, 'Enter at least 2 characters.'];
                }
                if ($len > ($f['max'] ?? 190)) {
                    return [$v, 'Keep this under ' . $f['max'] . ' characters.'];
                }
                return [$v, null];
            case 'email':
                if ($v !== '' && (!filter_var($v, FILTER_VALIDATE_EMAIL) || strlen($v) > 190)) {
                    return [$v, 'Enter a valid email address.'];
                }
                return [strtolower($v), null];
            case 'phone':
                if ($v !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $v)) {
                    return [$v, 'Enter a valid phone number.'];
                }
                return [$v, null];
            case 'currency':
                $v = strtoupper($v);
                return [$v, preg_match('/^[A-Z]{3}$/', $v) ? null : 'Use a three-letter currency code.'];
            case 'percent':
                if ($v === '') {
                    return [$v, null];
                }
                if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v) || (float)$v > 100) {
                    return [$v, 'Enter a number from 0 to 100 (up to 2 decimals).'];
                }
                return [$v, null];
            case 'money':
                if ($v !== '' && !preg_match('/^\d{1,12}(\.\d{1,2})?$/', $v)) {
                    return [$v, 'Enter an amount like 5000 or 5000.50.'];
                }
                return [$v, null];
            case 'toggle':
                return [$v === '1' ? '1' : '', null];
        }
        return [$v, 'Unsupported field.'];
    }

    /**
     * @param array $post  Raw POST data
     * @param array $current  Output of all()
     * @return array{0:array,1:array,2:array} [changes key=>new, old key=>old, errors key=>message]
     */
    public static function validateKnown(array $post, array $current): array
    {
        $changes = [];
        $old = [];
        $errors = [];

        foreach (self::FIELDS as $key => $f) {
            // An unchecked checkbox sends nothing, so toggles are read as "off" when absent.
            if ($f['type'] !== 'toggle' && !array_key_exists($key, $post)) {
                continue;
            }
            [$clean, $err] = self::checkField($key, (string)($post[$key] ?? ''));
            if ($err !== null) {
                $errors[$key] = $err;
                continue;
            }
            $was = (string)($current[$key]['value'] ?? '');
            if ($clean !== $was) {
                $changes[$key] = $clean;
                $old[$key] = $was;
            }
        }
        return [$changes, $old, $errors];
    }

    public static function saveMany(array $pairs): bool
    {
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare(
                "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
            );
            foreach ($pairs as $k => $v) {
                $st->execute([$k, $v]);
            }
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('SettingAdmin::saveMany failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function exists(string $key): bool
    {
        $st = self::pdo()->prepare("SELECT 1 FROM settings WHERE setting_key = ? LIMIT 1");
        $st->execute([$key]);
        return (bool)$st->fetchColumn();
    }

    public static function value(string $key): ?string
    {
        $st = self::pdo()->prepare("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string)$v;
    }

    public static function delete(string $key): bool
    {
        try {
            $st = self::pdo()->prepare("DELETE FROM settings WHERE setting_key = ?");
            $st->execute([$key]);
            return $st->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('SettingAdmin::delete failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Same action names the earlier settings page used, so the audit trail stays continuous. */
    public static function audit(int $adminId, string $action, ?array $old, ?array $new): void
    {
        try {
            self::pdo()->prepare(
                "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value)
                 VALUES (?, ?, 'settings', NULL, NULL, ?, ?, ?)"
            )->execute([
                $adminId,
                $action,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                $old !== null ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
                $new !== null ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable $e) {
            error_log('SettingAdmin::audit failed: ' . $e->getMessage());
        }
    }
}