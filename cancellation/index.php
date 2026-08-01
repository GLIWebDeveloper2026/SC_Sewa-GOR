<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

/* Create cancellation request */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token tidak valid.');
        redirect('cancellation/index.php');
    }
    $bookingId = (int) ($_POST['id_booking'] ?? 0);
    $reason    = clean($_POST['reason'] ?? '');
    $refund    = (float) ($_POST['refund_amount'] ?? 0);

    if ($bookingId <= 0 || empty($reason)) {
        setFlash('error', 'Booking dan alasan wajib diisi.');
        redirect('cancellation/index.php');
    }

    $stmt = $db->prepare("
        INSERT INTO cancellation_requests (id_booking, reason, refund_amount, status)
        VALUES (:booking, :reason, :refund, 'pending')
    ");
    $stmt->execute([':booking' => $bookingId, ':reason' => $reason, ':refund' => $refund]);
    setFlash('success', 'Permintaan pembatalan berhasil diajukan, menunggu persetujuan admin.');
    redirect('cancellation/index.php');
}

/* Approve / reject (admin only) */
if (isset($_GET['decision']) && isset($_GET['id'])) {
    requireAdmin();
    $id = (int) $_GET['id'];
    $decision = $_GET['decision'] === 'approve' ? 'approved' : 'rejected';

    $stmt = $db->prepare('SELECT * FROM cancellation_requests WHERE id_cancellation_request = :id');
    $stmt->execute([':id' => $id]);
    $request = $stmt->fetch();

    if ($request) {
        $db->beginTransaction();
        try {
            $upd = $db->prepare("UPDATE cancellation_requests SET status = :status, id_user = :user, approved_at = NOW() WHERE id_cancellation_request = :id");
            $upd->execute([':status' => $decision, ':user' => $_SESSION['user_id'], ':id' => $id]);

            if ($decision === 'approved') {
                $updBooking = $db->prepare("UPDATE bookings SET status = 'cancelled' WHERE id_booking = :id");
                $updBooking->execute([':id' => $request['id_booking']]);
            }

            $log = $db->prepare("
                INSERT INTO approval_logs (id_booking, id_user, action, reason, approved_at)
                VALUES (:booking, :user, :action, :reason, NOW())
            ");
            $log->execute([
                ':booking' => $request['id_booking'], ':user' => $_SESSION['user_id'],
                ':action' => $decision === 'approved' ? 'approve_cancellation' : 'reject_cancellation',
                ':reason' => $request['reason'],
            ]);

            $db->commit();
            setFlash('success', 'Permintaan pembatalan berhasil ' . ($decision === 'approved' ? 'disetujui' : 'ditolak') . '.');
        } catch (Exception $e) {
            $db->rollBack();
            setFlash('error', 'Gagal memproses permintaan.');
        }
    }
    redirect('cancellation/index.php');
}

$statusFlt = clean($_GET['status'] ?? '');
$where = '';
$params = [];
if ($statusFlt !== '') {
    $where = 'WHERE cr.status = :status';
    $params[':status'] = $statusFlt;
}

$stmt = $db->prepare("
  SELECT cr.*, b.start_datetime, b.total_price, c.customer_name, co.court_name
  FROM cancellation_requests cr
  JOIN bookings b ON b.id_booking = cr.id_booking
  JOIN customers c ON c.id_customer = b.id_customer
  JOIN courts co ON co.id_court = b.id_court
  $where
  ORDER BY cr.requested_at DESC
");
$stmt->execute($params);
$requests = $stmt->fetchAll();

$bookings = $db->query("
  SELECT b.id_booking, b.total_price, b.start_datetime, c.customer_name, co.court_name
  FROM bookings b
  JOIN customers c ON c.id_customer = b.id_customer
  JOIN courts co ON co.id_court = b.id_court
  WHERE b.status NOT IN ('cancelled')
  ORDER BY b.start_datetime DESC
")->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Cancellation Requests';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Permintaan Pembatalan</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Ajukan Pembatalan</button>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="filter-group">
        <select name="status" onchange="this.form.submit()">
          <option value="">Semua Status</option>
          <option value="pending" <?= $statusFlt === 'pending' ? 'selected' : '' ?>>Pending</option>
          <option value="approved" <?= $statusFlt === 'approved' ? 'selected' : '' ?>>Approved</option>
          <option value="rejected" <?= $statusFlt === 'rejected' ? 'selected' : '' ?>>Rejected</option>
        </select>
      </div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Customer</th><th>Lapangan</th><th>Alasan</th><th>Refund</th><th>Status</th><th>Diajukan</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (empty($requests)): ?>
          <tr><td colspan="7"><div class="empty-state">Belum ada permintaan pembatalan.</div></td></tr>
        <?php else: foreach ($requests as $r): ?>
          <tr>
            <td class="font-bold"><?= clean($r['customer_name']) ?></td>
            <td><?= clean($r['court_name']) ?></td>
            <td><?= clean($r['reason']) ?></td>
            <td><?= formatRupiah($r['refund_amount']) ?></td>
            <td>
              <?php $sColor = ['pending' => 'orange', 'approved' => 'green', 'rejected' => 'red']; ?>
              <span class="badge badge-<?= $sColor[$r['status']] ?? 'gray' ?>"><?= clean($r['status']) ?></span>
            </td>
            <td><?= formatDateTime($r['requested_at']) ?></td>
            <td class="action-group">
              <?php if ($r['status'] === 'pending' && ($_SESSION['role'] ?? '') === 'admin'): ?>
                <a href="?decision=approve&id=<?= $r['id_cancellation_request'] ?>" class="btn btn-sm btn-success" data-confirm="Setujui pembatalan ini?">Setujui</a>
                <a href="?decision=reject&id=<?= $r['id_cancellation_request'] ?>" class="btn btn-sm btn-danger" data-confirm="Tolak pembatalan ini?">Tolak</a>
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
    <div class="modal-header"><h3>Ajukan Pembatalan</h3><button class="modal-close" data-close-modal="modalCreate">✕</button></div>
    <form method="POST" id="formCreate" onsubmit="return validateForm('formCreate')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label class="form-label">Booking</label>
          <select name="id_booking" class="form-control" required>
            <option value="">-- Pilih Booking --</option>
            <?php foreach ($bookings as $b): ?>
              <option value="<?= $b['id_booking'] ?>">#<?= $b['id_booking'] ?> - <?= clean($b['customer_name']) ?> - <?= clean($b['court_name']) ?> (<?= formatDateTime($b['start_datetime']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Alasan Pembatalan</label>
          <textarea name="reason" class="form-control" required></textarea>
          <span class="form-error" data-for="reason"></span>
        </div>
        <div class="form-group">
          <label class="form-label">Jumlah Refund (Rp)</label>
          <input type="number" name="refund_amount" class="form-control" min="0" step="1000" value="0">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalCreate">Batal</button>
        <button type="submit" class="btn btn-primary">Ajukan</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
