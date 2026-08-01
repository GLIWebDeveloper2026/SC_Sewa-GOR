<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token tidak valid.');
        redirect('courts/index.php');
    }
    $courtTypeId = (int) ($_POST['id_court_type'] ?? 0);
    $courtName   = clean($_POST['court_name'] ?? '');
    $isIndoor    = isset($_POST['is_indoor']) ? 1 : 0;
    $status      = clean($_POST['status'] ?? 'active');

    if (empty($courtName) || $courtTypeId <= 0) {
        setFlash('error', 'Nama lapangan dan tipe lapangan wajib diisi.');
        redirect('courts/index.php');
    }

    if ($_POST['action'] === 'create') {
        $stmt = $db->prepare('INSERT INTO courts (id_court_type, court_name, is_indoor, status) VALUES (:type, :name, :indoor, :status)');
        $stmt->execute([':type' => $courtTypeId, ':name' => $courtName, ':indoor' => $isIndoor, ':status' => $status]);
        setFlash('success', 'Lapangan berhasil ditambahkan.');
    } elseif ($_POST['action'] === 'update') {
        $id = (int) ($_POST['id_court'] ?? 0);
        $stmt = $db->prepare('UPDATE courts SET id_court_type = :type, court_name = :name, is_indoor = :indoor, status = :status WHERE id_court = :id');
        $stmt->execute([':type' => $courtTypeId, ':name' => $courtName, ':indoor' => $isIndoor, ':status' => $status, ':id' => $id]);
        setFlash('success', 'Lapangan berhasil diperbarui.');
    }
    redirect('courts/index.php');
}

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    try {
        $stmt = $db->prepare('DELETE FROM courts WHERE id_court = :id');
        $stmt->execute([':id' => $id]);
        setFlash('success', 'Lapangan berhasil dihapus.');
    } catch (PDOException $e) {
        setFlash('error', 'Tidak dapat menghapus, lapangan masih memiliki data booking terkait.');
    }
    redirect('courts/index.php');
}

$search   = clean($_GET['search'] ?? '');
$typeFlt  = (int) ($_GET['type'] ?? 0);
$statusFlt = clean($_GET['status'] ?? '');

$where = [];
$params = [];
if ($search !== '') {
    $where[] = 'co.court_name LIKE :search';
    $params[':search'] = '%' . $search . '%';
}
if ($typeFlt > 0) {
    $where[] = 'co.id_court_type = :type';
    $params[':type'] = $typeFlt;
}
if ($statusFlt !== '') {
    $where[] = 'co.status = :status';
    $params[':status'] = $statusFlt;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("
  SELECT co.*, ct.court_type_name
  FROM courts co
  JOIN court_types ct ON ct.id_court_type = co.id_court_type
  $whereSql
  ORDER BY co.id_court DESC
");
$stmt->execute($params);
$courts = $stmt->fetchAll();

$courtTypes = $db->query('SELECT * FROM court_types ORDER BY court_type_name')->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Courts';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Data Lapangan</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Tambah Lapangan</button>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="search-box">
        <span class="icon">🔍</span>
        <input type="text" name="search" placeholder="Cari nama lapangan..." value="<?= clean($search) ?>">
      </div>
      <div class="filter-group">
        <select name="type" onchange="this.form.submit()">
          <option value="0">Semua Tipe</option>
          <?php foreach ($courtTypes as $ct): ?>
            <option value="<?= $ct['id_court_type'] ?>" <?= $typeFlt === (int) $ct['id_court_type'] ? 'selected' : '' ?>><?= clean($ct['court_type_name']) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="status" onchange="this.form.submit()">
          <option value="">Semua Status</option>
          <option value="active" <?= $statusFlt === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="maintenance" <?= $statusFlt === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
          <option value="inactive" <?= $statusFlt === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
      </div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Nama Lapangan</th><th>Tipe</th><th>Indoor</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (empty($courts)): ?>
          <tr><td colspan="5"><div class="empty-state">Belum ada data lapangan.</div></td></tr>
        <?php else: foreach ($courts as $c): ?>
          <tr>
            <td class="font-bold"><?= clean($c['court_name']) ?></td>
            <td><?= clean($c['court_type_name']) ?></td>
            <td><?= $c['is_indoor'] ? 'Ya' : 'Tidak' ?></td>
            <td>
              <?php $sColor = ['active' => 'green', 'maintenance' => 'orange', 'inactive' => 'red']; ?>
              <span class="badge badge-<?= $sColor[$c['status']] ?? 'gray' ?>"><?= clean($c['status']) ?></span>
            </td>
            <td class="action-group">
              <button class="btn btn-sm btn-secondary" onclick='openEditModalCourt(<?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
              <a href="?delete=<?= $c['id_court'] ?>" class="btn btn-sm btn-danger" data-confirm="Hapus lapangan <?= clean($c['court_name']) ?>?">Hapus</a>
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
    <div class="modal-header"><h3>Tambah Lapangan</h3><button class="modal-close" data-close-modal="modalCreate">✕</button></div>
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
          <label class="form-label">Nama Lapangan</label>
          <input type="text" name="court_name" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label"><input type="checkbox" name="is_indoor" value="1"> Indoor</label>
        </div>
        <div class="form-group">
          <label class="form-label">Status</label>
          <select name="status" class="form-control">
            <option value="active">Active</option>
            <option value="maintenance">Maintenance</option>
            <option value="inactive">Inactive</option>
          </select>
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
    <div class="modal-header"><h3>Edit Lapangan</h3><button class="modal-close" data-close-modal="modalEdit">✕</button></div>
    <form method="POST" id="formEdit" onsubmit="return validateForm('formEdit')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id_court">
        <div class="form-group">
          <label class="form-label">Tipe Lapangan</label>
          <select name="id_court_type" class="form-control" required>
            <?php foreach ($courtTypes as $ct): ?>
              <option value="<?= $ct['id_court_type'] ?>"><?= clean($ct['court_type_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Nama Lapangan</label>
          <input type="text" name="court_name" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label"><input type="checkbox" name="is_indoor" value="1"> Indoor</label>
        </div>
        <div class="form-group">
          <label class="form-label">Status</label>
          <select name="status" class="form-control">
            <option value="active">Active</option>
            <option value="maintenance">Maintenance</option>
            <option value="inactive">Inactive</option>
          </select>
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
function openEditModalCourt(data) {
  document.querySelector('#modalEdit [name="id_court"]').value = data.id_court;
  document.querySelector('#modalEdit [name="id_court_type"]').value = data.id_court_type;
  document.querySelector('#modalEdit [name="court_name"]').value = data.court_name;
  document.querySelector('#modalEdit [name="is_indoor"]').checked = data.is_indoor == 1;
  document.querySelector('#modalEdit [name="status"]').value = data.status;
  openModal('modalEdit');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
