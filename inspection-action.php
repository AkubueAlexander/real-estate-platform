<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Inspection.php';
require_once __DIR__ . '/models/Notification.php';

Auth::requireRole(['agent', 'agency_owner', 'agency_manager', 'developer']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

$id = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$allowed = ['accepted', 'rejected', 'completed', 'cancelled'];

$inspection = Inspection::findById($id);

if ($inspection && (int)$inspection['agent_user_id'] === (int)Auth::user()['id'] && in_array($action, $allowed, true)) {
    Inspection::updateStatus($id, $action);
    if ($inspection['buyer_user_id']) {
        Notification::create(
            (int)$inspection['buyer_user_id'],
            'inspection_' . $action,
            'Inspection ' . str_replace('_', ' ', $action),
            'Your inspection for "' . $inspection['property_title'] . '" was ' . $action . '.',
            url('dashboard-buyer.php')
        );
    }
    Session::flash('success', 'Inspection updated.');
} else {
    Session::flash('error', 'Unable to update this inspection.');
}

redirect('dashboard.php');
