<?php
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/models/Estate.php';
require_once __DIR__ . '/models/Location.php';

Auth::requireRole(['developer']);

$user = Auth::user();
$userId = (int)$user['id'];
$pdo = Database::connection();

$devStmt = $pdo->prepare('SELECT id FROM developer_profiles WHERE user_id = ? LIMIT 1');
$devStmt->execute([$userId]);
$developerId = $devStmt->fetchColumn();

if (!$developerId) {
    http_response_code(403);
    echo '403 Forbidden - Developer profile not found.';
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = Validator::make($_POST)->required('name')->max('name', 150);
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $name = trim((string)$_POST['name']);
        $slug = slugify($name) . '-' . bin2hex(random_bytes(3));
        Estate::create([
            'developer_id' => $developerId,
            'name' => $name,
            'slug' => $slug,
            'state_id' => !empty($_POST['state_id']) ? (int)$_POST['state_id'] : null,
            'lga_id' => !empty($_POST['lga_id']) ? (int)$_POST['lga_id'] : null,
            'area_id' => !empty($_POST['area_id']) ? (int)$_POST['area_id'] : null,
            'description' => trim((string)($_POST['description'] ?? '')) ?: null,
        ]);
        Session::flash('success', 'Estate created successfully.');
        redirect('dashboard-developer.php');
    }
}

$states = Location::states();
$lgas = Location::lgas();
$areas = Location::areas();

$pageTitle = 'Add Estate';
$adminActive = 'estate-form.php';
$allowedRoles = ['developer'];
$navItems = [
    ['dashboard-developer.php', 'bi-speedometer2', 'Dashboard'],
    ['estate-form.php', 'bi-building-add', 'Add Estate'],
    ['property-form.php', 'bi-plus-circle', 'Add Unit'],
    ['messages.php', 'bi-chat-dots', 'Messages'],
];
include __DIR__ . '/includes/admin-header.php';
?>

<h4 class="fw-bold mb-4">Add New Estate</h4>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger small">
    <ul class="mb-0"><?php foreach ($errors as $fieldErrors): foreach ((array)$fieldErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; endforeach; ?></ul>
  </div>
<?php endif; ?>

<form method="post" action="<?= url('estate-form.php') ?>">
  <?= Security::csrfField() ?>
  <div class="card-ex p-4 mb-4" style="max-width:640px">
    <div class="mb-3">
      <label class="form-label small fw-semibold">Estate Name</label>
      <input type="text" name="name" class="form-control" required>
    </div>
    <div class="mb-3">
      <label class="form-label small fw-semibold">State</label>
      <select name="state_id" id="state_id" class="form-select">
        <option value="">Select</option>
        <?php foreach ($states as $s): ?>
          <option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="mb-3">
      <label class="form-label small fw-semibold">LGA</label>
      <select name="lga_id" id="lga_id" class="form-select">
        <option value="">Select state first</option>
      </select>
    </div>
    <div class="mb-3">
      <label class="form-label small fw-semibold">Area</label>
      <select name="area_id" id="area_id" class="form-select">
        <option value="">Select LGA first</option>
      </select>
    </div>
    <div class="mb-3">
      <label class="form-label small fw-semibold">Description</label>
      <textarea name="description" class="form-control" rows="4"></textarea>
    </div>
    <button type="submit" class="btn btn-ex-green px-4">Create Estate</button>
  </div>
</form>

<script>
var lgasData = <?= json_encode($lgas) ?>;
var areasData = <?= json_encode($areas) ?>;

function populateLgas() {
  var stateId = parseInt(document.getElementById('state_id').value || '0', 10);
  var lgaSelect = document.getElementById('lga_id');
  lgaSelect.innerHTML = '<option value="">Select</option>';
  lgasData.filter(function (l) { return parseInt(l.state_id, 10) === stateId; }).forEach(function (l) {
    var opt = document.createElement('option');
    opt.value = l.id;
    opt.textContent = l.name;
    lgaSelect.appendChild(opt);
  });
  populateAreas();
}

function populateAreas() {
  var lgaId = parseInt(document.getElementById('lga_id').value || '0', 10);
  var areaSelect = document.getElementById('area_id');
  areaSelect.innerHTML = '<option value="">Select (optional)</option>';
  areasData.filter(function (a) { return parseInt(a.lga_id, 10) === lgaId; }).forEach(function (a) {
    var opt = document.createElement('option');
    opt.value = a.id;
    opt.textContent = a.name;
    areaSelect.appendChild(opt);
  });
}

document.getElementById('state_id').addEventListener('change', populateLgas);
document.getElementById('lga_id').addEventListener('change', populateAreas);
</script>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
