<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/WalletAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Wallets';
$adminActive = 'wallets.php';

$me = Auth::user();
$myId = (int)($me['id'] ?? 0);

$validDate = static fn(string $d): string =>
preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';
$filters = [
  'keyword' => trim((string)($_GET['q'] ?? '')),
  'role' => (string)($_GET['role'] ?? ''),
  'balance' => (string)($_GET['balance'] ?? ''),
  'sort' => (string)($_GET['sort'] ?? 'recent'),
  'date_from' => $validDate((string)($_GET['from'] ?? '')),
  'date_to' => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_from'] > $filters['date_to']) {
  [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}
$perPage = 20;
$total = WalletAdmin::adminCount($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$wallets = WalletAdmin::adminList($filters, $page, $perPage);
$stats = WalletAdmin::stats($filters);

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$fmtD = static fn(?string $d, string $f = 'M j, Y'): string => $d ? date($f, strtotime($d)) : '—';

$statusVariant = static fn(string $s): string => match ($s) {
  'active' => 'success',
  'suspended' => 'danger',
  'pending' => 'warning',
  default => 'secondary',
};

include __DIR__ . '/includes/admin-header.php';
?>

<style>
  /* ---------- Toasts ---------- */
  #uxToasts {
    position: fixed;
    top: 1rem;
    right: 1rem;
    z-index: 2000;
    display: flex;
    flex-direction: column;
    gap: .6rem;
    width: min(360px, calc(100vw - 2rem))
  }

  .ux-toast {
    display: flex;
    align-items: flex-start;
    gap: .75rem;
    background: #fff;
    border-radius: 14px;
    padding: .85rem 1rem;
    box-shadow: 0 10px 30px rgba(16, 24, 40, .18);
    border-left: 4px solid var(--c);
    position: relative;
    overflow: hidden;
    animation: uxIn .3s cubic-bezier(.2, .9, .3, 1.2)
  }

  .ux-toast.out {
    animation: uxOut .25s forwards
  }

  .ux-toast .ico {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: color-mix(in srgb, var(--c) 14%, #fff);
    color: var(--c);
    flex: none;
    font-size: 1.05rem
  }

  .ux-toast .msg {
    font-size: .875rem;
    line-height: 1.35;
    color: #1d2939;
    padding-top: .3rem;
    flex: 1
  }

  .ux-toast .x {
    border: 0;
    background: none;
    color: #98a2b3;
    font-size: 1.1rem;
    line-height: 1;
    padding: 0
  }

  .ux-toast .bar {
    position: absolute;
    left: 0;
    bottom: 0;
    height: 3px;
    background: var(--c);
    width: 100%;
    animation: uxBar 4s linear forwards
  }

  .ux-toast.success {
    --c: #12b76a
  }

  .ux-toast.error {
    --c: #f04438
  }

  .ux-toast.info {
    --c: #2e90fa
  }

  @keyframes uxIn {
    from {
      opacity: 0;
      transform: translateX(30px) scale(.96)
    }

    to {
      opacity: 1;
      transform: none
    }
  }

  @keyframes uxOut {
    to {
      opacity: 0;
      transform: translateX(30px)
    }
  }

  @keyframes uxBar {
    to {
      width: 0
    }
  }

  /* ---------- Modals ---------- */
  .modal-content.ux {
    border: 0;
    border-radius: 18px;
    box-shadow: 0 24px 60px rgba(16, 24, 40, .25)
  }

  .wv-balance {
    border-radius: 14px;
    background: linear-gradient(135deg, #0f766e, #14b8a6);
    color: #fff;
    padding: 1rem 1.25rem
  }

  .wv-balance .n {
    font-size: 2rem;
    font-weight: 800;
    line-height: 1.1
  }

  .wv-balance .l {
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .05em;
    opacity: .85
  }

  .wv-mini dt {
    font-size: .7rem;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #98a2b3;
    margin: 0
  }

  .wv-mini dd {
    margin: 0;
    font-size: .9rem;
    color: #1d2939
  }

  .tx-list {
    max-height: 260px;
    overflow: auto;
    border: 1px solid #eaecf0;
    border-radius: 12px
  }

  .tx-row {
    display: flex;
    justify-content: space-between;
    gap: .75rem;
    padding: .6rem .85rem;
    border-bottom: 1px solid #f2f4f7
  }

  .tx-row:last-child {
    border-bottom: 0
  }

  .tx-pts {
    font-weight: 700;
    white-space: nowrap
  }

  .tx-pts.pos {
    color: #12b76a
  }

  .tx-pts.neg {
    color: #f04438
  }

  /* ---------- Stat cards ---------- */
  .stat-card {
    padding: .9rem 1rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem
  }

  .stat-card .n {
    font-size: 1.45rem;
    font-weight: 800;
    line-height: 1.1;
    color: #1d2939
  }

  .stat-card .l {
    font-size: .75rem;
    color: #667085;
    margin-top: .15rem
  }

  .stat-card .i {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 1.15rem;
    color: var(--c);
    background: color-mix(in srgb, var(--c) 13%, #fff);
    flex: none
  }

  .stat-card .meter {
    height: 5px;
    border-radius: 3px;
    background: #eaecf0;
    margin-top: .45rem;
    overflow: hidden;
    width: 110px;
    max-width: 100%
  }

  .stat-card .meter>span {
    display: block;
    height: 100%;
    background: var(--c)
  }
</style>

<h1 class="h4 fw-bold text-ex-navy mb-1">Wallets</h1>
<p class="text-ex-muted small mb-4"><?= number_format($total) ?> found. Balances change only through purchases, usage or an admin adjustment.</p>

<div id="uxToasts" aria-live="polite"></div>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-3" id="statsRow">
  <div class="col">
    <div class="admin-card stat-card" style="--c:#2e90fa">
      <div>
        <div class="n"><?= number_format($stats['wallets']) ?></div>
        <div class="l">Wallets</div>
      </div>
      <div class="i"><i class="bi bi-wallet2"></i></div>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#12b76a">
      <div>
        <div class="n"><?= number_format($stats['points']) ?></div>
        <div class="l">Points in circulation</div>
      </div>
      <div class="i"><i class="bi bi-coin"></i></div>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#0f766e">
      <div>
        <div class="n"><?= number_format($stats['avg'], 1) ?></div>
        <div class="l">Average balance</div>
      </div>
      <div class="i"><i class="bi bi-bar-chart"></i></div>
    </div>
  </div>
  <div class="col">
    <div class="admin-card stat-card" style="--c:#f79009">
      <div>
        <div class="n"><?= number_format($stats['empty']) ?></div>
        <div class="l">Empty wallets · <?= number_format($stats['empty_rate'], 1) ?>%</div>
        <div class="meter"><span style="width:<?= min(100, max(0, $stats['empty_rate'])) ?>%"></span></div>
      </div>
      <div class="i"><i class="bi bi-wallet"></i></div>
    </div>
  </div>
</div>

<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Name, email or phone" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Role</label>
      <select name="role" class="form-select form-select-sm">
        <option value="">All Roles</option>
        <?php foreach (WalletAdmin::ROLES as $r): ?>
          <option value="<?= e($r) ?>" <?= $filters['role'] === $r ? 'selected' : '' ?>><?= e($label($r)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Balance</label>
      <select name="balance" class="form-select form-select-sm">
        <option value="">Any</option>
        <option value="positive" <?= $filters['balance'] === 'positive' ? 'selected' : '' ?>>Has points</option>
        <option value="zero" <?= $filters['balance'] === 'zero' ? 'selected' : '' ?>>Empty</option>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Sort</label>
      <select name="sort" class="form-select form-select-sm">
        <option value="recent" <?= $filters['sort'] !== 'balance' ? 'selected' : '' ?>>Recent activity</option>
        <option value="balance" <?= $filters['sort'] === 'balance' ? 'selected' : '' ?>>Highest balance</option>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Start date</label>
      <input type="date" name="from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">End date</label>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button class="btn btn-ex-green btn-sm flex-fill" type="submit"><i class="bi bi-search"></i> Filter</button>
      <a href="wallets.php" class="btn btn-light btn-sm flex-fill">Reset</a>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr>
          <th>User</th>
          <th>Role</th>
          <th>Balance</th>
          <th>Earned</th>
          <th>Spent</th>
          <th>Last activity</th>
          <th style="width:110px;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($wallets as $w): ?>
          <?php
          $uid = (int)$w['user_id'];
          $isSelf = $uid === $myId;
          $inTrash = !empty($w['deleted_at']);
          $sv = $statusVariant($w['status']);
          ?>
          <tr>
            <td>
              <div class="fw-semibold small">
                <?= e($w['full_name']) ?>
                <?php if ($w['is_demo']): ?><span class="badge bg-secondary-subtle text-secondary ms-1">Demo</span><?php endif; ?>
                <?php if ($isSelf): ?><span class="badge bg-primary-subtle text-primary ms-1">You</span><?php endif; ?>
                <?php if ($inTrash): ?><span class="badge bg-dark-subtle text-dark ms-1">In trash</span><?php endif; ?>
              </div>
              <div class="text-ex-muted small"><?= e($w['email']) ?></div>
            </td>
            <td class="small"><?= e($label($w['role'])) ?> <span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?> ms-1"><?= e($label($w['status'])) ?></span></td>
            <td class="fw-bold"><?= number_format((int)$w['balance']) ?> <span class="text-ex-muted fw-normal small">pts</span></td>
            <td class="small text-success">+<?= number_format((int)$w['earned']) ?></td>
            <td class="small text-danger">−<?= number_format((int)$w['spent']) ?></td>
            <td class="small"><?= e($fmtD($w['last_tx'] ?: $w['updated_at'])) ?></td>
            <td>
              <button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= $uid ?>" title="View"><i class="bi bi-eye"></i></button>
              <?php if (!$isSelf && !$inTrash): ?>
                <button type="button" class="btn btn-outline-primary btn-sm js-adjust" data-id="<?= $uid ?>" title="Adjust points"><i class="bi bi-plus-slash-minus"></i></button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($wallets)): ?>
          <tr>
            <td colspan="7" class="text-center text-ex-muted py-4">No wallets found.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
    <?= admin_pagination($page, $total, $perPage, 'wallets') ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Wallet details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewBody">
        <div class="text-center text-ex-muted py-4">
          <div class="spinner-border spinner-border-sm"></div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0" id="viewFooter"></div>
    </div>
  </div>
</div>

<!-- ================= ADJUST MODAL ================= -->
<div class="modal fade" id="adjustModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content ux" id="adjustForm" novalidate>
      <?= Security::csrfField() ?>
      <input type="hidden" name="id" id="adjId">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Adjust points</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="bg-light rounded-3 p-2 px-3 mb-3 small" id="adjSummary"></div>
        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label small mb-1" for="adjDir">Action</label>
            <select class="form-select form-select-sm" name="direction" id="adjDir">
              <option value="add">Add points</option>
              <option value="remove">Remove points</option>
            </select>
            <div class="invalid-feedback"></div>
          </div>
          <div class="col-6">
            <label class="form-label small mb-1" for="adjPts">Points</label>
            <input type="number" class="form-control form-control-sm" name="points" id="adjPts" min="1" max="<?= WalletAdmin::MAX_ADJUST ?>" step="1" required>
            <div class="invalid-feedback"></div>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label small mb-1" for="adjReason">Reason</label>
          <textarea class="form-control form-control-sm" name="reason" id="adjReason" rows="2" maxlength="<?= WalletAdmin::MAX_REASON ?>" placeholder="Shown in the user's history and the audit log" required></textarea>
          <div class="invalid-feedback"></div>
        </div>
        <div class="small fw-semibold" id="adjPreview"></div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-ex-green btn-sm" id="adjSave"><i class="bi bi-check2"></i> Apply adjustment</button>
      </div>
    </form>
  </div>
</div>

<script>
  window.__flash = <?= json_encode(['notice' => null, 'error' => null]) ?>;

  document.addEventListener('DOMContentLoaded', function() {
    const $ = (s, r = document) => r.querySelector(s);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    } [c]));
    const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
    const ENDPOINT = 'wallets-ajax.php';
    const nf = n => Number(n).toLocaleString();

    /* ---------- Toasts ---------- */
    const icons = {
      success: 'bi-check-circle-fill',
      error: 'bi-x-circle-fill',
      info: 'bi-info-circle-fill'
    };

    function toast(message, type = 'success') {
      const el = document.createElement('div');
      el.className = 'ux-toast ' + type;
      el.innerHTML = '<span class="ico"><i class="bi ' + icons[type] + '"></i></span>' +
        '<div class="msg">' + esc(message) + '</div>' +
        '<button class="x" aria-label="Close">&times;</button><span class="bar"></span>';
      const close = () => {
        el.classList.add('out');
        setTimeout(() => el.remove(), 250);
      };
      el.querySelector('.x').onclick = close;
      $('#uxToasts').appendChild(el);
      setTimeout(close, 4000);
    }

    /* ---------- Helpers ---------- */
    async function loadWallet(id) {
      const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {
        headers: {
          'Accept': 'application/json'
        }
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load wallet.');
      return json.wallet;
    }
    const statusV = s => ({
      active: 'success',
      suspended: 'danger',
      pending: 'warning'
    } [s] || 'secondary');

    /* ---------- View modal ---------- */
    function renderView(w) {
      const rows = w.transactions.length ?
        w.transactions.map(t =>
          '<div class="tx-row"><div class="min-w-0"><div class="small fw-semibold">' + esc(t.type_label) +
          (t.is_admin ? ' <i class="bi bi-person-gear text-ex-muted" title="Made by an admin"></i>' : '') + '</div>' +
          '<div class="text-ex-muted small">' + esc(t.description || '—') + '</div>' +
          '<div class="text-ex-muted small">' + esc(t.created_at) + '</div></div>' +
          '<div class="text-end"><div class="tx-pts ' + (t.positive ? 'pos' : 'neg') + '">' + esc(t.points_label) + '</div>' +
          '<div class="text-ex-muted small">bal ' + esc(t.balance_after) + '</div></div></div>').join('') :
        '<div class="text-center text-ex-muted small py-4">No transactions yet.</div>';

      $('#viewBody').innerHTML =
        '<div class="d-flex justify-content-between align-items-start gap-3 mb-3">' +
        '<div><div class="fw-bold">' + esc(w.full_name) +
        (w.is_demo ? ' <span class="badge bg-secondary-subtle text-secondary">Demo</span>' : '') +
        (w.is_self ? ' <span class="badge bg-primary-subtle text-primary">You</span>' : '') +
        (w.in_trash ? ' <span class="badge bg-dark-subtle text-dark">In trash</span>' : '') + '</div>' +
        '<div class="small text-ex-muted">' + esc(w.email) + '</div>' +
        '<div class="small text-ex-muted">' + esc(w.role_label) + ' · <span class="badge bg-' + statusV(w.status) + '-subtle text-' + statusV(w.status) + '">' + esc(w.status_label) + '</span></div></div>' +
        '<div class="wv-balance text-end"><div class="l">Balance</div><div class="n">' + esc(w.balance_label) + '</div></div></div>' +
        '<dl class="wv-mini d-flex gap-4 mb-3">' +
        '<div><dt>Earned</dt><dd class="text-success">+' + esc(w.earned) + '</dd></div>' +
        '<div><dt>Spent</dt><dd class="text-danger">−' + esc(w.spent) + '</dd></div>' +
        '<div><dt>Last activity</dt><dd>' + esc(w.last_tx || '—') + '</dd></div></dl>' +
        '<div class="small fw-semibold mb-2">Recent transactions</div>' +
        '<div class="tx-list">' + rows + '</div>';

      $('#viewFooter').innerHTML = w.can_adjust ?
        '<button type="button" class="btn btn-outline-primary btn-sm" id="viewToAdjust" data-id="' + w.id + '"><i class="bi bi-plus-slash-minus"></i> Adjust points</button>' +
        '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>' :
        '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>';
    }

    async function openView(id) {
      $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
      $('#viewFooter').innerHTML = '';
      modal('viewModal').show();
      try {
        renderView(await loadWallet(id));
      } catch (err) {
        modal('viewModal').hide();
        toast(err.message, 'error');
      }
    }

    /* ---------- Adjust modal ---------- */
    const form = document.getElementById('adjustForm');
    let currentBalance = 0;
    const clearErrors = () => {
      form.querySelectorAll('.is-invalid').forEach(i => i.classList.remove('is-invalid'));
      form.querySelectorAll('.invalid-feedback').forEach(i => i.textContent = '');
    };
    const showErrors = errs => Object.entries(errs || {}).forEach(([name, msg]) => {
      const input = form.elements[name];
      if (!input) return;
      input.classList.add('is-invalid');
      const fb = input.parentElement.querySelector('.invalid-feedback');
      if (fb) fb.textContent = msg;
    });

    function updatePreview() {
      const pts = parseInt(form.elements.points.value, 10);
      const el = $('#adjPreview');
      if (!pts || pts < 1) {
        el.textContent = '';
        return;
      }
      const next = currentBalance + (form.elements.direction.value === 'add' ? pts : -pts);
      if (next < 0) {
        el.className = 'small fw-semibold text-danger';
        el.textContent = 'Not enough points: balance is only ' + nf(currentBalance) + '.';
      } else {
        el.className = 'small fw-semibold text-success';
        el.textContent = 'New balance: ' + nf(next) + ' points';
      }
    }
    form.elements.points.addEventListener('input', updatePreview);
    form.elements.direction.addEventListener('change', updatePreview);

    async function openAdjust(id) {
      try {
        const w = await loadWallet(id);
        if (!w.can_adjust) {
          toast('This wallet cannot be adjusted.', 'error');
          return;
        }
        clearErrors();
        form.reset();
        currentBalance = w.balance;
        form.elements.id.value = w.id;
        $('#adjSummary').innerHTML = '<strong>' + esc(w.full_name) + '</strong><br><span class="text-ex-muted">' +
          esc(w.email) + ' · current balance ' + esc(w.balance_label) + ' pts</span>';
        $('#adjPreview').textContent = '';
        modal('adjustModal').show();
      } catch (err) {
        toast(err.message, 'error');
      }
    }

    form.addEventListener('submit', async function(e) {
      e.preventDefault();
      clearErrors();
      const btn = $('#adjSave');
      const original = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Applying…';
      try {
        const res = await fetch(ENDPOINT, {
          method: 'POST',
          body: new FormData(form),
          headers: {
            'Accept': 'application/json'
          }
        });
        const json = await res.json().catch(() => ({}));
        if (json.ok) {
          modal('adjustModal').hide();
          toast(json.message, 'success');
          setTimeout(() => location.reload(), 900);
          return;
        }
        showErrors(json.errors);
        toast(json.message || 'Could not apply the adjustment.', 'error');
      } catch (err) {
        toast('Network error. Please try again.', 'error');
      }
      btn.disabled = false;
      btn.innerHTML = original;
    });

    /* ---------- Wiring ---------- */
    document.addEventListener('click', function(e) {
      const v = e.target.closest('.js-view');
      if (v) return openView(v.dataset.id);
      const ad = e.target.closest('.js-adjust');
      if (ad) return openAdjust(ad.dataset.id);
      const toAdj = e.target.closest('#viewToAdjust');
      if (toAdj) {
        const id = toAdj.dataset.id;
        const vm = document.getElementById('viewModal');
        vm.addEventListener('hidden.bs.modal', () => openAdjust(id), {
          once: true
        });
        modal('viewModal').hide();
      }
    });
  });
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>