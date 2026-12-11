<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Settings.php';
require_once __DIR__ . '/models/AuditLog.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-settings.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-settings.php');
}

$adminId = (int)Auth::user()['id'];
$action = $_POST['action'] ?? '';

switch ($action) {
    case 'save_known':
        $pairs = $_POST['settings'] ?? [];
        if (is_array($pairs)) {
            $clean = [];
            foreach ($pairs as $key => $value) {
                if (preg_match('/^[a-z0-9_]+$/', (string)$key)) { $clean[$key] = (string)$value; }
            }
            Settings::setMany($clean);
            AuditLog::record($adminId, 'update_settings', 'settings', null, null, null, $clean);
        }
        Session::flash('success', 'Settings saved.');
        break;

    case 'add':
        $key = trim((string)($_POST['key'] ?? ''));
        $value = (string)($_POST['value'] ?? '');
        if (preg_match('/^[a-z0-9_]+$/', $key)) {
            Settings::set($key, $value);
            AuditLog::record($adminId, 'add_setting', 'settings', null, null, null, [$key => $value]);
            Session::flash('success', 'Setting added.');
        } else {
            Session::flash('error', 'Setting key must be lowercase letters, numbers, and underscores only.');
        }
        break;

    case 'delete':
        $key = (string)($_POST['key'] ?? '');
        Settings::delete($key);
        AuditLog::record($adminId, 'delete_setting', 'settings', null, null, [$key => true], null);
        Session::flash('success', 'Setting deleted.');
        break;

    default:
        Session::flash('error', 'Unknown action.');
}

redirect('admin-settings.php');
