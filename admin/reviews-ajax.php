<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/ReviewAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Reviews are written by buyers, so admins only moderate them: this endpoint is read-only.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$fmt = static fn(?string $d, string $f): ?string => $d ? date($f, strtotime($d)) : null;

$id = (int)($_GET['id'] ?? 0);
$r = $id > 0 ? ReviewAdmin::find($id) : null;
if ($r === null) {
    json_out(['ok' => false, 'message' => 'Review not found.'], 404);
}

json_out([
    'ok' => true,
    'review' => [
        'id' => $id,
        'reviewer' => (string)($r['reviewer_name'] ?? ''),
        'reviewer_email' => (string)($r['reviewer_email'] ?? ''),
        'agent' => (string)($r['agent_name'] ?? ''),
        'property' => (string)($r['property_title'] ?? ''),
        'inspection_id' => $r['inspection_id'] !== null ? (int)$r['inspection_id'] : null,
        'rating' => (int)$r['rating'],
        'breakdown' => [
            ['label' => 'Communication', 'value' => (int)$r['rating_communication']],
            ['label' => 'Professionalism', 'value' => (int)$r['rating_professionalism']],
            ['label' => 'Accuracy', 'value' => (int)$r['rating_accuracy']],
            ['label' => 'Response time', 'value' => (int)$r['rating_response_time']],
        ],
        'comment' => (string)($r['comment'] ?? ''),
        'status' => (string)$r['status'],
        'status_label' => $label((string)$r['status']),
        'created_at' => $fmt($r['created_at'] ?? null, 'M j, Y g:i A'),
    ],
]);