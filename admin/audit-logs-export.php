<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/AuditLogAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

$filters = [
    'keyword' => trim((string)($_GET['q'] ?? '')),
    'module' => (string)($_GET['module'] ?? ''),
    'user' => (int)($_GET['user'] ?? 0),
    'record_type' => (string)($_GET['rt'] ?? ''),
    'record_id' => (int)($_GET['rid'] ?? 0),
    'from' => AuditLogAdmin::cleanDate((string)($_GET['from'] ?? '')),
    'to' => AuditLogAdmin::cleanDate((string)($_GET['to'] ?? '')),
];
if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) {
    [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
}

$rows = AuditLogAdmin::forExport($filters);
AuditLogAdmin::audit($myId, 'audit_logs_export', ['filters' => $filters, 'rows' => count($rows)]);

/** Stops spreadsheet apps from running a cell as a formula. */
$safe = static function ($v): string {
    $s = (string)$v;
    return ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) ? "'" . $s : $s;
};
$json = static function (?string $raw): string {
    [$d] = AuditLogAdmin::decode($raw);
    return $d === null ? '' : (is_string($d) ? $d : (string)json_encode($d, JSON_UNESCAPED_UNICODE));
};

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="audit-logs-' . date('Ymd-His') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['ID', 'Time', 'Actor ID', 'Actor', 'Email', 'Module', 'Action', 'Record type', 'Record ID', 'IP', 'Old value', 'New value']);
foreach ($rows as $r) {
    fputcsv($out, [
        $r['id'],
        $r['created_at'],
        $r['user_id'],
        $safe($r['full_name'] ?? 'System'),
        $safe($r['email'] ?? ''),
        $safe($r['module']),
        $safe($r['action']),
        $safe($r['record_type'] ?? ''),
        $r['record_id'],
        $safe($r['ip_address'] ?? ''),
        $safe($json($r['old_value'])),
        $safe($json($r['new_value'])),
    ]);
}
fclose($out);
exit;