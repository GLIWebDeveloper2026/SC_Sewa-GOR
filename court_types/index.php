<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token tidak valid.');
        redirect('court_types/index.php');
    }
    $name = clean($_POST['court_type_name'] ?? '');
    if (empty($name)) {
        setFlash('error', 'Nama tipe lapangan wajib diisi.');
        redirect('court_types/index.php');
    }
    if ($_POST['action'] === 'create') {
        $stmt = $db->prepare('INSERT INTO court_types (court_type_name) VALUES (:name)');
        $stmt->execute([':name' => $name]);
        setFlash('success', 'Tipe lapangan berhasil ditambahkan.');
    } elseif ($_POST['action'] === 'update') {
        $id = (int) ($_POST['id_court_type'] ?? 0);
        $stmt = $db->prepare('UPDATE court_types SET court_type_name = :name WHERE id_court_type = :id');
        $stmt->execute([':name' => $name, ':id' => $id]);
        setFlash('success', 'Tipe lapangan berhasil diperbarui.');
    }
    redirect('court_types/index.php');
}

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    try {
        $stmt = $db->prepare('DELETE FROM court_types WHERE id_court_type = :id');
        $stmt->execute([':id' => $id]);
        setFlash('success', 'Tipe lapangan berhasil dihapus.');
    } catch (PDOException $e) {
        setFlash('error', 'Tidak dapat menghapus, tipe ini masih digunakan oleh data lain.');
    }
    redirect('court_types/index.php');
}

$search = clean($_GET['search'] ?? '');
$where = '';
$params = [];
if ($search !== '') {
    $where = 'WHERE court_type_name LIKE :search';
    $params[':search'] = '%' . $search . '%';
}
$stmt = $db->prepare("SELECT * FROM court_types $where ORDER BY id_court_type DESC");
$stmt->execute($params);
$types = $stmt->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Court Types';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Data Tipe Lapangan</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Tambah Tipe</button>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="search-box">
        <span class="icon">🔍</span>
        <input type="text" name="search" placeholder="Cari tipe lapangan..." value="<?= clean($search) ?>">
      </div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>#</th><th>Nama Tipe</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (empty($types)): ?>
          <tr><td colspan="3"><div class="empty-state">Belum ada data.</div></td></tr>
        <?php else: foreach ($types as $t): ?>
          <tr>
            <td><?= $t['id_court_type'] ?></td>
            <td class="font-bold"><?= clean($t['court_type_name']) ?></td>
            <td class="action-group">
              <button class="btn btn-sm btn-secondary" onclick='openEditModal("modalEdit", <?= json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
              <a href="?delete=<?= $t['id_court_type'] ?>" class="btn btn-sm btn-danger" data-confirm="Hapus tipe <?= clean($t['court_type_name']) ?>?">Hapus</a>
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
    <div class="modal-header"><h3>Tambah Tipe Lapangan</h3><button class="modal-close" data-close-modal="modalCreate">✕</button></div>
    <form method="POST" id="formCreate" onsubmit="return validateForm('formCreate')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label class="form-label">Nama Tipe Lapangan</label>
          <input type="text" name="court_type_name" class="form-control" required>
          <span class="form-error" data-for="court_type_name"></span>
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
    <div class="modal-header"><h3>Edit Tipe Lapangan</h3><button class="modal-close" data-close-modal="modalEdit">✕</button></div>
    <form method="POST" id="formEdit" onsubmit="return validateForm('formEdit')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id_court_type">
        <div class="form-group">
          <label class="form-label">Nama Tipe Lapangan</label>
          <input type="text" name="court_type_name" class="form-control" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalEdit">Batal</button>
        <button type="submit" class="btn btn-primary">Update</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
