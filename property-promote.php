<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Property.php';
require_once __DIR__ . '/models/PointWallet.php';

Auth::requireRole(['agent', 'agency_owner']);

$user = Auth::user();
$userId = (int)$user['id'];

$dashboard = $user['role'] == 'agent' ? 'dashboard-agent' : 'dashboard-agency';

const BOOST_POINTS_COST = 10;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($dashboard);
}

if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Session::flash('error', 'Invalid request token. Please try again.');
    redirect($dashboard);
}

$propertyId = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

$property = Property::findById($propertyId);
if (!$property || (int)$property['owner_user_id'] !== $userId) {
    http_response_code(403);
    echo '403 Forbidden - You do not own this listing.';
    exit;
}

if (!in_array($action, ['boost'], true)) {
    Session::flash('error', 'Invalid promotion action.');
    redirect($dashboard);
}

// Boost length = active paid plan length. No paid plan => cannot boost.
$boostDays = Property::durationInDays($userId);

if (!$boostDays) {
    Session::flash('error', 'Boosting is only available on the Regular and Standard plans. Upgrade on the Billing page.');
    redirect($dashboard);
}

$cost = BOOST_POINTS_COST;
$type = 'debit_boost';

$pdo = Database::connection();

Database::beginTransaction();

// 1. Deduct points
$debited = PointWallet::debit($userId, $cost, $type, 'property', $propertyId, ucfirst($action) . ' listing: ' . $property['title']);

if (!$debited) {
    Database::rollBack();
    $balance = PointWallet::balanceFor($userId);
    Session::flash('error', "You need {$cost} points for this — you have {$balance}. Buy more points on the Billing page.");
    redirect($dashboard);
}


// 2. Deduct one boost from the current PAID subscription only
$stmt = $pdo->prepare(
    "UPDATE subscriptions s
     JOIN subscription_plans p ON p.id = s.plan_id
     SET s.boost_remaining = s.boost_remaining - 1
     WHERE s.user_id = ?
       AND s.status = 'active'
       AND s.ends_at >= NOW()
       AND p.price > 0
       AND s.boost_remaining > 0"
);
$stmt->execute([$userId]);

if ($stmt->rowCount() === 0) {
    Database::rollBack(); // refunds the points
    Session::flash('error', 'You have no boosts left. Upgrade or renew your plan on the Billing page.');
    redirect($dashboard);
}

// 3. Only boost if there is no live boost (NULL or already expired)
$stmt = $pdo->prepare(
    'UPDATE properties
     SET is_boosted = 1, boosted_until = DATE_ADD(NOW(), INTERVAL ? DAY)
     WHERE id = ? AND (boosted_until IS NULL OR boosted_until <= NOW())'
);
$stmt->execute([$boostDays, $propertyId]);

if ($stmt->rowCount() === 0) {
    Database::rollBack(); // refunds the points and restores the boost
    Session::flash('error', 'This listing is already boosted.');
    redirect($dashboard);
}

Database::commit();

Session::flash('success', ucfirst($action) . ' applied to "' . $property['title'] . '".');
redirect($dashboard);