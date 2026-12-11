<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/AuditLog.php';
require_once __DIR__ . '/models/Notification.php';

Auth::requireRole(STAFF_ROLES);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-properties.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('admin-properties.php');
}

$adminId = (int)Auth::user()['id'];
$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

$property = Property::findById($id);
if (!$property) {
    Session::flash('error', 'Property not found.');
    redirect('admin-properties.php');
}

switch ($action) {
    case 'approve':
        Property::setStatus($id, PROPERTY_STATUS_PUBLISHED);
        Notification::create($property['owner_user_id'], 'property_approved', 'Property Approved', 'Your property "' . $property['title'] . '" has been approved and published.', 'property.php?id=' . $id);
        AuditLog::record($adminId, 'approve', 'properties', 'property', $id);
        Session::flash('success', 'Property approved and published.');
        break;

    case 'reject':
        $reason = trim((string)($_POST['rejection_reason'] ?? ''));
        Property::setStatus($id, PROPERTY_STATUS_REJECTED, $reason ?: null);
        Notification::create($property['owner_user_id'], 'property_rejected', 'Property Rejected', 'Your property "' . $property['title'] . '" was rejected: ' . $reason, 'property.php?id=' . $id);
        AuditLog::record($adminId, 'reject', 'properties', 'property', $id, null, ['reason' => $reason]);
        Session::flash('success', 'Property rejected.');
        break;

    case 'verify':
        Property::setVerification($id, VERIFY_LEVEL_FULL, $adminId);
        Notification::create($property['owner_user_id'], 'property_verified', 'Property Verified', 'Your property "' . $property['title'] . '" has been fully verified.', 'property.php?id=' . $id);
        AuditLog::record($adminId, 'verify', 'properties', 'property', $id);
        Session::flash('success', 'Property marked as fully verified.');
        break;

    case 'toggle_feature':
        Property::toggleFeatured($id, !$property['is_featured']);
        AuditLog::record($adminId, $property['is_featured'] ? 'unfeature' : 'feature', 'properties', 'property', $id);
        Session::flash('success', $property['is_featured'] ? 'Property unfeatured.' : 'Property featured.');
        break;

    case 'archive':
        Property::setStatus($id, PROPERTY_STATUS_ARCHIVED);
        AuditLog::record($adminId, 'archive', 'properties', 'property', $id);
        Session::flash('success', 'Property archived.');
        break;

    case 'delete':
        Property::softDelete($id);
        AuditLog::record($adminId, 'delete', 'properties', 'property', $id);
        Session::flash('success', 'Property deleted.');
        break;

    default:
        Session::flash('error', 'Unknown action.');
}

redirect('admin-properties.php');
