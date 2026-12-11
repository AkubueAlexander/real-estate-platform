<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/WalletAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$fmt = static fn(?string $d, string $f): ?string => $d ? date($f, strtotime($d)) : null;

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

/* ---------- VIEW (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $w = $id > 0 ? WalletAdmin::find($id) : null;
    if ($w === null) {
        json_out(['ok' => false, 'message' => 'Wallet not found.'], 404);
    }

    $isSelf = $id === $myId;
    $inTrash = !empty($w['deleted_at']);

    $tx = array_map(static function (array $t) use ($fmt): array {
        $pts = (int)$t['points'];
        return [
            'type_label' => WalletAdmin::TYPE_LABELS[$t['type']] ?? ucwords(str_replace('_', ' ', (string)$t['type'])),
            'is_admin' => $t['type'] === 'admin_adjustment',
            'points_label' => ($pts > 0 ? '+' : '') . number_format($pts),
            'positive' => $pts > 0,
            'balance_after' => number_format((int)$t['balance_after']),
            'description' => (string)($t['description'] ?? ''),
            'created_at' => $fmt($t['created_at'], 'M j, Y g:i A'),
        ];
    }, WalletAdmin::recentTransactions($id, 15));

    json_out([
        'ok' => true,
        'wallet' => [
            'id' => $id,
            'full_name' => (string)$w['full_name'],
            'email' => (string)$w['email'],
            'phone' => (string)($w['phone'] ?? ''),
            'role_label' => $label((string)$w['role']),
            'status' => (string)$w['status'],
            'status_label' => $label((string)$w['status']),
            'is_demo' => !empty($w['is_demo']),
            'is_self' => $isSelf,
            'in_trash' => $inTrash,
            'balance' => (int)$w['balance'],
            'balance_label' => number_format((int)$w['balance']),
            'earned' => number_format((int)$w['earned']),
            'spent' => number_format((int)$w['spent']),
            'last_tx' => $fmt($w['last_tx'] ?? null, 'M j, Y g:i A'),
            'can_adjust' => !$isSelf && !$inTrash,
            'transactions' => $tx,
        ],
    ]);
}

/* ---------- ADJUST (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}

$id = (int)($_POST['id'] ?? 0);
$target = $id > 0 ? WalletAdmin::find($id) : null;
if ($target === null) {
    json_out(['ok' => false, 'message' => 'Wallet not found.'], 404);
}
if ($id === $myId) {
    json_out(['ok' => false, 'message' => 'You cannot adjust your own wallet.'], 403);
}
if (!empty($target['deleted_at'])) {
    json_out(['ok' => false, 'message' => 'Restore this user before adjusting their wallet.'], 422);
}

$direction = (string)($_POST['direction'] ?? '');
$pointsRaw = trim((string)($_POST['points'] ?? ''));
$reason = trim((string)($_POST['reason'] ?? ''));

$errors = [];
if (!in_array($direction, ['add', 'remove'], true)) {
    $errors['direction'] = 'Choose add or remove.';
}
if (filter_var($pointsRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => WalletAdmin::MAX_ADJUST]]) === false) {
    $errors['points'] = 'Enter a whole number between 1 and ' . number_format(WalletAdmin::MAX_ADJUST) . '.';
}
$rlen = mb_strlen($reason);
if ($rlen < 3 || $rlen > WalletAdmin::MAX_REASON) {
    $errors['reason'] = 'Give a reason between 3 and ' . WalletAdmin::MAX_REASON . ' characters.';
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

$points = (int)$pointsRaw;
$delta = $direction === 'add' ? $points : -$points;

$res = WalletAdmin::adjust($id, $delta, $reason, $myId);
if (!$res['ok']) {
    if (!empty($res['field'])) {
        json_out(['ok' => false, 'message' => $res['message'], 'errors' => [$res['field'] => $res['message']]], 422);
    }
    json_out(['ok' => false, 'message' => $res['message'] ?? 'Nothing was changed.'], 500);
}

WalletAdmin::audit(
    $myId,
    'wallet_adjust',
    $id,
    ['balance' => $res['old']],
    ['balance' => $res['new'], 'change' => $delta, 'reason' => $reason]
);

json_out([
    'ok' => true,
    'message' => ($delta > 0 ? 'Added ' : 'Removed ') . number_format($points) . ' point' . ($points === 1 ? '' : 's')
        . '. New balance: ' . number_format($res['new']) . '.',
]);