<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/PointWallet.php';

Auth::requireRole(['agent']);

$user   = Auth::user();
$userId = (int)$user['id'];

const CLOSE_REWARD_POINTS = 1;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard-agent.php');
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect('dashboard-agent.php');
}

$propertyId = (int)($_POST['id'] ?? 0);

$property = Property::findById($propertyId);
if (!$property || (int)$property['owner_user_id'] !== $userId) {
    http_response_code(403);
    echo '403 Forbidden - You do not own this listing.';
    exit;
}

$pdo = Database::connection();

Database::beginTransaction();

$stmt = $pdo->prepare(
    "UPDATE properties
     SET status = 'closed'
     WHERE id = ?
       AND owner_user_id = ?
       AND status IN ('published', 'verified', 'reserved')
       AND deleted_at IS NULL"
);
$stmt->execute([$propertyId, $userId]);

if ($stmt->rowCount() === 0) {
    Database::rollBack();
    Session::flash('error', 'This listing could not be closed.');
    redirect('dashboard-agent.php');
}

PointWallet::credit($userId, CLOSE_REWARD_POINTS, 'admin_adjustment', null, 'Reward for closing listing: ' . $property['title']);

Database::commit();

Session::flash('success', '"' . $property['title'] . '" has been marked as closed. +' . CLOSE_REWARD_POINTS . ' point added to your wallet.');
redirect('dashboard-agent.php');