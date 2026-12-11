<?php
/**
 * includes/buyer-styles.php
 * Brand styling shared by every buyer page. Include once, right after admin-header.php:
 *   include __DIR__ . '/includes/buyer-styles.php';
 *
 * Brand colors (sampled from the Estate Xchange logo + sidebar):
 *   navy #0a2646 · logo blue #0d4276 · green #12805c · teal #00b390 · mint #4fd1a1
 */
?>
<style>
:root {
  --bx-navy: #0a2646;
  --bx-blue: #0d4276;
  --bx-green: #12805c;
  --bx-green-dark: #0e6a4c;
  --bx-teal: #00b390;
  --bx-mint: #4fd1a1;
  --bx-gold: #f2b134;
  --bx-danger: #c0392b;
  --bx-border: rgba(10, 38, 70, .12);
}

/* ---------- Buttons ---------- */
.bx-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
  padding: .6rem 1.1rem; border: 1px solid transparent; border-radius: 10px;
  font-size: .9rem; font-weight: 600; line-height: 1.2; text-decoration: none; white-space: nowrap;
  cursor: pointer; transition: background-color .15s, color .15s, border-color .15s, box-shadow .15s, transform .15s;
}
.bx-btn:hover { transform: translateY(-1px); text-decoration: none; }
.bx-btn:active { transform: translateY(0); }
.bx-btn:focus-visible { outline: 3px solid rgba(18, 128, 92, .35); outline-offset: 2px; }
.bx-btn:disabled, .bx-btn.disabled { opacity: .6; pointer-events: none; }
.bx-btn-sm { padding: .42rem .8rem; font-size: .8rem; border-radius: 8px; gap: .35rem; }

.bx-btn-primary { background: var(--bx-green); color: #fff; box-shadow: 0 3px 8px rgba(18, 128, 92, .28); }
.bx-btn-primary:hover { background: var(--bx-green-dark); color: #fff; box-shadow: 0 6px 14px rgba(18, 128, 92, .32); }

.bx-btn-navy { background: var(--bx-navy); color: #fff; box-shadow: 0 3px 8px rgba(10, 38, 70, .25); }
.bx-btn-navy:hover { background: var(--bx-blue); color: #fff; }

.bx-btn-outline { background: #fff; color: var(--bx-navy); border-color: var(--bx-border); }
.bx-btn-outline:hover { background: var(--bx-navy); color: #fff; border-color: var(--bx-navy); }

.bx-btn-soft { background: rgba(10, 38, 70, .07); color: var(--bx-navy); }
.bx-btn-soft:hover { background: rgba(10, 38, 70, .14); color: var(--bx-navy); }

.bx-btn-soft-green { background: rgba(18, 128, 92, .1); color: var(--bx-green); }
.bx-btn-soft-green:hover { background: var(--bx-green); color: #fff; }

.bx-btn-soft-danger { background: rgba(192, 57, 43, .09); color: var(--bx-danger); }
.bx-btn-soft-danger:hover { background: var(--bx-danger); color: #fff; }

.bx-btn-danger { background: var(--bx-danger); color: #fff; box-shadow: 0 3px 8px rgba(192, 57, 43, .28); }
.bx-btn-danger:hover { background: #a93226; color: #fff; }

.bx-btn-ghost { background: #eef2f6; color: var(--bx-navy); }
.bx-btn-ghost:hover { background: #e1e8ef; color: var(--bx-navy); }

/* ---------- Badges (remap Bootstrap defaults to brand) ---------- */
.badge { font-weight: 600; letter-spacing: .01em; border-radius: 999px; padding: .4em .75em; }
.badge.bg-primary   { background-color: var(--bx-blue) !important; }
.badge.bg-success   { background-color: var(--bx-green) !important; }
.badge.bg-info      { background-color: rgba(0, 179, 144, .16) !important; color: #00755f !important; }
.badge.bg-warning   { background-color: rgba(242, 177, 52, .22) !important; color: #8a5a00 !important; }
.badge.bg-secondary { background-color: #e6ebf0 !important; color: #4b5b6b !important; }
.badge.bg-danger    { background-color: rgba(192, 57, 43, .12) !important; color: var(--bx-danger) !important; }

/* ---------- Tab pills ---------- */
.nav-pills .nav-link { color: var(--bx-navy); font-weight: 600; border-radius: 999px; padding: .5rem 1rem; }
.nav-pills .nav-link:hover { background: rgba(10, 38, 70, .06); }
.nav-pills .nav-link.active { background: var(--bx-green); color: #fff; box-shadow: 0 3px 8px rgba(18, 128, 92, .28); }
.nav-pills .nav-link.active .badge { background-color: rgba(255, 255, 255, .25) !important; color: #fff !important; }

/* ---------- Stat + empty-state icon bubbles ---------- */
.bx-icon { width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 1.25rem; }
.bx-icon-green { background: rgba(18, 128, 92, .12); color: var(--bx-green); }
.bx-icon-teal  { background: rgba(0, 179, 144, .13); color: var(--bx-teal); }
.bx-icon-navy  { background: rgba(10, 38, 70, .09);  color: var(--bx-navy); }
.bx-icon-gold  { background: rgba(242, 177, 52, .18); color: #b57a00; }
.bx-empty-icon { width: 64px; height: 64px; border-radius: 50%; background: rgba(18, 128, 92, .08); color: var(--bx-green); display: inline-flex; align-items: center; justify-content: center; font-size: 1.6rem; }

/* ---------- Stat card hover ---------- */
a.bx-stat { display: block; text-decoration: none; color: inherit; }
a.bx-stat .card-ex { transition: transform .15s, box-shadow .15s; }
a.bx-stat:hover .card-ex { transform: translateY(-2px); box-shadow: 0 10px 22px rgba(10, 38, 70, .1); }

/* ---------- Card headings + lists ---------- */
.bx-card-title { color: var(--bx-navy); }
.bx-link { color: var(--bx-green); font-weight: 600; text-decoration: none; }
.bx-link:hover { color: var(--bx-green-dark); text-decoration: underline; }
.list-group-item { background: transparent; }

/* ---------- Table ---------- */
.bx-table thead th { color: #5b6b7b; font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; font-weight: 700; border-bottom-color: var(--bx-border); }
.bx-table tbody tr:hover { background: rgba(18, 128, 92, .04); }

/* ---------- Modals + toasts ---------- */
.modal-content { border: 0; border-radius: 16px; box-shadow: 0 20px 50px rgba(10, 38, 70, .25); }
.modal-header, .modal-footer { border-color: var(--bx-border); }
.modal-title { color: var(--bx-navy); }
.form-control:focus { border-color: var(--bx-green); box-shadow: 0 0 0 .2rem rgba(18, 128, 92, .18); }
.bx-toast-ok  { background: var(--bx-green); color: #fff; }
.bx-toast-err { background: var(--bx-danger); color: #fff; }
.toast { border-radius: 12px; box-shadow: 0 10px 28px rgba(10, 38, 70, .25); }
</style>
<style>
/* ---------- Property cards (favorites and future listing-style pages) ---------- */
.bx-prop-card { padding: 0 !important; overflow: hidden; display: flex; flex-direction: column; transition: transform .15s, box-shadow .15s; }
.bx-prop-card:hover { transform: translateY(-3px); box-shadow: 0 12px 26px rgba(10, 38, 70, .12); }
.bx-prop-img { position: relative; aspect-ratio: 16 / 10; background: linear-gradient(135deg, rgba(10, 38, 70, .08), rgba(18, 128, 92, .12)); overflow: hidden; }
.bx-prop-img .bx-prop-ph { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 2.2rem; color: rgba(10, 38, 70, .25); }
.bx-prop-img img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.bx-prop-card.is-gone .bx-prop-img img { filter: grayscale(1); opacity: .65; }
.bx-prop-tag { position: absolute; top: .75rem; left: .75rem; background: var(--bx-navy); color: #fff; font-size: .72rem; font-weight: 700; letter-spacing: .03em; padding: .3rem .65rem; border-radius: 999px; }
.bx-prop-gone { position: absolute; left: 0; right: 0; bottom: 0; background: rgba(10, 38, 70, .82); color: #fff; font-size: .78rem; font-weight: 600; text-align: center; padding: .4rem; }
.bx-fav-btn { position: absolute; top: .6rem; right: .6rem; width: 36px; height: 36px; border-radius: 50%; border: 0; background: #fff; color: var(--bx-danger); display: flex; align-items: center; justify-content: center; box-shadow: 0 3px 10px rgba(10, 38, 70, .2); cursor: pointer; transition: transform .15s, background-color .15s, color .15s; }
.bx-fav-btn:hover { transform: scale(1.08); background: var(--bx-danger); color: #fff; }
.bx-price { color: var(--bx-green); font-weight: 800; font-size: 1.15rem; }
.bx-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.bx-specs { display: flex; flex-wrap: wrap; gap: .9rem; font-size: .82rem; color: #5b6b7b; }
.bx-specs i { color: var(--bx-green); margin-right: .25rem; }

/* ---------- Pagination ---------- */
.pagination .page-link { color: var(--bx-navy); border-color: var(--bx-border); font-weight: 600; border-radius: 8px; margin: 0 .15rem; }
.pagination .page-link:hover { background: rgba(18, 128, 92, .08); color: var(--bx-green); }
.pagination .page-item.active .page-link { background: var(--bx-green); border-color: var(--bx-green); color: #fff; }
.pagination .page-item.disabled .page-link { color: #9aa7b4; }

/* ---------- Filter bar ---------- */
.bx-filter .form-control, .bx-filter .form-select { border-radius: 10px; border-color: var(--bx-border); }
.bx-filter .form-select:focus { border-color: var(--bx-green); box-shadow: 0 0 0 .2rem rgba(18, 128, 92, .18); }
</style>
<style>
/* ---------- Enquiry rows + progress steps ---------- */
.bx-enq { transition: box-shadow .15s, transform .15s; }
.bx-enq:hover { box-shadow: 0 10px 22px rgba(10, 38, 70, .1); transform: translateY(-1px); }
.bx-enq-thumb { position: relative; width: 92px; height: 92px; flex-shrink: 0; border-radius: 14px; overflow: hidden; background: linear-gradient(135deg, rgba(10, 38, 70, .08), rgba(18, 128, 92, .12)); }
.bx-enq-thumb .bx-prop-ph { font-size: 1.6rem; }
.bx-enq-thumb img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
.bx-enq-msg { border-left: 3px solid rgba(18, 128, 92, .35); padding-left: .75rem; color: #4b5b6b; font-size: .9rem; }
.bx-steps { display: flex; gap: .25rem; }
.bx-step { flex: 1; text-align: center; font-size: .7rem; color: #8896a5; }
.bx-step .dot { width: 28px; height: 28px; border-radius: 50%; margin: 0 auto .35rem; background: #e6ebf0; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .75rem; }
.bx-step.done .dot { background: var(--bx-green); color: #fff; }
.bx-step.current .dot { background: var(--bx-navy); color: #fff; box-shadow: 0 0 0 4px rgba(10, 38, 70, .12); }
.bx-step.done, .bx-step.current { color: var(--bx-navy); font-weight: 600; }
</style>
<style>
/* ---------- Notifications + icon buttons ---------- */
.bx-icon-red { background: rgba(192, 57, 43, .1); color: var(--bx-danger); }
.bx-btn-icon { width: 34px; height: 34px; padding: 0; border-radius: 8px; }
.bx-notif { position: relative; border-bottom: 1px solid var(--bx-border); transition: background-color .15s; }
.bx-notif:last-child { border-bottom: 0; }
.bx-notif:hover { background: rgba(18, 128, 92, .04); }
.bx-notif.is-unread { background: rgba(18, 128, 92, .07); }
.bx-notif.is-unread::before { content: ""; position: absolute; left: 0; top: 14px; bottom: 14px; width: 3px; border-radius: 0 3px 3px 0; background: var(--bx-green); }
.bx-notif .bx-icon { width: 42px; height: 42px; font-size: 1.05rem; }
.bx-group-label { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #7a8896; padding: .9rem 1rem .4rem; }
</style>