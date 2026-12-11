<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PaymentAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Payments are financial records written by checkout and gateway callbacks. Admins can only look.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$fmt = static fn(?string $d, string $f): ?string => $d ? date($f, strtotime($d)) : null;

$id = (int)($_GET['id'] ?? 0);
$p = $id > 0 ? PaymentAdmin::find($id) : null;
if ($p === null) {
    json_out(['ok' => false, 'message' => 'Payment not found.'], 404);
}

$meta = '';
if ($p['metadata'] !== null && $p['metadata'] !== '') {
    $decoded = json_decode((string)$p['metadata'], true);
    $meta = $decoded !== null
        ? (string)json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : (string)$p['metadata'];
}

$cur = (string)$p['currency'];
json_out([
    'ok' => true,
    'payment' => [
        'id' => $id,
        'reference' => (string)$p['reference'],
        'gateway_reference' => (string)($p['gateway_reference'] ?? ''),
        'user_name' => (string)($p['user_name'] ?? ''),
        'user_email' => (string)($p['user_email'] ?? ''),
        'user_phone' => (string)($p['user_phone'] ?? ''),
        'purpose' => $label((string)$p['purpose']),
        'related' => $p['related_type'] ? $label((string)$p['related_type']) . ($p['related_id'] ? ' #' . (int)$p['related_id'] : '') : '',
        'amount' => ($cur === 'NGN' ? '₦' : $cur . ' ') . number_format((float)$p['amount'], 2),
        'gateway' => $label((string)$p['gateway']),
        'status' => (string)$p['status'],
        'status_label' => $label((string)$p['status']),
        'created_at' => $fmt($p['created_at'], 'M j, Y g:i A'),
        'verified_at' => $fmt($p['verified_at'], 'M j, Y g:i A'),
        'metadata' => $meta,
    ],
]);