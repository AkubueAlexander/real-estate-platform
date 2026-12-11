<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/AuditLogAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));

$id = (int)($_GET['id'] ?? 0);
$a = $id > 0 ? AuditLogAdmin::find($id) : null;
if ($a === null) {
    json_out(['ok' => false, 'message' => 'Log entry not found.'], 404);
}

/** Turns any value into display text; null stays null so the UI can show a dash. */
$show = static function (mixed $v): ?string {
    if ($v === null) {
        return null;
    }
    if (is_bool($v)) {
        return $v ? 'true' : 'false';
    }
    if (is_scalar($v)) {
        return (string)$v;
    }
    return json_encode($v, JSON_UNESCAPED_UNICODE);
};

[$old, $oldOk] = AuditLogAdmin::decode($a['old_value']);
[$new, $newOk] = AuditLogAdmin::decode($a['new_value']);

$rows = [];
$raw = null;
$isMap = static fn($v): bool => is_array($v) && ($v === [] || array_keys($v) !== range(0, count($v) - 1));

if (($old === null || ($oldOk && $isMap($old))) && ($new === null || ($newOk && $isMap($new)))) {
    $keys = array_values(array_unique(array_merge(array_keys($old ?? []), array_keys($new ?? []))));
    foreach ($keys as $k) {
        $o = $show($old[$k] ?? null);
        $n = $show($new[$k] ?? null);
        $rows[] = ['key' => $label((string)$k), 'old' => $o, 'new' => $n, 'changed' => $o !== $n];
    }
} else {
    // Not a simple key/value object: show the redacted JSON as-is.
    $raw = [
        'old' => $old === null ? null : (is_string($old) ? $old : json_encode($old, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
        'new' => $new === null ? null : (is_string($new) ? $new : json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
    ];
}

json_out([
    'ok' => true,
    'log' => [
        'id' => $id,
        'action_label' => $label((string)$a['action']),
        'action' => (string)$a['action'],
        'module_label' => $label((string)$a['module']),
        'actor' => $a['user_id'] ? [
            'id' => (int)$a['user_id'],
            'name' => (string)($a['full_name'] ?? 'Deleted user'),
            'email' => (string)($a['email'] ?? ''),
            'role_label' => $a['role'] ? $label((string)$a['role']) : '',
        ] : null,
        'record' => $a['record_type']
            ? ['type' => (string)$a['record_type'], 'id' => $a['record_id'] ? (int)$a['record_id'] : null,
               'label' => $label((string)$a['record_type']) . ($a['record_id'] ? ' #' . (int)$a['record_id'] : '')]
            : null,
        'ip' => (string)($a['ip_address'] ?? ''),
        'created_at' => date('M j, Y g:i:s A', strtotime((string)$a['created_at'])),
        'rows' => $rows,
        'raw' => $raw,
    ],
]);