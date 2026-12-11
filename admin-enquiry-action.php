<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Lead.php';
require_once __DIR__ . '/models/AuditLog.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-enquiries.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-enquiries.php');
}

$adminId = (int)Auth::user()['id'];
$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

$lead = Lead::findById($id);
if (!$lead) {
    Session::flash('error', 'Enquiry not found.');
    redirect('admin-enquiries.php');
}

$validStatuses = [LEAD_STATUS_NEW, LEAD_STATUS_CONTACTED, LEAD_STATUS_INSPECTION, LEAD_STATUS_NEGOTIATING, LEAD_STATUS_CLOSED, LEAD_STATUS_LOST];

switch ($action) {
    case 'set_status':
        $status = $_POST['status'] ?? '';
        if (in_array($status, $validStatuses, true)) {
            Lead::updateStatus($id, $status);
            AuditLog::record($adminId, 'set_status', 'enquiries', 'lead', $id, null, ['status' => $status]);
            Session::flash('success', 'Enquiry status updated.');
        }
        break;

    case 'delete':
        Lead::delete($id);
        AuditLog::record($adminId, 'delete', 'enquiries', 'lead', $id);
        Session::flash('success', 'Enquiry deleted.');
        break;

    default:
        Session::flash('error', 'Unknown action.');
}

redirect('admin-enquiries.php');
