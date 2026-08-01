<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

/* ---------- Handle Create / Update ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('error', 'Token tidak valid.');
    redirect('customers/index.php');
  }

  $name       = clean($_POST['customer_name'] ?? '');
  $phone      = clean($_POST['phone'] ?? '');
  $email      = clean($_POST['email'] ?? '');
  $memberType = clean($_POST['member_type'] ?? 'regular');

  if (empty($name) || empty($phone)) {
    setFlash('error', 'Nama dan nomor telepon wajib diisi.');
    redirect('customers/index.php');
  }

  if ($_POST['action'] === 'create') {
    $stmt = $db->prepare('INSERT INTO customers (customer_name, phone, email, member_type) VALUES (:name, :phone, :email, :member_type)');
    $stmt->execute([':name' => $name, ':phone' => $phone, ':email' => $email ?: null, ':member_type' => $memberType]);
    setFlash('success', 'Customer berhasil ditambahkan.');
  } elseif ($_POST['action'] === 'update') {
    $id = (int) ($_POST['id_customer'] ?? 0);
    $stmt = $db->prepare('UPDATE customers SET customer_name = :name, phone = :phone, email = :email, member_type = :member_type WHERE id_customer = :id');
    $stmt->execute([':name' => $name, ':phone' => $phone, ':email' => $email ?: null, ':member_type' => $memberType, ':id' => $id]);
    setFlash('success', 'Customer berhasil diperbarui.');
  }
  redirect('customers/index.php');
}

/* ---------- Handle Delete ---------- */
if (isset($_GET['delete'])) {
  $id = (int) $_GET['delete'];
  try {
    $stmt = $db->prepare('DELETE FROM customers WHERE id_customer = :id');
    $stmt->execute([':id' => $id]);
    setFlash('success', 'Customer berhasil dihapus.');
  } catch (PDOException $e) {
    setFlash('error', 'Tidak dapat menghapus customer karena masih memiliki data booking terkait.');
  }
  redirect('customers/index.php');
}

/* ---------- Search & Filter ---------- */
$search     = clean($_GET['search'] ?? '');
$memberFlt  = clean($_GET['member_type'] ?? '');

$where  = [];
$params = [];
if ($search !== '') {
    $where[] = '(customer_name LIKE :search_name
              OR phone LIKE :search_phone
              OR email LIKE :search_email)';

    $params[':search_name'] = '%' . $search . '%';
    $params[':search_phone'] = '%' . $search . '%';
    $params[':search_email'] = '%' . $search . '%';
}
if ($memberFlt !== '') {
  $where[] = 'member_type = :member_type';
  $params[':member_type'] = $memberFlt;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/* Pagination */
$page  = max(1, (int) ($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

$countStmt = $db->prepare("SELECT COUNT(*) AS total FROM customers $whereSql");
$countStmt->execute($params);
$totalRows  = $countStmt->fetch()['total'];
$totalPages = max(1, ceil($totalRows / $limit));

$sql = "SELECT * FROM customers $whereSql ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
$stmt = $db->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}

$stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);

$stmt->execute();
$customers = $stmt->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Customers';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Data Customers</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Tambah Customer</button>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="search-box">
        <span class="icon">🔍</span>
        <input type="text" name="search" placeholder="Cari nama, telepon, email..." value="<?= clean($search) ?>">
      </div>
      <div class="filter-group">
        <select name="member_type" onchange="this.form.submit()">
          <option value="">Semua Member Type</option>
          <option value="regular" <?= $memberFlt === 'regular' ? 'selected' : '' ?>>Regular</option>
          <option value="member" <?= $memberFlt === 'member' ? 'selected' : '' ?>>Member</option>
          <option value="club" <?= $memberFlt === 'club' ? 'selected' : '' ?>>Club</option>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
      </div>
    </form>

    <div class="table-wrapper">
      <table id="customerTable">
        <thead>
          <tr>
            <th>Nama</th>
            <th>Telepon</th>
            <th>Email</th>
            <th>Member Type</th>
            <th>Terdaftar</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($customers)): ?>
            <tr>
              <td colspan="6">
                <div class="empty-state">Belum ada data customer.</div>
              </td>
            </tr>
            <?php else: foreach ($customers as $c): ?>
              <tr>
                <td class="font-bold"><?= clean($c['customer_name']) ?></td>
                <td><?= clean($c['phone']) ?></td>
                <td><?= clean($c['email'] ?: '-') ?></td>
                <td>
                  <?php $mColor = ['regular' => 'gray', 'member' => 'blue', 'club' => 'orange']; ?>
                  <span class="badge badge-<?= $mColor[$c['member_type']] ?? 'gray' ?>"><?= clean($c['member_type']) ?></span>
                </td>
                <td><?= formatDateTime($c['created_at'], false) ?></td>
                <td class="action-group">
                  <button class="btn btn-sm btn-secondary"
                    onclick='openEditModal("modalEdit", <?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                  <a href="?delete=<?= $c['id_customer'] ?>" class="btn btn-sm btn-danger" data-confirm="Hapus customer <?= clean($c['customer_name']) ?>?">Hapus</a>
                </td>
              </tr>
          <?php endforeach;
          endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <div class="pagination">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&member_type=<?= urlencode($memberFlt) ?>" class="<?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Create Modal -->
<div class="modal-overlay" id="modalCreate">
  <div class="modal-box">
    <div class="modal-header">
      <h3>Tambah Customer</h3>
      <button class="modal-close" data-close-modal="modalCreate">✕</button>
    </div>
    <form method="POST" id="formCreate" onsubmit="return validateForm('formCreate')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label class="form-label">Nama Customer</label>
          <input type="text" name="customer_name" class="form-control" required>
          <span class="form-error" data-for="customer_name"></span>
        </div>
        <div class="form-group">
          <label class="form-label">Telepon</label>
          <input type="text" name="phone" class="form-control" required>
          <span class="form-error" data-for="phone"></span>
        </div>
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Member Type</label>
          <select name="member_type" class="form-control">
            <option value="regular">Regular</option>
            <option value="member">Member</option>
            <option value="club">Club</option>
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

<!-- Edit Modal -->
<div class="modal-overlay" id="modalEdit">
  <div class="modal-box">
    <div class="modal-header">
      <h3>Edit Customer</h3>
      <button class="modal-close" data-close-modal="modalEdit">✕</button>
    </div>
    <form method="POST" id="formEdit" onsubmit="return validateForm('formEdit')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id_customer">
        <div class="form-group">
          <label class="form-label">Nama Customer</label>
          <input type="text" name="customer_name" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Telepon</label>
          <input type="text" name="phone" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Member Type</label>
          <select name="member_type" class="form-control">
            <option value="regular">Regular</option>
            <option value="member">Member</option>
            <option value="club">Club</option>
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

<?php include __DIR__ . '/../includes/footer.php'; ?>