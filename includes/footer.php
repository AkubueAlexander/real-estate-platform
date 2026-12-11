<footer class="site-footer pt-5 pb-4 mt-5">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-4">
        <div class="d-flex align-items-center gap-2 fw-bold text-white mb-3">
          <span class="navbar-brand-mark"><i class="bi bi-house-door-fill"></i></span>
          <span>Estate<span class="text-ex-green">Xchange</span></span>
        </div>
        <p class="small">EstateXchange connects buyers, renters and investors with verified agents across the world.</p>
        <ul class="list-unstyled small d-flex flex-column gap-1 mb-0">
          <li>
            <i class="bi bi-telephone text-ex-green me-1"></i>
            <a href="tel:08125831413" class="text-decoration-none text-reset" target="_blank">08125831413</a>
          </li>
          <li>
            <i class="bi bi-envelope text-ex-green me-1"></i>
            <a href="mailto:estatexchangeinfo@gmail.com" target="_blank" rel="noopener noreferrer" class="text-decoration-none text-reset">
              estatexchangeinfo@gmail.com
            </a>
          </li>
        </ul>
      </div>
      <div class="col-6 col-lg-2">
        <h6 class="text-white mb-3">Explore</h6>
        <ul class="list-unstyled small d-flex flex-column gap-2">
          <li><a href="<?= url('properties.php') ?>">Buy</a></li>
          <li><a href="<?= url('property-form.php') ?>">Sell</a></li>
          <li><a href="<?= url('properties.php?purpose=rent') ?>">Rent</a></li>
          <li><a href="<?= url('properties.php?purpose=lease') ?>">Lease</a></li>
          <li><a href="<?= url('agents.php') ?>">Agents</a></li>
          <li><a href="<?= url('estates.php') ?>">Estates</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-2">
        <h6 class="text-white mb-3">Company</h6>
        <ul class="list-unstyled small d-flex flex-column gap-2">
          <li><a href="<?= url('about.php') ?>">About Us</a></li>
          <li><a href="<?= url('blog.php') ?>">Blog</a></li>
          <li><a href="<?= url('contact.php') ?>">Contact</a></li>
        </ul>
      </div>
      <div class="col-lg-4">
        <h6 class="text-white mb-3">Stay updated</h6>
        <form class="d-flex gap-2">
          <input type="email" class="form-control form-control-sm" placeholder="Your email">
          <button class="btn btn-ex-green btn-sm px-3">Subscribe</button>
        </form>
      </div>
    </div>
    <hr class="border-secondary my-4">
    <div class="d-flex flex-column flex-md-row justify-content-between small">
      <span>&copy; <?= date('Y') ?> EstateXchange. All rights reserved.</span>
      <span>Built for global market.</span>
    </div>
  </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<script>
  document.addEventListener('click', function(e) {
    const btn = e.target.closest('[data-fav-btn]');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();

    const propertyId = btn.getAttribute('data-property-id');
    const icon = btn.querySelector('i');

    fetch('<?= url('favorite.php') ?>', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-CSRF-Token': '<?= Security::csrfToken() ?>'
        },
        body: 'property_id=' + encodeURIComponent(propertyId) + '&csrf_token=<?= urlencode(Security::csrfToken()) ?>'
      })
      .then(function(r) {
        return r.json();
      })
      .then(function(data) {
        if (!data.ok) {
          if (data.error) alert(data.error);
          return;
        }
        if (data.favorited) {
          icon.classList.remove('bi-heart');
          icon.classList.add('bi-heart-fill', 'text-danger');
        } else {
          icon.classList.remove('bi-heart-fill', 'text-danger');
          icon.classList.add('bi-heart');
        }
        showFavToast(data.favorited);
      })
      .catch(function() {
        alert('Something went wrong. Please try again.');
      });
  });

  let favToastTimer;

  function showFavToast(isFavorited) {
    const toast = document.getElementById('fav-toast');
    if (!toast) return;

    toast.textContent = isFavorited ? 'Added to favorites' : 'Removed from favorites';
    toast.style.backgroundColor = isFavorited ? 'var(--ex-green)' : 'var(--ex-emerald)';
    toast.style.opacity = '1';
    toast.style.transform = 'translateY(0)';

    clearTimeout(favToastTimer);
    favToastTimer = setTimeout(function() {
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(-12px)';
    }, 2000);
  }
</script>

<script>
document.addEventListener('error', function (e) {
  var img = e.target;
  if (img.tagName !== 'IMG') return;
  var wrap = img.closest('.img-wrap, .hx-card-media');
  if (!wrap) return;
  img.classList.add('is-broken');
  wrap.classList.add('has-broken');
}, true);
</script>
</body>

</html>