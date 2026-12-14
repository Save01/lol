<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin('../login.php');

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token)');
        header('Location: bookings.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM bookings WHERE id = ?')->execute([$id]);
        set_flash('success', 'ลบรายการจองเรียบร้อยแล้ว');
    } elseif ($action === 'complete' && $id > 0) {
        $nowTime = date('H:i');
        $pdo->prepare("UPDATE bookings SET status = 'completed', end_time = CASE WHEN end_time IS NULL OR end_time = '' THEN ? ELSE end_time END, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'confirmed'")
            ->execute([$nowTime, $id]);
        set_flash('success', 'แอดมินกดออกจากอุปกรณ์ให้ผู้ใช้เรียบร้อยแล้ว (อุปกรณ์กลับสู่สถานะว่าง)');
    } elseif ($action === 'cancel' && $id > 0) {
        $pdo->prepare("UPDATE bookings SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'confirmed'")->execute([$id]);
        set_flash('success', 'แอดมินยกเลิกการจองของผู้ใช้เรียบร้อยแล้ว');
    } elseif ($action === 'status' && $id > 0) {
        $st = trim((string) ($_POST['status'] ?? ''));
        if (array_key_exists($st, BOOKING_STATUSES)) {
            $pdo->prepare('UPDATE bookings SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$st, $id]);
            set_flash('success', 'อัปเดตสถานะการจองเป็น "' . booking_status_label($st) . '" แล้ว');
        }
    }
    header('Location: bookings.php');
    exit;
}

[$whereSql, $params] = build_history_filters($_GET, 'booking_date');
$fStatus = trim((string) ($_GET['status'] ?? ''));
if ($fStatus !== '' && array_key_exists($fStatus, BOOKING_STATUSES)) {
    $whereSql .= ' AND t.status = ?';
    $params[] = $fStatus;
}

$sql = "SELECT t.*, e.code AS eq_code, e.name AS eq_name, u.user_code, u.full_name AS user_name, u.department
        FROM bookings t
        JOIN equipment e ON e.id = t.equipment_id
        JOIN users u ON u.id = t.user_id
        WHERE {$whereSql}
        ORDER BY t.booking_date DESC, t.start_time ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$allEquipment = $pdo->query('SELECT id, code, name FROM equipment ORDER BY code ASC')->fetchAll();
$allUsers = $pdo->query('SELECT id, user_code, full_name FROM users ORDER BY full_name ASC')->fetchAll();

$pageTitle = 'จัดการการจองคิว (Admin)';
$activePage = 'admin_bookings';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">จัดการรายการจองและการใช้งานทั้งหมด</h1>
    <p class="page-subtitle">ตรวจสอบ แก้ไข กดออก/คืนเครื่องให้ผู้ใช้ ยกเลิกการจอง หรือลบรายการ</p>
  </div>
  <a href="<?= e(app_url('index.php')) ?>#catalog" class="btn btn-primary">ดูหน้ารวมอุปกรณ์</a>
</div>

<form method="get" action="bookings.php" class="filter-bar">
  <div class="filter-group">
    <label>ค้นหา</label>
    <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="อุปกรณ์ / ผู้จอง / งาน...">
  </div>
  <div class="filter-group">
    <label>อุปกรณ์</label>
    <select name="equipment_id">
      <option value="">-- ทั้งหมด --</option>
      <?php foreach ($allEquipment as $eq): ?>
        <option value="<?= (int) $eq['id'] ?>" <?= ((int) ($_GET['equipment_id'] ?? 0)) === (int) $eq['id'] ? 'selected' : '' ?>><?= e($eq['code']) ?> <?= e($eq['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="filter-group">
    <label>ผู้จอง</label>
    <select name="user_id">
      <option value="">-- ทั้งหมด --</option>
      <?php foreach ($allUsers as $u): ?>
        <option value="<?= (int) $u['id'] ?>" <?= ((int) ($_GET['user_id'] ?? 0)) === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['user_code']) ?> <?= e($u['full_name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="filter-group">
    <label>ตั้งแต่วันที่</label>
    <input type="date" name="date_from" value="<?= e($_GET['date_from'] ?? '') ?>">
  </div>
  <div class="filter-group">
    <label>ถึงวันที่</label>
    <input type="date" name="date_to" value="<?= e($_GET['date_to'] ?? '') ?>">
  </div>
  <div class="filter-group">
    <label>สถานะ</label>
    <select name="status">
      <option value="">-- ทั้งหมด --</option>
      <?php foreach (BOOKING_STATUSES as $k => $lbl): ?>
        <option value="<?= e($k) ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="actions-row">
    <button type="submit" class="btn btn-primary">กรอง</button>
    <a href="bookings.php" class="btn btn-outline">รีเซ็ต</a>
  </div>
</form>

<div class="card">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>วันที่ / เวลา</th>
          <th>อุปกรณ์</th>
          <th>ผู้จอง</th>
          <th>ตัวอย่างสาร (ชนิด / ลักษณะ / จำนวน)</th>
          <th>วัตถุประสงค์</th>
          <th>สถานะ</th>
          <th>จัดการ</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($bookings)): ?>
          <tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:24px;">ไม่พบรายการจอง</td></tr>
        <?php else: ?>
          <?php foreach ($bookings as $b): ?>
            <tr>
              <td><?= (int) $b['id'] ?></td>
              <td>
                <div style="font-weight:600;"><?= e(format_thai_date($b['booking_date'])) ?></div>
                <div style="font-size:0.82rem;color:var(--ink-muted);"><?= $b['end_time'] ? e($b['start_time'] . ' - ' . $b['end_time']) : e('เริ่ม ' . $b['start_time'] . ' (ไม่จำกัดเวลา)') ?></div>
              </td>
              <td><strong><?= e($b['eq_code']) ?></strong> <?= e($b['eq_name']) ?></td>
              <td><?= e($b['user_name']) ?> <span style="color:var(--text-muted);font-size:0.8rem;">(<?= e($b['user_code']) ?>)</span></td>
              <td>
                <?php if (!empty($b['sample_type']) || !empty($b['sample_characteristic']) || !empty($b['sample_quantity'])): ?>
                  <div><strong>ชนิด:</strong> <?= e($b['sample_type'] ?: '-') ?></div>
                  <div style="font-size:0.8rem;color:var(--ink-muted);"><strong>ลักษณะ:</strong> <?= e($b['sample_characteristic'] ?: '-') ?> | <strong>จำนวน:</strong> <?= e($b['sample_quantity'] ?: '-') ?></div>
                <?php else: ?>
                  -
                <?php endif; ?>
              </td>
              <td><?= e($b['purpose'] ?: '-') ?></td>
              <td>
                <form method="post" action="bookings.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                  <select name="status" onchange="this.form.submit()" style="padding:4px 8px;font-size:0.82rem;width:auto;">
                    <?php foreach (BOOKING_STATUSES as $k => $lbl): ?>
                      <option value="<?= e($k) ?>" <?= $b['status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td>
                <div class="actions-row">
                  <?php if ($b['status'] === 'confirmed'): ?>
                    <form method="post" action="bookings.php" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="complete">
                      <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                      <button type="submit" class="btn btn-success btn-sm">กดออก/คืนเครื่อง</button>
                    </form>
                    <form method="post" action="bookings.php" onsubmit="return confirm('ยืนยันยกเลิกการจองของผู้ใช้นี้?');" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="cancel">
                      <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                      <button type="submit" class="btn btn-warning btn-sm">ยกเลิกจอง</button>
                    </form>
                  <?php endif; ?>
                  <a href="<?= e(app_url('booking.php?edit_id=' . (int) $b['id'])) ?>" class="btn btn-outline btn-sm">แก้ไข</a>
                  <form method="post" action="bookings.php" onsubmit="return confirm('ยืนยันลบรายการจองนี้ถาวร?');" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">ลบ</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
