<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token tidak valid.');
        redirect('pricing_rules/index.php');
    }
    $courtTypeId = (int) ($_POST['id_court_type'] ?? 0);
    $dayType     = clean($_POST['day_type'] ?? '');
    $startTime   = clean($_POST['start_time'] ?? '');
    $endTime     = clean($_POST['end_time'] ?? '');
    $priority    = (int) ($_POST['priority'] ?? 1);
    $price       = (float) ($_POST['price'] ?? 0);

    if ($courtTypeId <= 0 || empty($dayType) || empty($startTime) || empty($endTime) || $price <= 0) {
        setFlash('error', 'Semua field wajib diisi dengan benar.');
        redirect('pricing_rules/index.php');
    }

    if ($_POST['action'] === 'create') {
        $stmt = $db->prepare('INSERT INTO pricing_rules (id_court_type, day_type, start_time, end_time, priority, price) VALUES (:type, :day, :start, :end, :priority, :price)');
        $stmt->execute([':type' => $courtTypeId, ':day' => $dayType, ':start' => $startTime, ':end' => $endTime, ':priority' => $priority, ':price' => $price]);
        setFlash('success', 'Aturan harga berhasil ditambahkan.');
    } elseif ($_POST['action'] === 'update') {
        $id = (int) ($_POST['id_pricing_rule'] ?? 0);
        $stmt = $db->prepare('UPDATE pricing_rules SET id_court_type = :type, day_type = :day, start_time = :start, end_time = :end, priority = :priority, price = :price WHERE id_pricing_rule = :id');
        $stmt->execute([':type' => $courtTypeId, ':day' => $dayType, ':start' => $startTime, ':end' => $endTime, ':priority' => $priority, ':price' => $price, ':id' => $id]);
        setFlash('success', 'Aturan harga berhasil diperbarui.');
    }
    redirect('pricing_rules/index.php');
}

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    try {
        $stmt = $db->prepare('DELETE FROM pricing_rules WHERE id_pricing_rule = :id');
        $stmt->execute([':id' => $id]);
        setFlash('success', 'Aturan harga berhasil dihapus.');
    } catch (PDOException $e) {
        setFlash('error', 'Tidak dapat menghapus, aturan harga masih digunakan.');
    }
    redirect('pricing_rules/index.php');
}

$typeFlt = (int) ($_GET['type'] ?? 0);
$where = '';
$params = [];
if ($typeFlt > 0) {
    $where = 'WHERE pr.id_court_type = :type';
    $params[':type'] = $typeFlt;
}

$stmt = $db->prepare("
  SELECT pr.*, ct.court_type_name
  FROM pricing_rules pr
  JOIN court_types ct ON ct.id_court_type = pr.id_court_type
  $where
  ORDER BY ct.court_type_name, pr.day_type, pr.priority DESC
");
$stmt->execute($params);
$rules = $stmt->fetchAll();

$courtTypes = $db->query('SELECT * FROM court_types ORDER BY court_type_name')->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Pricing Rules';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Aturan Harga (Dynamic Pricing)</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Tambah Aturan</button>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="filter-group">
        <select name="type" onchange="this.form.submit()">
          <option value="0">Semua Tipe Lapangan</option>
          <?php foreach ($courtTypes as $ct): ?>
            <option value="<?= $ct['id_court_type'] ?>" <?= $typeFlt === (int) $ct['id_court_type'] ? 'selected' : '' ?>><?= clean($ct['court_type_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Tipe Lapangan</th><th>Jenis Hari</th><th>Jam</th><th>Prioritas</th><th>Harga/Jam</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (empty($rules)): ?>
          <tr><td colspan="6"><div class="empty-state">Belum ada aturan harga.</div></td></tr>
        <?php else: foreach ($rules as $r): ?>
          <tr>
            <td class="font-bold"><?= clean($r['court_type_name']) ?></td>
            <td><span class="badge badge-blue"><?= clean($r['day_type']) ?></span></td>
            <td><?= substr($r['start_time'], 0, 5) ?> - <?= substr($r['end_time'], 0, 5) ?></td>
            <td><?= (int) $r['priority'] ?></td>
            <td><?= formatRupiah($r['price']) ?></td>
            <td class="action-group">
              <button class="btn btn-sm btn-secondary" onclick='openEditModalPricing(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
              <a href="?delete=<?= $r['id_pricing_rule'] ?>" class="btn btn-sm btn-danger" data-confirm="Hapus aturan harga ini?">Hapus</a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalCreate">
  <div class="modal-box">
    <div class="modal-header"><h3>Tambah Aturan Harga</h3><button class="modal-close" data-close-modal="modalCreate">✕</button></div>
    <form method="POST" id="formCreate" onsubmit="return validateForm('formCreate')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label class="form-label">Tipe Lapangan</label>
          <select name="id_court_type" class="form-control" required>
            <option value="">-- Pilih Tipe --</option>
            <?php foreach ($courtTypes as $ct): ?>
              <option value="<?= $ct['id_court_type'] ?>"><?= clean($ct['court_type_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Jenis Hari</label>
          <select name="day_type" class="form-control" required>
            <option value="weekday">Weekday</option>
            <option value="weekend">Weekend</option>
            <option value="holiday">Holiday</option>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Jam Mulai</label>
            <input type="time" name="start_time" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Jam Selesai</label>
            <input type="time" name="end_time" class="form-control" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Prioritas</label>
            <input type="number" name="priority" class="form-control" value="1" min="1" required>
            <span class="form-hint">Prioritas lebih tinggi = digunakan saat tumpang tindih (mis. tournament).</span>
          </div>
          <div class="form-group">
            <label class="form-label">Harga per Jam (Rp)</label>
            <input type="number" name="price" class="form-control" min="0" step="1000" required>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalCreate">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="modalEdit">
  <div class="modal-box">
    <div class="modal-header"><h3>Edit Aturan Harga</h3><button class="modal-close" data-close-modal="modalEdit">✕</button></div>
    <form method="POST" id="formEdit" onsubmit="return validateForm('formEdit')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id_pricing_rule">
        <div class="form-group">
          <label class="form-label">Tipe Lapangan</label>
          <select name="id_court_type" class="form-control" required>
            <?php foreach ($courtTypes as $ct): ?>
              <option value="<?= $ct['id_court_type'] ?>"><?= clean($ct['court_type_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Jenis Hari</label>
          <select name="day_type" class="form-control" required>
            <option value="weekday">Weekday</option>
            <option value="weekend">Weekend</option>
            <option value="holiday">Holiday</option>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Jam Mulai</label>
            <input type="time" name="start_time" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Jam Selesai</label>
            <input type="time" name="end_time" class="form-control" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Prioritas</label>
            <input type="number" name="priority" class="form-control" min="1" required>
          </div>
          <div class="form-group">
            <label class="form-label">Harga per Jam (Rp)</label>
            <input type="number" name="price" class="form-control" min="0" step="1000" required>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalEdit">Batal</button>
        <button type="submit" class="btn btn-primary">Update</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModalPricing(data) {
  document.querySelector('#modalEdit [name="id_pricing_rule"]').value = data.id_pricing_rule;
  document.querySelector('#modalEdit [name="id_court_type"]').value = data.id_court_type;
  document.querySelector('#modalEdit [name="day_type"]').value = data.day_type;
  document.querySelector('#modalEdit [name="start_time"]').value = data.start_time.substring(0,5);
  document.querySelector('#modalEdit [name="end_time"]').value = data.end_time.substring(0,5);
  document.querySelector('#modalEdit [name="priority"]').value = data.priority;
  document.querySelector('#modalEdit [name="price"]').value = data.price;
  openModal('modalEdit');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
