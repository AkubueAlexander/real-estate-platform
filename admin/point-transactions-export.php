<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PointTransactionAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

$filters = [
    'keyword' => trim((string)($_GET['q'] ?? '')),
    'type' => (string)($_GET['type'] ?? ''),
    'direction' => (string)($_GET['direction'] ?? ''),
    'user' => (int)($_GET['user'] ?? 0),
    'from' => (string)($_GET['from'] ?? ''),
    'to' => (string)($_GET['to'] ?? ''),
];

$filters['from'] = PointTransactionAdmin::cleanDate($filters['from']);

$filters['to'] = PointTransactionAdmin::cleanDate($filters['to']);
if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) {
    [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
}

$rows = PointTransactionAdmin::forExport($filters);

PointTransactionAdmin::audit($myId, 'point_transactions_export', ['filters' => $filters, 'rows' => count($rows)]);

/** Stops spreadsheet apps from running a cell as a formula. */
$safe = static function ($v): string {
    $s = (string)$v;
    return ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) ? "'" . $s : $s;
};

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="point-transactions-' . date('Ymd-His') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads it correctly
fputcsv($out, ['ID', 'Date', 'User ID', 'User', 'Email', 'Type', 'Points', 'Balance after', 'Description', 'Related', 'Payment reference']);
foreach ($rows as $r) {
    fputcsv($out, [
        $r['id'],
        $r['created_at'],
        $r['user_id'],
        $safe($r['full_name']),
        $safe($r['email']),
        PointTransactionAdmin::TYPE_LABELS[$r['type']] ?? $r['type'],
        $r['points'],
        $r['balance_after'],
        $safe($r['description'] ?? ''),
        $r['related_type'] ? $safe($r['related_type'] . ($r['related_id'] ? ' #' . $r['related_id'] : '')) : '',
        $safe($r['pay_reference'] ?? ''),
    ]);
}
fclose($out);
exit;