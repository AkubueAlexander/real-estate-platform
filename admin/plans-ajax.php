<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/UserAdmin.php';
require_once __DIR__ . '/models/PlanAdmin.php';

Auth::requireRole(['admin', 'super_admin']);

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

/* ---------- LOAD (GET) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $p = $id > 0 ? PlanAdmin::find($id) : null;
    if ($p === null) {
        json_out(['ok' => false, 'message' => 'Plan not found.'], 404);
    }
    json_out([
        'ok' => true,
        'plan' => [
            'id' => $id,
            'name' => trim((string)$p['name']),
            'price' => (int)$p['price'],
            'billing_cycle' => (string)$p['billing_cycle'],
            'active_listings' => (int)$p['active_listings'],
            'photo_upload_limit' => (int)$p['photo_upload_limit'],
            'points' => (int)$p['points'],
            'boosts' => $p['boosts'] === null ? '' : (int)$p['boosts'],
            'boosts_unlimited' => $p['boosts'] === null,
            'agent_ratings' => (string)($p['agent_ratings'] ?? ''),
            'submit_text' => (string)$p['submit_text'],
            'descriptions' => (string)$p['descriptions'],
            'why_upgrade' => (string)$p['why_upgrade'],
            'total_subs' => (int)$p['total_subs'],
        ],
    ]);
}

/* ---------- CREATE / UPDATE (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}

$id = (int)($_POST['id'] ?? 0);
$target = null;
if ($id > 0) {
    $target = PlanAdmin::find($id);
    if ($target === null) {
        json_out(['ok' => false, 'message' => 'Plan not found.'], 404);
    }
}

$unlimited = !empty($_POST['boosts_unlimited']);
$ratings = trim((string)($_POST['agent_ratings'] ?? ''));
$data = [
    'name' => trim((string)($_POST['name'] ?? '')),
    'price' => trim((string)($_POST['price'] ?? '')),
    'billing_cycle' => (string)($_POST['billing_cycle'] ?? ''),
    'active_listings' => trim((string)($_POST['active_listings'] ?? '')),
    'photo_upload_limit' => trim((string)($_POST['photo_upload_limit'] ?? '')),
    'points' => trim((string)($_POST['points'] ?? '')) === '' ? '0' : trim((string)$_POST['points']),
    'boosts' => $unlimited ? null : trim((string)($_POST['boosts'] ?? '')),
    'agent_ratings' => $ratings === '' ? null : $ratings,
    'submit_text' => trim((string)($_POST['submit_text'] ?? '')),
    'descriptions' => trim((string)($_POST['descriptions'] ?? '')),
    'why_upgrade' => trim((string)($_POST['why_upgrade'] ?? '')),
];

$int = static fn($v, int $min, int $max): bool =>
    filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) !== false;

$errors = [];
$len = mb_strlen($data['name']);
if ($len < 2 || $len > 60) {
    $errors['name'] = 'Enter a name between 2 and 60 characters.';
} elseif (PlanAdmin::nameTaken($data['name'], $id)) {
    $errors['name'] = 'Another plan already uses this name.';
}
if (!$int($data['price'], 0, 99999999)) {
    $errors['price'] = 'Enter a whole amount in naira (0 for free).';
}
if (!in_array($data['billing_cycle'], PlanAdmin::CYCLES, true)) {
    $errors['billing_cycle'] = 'Choose a billing cycle.';
}
if (!$int($data['active_listings'], 0, 100000)) {
    $errors['active_listings'] = 'Enter a whole number from 0 to 100000.';
}
if (!$int($data['photo_upload_limit'], 1, 100)) {
    $errors['photo_upload_limit'] = 'Enter a whole number from 1 to 100.';
}
if (!$int($data['points'], 0, 1000000)) {
    $errors['points'] = 'Enter a whole number from 0 to 1,000,000.';
}
if ($data['boosts'] !== null && !$int($data['boosts'], 0, 100000)) {
    $errors['boosts'] = 'Enter a whole number, or tick Unlimited.';
}
if ($data['agent_ratings'] !== null && mb_strlen($data['agent_ratings']) > 60) {
    $errors['agent_ratings'] = 'At most 60 characters.';
}
$sl = mb_strlen($data['submit_text']);
if ($sl < 1 || $sl > 30) {
    $errors['submit_text'] = 'Button text must be 1 to 30 characters.';
}
if ($data['descriptions'] === '' || mb_strlen($data['descriptions']) > 500) {
    $errors['descriptions'] = 'Enter a short description (up to 500 characters).';
}
if (mb_strlen($data['why_upgrade']) > 1000) {
    $errors['why_upgrade'] = 'At most 1000 characters.';
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

foreach (['price', 'active_listings', 'photo_upload_limit', 'points'] as $k) {
    $data[$k] = (int)$data[$k];
}
if ($data['boosts'] !== null) {
    $data['boosts'] = (int)$data['boosts'];
}

if ($target === null) {
    $newId = PlanAdmin::create($data);
    if ($newId === null) {
        json_out(['ok' => false, 'message' => 'The plan could not be created.'], 500);
    }
    UserAdmin::audit($myId, 'plan_create', $newId, null, $data);
    json_out(['ok' => true, 'message' => 'Plan created successfully.']);
}

$old = [];
foreach (array_keys($data) as $k) {
    $old[$k] = $target[$k];
}
if (!PlanAdmin::update($id, $data)) {
    json_out(['ok' => false, 'message' => 'Nothing was changed.'], 500);
}
UserAdmin::audit($myId, 'plan_update', $id, $old, $data);
json_out(['ok' => true, 'message' => 'Plan updated successfully.']);