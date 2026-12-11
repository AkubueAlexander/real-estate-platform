<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/SettingAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');

/** For audit entries: never write secret-looking values in the clear. */
$mask = static function (string $key, string $value): string {
    return SettingAdmin::isSensitive($key) ? '••• redacted' : $value;
};

switch ($action) {
    /* ---------- Save the known fields ---------- */
    case 'save': {
        $current = SettingAdmin::all();
        [$changes, $old, $errors] = SettingAdmin::validateKnown($_POST, $current);

        if ($errors) {
            json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
        }
        if (!$changes) {
            json_out(['ok' => true, 'message' => 'No changes to save.', 'changed' => 0]);
        }
        if (!SettingAdmin::saveMany($changes)) {
            json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
        }

        SettingAdmin::audit($myId, 'update_settings', $old, $changes);
        json_out(['ok' => true, 'message' => count($changes) === 1 ? 'Setting saved.' : count($changes) . ' settings saved.', 'changed' => count($changes)]);
    }

    /* ---------- Add or edit a custom setting ---------- */
    case 'custom_save': {
        $mode = (string)($_POST['mode'] ?? '');
        $key = trim((string)($_POST['key'] ?? ''));
        $value = (string)($_POST['value'] ?? '');
        $errors = [];

        if (!in_array($mode, ['add', 'edit'], true)) {
            json_out(['ok' => false, 'message' => 'That request could not be processed.'], 422);
        }
        if (!preg_match(SettingAdmin::KEY_PATTERN, $key)) {
            $errors['key'] = 'Use lowercase letters, numbers and underscores, starting with a letter (2 to 100 characters).';
        } elseif (SettingAdmin::isKnown($key)) {
            $errors['key'] = 'That setting has its own field above.';
        } elseif ($mode === 'add' && SettingAdmin::exists($key)) {
            $errors['key'] = 'A setting with this key already exists.';
        } elseif ($mode === 'edit' && !SettingAdmin::exists($key)) {
            json_out(['ok' => false, 'message' => 'Setting not found.'], 404);
        }
        if (mb_strlen($value) > SettingAdmin::CUSTOM_VALUE_MAX) {
            $errors['value'] = 'Keep the value under ' . SettingAdmin::CUSTOM_VALUE_MAX . ' characters.';
        }
        if ($errors) {
            json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
        }

        if ($mode === 'edit') {
            // A secret-looking value is never sent to the browser, so a blank box means "leave it as it is".
            if ($value === '' && SettingAdmin::isSensitive($key)) {
                json_out(['ok' => true, 'message' => 'No changes to save.']);
            }
            $was = (string)SettingAdmin::value($key);
            if ($was === $value) {
                json_out(['ok' => true, 'message' => 'No changes to save.']);
            }
            if (!SettingAdmin::saveMany([$key => $value])) {
                json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
            }
            SettingAdmin::audit($myId, 'update_settings', [$key => $mask($key, $was)], [$key => $mask($key, $value)]);
            json_out(['ok' => true, 'message' => 'Setting updated.']);
        }

        if (!SettingAdmin::saveMany([$key => $value])) {
            json_out(['ok' => false, 'message' => 'Nothing was added.'], 500);
        }
        SettingAdmin::audit($myId, 'add_setting', null, [$key => $mask($key, $value)]);
        json_out(['ok' => true, 'message' => 'Setting added.']);
    }

    /* ---------- Delete a custom setting ---------- */
    case 'custom_delete': {
        $key = trim((string)($_POST['key'] ?? ''));
        if (SettingAdmin::isKnown($key)) {
            json_out(['ok' => false, 'message' => 'Built-in settings can’t be deleted. Clear the field instead.'], 403);
        }
        if (!preg_match(SettingAdmin::KEY_PATTERN, $key) || !SettingAdmin::exists($key)) {
            json_out(['ok' => false, 'message' => 'Setting not found.'], 404);
        }
        $was = (string)SettingAdmin::value($key);
        if (!SettingAdmin::delete($key)) {
            json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
        }
        SettingAdmin::audit($myId, 'delete_setting', [$key => $mask($key, $was)], null);
        json_out(['ok' => true, 'message' => 'Setting deleted.']);
    }

    default:
        json_out(['ok' => false, 'message' => 'That request could not be processed.'], 422);
}