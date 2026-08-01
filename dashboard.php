<?php
require_once __DIR__ . '/config/config.php';
requireLogin();

$db = (new Database())->getConnection();

$totalCustomers = $db->query('SELECT COUNT(*) AS total FROM customers')->fetch()['total'];
$totalCourts    = $db->query('SELECT COUNT(*) AS total FROM courts')->fetch()['total'];

$stmt = $db->prepare("SELECT COUNT(*) AS total FROM bookings WHERE DATE(start_datetime) = CURDATE() AND status != 'cancelled'");
$stmt->execute();
$todayBookings = $stmt->fetch()['total'];

$stmt = $db->prepare("SELECT COALESCE(SUM(amount),0) AS total FROM payments WHERE status = 'verified' AND MONTH(payment_date) = MONTH(CURDATE()) AND YEAR(payment_date) = YEAR(CURDATE())");
$stmt->execute();
$monthRevenue = $stmt->fetch()['total'];

$stmt = $db->prepare("SELECT * FROM events WHERE end_datetime >= NOW() ORDER BY start_datetime ASC LIMIT 5");
$stmt->execute();
$upcomingEvents = $stmt->fetchAll();

$stmt = $db->prepare("
  SELECT b.*, c.customer_name, co.court_name
  FROM bookings b
  JOIN customers c ON c.id_customer = b.id_customer
  JOIN courts co ON co.id_court = b.id_court
  WHERE DATE(b.start_datetime) = CURDATE()
  ORDER BY b.start_datetime ASC
  LIMIT 10
");
$stmt->execute();
$todayList = $stmt->fetchAll();

$pageTitle = 'Dashboard';
include __DIR__ . '/includes/header.php';
?>

<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-icon blue">☺</div>
    <div>
      <div class="stat-value"><?= (int) $totalCustomers ?></div>
      <div class="stat-label">Total Customers</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon green">▣</div>
    <div>
      <div class="stat-value"><?= (int) $totalCourts ?></div>
      <div class="stat-label">Total Courts</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon orange">▤</div>
    <div>
      <div class="stat-value"><?= (int) $todayBookings ?></div>
      <div class="stat-label">Today's Booking</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon red">$</div>
    <div>
      <div class="stat-value"><?= formatRupiah($monthRevenue) ?></div>
      <div class="stat-label">Revenue (This Month)</div>
    </div>
  </div>
</div>

<div class="form-row" style="grid-template-columns: 2fr 1fr; align-items:start;">
  <div class="card">
    <div class="card-header"><h3>Today's Bookings</h3></div>
    <div class="card-body" style="padding:0;">
      <div class="table-wrapper">
        <table>
          <thead>
            <tr><th>Time</th><th>Customer</th><th>Court</th><th>Status</th><th>Total</th></tr>
          </thead>
          <tbody>
          <?php if (empty($todayList)): ?>
            <tr><td colspan="5"><div class="empty-state">Tidak ada booking hari ini.</div></td></tr>
          <?php else: foreach ($todayList as $b): ?>
            <tr>
              <td><?= date('H:i', strtotime($b['start_datetime'])) ?> - <?= date('H:i', strtotime($b['end_datetime'])) ?></td>
              <td><?= clean($b['customer_name']) ?></td>
              <td><?= clean($b['court_name']) ?></td>
              <td>
                <?php
                $statusColor = ['pending' => 'orange', 'confirmed' => 'blue', 'rescheduled' => 'orange', 'cancelled' => 'red', 'completed' => 'green'];
                $color = $statusColor[$b['status']] ?? 'gray';
                ?>
                <span class="badge badge-<?= $color ?>"><?= clean($b['status']) ?></span>
              </td>
              <td><?= formatRupiah($b['total_price']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><h3>Upcoming Events</h3></div>
    <div class="card-body">
      <?php if (empty($upcomingEvents)): ?>
        <div class="empty-state">Belum ada event mendatang.</div>
      <?php else: foreach ($upcomingEvents as $ev): ?>
        <div style="padding:10px 0; border-bottom:1px solid var(--gray-100);">
          <div class="font-bold"><?= clean($ev['event_name']) ?></div>
          <div class="text-muted" style="font-size:12px;">
            <?= ucfirst(clean($ev['event_type'])) ?> · <?= formatDateTime($ev['start_datetime']) ?>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
