<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PointTransactionAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$fmt = static fn(?string $d, string $f): ?string => $d ? date($f, strtotime($d)) : null;

$id = (int)($_GET['id'] ?? 0);
$t = $id > 0 ? PointTransactionAdmin::find($id) : null;
if ($t === null) {
    json_out(['ok' => false, 'message' => 'Transaction not found.'], 404);
}

$pts = (int)$t['points'];
$related = $t['related_type']
    ? $label((string)$t['related_type']) . ($t['related_id'] ? ' #' . (int)$t['related_id'] : '')
    : '—';

json_out([
    'ok' => true,
    'tx' => [
        'id' => $id,
        'user_id' => (int)$t['user_id'],
        'full_name' => (string)$t['full_name'],
        'email' => (string)$t['email'],
        'role_label' => $label((string)$t['role']),
        'type_label' => PointTransactionAdmin::TYPE_LABELS[$t['type']] ?? $label((string)$t['type']),
        'points_label' => ($pts > 0 ? '+' : '') . number_format($pts),
        'positive' => $pts > 0,
        'balance_after' => number_format((int)$t['balance_after']),
        'description' => (string)($t['description'] ?? ''),
        'related' => $related,
        'created_at' => $fmt($t['created_at'], 'M j, Y g:i:s A'),
        'payment' => $t['payment_id'] ? [
            'reference' => (string)($t['pay_reference'] ?? ''),
            'amount' => ($t['pay_currency'] ?: 'NGN') . ' ' . number_format((float)($t['pay_amount'] ?? 0), 2),
            'status' => $label((string)($t['pay_status'] ?? '')),
            'gateway' => $label((string)($t['pay_gateway'] ?? '')),
        ] : null,
    ],
]);