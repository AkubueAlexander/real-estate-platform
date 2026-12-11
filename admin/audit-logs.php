<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/AuditLogAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Audit Logs';
$adminActive = 'audit-logs.php';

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
$perPage = 25;
$total = AuditLogAdmin::adminCount($filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$rows = AuditLogAdmin::adminList($filters, $page, $perPage);
$stats = AuditLogAdmin::stats($filters);
$modules = AuditLogAdmin::modules();
$userChip = $filters['user'] > 0 ? AuditLogAdmin::userLabel($filters['user']) : null;
$recordChip = ($filters['record_type'] !== '' && $filters['record_id'] > 0)
    ? ucwords(str_replace('_', ' ', $filters['record_type'])) . ' #' . $filters['record_id']
    : null;

$label = static fn(string $v): string => ucwords(str_replace('_', ' ', $v));
$actionVariant = static fn(string $a): string => match (true) {
    (bool)preg_match('/delete|suspend|reject|fail|ban|remove|revoke/', $a) => 'danger',
    (bool)preg_match('/restore|activate|approve|verify|verified/', $a) => 'success',
    (bool)preg_match('/update|adjust|edit|change/', $a) => 'primary',
    (bool)preg_match('/create|send|add|export/', $a) => 'info',
    default => 'secondary',
};

parse_str((string)($_SERVER['QUERY_STRING'] ?? ''), $qs);
unset($qs['page']);
$exportUrl = 'audit-logs-export.php' . ($qs ? '?' . http_build_query($qs) : '');
$without = static function (array $qs, array $keys): string {
    foreach ($keys as $k) {
        unset($qs[$k]);
    }
    return 'audit-logs.php' . ($qs ? '?' . http_build_query($qs) : '');
};

include __DIR__ . '/includes/admin-header.php';
?>

<style>
  #uxToasts{position:fixed;top:1rem;right:1rem;z-index:2000;display:flex;flex-direction:column;gap:.6rem;width:min(360px,calc(100vw - 2rem))}
  .ux-toast{display:flex;align-items:flex-start;gap:.75rem;background:#fff;border-radius:14px;padding:.85rem 1rem;box-shadow:0 10px 30px rgba(16,24,40,.18);border-left:4px solid var(--c);position:relative;overflow:hidden;animation:uxIn .3s cubic-bezier(.2,.9,.3,1.2)}
  .ux-toast.out{animation:uxOut .25s forwards}
  .ux-toast .ico{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:color-mix(in srgb,var(--c) 14%,#fff);color:var(--c);flex:none;font-size:1.05rem}
  .ux-toast .msg{font-size:.875rem;line-height:1.35;color:#1d2939;padding-top:.3rem;flex:1}
  .ux-toast .x{border:0;background:none;color:#98a2b3;font-size:1.1rem;line-height:1;padding:0}
  .ux-toast .bar{position:absolute;left:0;bottom:0;height:3px;background:var(--c);width:100%;animation:uxBar 4s linear forwards}
  .ux-toast.success{--c:#12b76a}.ux-toast.error{--c:#f04438}.ux-toast.info{--c:#2e90fa}
  @keyframes uxIn{from{opacity:0;transform:translateX(30px) scale(.96)}to{opacity:1;transform:none}}
  @keyframes uxOut{to{opacity:0;transform:translateX(30px)}}
  @keyframes uxBar{to{width:0}}

  .modal-content.ux{border:0;border-radius:18px;box-shadow:0 24px 60px rgba(16,24,40,.25)}
  .uv-grid{display:grid;grid-template-columns:1fr 1fr;gap:.9rem 1rem}
  .uv-grid dt{font-size:.7rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;margin:0}
  .uv-grid dd{margin:0;font-size:.9rem;color:#1d2939;word-break:break-word}
  .diff{width:100%;font-size:.82rem;border:1px solid #eaecf0;border-radius:12px;border-collapse:separate;border-spacing:0;overflow:hidden}
  .diff th{background:#f9fafb;font-size:.68rem;text-transform:uppercase;letter-spacing:.04em;color:#98a2b3;padding:.45rem .7rem;text-align:left}
  .diff td{padding:.45rem .7rem;border-top:1px solid #f2f4f7;vertical-align:top;word-break:break-word}
  .diff tr.changed td.o{background:#fef3f2;color:#b42318}
  .diff tr.changed td.n{background:#ecfdf3;color:#027a48}
  .diff .k{font-weight:600;color:#344054;white-space:nowrap}
  .raw{background:#f9fafb;border:1px solid #eaecf0;border-radius:10px;padding:.6rem .8rem;font-size:.78rem;max-height:200px;overflow:auto;white-space:pre-wrap;margin:0}

  .stat-card{padding:.9rem 1rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem}
  .stat-card .n{font-size:1.45rem;font-weight:800;line-height:1.1;color:#1d2939}
  .stat-card .l{font-size:.75rem;color:#667085;margin-top:.15rem}
  .stat-card .i{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;font-size:1.15rem;color:var(--c);background:color-mix(in srgb,var(--c) 13%,#fff);flex:none}
  .stat-card .meter{height:5px;border-radius:3px;background:#eaecf0;margin-top:.45rem;overflow:hidden;width:110px;max-width:100%}
  .stat-card .meter>span{display:block;height:100%;background:var(--c)}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
  <h1 class="h4 fw-bold text-ex-navy mb-0">Audit Logs</h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e($exportUrl) ?>"><i class="bi bi-download"></i> Export CSV</a>
</div>
<p class="text-ex-muted small mb-4">
  A permanent record of admin actions. Entries can’t be edited or deleted. Passwords, tokens and secrets are masked.
  Export includes up to <?= number_format(AuditLogAdmin::EXPORT_LIMIT) ?> rows of the current filter. <?= number_format($total) ?> found.
</p>

<div id="uxToasts" aria-live="polite"></div>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-3" id="statsRow">
  <div class="col"><div class="admin-card stat-card" style="--c:#2e90fa">
    <div><div class="n"><?= number_format($stats['day']) ?></div><div class="l">Last 24 hours</div></div>
    <div class="i"><i class="bi bi-clock-history"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#7a5af8">
    <div><div class="n"><?= number_format($stats['actors']) ?></div><div class="l">Actors</div></div>
    <div class="i"><i class="bi bi-people"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#12b76a">
    <div><div class="n"><?= number_format($stats['modules']) ?></div><div class="l">Modules touched</div></div>
    <div class="i"><i class="bi bi-grid"></i></div></div></div>
  <div class="col"><div class="admin-card stat-card" style="--c:#f79009">
    <div><div class="n"><?= number_format($stats['system']) ?></div><div class="l">System entries</div></div>
    <div class="i"><i class="bi bi-cpu"></i></div></div></div>
</div>

<div class="admin-card p-3 mb-3">
  <?php if ($userChip || $recordChip): ?>
    <div class="mb-2 small d-flex flex-wrap gap-2 align-items-center">
      <?php if ($userChip): ?>
        <span class="badge bg-primary-subtle text-primary">Actor: <?= e($userChip) ?></span>
        <a href="<?= e($without($qs, ['user'])) ?>">Clear</a>
      <?php endif; ?>
      <?php if ($recordChip): ?>
        <span class="badge bg-primary-subtle text-primary">Record: <?= e($recordChip) ?></span>
        <a href="<?= e($without($qs, ['rt', 'rid'])) ?>">Clear</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <form class="row g-2 align-items-end" method="get">
    <?php if ($filters['user'] > 0): ?><input type="hidden" name="user" value="<?= (int)$filters['user'] ?>"><?php endif; ?>
    <?php if ($recordChip): ?>
      <input type="hidden" name="rt" value="<?= e($filters['record_type']) ?>">
      <input type="hidden" name="rid" value="<?= (int)$filters['record_id'] ?>">
    <?php endif; ?>
    <div class="col-md-3">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Action, actor, record or IP" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Module</label>
      <select name="module" class="form-select form-select-sm">
        <option value="">All Modules</option>
        <?php foreach ($modules as $m): ?>
          <option value="<?= e($m) ?>" <?= $filters['module'] === $m ? 'selected' : '' ?>><?= e($label($m)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Start date</label>
      <input type="date" name="from" class="form-control form-control-sm" value="<?= e($filters['from']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">End date</label>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= e($filters['to']) ?>">
    </div>
    <div class="col-md-3">
      <div class="d-flex gap-2">
        <button class="btn btn-ex-green btn-sm flex-fill" type="submit"><i class="bi bi-search"></i> Filter</button>
        <a href="audit-logs.php" class="btn btn-light btn-sm flex-fill">Reset</a>
      </div>
    </div>
  </form>
</div>

<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Time</th><th>Actor</th><th>Module</th><th>Action</th><th>Record</th><th>IP</th><th style="width:60px;">View</th></tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <?php $av = $actionVariant((string)$r['action']); ?>
        <tr>
          <td class="small"><?= e(date('M j, Y', strtotime($r['created_at']))) ?><div class="text-ex-muted"><?= e(date('g:i:s A', strtotime($r['created_at']))) ?></div></td>
          <td>
            <?php if ($r['user_id']): ?>
              <div class="fw-semibold small"><?= e($r['full_name'] ?? 'Deleted user') ?></div>
              <div class="text-ex-muted small"><?= e($r['email'] ?? '') ?></div>
            <?php else: ?>
              <span class="text-ex-muted small">System</span>
            <?php endif; ?>
          </td>
          <td class="small"><?= e($label($r['module'])) ?></td>
          <td><span class="badge bg-<?= $av ?>-subtle text-<?= $av ?>"><?= e($label($r['action'])) ?></span></td>
          <td class="small"><?= $r['record_type'] ? e($label($r['record_type'])) . ($r['record_id'] ? ' #' . (int)$r['record_id'] : '') : '—' ?></td>
          <td class="small text-ex-muted"><?= e($r['ip_address'] ?: '—') ?></td>
          <td><button type="button" class="btn btn-outline-secondary btn-sm js-view" data-id="<?= (int)$r['id'] ?>" title="View"><i class="bi bi-eye"></i></button></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
        <tr><td colspan="7" class="text-center text-ex-muted py-4">No log entries found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'entries') ?>
</div>

<!-- ================= VIEW MODAL ================= -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content ux">
      <div class="modal-header border-0 pb-0">
        <h2 class="h6 fw-bold mb-0">Log entry</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewBody">
        <div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>
      </div>
      <div class="modal-footer border-0 pt-0" id="viewFooter"></div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
  const ENDPOINT = 'audit-logs-ajax.php';
  const dash = v => v === null || v === undefined ? '<span class="text-ex-muted">—</span>' : esc(v);

  function toast(message, type = 'error') {
    const icons = {success: 'bi-check-circle-fill', error: 'bi-x-circle-fill', info: 'bi-info-circle-fill'};
    const el = document.createElement('div');
    el.className = 'ux-toast ' + type;
    el.innerHTML = '<span class="ico"><i class="bi ' + icons[type] + '"></i></span>'
      + '<div class="msg">' + esc(message) + '</div>'
      + '<button class="x" aria-label="Close">&times;</button><span class="bar"></span>';
    const close = () => { el.classList.add('out'); setTimeout(() => el.remove(), 250); };
    el.querySelector('.x').onclick = close;
    $('#uxToasts').appendChild(el);
    setTimeout(close, 4000);
  }

  function renderChanges(l) {
    if (l.rows.length) {
      return '<div class="small fw-semibold mb-2">Changes</div>'
        + '<table class="diff"><thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead><tbody>'
        + l.rows.map(r => '<tr class="' + (r.changed ? 'changed' : '') + '"><td class="k">' + esc(r.key)
          + '</td><td class="o">' + dash(r.old) + '</td><td class="n">' + dash(r.new) + '</td></tr>').join('')
        + '</tbody></table>';
    }
    if (l.raw && (l.raw.old || l.raw.new)) {
      return '<div class="small fw-semibold mb-2">Recorded data</div>'
        + (l.raw.old ? '<div class="text-ex-muted small mb-1">Before</div><pre class="raw mb-2">' + esc(l.raw.old) + '</pre>' : '')
        + (l.raw.new ? '<div class="text-ex-muted small mb-1">After</div><pre class="raw">' + esc(l.raw.new) + '</pre>' : '');
    }
    return '<div class="text-ex-muted small">No before/after data was recorded for this action.</div>';
  }

  async function openView(id) {
    $('#viewBody').innerHTML = '<div class="text-center text-ex-muted py-4"><div class="spinner-border spinner-border-sm"></div></div>';
    $('#viewFooter').innerHTML = '';
    modal('viewModal').show();
    try {
      const res = await fetch(ENDPOINT + '?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.message || 'Could not load log entry.');
      const l = json.log;
      $('#viewBody').innerHTML =
        '<dl class="uv-grid mb-4">'
        + '<div><dt>Action</dt><dd class="fw-semibold">' + esc(l.action_label) + '</dd></div>'
        + '<div><dt>Module</dt><dd>' + esc(l.module_label) + '</dd></div>'
        + '<div><dt>Actor</dt><dd>' + (l.actor ? esc(l.actor.name) + '<div class="text-ex-muted small">' + esc(l.actor.email) + (l.actor.role_label ? ' · ' + esc(l.actor.role_label) : '') + '</div>' : 'System') + '</dd></div>'
        + '<div><dt>Record</dt><dd>' + (l.record ? esc(l.record.label) : '—') + '</dd></div>'
        + '<div><dt>Time</dt><dd>' + esc(l.created_at) + '</dd></div>'
        + '<div><dt>IP address</dt><dd>' + esc(l.ip || '—') + '</dd></div></dl>'
        + renderChanges(l);

      let foot = '';
      if (l.actor) foot += '<a class="btn btn-outline-primary btn-sm" href="audit-logs.php?user=' + l.actor.id + '"><i class="bi bi-person"></i> All by this actor</a>';
      if (l.record && l.record.id) foot += '<a class="btn btn-outline-primary btn-sm" href="audit-logs.php?rt=' + encodeURIComponent(l.record.type) + '&rid=' + l.record.id + '"><i class="bi bi-clock-history"></i> History of this record</a>';
      $('#viewFooter').innerHTML = foot + '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>';
    } catch (err) { modal('viewModal').hide(); toast(err.message, 'error'); }
  }

  document.addEventListener('click', function (e) {
    const v = e.target.closest('.js-view');
    if (v) openView(v.dataset.id);
  });
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>