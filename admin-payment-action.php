<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Payment.php';
require_once __DIR__ . '/models/AuditLog.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-payments.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-payments.php');
}

$adminId = (int)Auth::user()['id'];
$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

$payment = Payment::find($id);
if (!$payment) {
    Session::flash('error', 'Payment not found.');
    redirect('admin-payments.php');
}

if ($action === 'approve' && $payment['status'] === 'pending' && $payment['gateway'] === 'manual') {
    Payment::markSuccessful($id, 'MANUAL-' . $adminId . '-' . time(), ['approved_by_admin' => $adminId]);
    AuditLog::record($adminId, 'approve_manual_payment', 'payments', 'payment', $id);
    Session::flash('success', 'Payment marked as successful.');
} else {
    Session::flash('error', 'This payment cannot be approved.');
}

redirect('admin-payments.php');
