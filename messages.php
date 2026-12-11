<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Conversation.php';
require_once __DIR__ . '/models/Notification.php';

Auth::requireLogin();

$userId = (int)Auth::user()['id'];

$activeId = isset($_GET['id']) ? (int)$_GET['id'] : null;
$active = null;
$thread = [];
$lastId = 0;

if ($activeId) {
    $active = Conversation::findById($activeId);
    if (!$active || ((int)$active['buyer_user_id'] !== $userId && (int)$active['agent_user_id'] !== $userId)) {
        http_response_code(403);
        echo '403 Forbidden';
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
        $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
        $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 2000);
        $newId = 0;
        if ($body !== '') {
            // only notify on the first unread message of a burst, so the bell doesn't pile up
            $notify = Conversation::unreadFromSender($activeId, $userId) === 0;
            $newId = Conversation::sendMessage($activeId, $userId, $body);
            if ($notify) {
                $otherUserId = (int)$active['buyer_user_id'] === $userId ? (int)$active['agent_user_id'] : (int)$active['buyer_user_id'];
                Notification::create($otherUserId, 'new_message', 'New message', Auth::user()['full_name'] . ' sent you a message', url('messages.php?id=' . $activeId));
            }
        }
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => $newId > 0, 'id' => $newId, 'body' => $body, 'time' => date('g:i A')]);
            exit;
        }
        redirect('messages.php?id=' . $activeId);
    }

    // Mark read + clear bell BEFORE the list and header are rendered,
    // otherwise they show stale unread counts until the next page load.
    Conversation::markRead($activeId, $userId);
    Conversation::clearNotifications($userId, $activeId);

    $thread = Conversation::messages($activeId);
    foreach ($thread as $m) {
        $lastId = max($lastId, (int)$m['id']);
    }
}

$items = Conversation::listItems($userId);

$pageTitle = 'Messages';
$adminActive = 'messages.php';
$allowedRoles = ['agent', 'agency_owner', 'agency_manager', 'developer', 'buyer'];
$navItems = [
  ['dashboard-agent.php', 'bi-speedometer2', 'Dashboard'],
  ['my-listings.php', 'bi-buildings', 'My Listings'],
  ['property-form.php', 'bi-plus-circle', 'Add Property'],
  ['inspections.php', 'bi-calendar-check', 'Inspections'],
  ['home-ads.php', 'bi-megaphone', 'Homepage Ads'],
  ['listing-ads.php', 'bi-badge-ad', 'Listing Page Ads'],
  ['billing.php', 'bi-coin', 'Billing & Points'],
  ['messages.php', 'bi-chat-dots', 'Messages'],
  ['settings.php', 'bi-gear', 'Settings'],
];
include __DIR__ . '/includes/admin-header.php';

$otherName = $active ? ((int)$active['buyer_user_id'] === $userId ? $active['agent_name'] : $active['buyer_name']) : '';
?>

<style>
  :root { --chat-green: #0f7b5a; } /* set to your brand hex */
  .chat-shell { height: calc(100vh - 190px); min-height: 420px; }
  .chat-body { min-height: 0; overflow-y: auto; background: #f4f7f6; scrollbar-width: thin; }
  .chat-row { display: flex; margin-bottom: .5rem; }
  .chat-row.mine { justify-content: flex-end; }
  .chat-bubble { max-width: 75%; width: fit-content; padding: .5rem .85rem; border-radius: 16px; }
  .chat-bubble.mine { background: var(--chat-green); color: #fff; border-bottom-right-radius: 4px; }
  .chat-bubble.theirs { background: #fff; color: #212529; border: 1px solid #e5e7eb; border-bottom-left-radius: 4px; }
  .chat-text { font-size: .9rem; white-space: pre-wrap; word-break: break-word; }
  .chat-time { font-size: .68rem; margin-top: .2rem; text-align: right; opacity: .7; }
  .chat-head-info { min-width: 0; }
  .conv-list { max-height: calc(100vh - 190px); overflow-y: auto; }
  .conv-item { border: 0; border-left: 3px solid transparent; }
  .conv-item.is-active { background: rgba(15,123,90,.08); border-left-color: var(--chat-green); color: inherit; }
  .conv-badge { background: var(--chat-green); color: #fff; }
  @media (max-width: 991.98px) {
    .chat-shell { height: calc(100vh - 150px); }
    .chat-bubble { max-width: 88%; }
  }
</style>

<div class="row g-4">
  <div class="col-lg-4 <?= $active ? 'd-none d-lg-block' : '' ?>">
    <div class="card-ex p-0 overflow-hidden">
      <div class="p-3 border-bottom fw-bold"><i class="bi bi-chat-dots text-ex-green"></i> Conversations</div>
      <div id="convEmpty" class="p-4 text-ex-muted small text-center <?= empty($items) ? '' : 'd-none' ?>">No conversations yet.</div>
      <div id="convList" class="list-group list-group-flush conv-list">
        <?php foreach ($items as $c): ?>
          <a href="<?= e($c['url']) ?>" class="conv-item list-group-item list-group-item-action <?= $activeId === $c['id'] ? 'is-active' : '' ?>">
            <div class="d-flex justify-content-between align-items-center">
              <span class="fw-semibold text-truncate"><?= e($c['name']) ?></span>
              <?php if ($c['unread'] > 0): ?><span class="conv-badge badge rounded-pill ms-2"><?= (int)$c['unread'] ?></span><?php endif; ?>
            </div>
            <?php if ($c['property'] !== ''): ?><div class="small text-ex-muted text-truncate"><?= e($c['property']) ?></div><?php endif; ?>
            <div class="small text-ex-muted text-truncate"><?= e($c['last']) ?></div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-8 <?= $active ? '' : 'd-none d-lg-block' ?>">
    <?php if (!$active): ?>
      <div class="card-ex p-5 text-center text-ex-muted">
        <i class="bi bi-chat-square-text fs-1"></i>
        <div class="mt-2">Select a conversation to view messages.</div>
      </div>
    <?php else: ?>
      <div class="card-ex p-0 d-flex flex-column overflow-hidden chat-shell">
        <div class="p-3 border-bottom bg-white d-flex align-items-center gap-3">
          <a href="<?= url('messages.php') ?>" class="d-lg-none text-dark"><i class="bi bi-arrow-left fs-5"></i></a>
          <div class="why-icon"><i class="bi bi-person-fill"></i></div>
          <div class="flex-grow-1 chat-head-info">
            <div class="fw-bold"><?= e($otherName) ?></div>
            <?php if ($active['property_title']): ?>
              <a href="<?= url('property.php?slug=' . urlencode($active['property_slug'])) ?>" class="small text-truncate d-block">re: <?= e($active['property_title']) ?></a>
            <?php endif; ?>
          </div>
          <span id="liveStatus" class="small text-ex-muted"><i class="bi bi-circle-fill" style="font-size:.5rem"></i> connecting</span>
        </div>

        <div id="chatBody" class="chat-body flex-grow-1 p-3">
          <p id="emptyNote" class="text-ex-muted small text-center <?= empty($thread) ? '' : 'd-none' ?>">No messages yet. Say hello!</p>
          <?php foreach ($thread as $m): ?>
            <?php $mine = (int)$m['sender_user_id'] === $userId; ?>
            <div class="chat-row <?= $mine ? 'mine' : '' ?>" data-mid="<?= (int)$m['id'] ?>">
              <div class="chat-bubble <?= $mine ? 'mine' : 'theirs' ?>">
                <div class="chat-text"><?= e($m['body'] ?? '') ?></div>
                <div class="chat-time"><?= e(date('g:i A', strtotime($m['created_at']))) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div id="chatError" class="alert alert-danger small py-2 px-3 m-0 rounded-0 d-none"></div>

        <form id="chatForm" method="post" class="p-3 border-top bg-white d-flex gap-2">
          <?= Security::csrfField() ?>
          <input type="hidden" name="send_message" value="1">
          <input type="text" name="body" id="chatInput" class="form-control" placeholder="Type a message..." autocomplete="off" maxlength="2000" required>
          <button type="submit" class="btn btn-ex-green"><i class="bi bi-send"></i></button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
  (function () {
    var activeId = <?= (int)$activeId ?>;
    var lastId = <?= (int)$lastId ?>;

    var listEl = document.getElementById('convList');
    var listEmpty = document.getElementById('convEmpty');
    var body = document.getElementById('chatBody');
    var form = document.getElementById('chatForm');
    var input = document.getElementById('chatInput');
    var errBox = document.getElementById('chatError');
    var status = document.getElementById('liveStatus');
    var empty = document.getElementById('emptyNote');

    function el(tag, cls, text) {
      var n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text !== undefined && text !== null) n.textContent = text;
      return n;
    }

    /* ---------- sidebar list ---------- */
    function renderList(items) {
      if (!listEl) return;
      var keep = listEl.scrollTop;
      listEl.textContent = '';
      if (listEmpty) listEmpty.classList.toggle('d-none', items.length > 0);
      items.forEach(function (c) {
        var a = el('a', 'conv-item list-group-item list-group-item-action' + (c.id === activeId ? ' is-active' : ''));
        a.href = c.url;
        var top = el('div', 'd-flex justify-content-between align-items-center');
        top.appendChild(el('span', 'fw-semibold text-truncate', c.name));
        if (c.unread > 0 && c.id !== activeId) {
          top.appendChild(el('span', 'conv-badge badge rounded-pill ms-2', String(c.unread)));
        }
        a.appendChild(top);
        if (c.property) a.appendChild(el('div', 'small text-ex-muted text-truncate', c.property));
        a.appendChild(el('div', 'small text-ex-muted text-truncate', c.last));
        listEl.appendChild(a);
      });
      listEl.scrollTop = keep;
    }

    /* ---------- chat thread ---------- */
    function toBottom() {
      if (!body) return;
      requestAnimationFrame(function () { body.scrollTop = body.scrollHeight; });
    }

    function add(m) {
      if (!body) return;
      if (body.querySelector('[data-mid="' + m.id + '"]')) return; // dedupe (SSE + own send)
      // don't yank the view if the user scrolled up to read history
      var nearBottom = body.scrollHeight - body.scrollTop - body.clientHeight < 80;
      empty.classList.add('d-none');
      var row = el('div', 'chat-row' + (m.mine ? ' mine' : ''));
      row.dataset.mid = m.id;
      var bub = el('div', 'chat-bubble ' + (m.mine ? 'mine' : 'theirs'));
      bub.appendChild(el('div', 'chat-text', m.body));
      bub.appendChild(el('div', 'chat-time', m.time));
      row.appendChild(bub);
      body.appendChild(row);
      if (m.id > lastId) lastId = m.id;
      if (nearBottom || m.mine) toBottom();
    }

    function setStatus(cls, label) {
      if (status) status.innerHTML = '<i class="bi bi-circle-fill ' + cls + '" style="font-size:.5rem"></i> ' + label;
    }

    toBottom();
    window.addEventListener('load', toBottom);

    /* ---------- one SSE connection for both ---------- */
    var src = '<?= url('message-stream.php') ?>?last=' + lastId + (activeId ? '&id=' + activeId : '');
    var es = new EventSource(src);
    es.addEventListener('message', function (e) { add(JSON.parse(e.data)); });
    es.addEventListener('list', function (e) { renderList(JSON.parse(e.data)); });
    es.onopen = function () { setStatus('text-success', 'live'); };
    es.onerror = function () { setStatus('text-warning', 'reconnecting'); };
    window.addEventListener('beforeunload', function () { es.close(); });

    /* ---------- sending ---------- */
    if (form) {
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (!input.value.trim()) return;
        var btn = form.querySelector('button');
        btn.disabled = true;
        fetch(location.href, {
          method: 'POST',
          headers: { 'X-Requested-With': 'fetch' },
          body: new FormData(form)
        }).then(function (r) {
          if (!r.ok) throw new Error('http');
          return r.json();
        }).then(function (d) {
          if (!d.ok) throw new Error('rejected');
          add({ id: d.id, mine: true, body: d.body, time: d.time });
          input.value = '';
          errBox.classList.add('d-none');
        }).catch(function () {
          errBox.textContent = 'Message not sent. Please try again.';
          errBox.classList.remove('d-none');
        }).finally(function () {
          btn.disabled = false;
          input.focus();
        });
      });
    }
  })();
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>