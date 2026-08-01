<?php
require_once __DIR__ . '/../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Token tidak valid.');
        redirect('events/index.php');
    }

    $eventName = clean($_POST['event_name'] ?? '');
    $eventType = clean($_POST['event_type'] ?? '');
    $start     = clean($_POST['start_datetime'] ?? '');
    $end       = clean($_POST['end_datetime'] ?? '');
    $desc      = clean($_POST['description'] ?? '');
    $courtIds  = array_map('intval', $_POST['court_ids'] ?? []);

    if (empty($eventName) || empty($eventType) || empty($start) || empty($end) || empty($courtIds)) {
        setFlash('error', 'Semua field dan minimal satu lapangan wajib diisi.');
        redirect('events/index.php');
    }

    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT INTO events (event_name, event_type, start_datetime, end_datetime, description) VALUES (:name, :type, :start, :end, :desc)');
        $stmt->execute([':name' => $eventName, ':type' => $eventType, ':start' => $start, ':end' => $end, ':desc' => $desc]);
        $eventId = $db->lastInsertId();

        foreach ($courtIds as $courtId) {
            $stmt = $db->prepare('INSERT INTO event_courts (id_event, id_court) VALUES (:event, :court)');
            $stmt->execute([':event' => $eventId, ':court' => $courtId]);

            /* Tournament / maintenance / holiday takes priority: reschedule conflicting bookings */
            $stmt = $db->prepare("
                SELECT id_booking FROM bookings
                WHERE id_court = :court
                  AND status NOT IN ('cancelled', 'rescheduled')
                  AND start_datetime < :end AND end_datetime > :start
            ");
            $stmt->execute([':court' => $courtId, ':start' => $start, ':end' => $end]);
            $affected = $stmt->fetchAll();

            foreach ($affected as $row) {
                $upd = $db->prepare("UPDATE bookings SET status = 'rescheduled', id_event = :event WHERE id_booking = :id");
                $upd->execute([':event' => $eventId, ':id' => $row['id_booking']]);

                $log = $db->prepare("
                    INSERT INTO approval_logs (id_booking, id_user, action, reason, approved_at)
                    VALUES (:booking, :user, 'reschedule', :reason, NOW())
                ");
                $log->execute([
                    ':booking' => $row['id_booking'], ':user' => $_SESSION['user_id'],
                    ':reason' => "Rescheduled otomatis karena event '{$eventName}' ({$eventType}) memiliki prioritas lebih tinggi.",
                ]);
            }
        }

        $db->commit();
        setFlash('success', 'Event berhasil dibuat. Booking yang tumpang tindih otomatis di-reschedule.');
    } catch (Exception $e) {
        $db->rollBack();
        setFlash('error', 'Gagal membuat event: ' . $e->getMessage());
    }
    redirect('events/index.php');
}

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $stmt = $db->prepare('DELETE FROM events WHERE id_event = :id');
    $stmt->execute([':id' => $id]);
    setFlash('success', 'Event berhasil dihapus.');
    redirect('events/index.php');
}

$typeFlt = clean($_GET['type'] ?? '');
$where = '';
$params = [];
if ($typeFlt !== '') {
    $where = 'WHERE event_type = :type';
    $params[':type'] = $typeFlt;
}
$stmt = $db->prepare("SELECT * FROM events $where ORDER BY start_datetime DESC");
$stmt->execute($params);
$events = $stmt->fetchAll();

foreach ($events as &$ev) {
    $stmt = $db->prepare("
        SELECT co.court_name FROM event_courts ec
        JOIN courts co ON co.id_court = ec.id_court
        WHERE ec.id_event = :id
    ");
    $stmt->execute([':id' => $ev['id_event']]);
    $ev['court_names'] = implode(', ', array_column($stmt->fetchAll(), 'court_name'));
}
unset($ev);

$courts = $db->query('SELECT * FROM courts ORDER BY court_name')->fetchAll();

$csrfToken = generateCsrfToken();
$pageTitle = 'Events';
include __DIR__ . '/../includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <h3>Data Event (Tournament / Maintenance / Holiday)</h3>
    <button class="btn btn-primary" data-open-modal="modalCreate">+ Tambah Event</button>
  </div>
  <div class="card-body">
    <form method="GET" class="toolbar">
      <div class="filter-group">
        <select name="type" onchange="this.form.submit()">
          <option value="">Semua Tipe</option>
          <option value="tournament" <?= $typeFlt === 'tournament' ? 'selected' : '' ?>>Tournament</option>
          <option value="maintenance" <?= $typeFlt === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
          <option value="holiday" <?= $typeFlt === 'holiday' ? 'selected' : '' ?>>Holiday</option>
        </select>
      </div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Nama Event</th><th>Tipe</th><th>Lapangan</th><th>Mulai</th><th>Selesai</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (empty($events)): ?>
          <tr><td colspan="6"><div class="empty-state">Belum ada event.</div></td></tr>
        <?php else: foreach ($events as $ev): ?>
          <tr>
            <td class="font-bold"><?= clean($ev['event_name']) ?></td>
            <td>
              <?php $tColor = ['tournament' => 'red', 'maintenance' => 'orange', 'holiday' => 'blue']; ?>
              <span class="badge badge-<?= $tColor[$ev['event_type']] ?? 'gray' ?>"><?= clean($ev['event_type']) ?></span>
            </td>
            <td><?= clean($ev['court_names']) ?: '-' ?></td>
            <td><?= formatDateTime($ev['start_datetime']) ?></td>
            <td><?= formatDateTime($ev['end_datetime']) ?></td>
            <td class="action-group">
              <a href="?delete=<?= $ev['id_event'] ?>" class="btn btn-sm btn-danger" data-confirm="Hapus event <?= clean($ev['event_name']) ?>?">Hapus</a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalCreate">
  <div class="modal-box modal-lg">
    <div class="modal-header"><h3>Tambah Event</h3><button class="modal-close" data-close-modal="modalCreate">✕</button></div>
    <form method="POST" id="formCreate" onsubmit="return validateForm('formCreate')">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label class="form-label">Nama Event</label>
          <input type="text" name="event_name" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Tipe Event</label>
          <select name="event_type" class="form-control" required>
            <option value="tournament">Tournament (prioritas tertinggi)</option>
            <option value="maintenance">Maintenance</option>
            <option value="holiday">Holiday</option>
          </select>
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
          <label class="form-label">Lapangan Terpengaruh</label>
          <div style="max-height:160px; overflow-y:auto; border:1px solid var(--gray-300); border-radius:8px; padding:10px;">
            <?php foreach ($courts as $co): ?>
              <label class="form-label" style="font-weight:400; display:block; margin-bottom:6px;">
                <input type="checkbox" name="court_ids[]" value="<?= $co['id_court'] ?>"> <?= clean($co['court_name']) ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Deskripsi</label>
          <textarea name="description" class="form-control"></textarea>
        </div>
        <p class="form-hint">Booking yang tumpang tindih dengan jadwal event akan otomatis berstatus "Rescheduled", bukan dihapus.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal="modalCreate">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Event</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
