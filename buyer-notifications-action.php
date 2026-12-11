<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/BuyerDashboard.php';
require_once __DIR__ . '/models/BuyerNotification.php';

Auth::requireRole(['buyer']);

header('Content-Type: application/json; charset=utf-8');

function jsonOut(bool $ok, string $message, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonOut(false, 'Method not allowed.', 405);
}

// CSRF (token is created on the buyer pages and shared)
$sent  = (string)($_POST['csrf_token'] ?? '');
$known = (string)($_SESSION['csrf_buyer'] ?? '');
if ($known === '' || !hash_equals($known, $sent)) {
    jsonOut(false, 'Your session expired. Please refresh the page.', 419);
}

$user    = Auth::user();
$buyerId = (int)$user['id'];
$action  = (string)($_POST['action'] ?? '');
$id      = (int)($_POST['id'] ?? 0);

switch ($action) {
    case 'mark_read':
        if ($id <= 0) jsonOut(false, 'Invalid notification.', 422);
        $res = BuyerNotification::markRead($buyerId, $id);
        break;

    case 'delete':
        if ($id <= 0) jsonOut(false, 'Invalid notification.', 422);
        $res = BuyerNotification::delete($buyerId, $id);
        break;

    case 'mark_all_read':
        $res = BuyerNotification::markAllRead($buyerId);
        break;

    case 'clear_read':
        $res = BuyerNotification::clearRead($buyerId);
        break;

    default:
        jsonOut(false, 'Unknown action.', 422);
}

jsonOut($res['ok'], $res['message'], $res['ok'] ? 200 : 422);