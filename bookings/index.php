<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/availability.php';
requireLogin();

$db = (new Database())->getConnection();

/**
 * Find the best matching pricing rule for a court + start time (highest priority wins).
 */
function findPricingRule(PDO $db, int $courtTypeId, string $startDateTime): ?array
{
  $ts = strtotime($startDateTime);
  $time = date('H:i:s', $ts);
  $dow = (int) date('w', $ts); // 0 = Sunday
  $dayType = ($dow === 0 || $dow === 6) ? 'weekend' : 'weekday';

  $stmt = $db->prepare("
        SELECT * FROM pricing_rules
        WHERE id_court_type = :type
          AND day_type = :day_type
          AND :time BETWEEN start_time AND end_time
        ORDER BY priority DESC
        LIMIT 1
    ");
  $stmt->execute([':type' => $courtTypeId, ':day_type' => $dayType, ':time' => $time]);
  $rule = $stmt->fetch();
  return $rule ?: null;
}

/* ---------- Handle Create / Update ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('error', 'Token tidak valid.');
    redirect('bookings/index.php');
  }

  $customerId = (int) ($_POST['id_customer'] ?? 0);
  $courtId    = (int) ($_POST['id_court'] ?? 0);
  $start      = clean($_POST['start_datetime'] ?? '');
  $end        = clean($_POST['end_datetime'] ?? '');
  $notes      = clean($_POST['notes'] ?? '');

  if ($customerId <= 0 || $courtId <= 0 || empty($start) || empty($end)) {
    setFlash('error', 'Semua field wajib diisi.');
    redirect('bookings/index.php');
  }
  if (strtotime($end) <= strtotime($start)) {
    setFlash('error', 'Waktu selesai harus setelah waktu mulai.');
    redirect('bookings/index.php');
  }

  $excludeId = $_POST['action'] === 'update' ? (int) ($_POST['id_booking'] ?? 0) : null;
  if (hasCourtOverlap($db, $courtId, $start, $end, $excludeId)) {
    setFlash(
      'error',
      'Lapangan tidak tersedia karena jadwal berbenturan dengan booking, recurring booking, atau event.'
    );
    redirect('bookings/index.php');
  }

  $stmtCourt = $db->prepare('SELECT id_court_type FROM courts WHERE id_court = :id');
  $stmtCourt->execute([':id' => $courtId]);
  $courtType = $stmtCourt->fetch()['id_court_type'] ?? null;

  $rule = $courtType ? findPricingRule($db, (int) $courtType, $start) : null;
  $pricePerHour = $rule['price'] ?? 0;
  $duration = round((strtotime($end) - strtotime($start)) / 3600, 2);
  $totalPrice = $duration * $pricePerHour;

  if ($_POST['action'] === 'create') {
    $stmt = $db->prepare("
            INSERT INTO bookings (id_customer, id_court, id_pricing_rule, id_user, booking_type, start_datetime, end_datetime, duration, price_per_hour, total_price, status, notes)
            VALUES (:customer, :court, :rule, :user, 'regular', :start, :end, :duration, :price, :total, 'confirmed', :notes)
        ");
    $stmt->execute([
      ':customer' => $customerId,
      ':court' => $courtId,
      ':rule' => $rule['id_pricing_rule'] ?? null,
      ':user' => $_SESSION['user_id'],
      ':start' => $start,
      ':end' => $end,
      ':duration' => $duration,
      ':price' => $pricePerHour,
      ':total' => $totalPrice,
      ':notes' => $notes,
    ]);
    setFlash('success', 'Booking berhasil dibuat. Total: ' . formatRupiah($totalPrice));
  } elseif ($_POST['action'] === 'update') {
    $id = (int) ($_POST['id_booking'] ?? 0);
    $stmt = $db->prepare("
            UPDATE bookings SET id_customer = :customer, id_court = :court, start_datetime = :start,
              end_datetime = :end, duration = :duration, notes = :notes
            WHERE id_booking = :id
        ");
    $stmt->execute([
      ':customer' => $customerId,
      ':court' => $courtId,
      ':start' => $start,
      ':end' => $end,
      ':duration' => $duration,
      ':notes' => $notes,
      ':id' => $id,
    ]);
    setFlash('success', 'Booking berhasil diperbarui.');
  }
  redirect('bookings/index.php');
}

/* ---------- Handle Status Change ---------- */
if (isset($_GET['status']) && isset($_GET['id'])) {
  $id = (int) $_GET['id'];
  $status = clean($_GET['status']);
  $allowed = ['pending', 'confirmed', 'rescheduled', 'cancelled', 'completed'];
  if (in_array($status, $allowed, true)) {
    $stmt = $db->prepare('UPDATE bookings SET status = :status WHERE id_booking = :id');
    $stmt->execute([':status' => $status, ':id' => $id]);
    setFlash('success', 'Status booking berhasil diubah menjadi ' . $status . '.');
  }
  redirect('bookings/index.php');
}

/* ---------- Search & Filter ---------- */
$search    = clean($_GET['search'] ?? '');
$statusFlt = clean($_GET['status'] ?? '');
$dateFlt   = clean($_GET['date'] ?? '');

$where = [];
$params = [];
if ($search !== '') {
  $where[] = '(c.customer_name LIKE :search OR co.court_name LIKE :search)';
  $params[':search'] = '%' . $search . '%';
}
if ($statusFlt !== '') {
  $where[] = 'b.status = :status';
  $params[':status'] = $statusFlt;
}
if ($dateFlt !== '') {
  $where[] = 'DATE(b.start_datetime) = :date';
  $params[':date'] = $dateFlt;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("
  SELECT b.*, c.customer_name, co.court_name
  FROM bookings b
  JOIN customers c ON c.id_customer = b.id_customer
  JOIN courts co ON co.id_court = b.id_court
  $whereSql
  ORDER BY b.start_datetime DESC
  LIMIT 50
");
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$customers = $db->query('SELECT * FROM customers ORDER BY customer_name')->fetchAll();
$courts    = $db->query("SELECT * FROM courts WHERE status = 'active' ORDER BY court_name")->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Bookings';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Data Booking</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Buat Booking</button>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="search-box">
        <span class="icon">🔍</span>
        <input type="text" name="search" placeholder="Cari customer / lapangan..." value="<?= clean($search) ?>">
      </div>
      <div class="filter-group">
        <input type="date" name="date" value="<?= clean($dateFlt) ?>" onchange="this.form.submit()">
        <select name="status" onchange="this.form.submit()">
          <option value="">Semua Status</option>
          <option value="pending" <?= $statusFlt === 'pending' ? 'selected' : '' ?>>Pending</option>
          <option value="confirmed" <?= $statusFlt === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
          <option value="rescheduled" <?= $statusFlt === 'rescheduled' ? 'selected' : '' ?>>Rescheduled</option>
          <option value="completed" <?= $statusFlt === 'completed' ? 'selected' : '' ?>>Completed</option>
          <option value="cancelled" <?= $statusFlt === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
      </div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead>
          <tr>
            <th>Waktu</th>
            <th>Customer</th>
            <th>Lapangan</th>
            <th>Durasi</th>
            <th>Total</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($bookings)): ?>
            <tr>
              <td colspan="7">
                <div class="empty-state">Belum ada data booking.</div>
              </td>
            </tr>
            <?php else: foreach ($bookings as $b): ?>
              <tr>
                <td><?= formatDateTime($b['start_datetime']) ?></td>
                <td><?= clean($b['customer_name']) ?></td>
                <td><?= clean($b['court_name']) ?></td>
                <td><?= $b['duration'] ?> jam</td>
                <td><?= formatRupiah($b['total_price']) ?></td>
                <td>
                  <?php $sColor = ['pending' => 'orange', 'confirmed' => 'blue', 'rescheduled' => 'orange', 'cancelled' => 'red', 'completed' => 'green']; ?>
                  <span class="badge badge-<?= $sColor[$b['status']] ?? 'gray' ?>"><?= clean($b['status']) ?></span>
                </td>
                <td class="action-group">
                  <button class="btn btn-sm btn-secondary" onclick='openEditModalBooking(<?= json_encode($b, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                  <?php if ($b['status'] !== 'completed' && $b['status'] !== 'cancelled'): ?>
                    <a href="?status=completed&id=<?= $b['id_booking'] ?>" class="btn btn-sm btn-success" data-confirm="Tandai booking ini sebagai selesai?">Selesai</a>
                  <?php endif; ?>
                </td>
              </tr>
          <?php endforeach;
          endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalCreate">
  <div class="modal-box modal-lg">
    <div class="modal-header">
      <h3>Buat Booking Baru</h3><button class="modal-close" data-close-modal="modalCreate">✕</button>
    </div>
    <form method="POST" id="formCreate" onsubmit="return validateForm('formCreate')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Customer</label>
            <select name="id_customer" class="form-control" required>
              <option value="">-- Pilih Customer --</option>
              <?php foreach ($customers as $cu): ?>
                <option value="<?= $cu['id_customer'] ?>"><?= clean($cu['customer_name']) ?> (<?= clean($cu['phone']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Lapangan</label>
            <select name="id_court" class="form-control" required>
              <option value="">-- Pilih Lapangan --</option>
              <?php foreach ($courts as $co): ?>
                <option value="<?= $co['id_court'] ?>"><?= clean($co['court_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Mulai</label>
            <input type="datetime-local" name="start_datetime" id="createStart" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Selesai</label>
            <input type="datetime-local" name="end_datetime" id="createEnd" class="form-control" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Catatan</label>
          <textarea name="notes" class="form-control"></textarea>
        </div>
        <p class="form-hint">Harga dihitung otomatis berdasarkan aturan harga (dynamic pricing) dan tidak akan berubah setelah booking dibuat.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalCreate">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Booking</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="modalEdit">
  <div class="modal-box modal-lg">
    <div class="modal-header">
      <h3>Edit Booking</h3><button class="modal-close" data-close-modal="modalEdit">✕</button>
    </div>
    <form method="POST" id="formEdit" onsubmit="return validateForm('formEdit')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id_booking">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Customer</label>
            <select name="id_customer" class="form-control" required>
              <?php foreach ($customers as $cu): ?>
                <option value="<?= $cu['id_customer'] ?>"><?= clean($cu['customer_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Lapangan</label>
            <select name="id_court" class="form-control" required>
              <?php foreach ($courts as $co): ?>
                <option value="<?= $co['id_court'] ?>"><?= clean($co['court_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Mulai</label>
            <input type="datetime-local" name="start_datetime" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Selesai</label>
            <input type="datetime-local" name="end_datetime" class="form-control" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Catatan</label>
          <textarea name="notes" class="form-control"></textarea>
        </div>
        <p class="form-hint">Harga per jam tetap sesuai booking awal dan tidak berubah saat edit.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalEdit">Batal</button>
        <button type="submit" class="btn btn-primary">Update</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openEditModalBooking(data) {
    document.querySelector('#modalEdit [name="id_booking"]').value = data.id_booking;
    document.querySelector('#modalEdit [name="id_customer"]').value = data.id_customer;
    document.querySelector('#modalEdit [name="id_court"]').value = data.id_court;
    document.querySelector('#modalEdit [name="start_datetime"]').value = data.start_datetime.replace(' ', 'T').substring(0, 16);
    document.querySelector('#modalEdit [name="end_datetime"]').value = data.end_datetime.replace(' ', 'T').substring(0, 16);
    document.querySelector('#modalEdit [name="notes"]').value = data.notes || '';
    openModal('modalEdit');
  }
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
