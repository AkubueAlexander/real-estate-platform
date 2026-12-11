<?php
require_once __DIR__ . '/core/bootstrap.php';

Auth::requireLogin();

$map = [
    'buyer' => 'dashboard-buyer.php',
    'agent' => 'dashboard-agent.php',
    'agency_owner' => 'dashboard-agency.php',
    'agency_manager' => 'dashboard-agency.php',
    'developer' => 'dashboard-developer.php',
    'influencer' => 'dashboard-influencer.php',
];

$target = $map[Auth::role()] ?? null;

if ($target === null) {
    if (in_array(Auth::role(), STAFF_ROLES, true)) {
        redirect('admin/dashboard');
    }
    http_response_code(403);
    echo 'Dashboard is not available for this account.';
    exit;
}

redirect($target);
