<?php
declare(strict_types=1);

require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!Auth::check()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please log in to save favorites.']);
    exit;
}

$propertyId = (int)($_POST['property_id'] ?? 0);
if ($propertyId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid property.']);
    exit;
}

$userId = (int)Auth::user()['id'];
$favorited = Property::toggleFavorite($userId, $propertyId);

echo json_encode(['ok' => true, 'favorited' => $favorited]);
