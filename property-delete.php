<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';

Auth::requireRole(['agent', 'agency_owner', 'agency_manager', 'developer']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

$propertyId = (int)($_POST['id'] ?? 0);
$property = Property::findById($propertyId);

if ($property && (int)$property['owner_user_id'] === (int)Auth::user()['id']) {
    Property::softDelete($propertyId);
    Session::flash('success', 'Property deleted.');
} else {
    Session::flash('error', 'You do not have permission to delete that property.');
}

redirect('dashboard.php');
