<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Transaction.php';
require_once __DIR__ . '/models/AuditLog.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-transactions.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-transactions.php');
}

$adminId = (int)Auth::user()['id'];
$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

$txn = Transaction::findById($id);
if (!$txn) {
    Session::flash('error', 'Transaction not found.');
    redirect('admin-transactions.php');
}

if (in_array($action, ['completed', 'cancelled'], true)) {
    Transaction::updateStatus($id, $action);
    AuditLog::record($adminId, 'set_status', 'transactions', 'transaction', $id, null, ['status' => $action]);
    Session::flash('success', 'Transaction updated.');
} else {
    Session::flash('error', 'Unknown action.');
}

redirect('admin-transactions.php');
