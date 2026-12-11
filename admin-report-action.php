<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/PropertyReport.php';
require_once __DIR__ . '/models/User.php';
require_once __DIR__ . '/models/AuditLog.php';
require_once __DIR__ . '/models/Notification.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-reports.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-reports.php');
}

$adminId = (int)Auth::user()['id'];
$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

$report = PropertyReport::findById($id);
if (!$report) {
    Session::flash('error', 'Report not found.');
    redirect('admin-reports.php');
}

$validStatuses = ['reviewing', 'resolved', 'dismissed'];
if (!in_array($action, $validStatuses, true)) {
    Session::flash('error', 'Unknown action.');
    redirect('admin-reports.php');
}

PropertyReport::updateStatus($id, $action, $adminId);
AuditLog::record($adminId, 'set_status', 'reports', 'property_report', $id, null, ['status' => $action]);

if ($action === 'resolved') {
    $resolvedCount = PropertyReport::countResolvedAgainstOwner((int)$report['owner_user_id']);
    if ($resolvedCount >= 3) {
        User::setStatus((int)$report['owner_user_id'], 'suspended');
        Notification::create((int)$report['owner_user_id'], 'account_suspended', 'Account Suspended', 'Your account has been suspended due to repeated confirmed listing reports.', null);
        AuditLog::record($adminId, 'auto_suspend', 'reports', 'user', (int)$report['owner_user_id'], null, ['reason' => 'repeated_resolved_reports', 'count' => $resolvedCount]);
        Session::flash('success', 'Report resolved. Owner auto-suspended after ' . $resolvedCount . ' resolved reports.');
        redirect('admin-reports.php');
    }
}

Session::flash('success', 'Report status updated.');
redirect('admin-reports.php');
