<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Conversation.php';

if (!Auth::check()) { http_response_code(401); exit; }

$userId = (int)Auth::user()['id'];
$convId = (int)($_GET['id'] ?? 0); // optional: 0 = list only

if ($convId) {
    $conv = Conversation::findById($convId);
    if (!$conv || ((int)$conv['buyer_user_id'] !== $userId && (int)$conv['agent_user_id'] !== $userId)) {
        http_response_code(403);
        exit;
    }
}

$last = max((int)($_SERVER['HTTP_LAST_EVENT_ID'] ?? 0), (int)($_GET['last'] ?? 0));
$json = JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE;

// Release the session lock so other requests from this user don't block
session_write_close();
ignore_user_abort(false);
set_time_limit(0);

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');
while (ob_get_level() > 0) { ob_end_flush(); }

echo "retry: 3000\n\n";
flush();

$sig = null;
$start = time();

while (!connection_aborted() && (time() - $start) < 30) {

    // 1) new messages in the open conversation
    if ($convId) {
        $incoming = false;
        foreach (Conversation::messagesAfter($convId, $last) as $m) {
            $last = (int)$m['id'];
            $mine = (int)$m['sender_user_id'] === $userId;
            if (!$mine) { $incoming = true; }
            echo 'id: ' . $last . "\n";
            echo "event: message\n";
            echo 'data: ' . json_encode([
                'id'   => $last,
                'mine' => $mine,
                'body' => (string)$m['body'],
                'time' => date('g:i A', strtotime($m['created_at'])),
            ], $json) . "\n\n";
        }
        if ($incoming) {
            // user is looking at it: mark read and clear the bell
            Conversation::markRead($convId, $userId);
            Conversation::clearNotifications($userId, $convId);
        }
    }

    // 2) sidebar list: only sent when something changed
    $state = Conversation::listState($userId);
    if ($state !== $sig) {
        $sig = $state;
        echo "event: list\n";
        echo 'data: ' . json_encode(Conversation::listItems($userId), $json) . "\n\n";
    }

    echo ": ping\n\n";
    flush();
    sleep(2);
}