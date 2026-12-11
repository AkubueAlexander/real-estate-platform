<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/models/RevenueAdmin.php';
require_once __DIR__ . '/includes/admin-pagination.php';

Auth::requireRole(['admin', 'super_admin']);

$pageTitle = 'Revenue';
$adminActive = 'revenue.php';

$validDate = static fn(string $d): string =>
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';
$oneOf = static fn(string $v, array $allowed): string => isset($allowed[$v]) ? $v : '';

$filters = [
    'keyword'   => trim((string)($_GET['q'] ?? '')),
    'source'    => $oneOf((string)($_GET['source'] ?? ''), RevenueAdmin::SOURCES),
    'plan'      => $oneOf((string)($_GET['plan'] ?? ''), RevenueAdmin::PLANS),
    'status'    => $oneOf((string)($_GET['status'] ?? ''), RevenueAdmin::STATUSES),
    'date_from' => $validDate((string)($_GET['from'] ?? '')),
    'date_to'   => $validDate((string)($_GET['to'] ?? '')),
];
if ($filters['date_from'] !== '' && $filters['date_to'] !== '' && $filters['date_from'] > $filters['date_to']) {
    [$filters['date_from'], $filters['date_to']] = [$filters['date_to'], $filters['date_from']];
}

$perPage = 20;
$total   = RevenueAdmin::adminCount($filters);
$pages   = max(1, (int)ceil($total / $perPage));
$page    = min($pages, max(1, (int)($_GET['page'] ?? 1)));   // clamp: count first, then page
$rows    = RevenueAdmin::adminList($filters, $page, $perPage);
$stats   = RevenueAdmin::stats($filters);
$counts  = RevenueAdmin::statusCounts($filters);

$money = static fn(float $n): string => '₦' . number_format($n, $n == floor($n) ? 0 : 2);
$amt   = static fn(string $text): string => '<span class="amt">' . e($text) . '</span>';

$statusVariant = static fn(string $s): string => match ($s) {
    'paid' => 'success',
    'pending' => 'warning',
    'failed' => 'danger',
    default => 'secondary',
};
$sourceMeta = [
    'subscription' => ['bi-award',     'primary'],
    'home_ads'     => ['bi-house-door', 'info'],
    'listing_ads'  => ['bi-megaphone',  'warning'],
];

// Links keep every other filter, including the dates.
$keep = array_filter([
    'q'      => $filters['keyword'],
    'source' => $filters['source'],
    'plan'   => $filters['plan'],
    'from'   => $filters['date_from'],
    'to'     => $filters['date_to'],
], static fn($v) => $v !== '');
$chipUrl = static function (string $status) use ($keep): string {
    $q = $keep;
    if ($status !== '') {
        $q['status'] = $status;
    }
    return 'revenue.php' . ($q ? '?' . http_build_query($q) : '');
};
$exportQ = $keep;
if ($filters['status'] !== '') {
    $exportQ['status'] = $filters['status'];
}
$exportUrl = 'revenue-export.php' . ($exportQ ? '?' . http_build_query($exportQ) : '');

$rateText = rtrim(rtrim(number_format($stats['success_rate'], 1), '0'), '.');

// [label, amount, icon, colour]
$cards = [
    ['Total revenue',     $stats['revenue'],      'bi-cash-coin',  '#12b76a'],
    ['Subscriptions',     $stats['subscription'], 'bi-award',      '#7a5af8'],
    ['Home page ads',     $stats['home_ads'],     'bi-house-door', '#2e90fa'],
    ['Listing page ads',  $stats['listing_ads'],  'bi-megaphone',  '#f79009'],
    ['Regular plan',      $stats['regular'],      'bi-star',       '#0f766e'],
    ['Standard plan',     $stats['standard'],     'bi-stars',      '#d444f1'],
];

include __DIR__ . '/includes/admin-header.php';
?>
<script>try{if(localStorage.payAmountsHidden==='1')document.documentElement.classList.add('amts-hidden');}catch(e){}</script>

<style>
  .stat-card{padding:.9rem 1rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem}
  .stat-card .n{font-size:1.45rem;font-weight:800;line-height:1.1;color:#1d2939}
  .stat-card .l{font-size:.75rem;color:#667085;margin-top:.15rem}
  .stat-card .i{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;font-size:1.15rem;color:var(--c);background:color-mix(in srgb,var(--c) 13%,#fff);flex:none}
  .stat-card .meter{height:5px;border-radius:3px;background:#eaecf0;margin-top:.45rem;overflow:hidden;width:110px;max-width:100%}
  .stat-card .meter>span{display:block;height:100%;background:var(--c)}

  .amts-hidden .amt{filter:blur(8px);user-select:none;pointer-events:none}

  .pipe{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem}
  .pipe a{display:inline-flex;align-items:center;gap:.45rem;padding:.35rem .8rem;border-radius:99px;background:#fff;border:1px solid #eaecf0;color:#475467;font-size:.8rem;text-decoration:none;transition:.15s}
  .pipe a:hover{border-color:#12b76a;color:#12b76a}
  .pipe a.on{background:#12b76a;border-color:#12b76a;color:#fff}
  .pipe a .c{font-weight:700;font-size:.72rem;background:rgba(16,24,40,.07);border-radius:99px;padding:.05rem .45rem}
  .pipe a.on .c{background:rgba(255,255,255,.25)}
  .mono{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.78rem}
</style>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold text-ex-navy mb-1">Revenue</h1>
    <p class="text-ex-muted small mb-0">Subscriptions, home page ads and listing page ads. <?= number_format($total) ?> found.</p>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-outline-secondary btn-sm" id="amtToggle" title="Show or hide amounts"><i class="bi bi-eye-slash"></i> <span>Hide amounts</span></button>
    <a href="<?= e($exportUrl) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> Export CSV</a>
  </div>
</div>

<div id="uxToasts" aria-live="polite"></div>

<!-- ================= STATS ================= -->
<div class="row row-cols-2 row-cols-md-4 g-3 mb-3" id="statsRow">
  <?php foreach ($cards as [$lbl, $val, $ico, $clr]): ?>
    <div class="col"><div class="admin-card stat-card" style="--c:<?= e($clr) ?>">
      <div><div class="n"><?= $amt($money((float)$val)) ?></div><div class="l"><?= e($lbl) ?></div></div>
      <div class="i"><i class="bi <?= e($ico) ?>"></i></div></div></div>
  <?php endforeach; ?>

  <div class="col"><div class="admin-card stat-card" style="--c:#06aed4">
    <div><div class="n"><?= $amt($money((float)$stats['average'])) ?></div><div class="l">Avg. payment</div></div>
    <div class="i"><i class="bi bi-graph-up"></i></div></div></div>

  <div class="col"><div class="admin-card stat-card" style="--c:#12b76a">
    <div><div class="n"><?= e($rateText) ?>%</div><div class="l">Success rate</div>
      <div class="meter"><span style="width:<?= (float)$stats['success_rate'] ?>%"></span></div></div>
    <div class="i"><i class="bi bi-percent"></i></div></div></div>
</div>

<!-- ================= STATUS CHIPS ================= -->
<div class="pipe">
  <a href="<?= e($chipUrl('')) ?>" class="<?= $filters['status'] === '' ? 'on' : '' ?>">All <span class="c"><?= number_format($counts['all']) ?></span></a>
  <?php foreach (RevenueAdmin::STATUSES as $key => $lbl): ?>
    <a href="<?= e($chipUrl($key)) ?>" class="<?= $filters['status'] === $key ? 'on' : '' ?>"><?= e($lbl) ?> <span class="c"><?= number_format($counts[$key]) ?></span></a>
  <?php endforeach; ?>
</div>

<!-- ================= FILTERS ================= -->
<div class="admin-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get" id="filterForm">
    <div class="col-12 col-lg-3">
      <label class="form-label small mb-1">Search</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Reference, user or email" value="<?= e($filters['keyword']) ?>">
    </div>
    <div class="col-6 col-lg-3">
      <label class="form-label small mb-1">Source</label>
      <select name="source" id="fSource" class="form-select form-select-sm js-auto">
        <option value="">All sources</option>
        <?php foreach (RevenueAdmin::SOURCES as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $filters['source'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-lg-3">
      <label class="form-label small mb-1">Plan</label>
      <select name="plan" id="fPlan" class="form-select form-select-sm js-auto">
        <option value="">All plans</option>
        <?php foreach (RevenueAdmin::PLANS as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $filters['plan'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-lg-3">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm js-auto">
        <option value="">All</option>
        <?php foreach (RevenueAdmin::STATUSES as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-lg-3">
      <label class="form-label small mb-1" for="fFrom">Start date</label>
      <input type="date" name="from" id="fFrom" class="form-control form-control-sm js-auto" value="<?= e($filters['date_from']) ?>">
    </div>
    <div class="col-6 col-lg-3">
      <label class="form-label small mb-1" for="fTo">End date</label>
      <input type="date" name="to" id="fTo" class="form-control form-control-sm js-auto" value="<?= e($filters['date_to']) ?>">
    </div>
    <div class="col-12 col-lg-3 ms-lg-auto">
      <div class="d-flex gap-2">
        <button class="btn btn-ex-green btn-sm flex-fill" type="submit"><i class="bi bi-search"></i> Filter</button>
        <a href="revenue.php" class="btn btn-light btn-sm flex-fill">Reset</a>
      </div>
    </div>
  </form>
</div>

<!-- ================= TABLE ================= -->
<div class="admin-card p-3">
  <div class="table-responsive">
    <table class="table admin-table mb-2">
      <thead>
        <tr><th>Reference</th><th>User</th><th>Source</th><th>Plan / Detail</th><th>Amount</th><th>Status</th><th>Date</th></tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <?php
          $sv = $statusVariant((string)$r['status']);
          [$sIco, $sClr] = $sourceMeta[$r['source']] ?? ['bi-circle', 'secondary'];
          $cur = (string)$r['currency'];
          $amountText = $cur === 'NGN' ? $money((float)$r['amount']) : $cur . ' ' . number_format((float)$r['amount'], 2);
        ?>
        <tr>
          <td class="mono"><?= e($r['ref']) ?></td>
          <td>
            <div class="fw-semibold small"><?= e($r['user_name'] ?: 'Unknown') ?></div>
            <div class="text-ex-muted small"><?= e($r['user_email'] ?: '—') ?></div>
          </td>
          <td><span class="badge bg-<?= $sClr ?>-subtle text-<?= $sClr ?>"><i class="bi <?= $sIco ?>"></i> <?= e(RevenueAdmin::SOURCES[$r['source']] ?? $r['source']) ?></span></td>
          <td class="small"><?= e($r['detail'] ?: '—') ?></td>
          <td class="small fw-semibold"><?= $amt($amountText) ?></td>
          <td><span class="badge bg-<?= $sv ?>-subtle text-<?= $sv ?>"><?= e(RevenueAdmin::STATUSES[$r['status']] ?? $r['status']) ?></span></td>
          <td class="small"><?= e(date('M j, Y', strtotime((string)$r['dt']))) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
        <tr><td colspan="7" class="text-center text-ex-muted py-4">No revenue found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= admin_pagination($page, $total, $perPage, 'records') ?>
 
  </div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const $ = (s, r = document) => r.querySelector(s);

  /* ---------- Amount privacy toggle ---------- */
  const amtBtn = $('#amtToggle');
  const paintAmt = () => {
    const hidden = document.documentElement.classList.contains('amts-hidden');
    amtBtn.querySelector('i').className = 'bi ' + (hidden ? 'bi-eye' : 'bi-eye-slash');
    amtBtn.querySelector('span').textContent = hidden ? 'Show amounts' : 'Hide amounts';
  };
  amtBtn.addEventListener('click', () => {
    const hidden = document.documentElement.classList.toggle('amts-hidden');
    try { localStorage.payAmountsHidden = hidden ? '1' : '0'; } catch (e) {}
    paintAmt();
  });
  paintAmt();

  /* ---------- Filters: selects and dates apply immediately; plan only applies to subscriptions ---------- */
  const form = $('#filterForm'), src = $('#fSource'), plan = $('#fPlan');
  const syncPlan = () => {
    const off = src.value === 'home_ads' || src.value === 'listing_ads';
    plan.disabled = off;
    if (off) plan.value = '';
  };
  syncPlan();
  form.querySelectorAll('.js-auto').forEach(el => el.addEventListener('change', () => {
    syncPlan();
    form.submit();
  }));
});
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>