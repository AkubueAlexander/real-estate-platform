<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Agent.php';
require_once __DIR__ . '/models/User.php';
require_once __DIR__ . '/models/AuditLog.php';
require_once __DIR__ . '/models/Notification.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-agents.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-agents.php');
}

$adminId = (int)Auth::user()['id'];
$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

$user = User::findById($id);
if (!$user) {
    Session::flash('error', 'Agent not found.');
    redirect('admin-agents.php');
}

switch ($action) {
    case 'set_level':
        $level = $_POST['level'] ?? '';
        if (in_array($level, ['registered', 'verified', 'trusted'], true)) {
            Agent::setVerificationLevel($id, $level);
            Notification::create($id, 'agent_verification', 'Verification Level Updated', 'Your agent verification level is now "' . ucfirst($level) . '".', 'agent-profile.php?id=' . $id);
            AuditLog::record($adminId, 'set_verification_level', 'agents', 'user', $id, null, ['level' => $level]);
            Session::flash('success', 'Verification level updated.');
        }
        break;

    case 'suspend':
        User::setStatus($id, 'suspended');
        AuditLog::record($adminId, 'suspend', 'agents', 'user', $id);
        Session::flash('success', 'Agent suspended.');
        break;

    case 'activate':
        User::setStatus($id, 'active');
        AuditLog::record($adminId, 'activate', 'agents', 'user', $id);
        Session::flash('success', 'Agent activated.');
        break;

    default:
        Session::flash('error', 'Unknown action.');
}

redirect('admin-agents.php');
