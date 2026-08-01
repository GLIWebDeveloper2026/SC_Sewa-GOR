<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/availability.php';
requireLogin();

$db = (new Database())->getConnection();

$weekdayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', "Jum'at", 'Sabtu'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token tidak valid.');
        redirect('recurring/index.php');
    }

    $customerId = (int) ($_POST['id_customer'] ?? 0);
    $courtId    = (int) ($_POST['id_court'] ?? 0);
    $weekday    = (int) ($_POST['weekday'] ?? 0);
    $startTime  = clean($_POST['start_time'] ?? '');
    $endTime    = clean($_POST['end_time'] ?? '');
    $startDate  = clean($_POST['start_date'] ?? '');
    $endDate    = clean($_POST['end_date'] ?? '');

    if ($customerId <= 0 || $courtId <= 0 || $weekday < 0 || $weekday > 6 || empty($startTime) || empty($endTime) || empty($startDate) || empty($endDate)) {
        setFlash('error', 'Semua field wajib diisi.');
        redirect('recurring/index.php');
    }

    if (strtotime($endDate) < strtotime($startDate) || strtotime($endTime) <= strtotime($startTime)) {
        setFlash('error', 'Tanggal selesai harus setelah tanggal mulai dan jam selesai harus setelah jam mulai.');
        redirect('recurring/index.php');
    }

    $excludeRecurringId = $_POST['action'] === 'update' ? (int) ($_POST['id_recurring_booking'] ?? 0) : null;
    if (recurringHasConflict($db, $courtId, $weekday, $startTime, $endTime, $startDate, $endDate, $excludeRecurringId)) {
        setFlash('error', 'Recurring booking tidak dapat disimpan karena salah satu jadwalnya berbenturan dengan booking, recurring booking, atau event.');
        redirect('recurring/index.php');
    }

    if ($_POST['action'] === 'create') {
        $stmt = $db->prepare("
            INSERT INTO recurring_bookings (id_customer, id_court, weekday, start_time, end_time, start_date, end_date, status)
            VALUES (:customer, :court, :weekday, :start, :end, :sdate, :edate, 'active')
        ");
        $stmt->execute([
            ':customer' => $customerId, ':court' => $courtId, ':weekday' => $weekday,
            ':start' => $startTime, ':end' => $endTime, ':sdate' => $startDate, ':edate' => $endDate,
        ]);
        setFlash('success', 'Recurring booking berhasil dibuat.');
    } elseif ($_POST['action'] === 'update') {
        $id = (int) ($_POST['id_recurring_booking'] ?? 0);
        $stmt = $db->prepare("
            UPDATE recurring_bookings SET id_customer = :customer, id_court = :court, weekday = :weekday,
              start_time = :start, end_time = :end, start_date = :sdate, end_date = :edate
            WHERE id_recurring_booking = :id
        ");
        $stmt->execute([
            ':customer' => $customerId, ':court' => $courtId, ':weekday' => $weekday,
            ':start' => $startTime, ':end' => $endTime, ':sdate' => $startDate, ':edate' => $endDate, ':id' => $id,
        ]);
        setFlash('success', 'Recurring booking berhasil diperbarui.');
    }
    redirect('recurring/index.php');
}

/* Add exception (skip / reschedule / cancel a specific date) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_exception'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token tidak valid.');
        redirect('recurring/index.php');
    }
    $recurringId = (int) $_POST['id_recurring_booking'];
    $excDate     = clean($_POST['exception_date']);
    $excAction   = clean($_POST['exception_action']);
    $reason      = clean($_POST['reason'] ?? '');

    $stmt = $db->prepare('INSERT INTO recurring_exceptions (id_recurring_booking, exception_date, action, reason) VALUES (:rb, :date, :action, :reason)');
    $stmt->execute([':rb' => $recurringId, ':date' => $excDate, ':action' => $excAction, ':reason' => $reason]);
    setFlash('success', 'Pengecualian tanggal berhasil ditambahkan.');
    redirect('recurring/index.php');
}

if (isset($_GET['stop'])) {
    $id = (int) $_GET['stop'];
    $stmt = $db->prepare("UPDATE recurring_bookings SET status = 'inactive' WHERE id_recurring_booking = :id");
    $stmt->execute([':id' => $id]);
    setFlash('success', 'Recurring booking dihentikan.');
    redirect('recurring/index.php');
}

if (isset($_GET['delete'])) {
    $stmt = $db->prepare('DELETE FROM recurring_bookings WHERE id_recurring_booking = :id');
    $stmt->execute([':id' => (int) $_GET['delete']]);
    setFlash('success', 'Recurring booking berhasil dihapus.');
    redirect('recurring/index.php');
}

$stmt = $db->prepare("
  SELECT rb.*, c.customer_name, co.court_name
  FROM recurring_bookings rb
  JOIN customers c ON c.id_customer = rb.id_customer
  JOIN courts co ON co.id_court = rb.id_court
  ORDER BY rb.created_at DESC
");
$stmt->execute();
$recurrings = $stmt->fetchAll();

$customers = $db->query('SELECT * FROM customers ORDER BY customer_name')->fetchAll();
$courts    = $db->query("SELECT * FROM courts WHERE status = 'active' ORDER BY court_name")->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Recurring Booking';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Recurring Booking</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Tambah Recurring</button>
  </div>
  <div class="card-body">
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Customer</th><th>Lapangan</th><th>Hari</th><th>Jam</th><th>Periode</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (empty($recurrings)): ?>
          <tr><td colspan="7"><div class="empty-state">Belum ada recurring booking.</div></td></tr>
        <?php else: foreach ($recurrings as $r): ?>
          <tr>
            <td class="font-bold"><?= clean($r['customer_name']) ?></td>
            <td><?= clean($r['court_name']) ?></td>
            <td><?= $weekdayNames[$r['weekday']] ?></td>
            <td><?= substr($r['start_time'], 0, 5) ?> - <?= substr($r['end_time'], 0, 5) ?></td>
            <td><?= formatDateTime($r['start_date'], false) ?> s/d <?= formatDateTime($r['end_date'], false) ?></td>
            <td>
              <?php $sColor = ['active' => 'green', 'inactive' => 'gray']; ?>
              <span class="badge badge-<?= $sColor[$r['status']] ?? 'gray' ?>"><?= $r['status'] === 'inactive' ? 'Tidak aktif' : 'Aktif' ?></span>
            </td>
            <td class="action-group">
              <button class="btn btn-sm btn-secondary" onclick='openExceptionModal(<?= $r['id_recurring_booking'] ?>)'>+ Exception</button>
              <?php if ($r['status'] === 'active'): ?>
                <a href="?stop=<?= $r['id_recurring_booking'] ?>" class="btn btn-sm btn-danger" data-confirm="Hentikan recurring booking ini?">Stop</a>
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
    <div class="modal-header"><h3>Tambah Recurring Booking</h3><button class="modal-close" data-close-modal="modalCreate">✕</button></div>
    <form method="POST" id="formCreate" onsubmit="return validateForm('formCreate')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label class="form-label">Customer</label>
          <select name="id_customer" class="form-control" required>
            <option value="">-- Pilih Customer --</option>
            <?php foreach ($customers as $cu): ?>
              <option value="<?= $cu['id_customer'] ?>"><?= clean($cu['customer_name']) ?></option>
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
        <div class="form-group">
          <label class="form-label">Hari</label>
          <select name="weekday" class="form-control" required>
            <?php foreach ($weekdayNames as $idx => $name): ?>
              <option value="<?= $idx ?>"><?= $name ?></option>
            <?php endforeach; ?>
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
            <label class="form-label">Tanggal Mulai</label>
            <input type="date" name="start_date" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Tanggal Selesai</label>
            <input type="date" name="end_date" class="form-control" required>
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

<div class="modal-overlay" id="modalException">
  <div class="modal-box">
    <div class="modal-header"><h3>Tambah Pengecualian Tanggal</h3><button class="modal-close" data-close-modal="modalException">✕</button></div>
    <form method="POST" id="formException">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="add_exception" value="1">
        <input type="hidden" name="id_recurring_booking" id="excRecurringId">
        <div class="form-group">
          <label class="form-label">Tanggal</label>
          <input type="date" name="exception_date" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Aksi</label>
          <select name="exception_action" class="form-control">
            <option value="skip">Skip (lewati tanggal ini)</option>
            <option value="reschedule">Reschedule</option>
            <option value="cancel">Cancel</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Alasan</label>
          <textarea name="reason" class="form-control"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalException">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script>
function openExceptionModal(id) {
  document.getElementById('excRecurringId').value = id;
  openModal('modalException');
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
