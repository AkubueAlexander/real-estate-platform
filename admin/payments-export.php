<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/PaymentAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

$filters = [
    'keyword' => trim((string)($_GET['q'] ?? '')),
    'status' => (string)($_GET['status'] ?? ''),
    'purpose' => (string)($_GET['purpose'] ?? ''),
    'gateway' => (string)($_GET['gateway'] ?? ''),
    'from' => (string)($_GET['from'] ?? ''),
    'to' => (string)($_GET['to'] ?? ''),
];
$rows = PaymentAdmin::exportRows($filters);

// Spreadsheet apps run cells that start with = + - @ as formulas, so neutralise them.
$safe = static function ($v): string {
    $s = (string)($v ?? '');
    return ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false) ? "'" . $s : $s;
};

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="payments-' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads names correctly
fputcsv($out, ['ID', 'Reference', 'Gateway reference', 'User', 'Email', 'Purpose', 'Amount', 'Currency', 'Gateway', 'Status', 'Created', 'Verified']);
foreach ($rows as $r) {
    fputcsv($out, [
        $r['id'],
        $safe($r['reference']),
        $safe($r['gateway_reference']),
        $safe($r['user_name']),
        $safe($r['user_email']),
        $r['purpose'],
        $r['amount'],
        $r['currency'],
        $r['gateway'],
        $r['status'],
        $r['created_at'],
        $r['verified_at'],
    ]);
}
fclose($out);
exit;