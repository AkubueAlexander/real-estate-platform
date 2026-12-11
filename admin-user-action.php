<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/User.php';
require_once __DIR__ . '/models/AuditLog.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-users.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-users.php');
}

$adminId = (int)Auth::user()['id'];
$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

if ($id === $adminId) {
    Session::flash('error', 'You cannot modify your own account here.');
    redirect('admin-users.php');
}

$user = User::findById($id);
if (!$user) {
    Session::flash('error', 'User not found.');
    redirect('admin-users.php');
}

switch ($action) {
    case 'suspend':
        User::setStatus($id, 'suspended');
        AuditLog::record($adminId, 'suspend', 'users', 'user', $id);
        Session::flash('success', 'User suspended.');
        break;

    case 'activate':
        User::setStatus($id, 'active');
        AuditLog::record($adminId, 'activate', 'users', 'user', $id);
        Session::flash('success', 'User activated.');
        break;

    case 'delete':
        User::softDelete($id);
        AuditLog::record($adminId, 'delete', 'users', 'user', $id);
        Session::flash('success', 'User deleted.');
        break;

    default:
        Session::flash('error', 'Unknown action.');
}

redirect('admin-users.php');
