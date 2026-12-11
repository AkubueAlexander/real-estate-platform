</main>
  </div>
</div>

<?php $adminNav = (isset($adminNav) && is_array($adminNav)) ? $adminNav : []; ?>
<nav class="admin-bottom-nav d-lg-none">
  <?php foreach (array_slice($adminNav, 0, 4) as [$bnHref, $bnIcon, $bnLabel]): ?>
  <a href="<?= url($bnHref) ?>" class="<?= ($adminActive ?? '') === $bnHref ? 'active' : '' ?>"><i class="bi <?= e($bnIcon) ?>"></i><span><?= e($bnLabel) ?></span></a>
  <?php endforeach; ?>
  <?php if (count($adminNav) > 4): ?>
  <a href="#" class="admin-more-toggle" aria-label="More menu" aria-expanded="false"><i class="bi bi-three-dots"></i><span>More</span></a>
  <?php endif; ?>
</nav>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

  // 1. Make every table scroll horizontally on small screens,
  //    so older pages inherit this without editing their markup.
  document.querySelectorAll('.admin-content table').forEach(function (tbl) {
    if (tbl.closest('.table-responsive')) return;
    var wrap = document.createElement('div');
    wrap.className = 'table-responsive';
    tbl.parentNode.insertBefore(wrap, tbl);
    wrap.appendChild(tbl);
  });

  // 2. Off-canvas sidebar behaviour
  var shell = document.querySelector('.admin-shell');
  var sidebar = document.querySelector('.admin-sidebar');
  if (!shell || !sidebar) return;

  var toggles = document.querySelectorAll('.admin-hamburger, .admin-more-toggle');

  function isOpen() {
    return shell.classList.contains('admin-sidebar-open');
  }

  function setOpen(open) {
    shell.classList.toggle('admin-sidebar-open', open);
    document.body.style.overflow = open ? 'hidden' : '';
    toggles.forEach(function (t) { t.setAttribute('aria-expanded', open ? 'true' : 'false'); });
  }

  // Header hamburger + bottom-nav "More" both toggle the sidebar
  toggles.forEach(function (t) {
    t.addEventListener('click', function (e) {
      e.preventDefault();
      setOpen(!isOpen());
    });
  });

  // Click anywhere outside the sidebar (overlay, topbar, content) closes it
  document.addEventListener('click', function (e) {
    if (!isOpen()) return;
    if (e.target.closest('.admin-hamburger, .admin-more-toggle')) return; // handled above
    if (sidebar.contains(e.target)) {
      if (e.target.closest('a[href]')) setOpen(false); // tapping a nav link closes it
      return;
    }
    setOpen(false);
  });

  // Escape closes it
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && isOpen()) setOpen(false);
  });

  // Reset if the window grows to desktop width
  window.addEventListener('resize', function () {
    if (window.innerWidth >= 992 && isOpen()) setOpen(false);
  });
});
</script>
</body>
</html>