<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/BuyerDashboard.php';
require_once __DIR__ . '/models/BuyerInspection.php';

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

// CSRF (token is created in inspections.php and shared by all buyer pages)
$sent  = (string)($_POST['csrf_token'] ?? '');
$known = (string)($_SESSION['csrf_buyer'] ?? '');
if ($known === '' || !hash_equals($known, $sent)) {
    jsonOut(false, 'Your session expired. Please refresh the page.', 419);
}

$user    = Auth::user();
$buyerId = (int)$user['id'];
$id      = (int)($_POST['id'] ?? 0);
$action  = (string)($_POST['action'] ?? '');

if ($id <= 0) {
    jsonOut(false, 'Invalid inspection.', 422);
}

switch ($action) {
    case 'cancel':
        $res = BuyerInspection::cancel($id, $buyerId);
        break;

    case 'reschedule':
        $res = BuyerInspection::reschedule(
            $id,
            $buyerId,
            trim((string)($_POST['date'] ?? '')),
            trim((string)($_POST['time'] ?? ''))
        );
        break;

    default:
        jsonOut(false, 'Unknown action.', 422);
}

jsonOut($res['ok'], $res['message'], $res['ok'] ? 200 : 422);