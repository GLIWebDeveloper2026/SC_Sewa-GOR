<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

/**
 * Handle payment proof upload; returns stored filename or null.
 */
function uploadPaymentProof(array $file): ?string
{
    if (empty($file['name']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $allowedExt = ['jpg', 'jpeg', 'png', 'pdf'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return null;
    }
    if ($file['size'] > 3 * 1024 * 1024) { // 3MB max
        return null;
    }
    if (!is_dir(UPLOAD_PATH)) {
        mkdir(UPLOAD_PATH, 0755, true);
    }
    $filename = 'proof_' . uniqid() . '_' . time() . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], UPLOAD_PATH . $filename)) {
        return $filename;
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token tidak valid.');
        redirect('payments/index.php');
    }

    $bookingId     = (int) ($_POST['id_booking'] ?? 0);
    $paymentType   = clean($_POST['payment_type'] ?? 'dp');
    $paymentMethod = clean($_POST['payment_method'] ?? 'cash');
    $amount        = (float) ($_POST['amount'] ?? 0);
    $paymentDate   = clean($_POST['payment_date'] ?? date('Y-m-d\TH:i'));
    $notes         = clean($_POST['notes'] ?? '');

    if ($bookingId <= 0 || $amount <= 0) {
        setFlash('error', 'Booking dan jumlah pembayaran wajib diisi.');
        redirect('payments/index.php');
    }

    $proofFilename = isset($_FILES['payment_proof']) ? uploadPaymentProof($_FILES['payment_proof']) : null;

    if ($_POST['action'] === 'create') {
        $stmt = $db->prepare("
            INSERT INTO payments (id_booking, payment_type, payment_method, amount, payment_date, payment_proof, status, notes)
            VALUES (:booking, :type, :method, :amount, :date, :proof, 'pending', :notes)
        ");
        $stmt->execute([
            ':booking' => $bookingId, ':type' => $paymentType, ':method' => $paymentMethod,
            ':amount' => $amount, ':date' => $paymentDate, ':proof' => $proofFilename, ':notes' => $notes,
        ]);
        setFlash('success', 'Pembayaran berhasil dicatat, menunggu verifikasi.');
    } elseif ($_POST['action'] === 'update') {
        $id = (int) ($_POST['id_payment'] ?? 0);
        if ($proofFilename) {
            $stmt = $db->prepare("
                UPDATE payments SET id_booking = :booking, payment_type = :type, payment_method = :method,
                  amount = :amount, payment_date = :date, payment_proof = :proof, notes = :notes
                WHERE id_payment = :id
            ");
            $stmt->execute([
                ':booking' => $bookingId, ':type' => $paymentType, ':method' => $paymentMethod,
                ':amount' => $amount, ':date' => $paymentDate, ':proof' => $proofFilename, ':notes' => $notes, ':id' => $id,
            ]);
        } else {
            $stmt = $db->prepare("
                UPDATE payments SET id_booking = :booking, payment_type = :type, payment_method = :method,
                  amount = :amount, payment_date = :date, notes = :notes
                WHERE id_payment = :id
            ");
            $stmt->execute([
                ':booking' => $bookingId, ':type' => $paymentType, ':method' => $paymentMethod,
                ':amount' => $amount, ':date' => $paymentDate, ':notes' => $notes, ':id' => $id,
            ]);
        }
        setFlash('success', 'Pembayaran berhasil diperbarui.');
    }
    redirect('payments/index.php');
}

/* Verify / reject payment */
if (isset($_GET['verify']) && isset($_GET['id'])) {
    $status = $_GET['verify'] === 'reject' ? 'rejected' : 'verified';
    $stmt = $db->prepare('UPDATE payments SET status = :status WHERE id_payment = :id');
    $stmt->execute([':status' => $status, ':id' => (int) $_GET['id']]);
    setFlash('success', 'Status pembayaran berhasil diperbarui.');
    redirect('payments/index.php');
}

if (isset($_GET['delete'])) {
    $stmt = $db->prepare('DELETE FROM payments WHERE id_payment = :id');
    $stmt->execute([':id' => (int) $_GET['delete']]);
    setFlash('success', 'Pembayaran berhasil dihapus.');
    redirect('payments/index.php');
}

$search    = clean($_GET['search'] ?? '');
$statusFlt = clean($_GET['status'] ?? '');

$where = [];
$params = [];
if ($search !== '') {
    $where[] = 'c.customer_name LIKE :search';
    $params[':search'] = '%' . $search . '%';
}
if ($statusFlt !== '') {
    $where[] = 'p.status = :status';
    $params[':status'] = $statusFlt;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("
  SELECT p.*, b.id_booking, c.customer_name, co.court_name
  FROM payments p
  JOIN bookings b ON b.id_booking = p.id_booking
  JOIN customers c ON c.id_customer = b.id_customer
  JOIN courts co ON co.id_court = b.id_court
  $whereSql
  ORDER BY p.payment_date DESC
  LIMIT 50
");
$stmt->execute($params);
$payments = $stmt->fetchAll();

$bookings = $db->query("
  SELECT b.id_booking, b.total_price, b.start_datetime, c.customer_name, co.court_name
  FROM bookings b
  JOIN customers c ON c.id_customer = b.id_customer
  JOIN courts co ON co.id_court = b.id_court
  WHERE b.status != 'cancelled'
  ORDER BY b.start_datetime DESC
")->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Payments';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Data Pembayaran</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Catat Pembayaran</button>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="search-box">
        <span class="icon">🔍</span>
        <input type="text" name="search" placeholder="Cari customer..." value="<?= clean($search) ?>">
      </div>
      <div class="filter-group">
        <select name="status" onchange="this.form.submit()">
          <option value="">Semua Status</option>
          <option value="pending" <?= $statusFlt === 'pending' ? 'selected' : '' ?>>Pending</option>
          <option value="verified" <?= $statusFlt === 'verified' ? 'selected' : '' ?>>Verified</option>
          <option value="rejected" <?= $statusFlt === 'rejected' ? 'selected' : '' ?>>Rejected</option>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
      </div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Tanggal</th><th>Customer</th><th>Booking</th><th>Tipe</th><th>Metode</th><th>Jumlah</th><th>Bukti</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (empty($payments)): ?>
          <tr><td colspan="9"><div class="empty-state">Belum ada data pembayaran.</div></td></tr>
        <?php else: foreach ($payments as $p): ?>
          <tr>
            <td><?= formatDateTime($p['payment_date']) ?></td>
            <td><?= clean($p['customer_name']) ?></td>
            <td>#<?= $p['id_booking'] ?> - <?= clean($p['court_name']) ?></td>
            <td><span class="badge badge-blue"><?= clean($p['payment_type']) ?></span></td>
            <td><?= strtoupper(clean($p['payment_method'])) ?></td>
            <td><?= formatRupiah($p['amount']) ?></td>
            <td>
              <?php if ($p['payment_proof']): ?>
                <a href="<?= UPLOAD_URL . urlencode($p['payment_proof']) ?>" target="_blank" class="btn btn-sm btn-secondary">Lihat</a>
              <?php else: ?>-<?php endif; ?>
            </td>
            <td>
              <?php $sColor = ['pending' => 'orange', 'verified' => 'green', 'rejected' => 'red']; ?>
              <span class="badge badge-<?= $sColor[$p['status']] ?? 'gray' ?>"><?= clean($p['status']) ?></span>
            </td>
            <td class="action-group">
              <?php if ($p['status'] === 'pending'): ?>
                <a href="?verify=ok&id=<?= $p['id_payment'] ?>" class="btn btn-sm btn-success" data-confirm="Verifikasi pembayaran ini?">Verifikasi</a>
                <a href="?verify=reject&id=<?= $p['id_payment'] ?>" class="btn btn-sm btn-danger" data-confirm="Tolak pembayaran ini?">Tolak</a>
              <?php endif; ?>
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
    <div class="modal-header"><h3>Catat Pembayaran</h3><button class="modal-close" data-close-modal="modalCreate">✕</button></div>
    <form method="POST" id="formCreate" enctype="multipart/form-data" onsubmit="return validateForm('formCreate')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label class="form-label">Booking</label>
          <select name="id_booking" class="form-control" required>
            <option value="">-- Pilih Booking --</option>
            <?php foreach ($bookings as $b): ?>
              <option value="<?= $b['id_booking'] ?>">#<?= $b['id_booking'] ?> - <?= clean($b['customer_name']) ?> - <?= clean($b['court_name']) ?> (<?= formatRupiah($b['total_price']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Tipe Pembayaran</label>
            <select name="payment_type" class="form-control">
              <option value="dp">Down Payment (DP)</option>
              <option value="settlement">Settlement</option>
              <option value="refund">Refund</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Metode</label>
            <select name="payment_method" class="form-control">
              <option value="cash">Cash</option>
              <option value="transfer">Transfer</option>
              <option value="qris">QRIS</option>
              <option value="ewallet">E-Wallet</option>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Jumlah (Rp)</label>
            <input type="number" name="amount" class="form-control" min="0" step="1000" required>
          </div>
          <div class="form-group">
            <label class="form-label">Tanggal Bayar</label>
            <input type="datetime-local" name="payment_date" class="form-control" value="<?= date('Y-m-d\TH:i') ?>" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Bukti Pembayaran (jpg/png/pdf, maks 3MB)</label>
          <input type="file" name="payment_proof" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
        </div>
        <div class="form-group">
          <label class="form-label">Catatan</label>
          <textarea name="notes" class="form-control"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalCreate">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
