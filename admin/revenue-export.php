<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/RevenueAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';

$filters = [
    'keyword'   => trim((string)($_GET['q'] ?? '')),
    'source'    => (string)($_GET['source'] ?? ''),
    'plan'      => (string)($_GET['plan'] ?? ''),
    'status'    => (string)($_GET['status'] ?? ''),
    'date_from' => $validDate((string)($_GET['from'] ?? '')),
    'date_to'   => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_from'] > $filters['date_to']) {
    [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}

$rows = RevenueAdmin::adminAll($filters);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="revenue-' . date('Ymd-His') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Reference', 'Source', 'Plan / Detail', 'User', 'Email', 'Amount', 'Currency', 'Status', 'Date'], ',', '"', '\\');
foreach ($rows as $r) {
    fputcsv($out, [
        $r['ref'],
        RevenueAdmin::SOURCES[$r['source']] ?? $r['source'],
        $r['detail'] ?? '',
        $r['user_name'] ?? '',
        $r['user_email'] ?? '',
        number_format((float)$r['amount'], 2, '.', ''),
        $r['currency'],
        RevenueAdmin::STATUSES[$r['status']] ?? $r['status'],
        $r['dt'],
    ], ',', '"', '\\');
}
fclose($out);
exit;