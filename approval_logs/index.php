<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

$actionFlt = clean($_GET['action'] ?? '');
$where = '';
$params = [];
if ($actionFlt !== '') {
    $where = 'WHERE al.action = :action';
    $params[':action'] = $actionFlt;
}

$stmt = $db->prepare("
  SELECT al.*, u.full_name, b.id_booking, c.customer_name, co.court_name
  FROM approval_logs al
  JOIN users u ON u.id_user = al.id_user
  JOIN bookings b ON b.id_booking = al.id_booking
  JOIN customers c ON c.id_customer = b.id_customer
  JOIN courts co ON co.id_court = b.id_court
  $where
  ORDER BY al.approved_at DESC
  LIMIT 100
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'Approval Logs';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Log Persetujuan (Audit Trail)</h3>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="filter-group">
        <select name="action" onchange="this.form.submit()">
          <option value="">Semua Aksi</option>
          <option value="approve_cancellation" <?= $actionFlt === 'approve_cancellation' ? 'selected' : '' ?>>Approve Cancellation</option>
          <option value="reject_cancellation" <?= $actionFlt === 'reject_cancellation' ? 'selected' : '' ?>>Reject Cancellation</option>
          <option value="reschedule" <?= $actionFlt === 'reschedule' ? 'selected' : '' ?>>Reschedule</option>
          <option value="confirm_booking" <?= $actionFlt === 'confirm_booking' ? 'selected' : '' ?>>Confirm Booking</option>
        </select>
      </div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Waktu</th><th>Booking</th><th>Customer</th><th>Aksi</th><th>Oleh</th><th>Alasan</th></tr></thead>
        <tbody>
        <?php if (empty($logs)): ?>
          <tr><td colspan="6"><div class="empty-state">Belum ada log persetujuan.</div></td></tr>
        <?php else: foreach ($logs as $l): ?>
          <tr>
            <td><?= formatDateTime($l['approved_at']) ?></td>
            <td>#<?= $l['id_booking'] ?> - <?= clean($l['court_name']) ?></td>
            <td><?= clean($l['customer_name']) ?></td>
            <td>
              <?php $aColor = ['approve_cancellation' => 'green', 'reject_cancellation' => 'red', 'reschedule' => 'orange', 'confirm_booking' => 'blue']; ?>
              <span class="badge badge-<?= $aColor[$l['action']] ?? 'gray' ?>"><?= str_replace('_', ' ', clean($l['action'])) ?></span>
            </td>
            <td><?= clean($l['full_name']) ?></td>
            <td><?= clean($l['reason'] ?: '-') ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
