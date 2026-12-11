<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Inspection.php';
require_once __DIR__ . '/models/AuditLog.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-bookings.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-bookings.php');
}

$adminId = (int)Auth::user()['id'];
$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

$inspection = Inspection::findById($id);
if (!$inspection) {
    Session::flash('error', 'Booking not found.');
    redirect('admin-bookings.php');
}

if ($action === 'cancel') {
    Inspection::updateStatus($id, INSPECTION_STATUS_CANCELLED, 'Cancelled by admin.');
    AuditLog::record($adminId, 'cancel', 'bookings', 'inspection', $id);
    Session::flash('success', 'Booking cancelled.');
} else {
    Session::flash('error', 'Unknown action.');
}

redirect('admin-bookings.php');
