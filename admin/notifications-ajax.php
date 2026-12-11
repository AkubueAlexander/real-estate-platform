<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/NotificationAdmin.php';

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

/** Resolves the audience fields into [audience, role, userId, error-map]. */
$resolveAudience = static function (array $src): array {
    $audience = (string)($src['audience'] ?? '');
    $role = (string)($src['role'] ?? '');
    $email = strtolower(trim((string)($src['email'] ?? '')));
    $userId = 0;
    $errors = [];

    if (!in_array($audience, NotificationAdmin::AUDIENCES, true)) {
        $errors['audience'] = 'Choose who should receive this.';
    } elseif ($audience === 'role' && !in_array($role, NotificationAdmin::ROLES, true)) {
        $errors['role'] = 'Choose a role.';
    } elseif ($audience === 'user') {
        $u = $email !== '' ? NotificationAdmin::findUserByEmail($email) : null;
        if ($u === null) {
            $errors['email'] = 'No user found with that email.';
        } else {
            $userId = (int)$u['id'];
        }
    }
    return [$audience, $role, $userId, $errors];
};

/* ---------- GET: recipient count preview, or one notification ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['count'])) {
        [$audience, $role, $userId, $errors] = $resolveAudience($_GET);
        if ($errors) {
            json_out(['ok' => true, 'count' => 0, 'hint' => reset($errors)]);
        }
        json_out(['ok' => true, 'count' => NotificationAdmin::recipientCount($audience, $role, $userId), 'hint' => null]);
    }

    $id = (int)($_GET['id'] ?? 0);
    $n = $id > 0 ? NotificationAdmin::find($id) : null;
    if ($n === null) {
        json_out(['ok' => false, 'message' => 'Notification not found.'], 404);
    }

    $channels = [];
    foreach (NotificationAdmin::CHANNELS as $c) {
        if (!empty($n[$c['col']])) {
            $channels[] = $c['label'];
        }
    }

    json_out([
        'ok' => true,
        'notification' => [
            'id' => $id,
            'full_name' => (string)$n['full_name'],
            'email' => (string)$n['email'],
            'role_label' => $label((string)$n['role']),
            'type_label' => $label((string)$n['type']),
            'title' => (string)$n['title'],
            'body' => (string)($n['body'] ?? ''),
            'link' => (string)($n['link'] ?? ''),
            'is_read' => !empty($n['is_read']),
            'channels' => $channels,
            'created_at' => $fmt($n['created_at'], 'M j, Y g:i A'),
        ],
    ]);
}

/* ---------- POST: send an announcement ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    json_out(['ok' => false, 'message' => 'Session expired. Refresh the page and try again.'], 419);
}

[$audience, $role, $userId, $errors] = $resolveAudience($_POST);

$title = trim((string)($_POST['title'] ?? ''));
$body = trim((string)($_POST['body'] ?? ''));
$link = trim((string)($_POST['link'] ?? ''));

$tlen = mb_strlen($title);
if ($tlen < 3 || $tlen > NotificationAdmin::TITLE_MAX) {
    $errors['title'] = 'Title must be 3 to ' . NotificationAdmin::TITLE_MAX . ' characters.';
}
$blen = mb_strlen($body);
if ($blen < 3 || $blen > NotificationAdmin::BODY_MAX) {
    $errors['body'] = 'Message must be 3 to ' . NotificationAdmin::BODY_MAX . ' characters.';
}

/** Allows http(s) URLs or a relative path. Blocks javascript:, data: and protocol-relative links. */
$linkOk = static function (string $l): bool {
    if ($l === '') {
        return true;
    }
    if (strlen($l) > 255) {
        return false;
    }
    if (preg_match('#^https?://#i', $l)) {
        return filter_var($l, FILTER_VALIDATE_URL) !== false;
    }
    return !preg_match('#^[a-z][a-z0-9+.\-]*:#i', $l) && strncmp($l, '//', 2) !== 0;
};
if (!$linkOk($link)) {
    $errors['link'] = 'Use a full http(s) link or a page path like dashboard.php.';
}

if ($errors) {
    json_out(['ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

$res = NotificationAdmin::send($audience, $role, $userId, $title, $body, $link !== '' ? $link : null);
if (!$res['ok']) {
    json_out(['ok' => false, 'message' => $res['message'] ?? 'Nothing was sent.'], 422);
}

NotificationAdmin::audit($myId, 'notification_send', null, null, [
    'audience' => $audience,
    'role' => $audience === 'role' ? $role : null,
    'user_id' => $audience === 'user' ? $userId : null,
    'recipients' => $res['count'],
    'title' => $title,
]);

json_out(['ok' => true, 'message' => 'Sent to ' . number_format($res['count']) . ' user' . ($res['count'] === 1 ? '' : 's') . '.']);