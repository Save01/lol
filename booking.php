<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();

// Public registration/booking page removed: users book via equipment modal on index.php
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !(is_admin_logged_in() && !empty($_GET['edit_id']))) {
    $eqRedirect = !empty($_GET['equipment_id']) ? ('?open_eq=' . (int) $_GET['equipment_id']) : '';
    header('Location: index.php' . $eqRedirect . '#catalog');
    exit;
}

// Handle POST Actions: create / update / complete (check-out) / cancel booking
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token ไม่ตรงกัน)');
        header('Location: booking.php');
        exit;
    }

    $action = $_POST['action'] ?? 'save';

    if ($action === 'cancel') {
        if (!is_admin_logged_in()) {
            set_flash('error', 'เฉพาะแอดมินเท่านั้นที่สามารถยกเลิกการจองของผู้ใช้ได้');
            header('Location: booking.php');
            exit;
        }
        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        if ($bookingId > 0) {
            $stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'confirmed'");
            $stmt->execute([$bookingId]);
            set_flash('success', 'แอดมินยกเลิกการจองเรียบร้อยแล้ว (อุปกรณ์กลับสู่สถานะว่าง)');
        }
        header('Location: booking.php');
        exit;
    }

    if ($action === 'complete') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        if ($bookingId > 0) {
            $bStmt = $pdo->prepare("SELECT * FROM bookings WHERE id = ? AND status = 'confirmed'");
            $bStmt->execute([$bookingId]);
            $bookingRow = $bStmt->fetch();

            if ($bookingRow) {
                $nowDate = date('Y-m-d');
                $nowTime = date('H:i');
                $endTimeVal = $nowTime;

                $pdo->prepare("UPDATE bookings SET status = 'completed', end_time = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                    ->execute([$endTimeVal, $bookingId]);

                // Record usage log automatically if none exists for this booking
                $chkLog = $pdo->prepare('SELECT id FROM usage_logs WHERE booking_id = ?');
                $chkLog->execute([$bookingId]);
                if (!$chkLog->fetchColumn()) {
                    $dur = is_valid_time_range($bookingRow['start_time'], $endTimeVal)
                        ? calculate_duration_minutes($bookingRow['start_time'], $endTimeVal)
                        : 0;
                    $note = is_admin_logged_in() ? 'ออกจากอุปกรณ์เรียบร้อย (แอดมิน/ระบบบันทึกอัตโนมัติ)' : 'ผู้ใช้ออกจากอุปกรณ์เรียบร้อย';
                    $pdo->prepare('INSERT INTO usage_logs (equipment_id, user_id, booking_id, use_date, start_time, end_time, duration_minutes, purpose, condition_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([
                            (int) $bookingRow['equipment_id'],
                            (int) $bookingRow['user_id'],
                            $bookingId,
                            $bookingRow['booking_date'] ?: $nowDate,
                            $bookingRow['start_time'],
                            $endTimeVal,
                            $dur,
                            $bookingRow['purpose'] ?? '',
                            $note,
                        ]);
                }

                set_flash('success', 'บันทึกออกจากอุปกรณ์ / คืนเครื่องเรียบร้อยแล้ว (อุปกรณ์กลับสู่สถานะว่าง)');
            }
        }
        header('Location: booking.php');
        exit;
    }

    if ($action === 'save') {
        $editId = !empty($_POST['edit_booking_id']) ? (int) $_POST['edit_booking_id'] : null;
        if ($editId && !is_admin_logged_in()) {
            set_flash('error', 'เฉพาะแอดมินเท่านั้นที่สามารถแก้ไขรายการจองได้');
            header('Location: booking.php');
            exit;
        }

        $equipmentId = (int) ($_POST['equipment_id'] ?? 0);
        // Immediate booking only (no advance/future booking) unless admin is editing
        $bookingDate = $editId ? trim((string) ($_POST['booking_date'] ?? date('Y-m-d'))) : date('Y-m-d');
        $startTime = $editId ? trim((string) ($_POST['start_time'] ?? date('H:i'))) : date('H:i');
        $endTime = '';
        $sampleType = trim((string) ($_POST['sample_type'] ?? ''));
        $sampleChar = trim((string) ($_POST['sample_characteristic'] ?? ''));
        $sampleQty = trim((string) ($_POST['sample_quantity'] ?? ''));
        $purpose = trim((string) ($_POST['purpose'] ?? ''));

        if ($equipmentId <= 0) {
            set_flash('error', 'กรุณาเลือกอุปกรณ์ที่ต้องการใช้งาน');
            header('Location: booking.php');
            exit;
        }

        $avail = get_equipment_availability($pdo, $equipmentId, $editId);
        if (!$avail['can_book']) {
            set_flash('error', $avail['reason']);
            $redirect = $editId ? "booking.php?edit_id={$editId}" : "booking.php?equipment_id={$equipmentId}";
            header('Location: ' . $redirect);
            exit;
        }

        $userRes = resolve_or_create_user($pdo, $_POST);
        if ($userRes['error']) {
            set_flash('error', $userRes['error']);
            $redirect = $editId ? "booking.php?edit_id={$editId}" : "booking.php?equipment_id={$equipmentId}";
            header('Location: ' . $redirect);
            exit;
        }
        $userId = $userRes['user_id'];

        if ($editId) {
            $upd = $pdo->prepare("UPDATE bookings SET equipment_id = ?, user_id = ?, booking_date = ?, start_time = ?, end_time = ?, sample_type = ?, sample_characteristic = ?, sample_quantity = ?, purpose = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status != 'cancelled'");
            $upd->execute([$equipmentId, $userId, $bookingDate, $startTime, $endTime, $sampleType, $sampleChar, $sampleQty, $purpose, $editId]);
            set_flash('success', 'แก้ไขข้อมูลการจองเรียบร้อยแล้ว');
        } else {
            $ins = $pdo->prepare("INSERT INTO bookings (equipment_id, user_id, booking_date, start_time, end_time, sample_type, sample_characteristic, sample_quantity, purpose, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'confirmed')");
            $ins->execute([$equipmentId, $userId, $bookingDate, $startTime, $endTime, $sampleType, $sampleChar, $sampleQty, $purpose]);
            set_flash('success', 'ลงทะเบียนจอง / เข้าใช้อุปกรณ์เรียบร้อยแล้ว (เมื่อใช้เสร็จกรุณากด "ออกจากอุปกรณ์")');
        }
        header('Location: booking.php?equipment_id=' . $equipmentId);
        exit;
    }
}

// Load edit booking if admin requested
$editBooking = null;
if (!empty($_GET['edit_id']) && is_admin_logged_in()) {
    $eStmt = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
    $eStmt->execute([(int) $_GET['edit_id']]);
    $editBooking = $eStmt->fetch() ?: null;
}

$selectedEqId = $editBooking ? (int) $editBooking['equipment_id'] : (int) ($_GET['equipment_id'] ?? 0);
$selectedEquipment = null;
$selectedAvail = null;
if ($selectedEqId > 0) {
    $sStmt = $pdo->prepare('SELECT * FROM equipment WHERE id = ?');
    $sStmt->execute([$selectedEqId]);
    $selectedEquipment = $sStmt->fetch() ?: null;
    if ($selectedEquipment) {
        $selectedAvail = get_equipment_availability($pdo, $selectedEqId, $editBooking ? (int) $editBooking['id'] : null);
    }
}

$allEquipment = $pdo->query('SELECT * FROM equipment ORDER BY code ASC')->fetchAll();
$occupiedMap = get_occupied_equipment_map($pdo, $editBooking ? (int) $editBooking['id'] : null);
$allUsers = $pdo->query('SELECT * FROM users ORDER BY full_name ASC')->fetchAll();

// Filter bookings list
$fEq = (int) ($_GET['filter_eq'] ?? 0);
$fStatus = trim((string) ($_GET['filter_status'] ?? ''));

$bWhere = ['1=1'];
$bParams = [];
if ($fEq > 0) {
    $bWhere[] = 'b.equipment_id = ?';
    $bParams[] = $fEq;
}
if ($fStatus !== '' && array_key_exists($fStatus, BOOKING_STATUSES)) {
    $bWhere[] = 'b.status = ?';
    $bParams[] = $fStatus;
}

$bSql = "SELECT b.*, e.code AS eq_code, e.name AS eq_name, u.user_code, u.full_name AS user_name, u.user_type, u.department
         FROM bookings b
         JOIN equipment e ON e.id = b.equipment_id
         JOIN users u ON u.id = b.user_id
         WHERE " . implode(' AND ', $bWhere) . "
         ORDER BY b.booking_date DESC, b.id DESC
         LIMIT 50";
$bStmt = $pdo->prepare($bSql);
$bStmt->execute($bParams);
$bookingsList = $bStmt->fetchAll();

$formDate = $editBooking['booking_date'] ?? date('Y-m-d');
$formStart = $editBooking['start_time'] ?? date('H:i');
$formPurpose = $editBooking['purpose'] ?? '';
$formUserId = $editBooking ? (int) $editBooking['user_id'] : (int) ($_GET['user_id'] ?? 0);

$pageTitle = $editBooking ? 'แก้ไขการจอง #' . (int) $editBooking['id'] : 'จองและเข้าใช้งานอุปกรณ์';
$activePage = 'booking';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?= $editBooking ? 'แก้ไขข้อมูลการจอง #' . (int) $editBooking['id'] : 'ลงทะเบียนจอง / เข้าใช้งานอุปกรณ์' ?></h1>
    <p class="page-subtitle">ไม่มีการจองล่วงหน้า &bull; จองเข้าใช้งานได้ทันทีเมื่อสถานะอุปกรณ์ <strong>"ว่าง / พร้อมจอง"</strong> เท่านั้น (ไม่จำกัดเวลา)</p>
  </div>
  <div class="actions-row">
    <a href="<?= e(app_url('register.php')) ?>" class="btn btn-yellow">+ สมัครสมาชิกใหม่</a>
    <a href="<?= e(app_url('index.php')) ?>#catalog" class="btn btn-outline">&larr; กลับหน้ารายการอุปกรณ์</a>
  </div>
</div>

<div class="split-grid">
  <!-- Immediate Booking Registration Form -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= $editBooking ? 'ฟอร์มแก้ไขการจอง (Admin)' : 'ฟอร์มลงทะเบียนจอง / เข้าใช้เครื่อง' ?></h2>
      <?php if ($editBooking): ?>
        <a href="booking.php" class="btn btn-outline btn-sm">ยกเลิกการแก้ไข</a>
      <?php else: ?>
        <span class="badge badge-warning">ใช้งานทันที • ไม่จำกัดเวลา</span>
      <?php endif; ?>
    </div>

    <?php if ($selectedEquipment && $selectedAvail): ?>
      <div style="display:flex;gap:14px;align-items:center;padding:12px;background:var(--cream);border:2px solid var(--ink);border-radius:14px;margin-bottom:16px;">
        <img src="<?= e(equipment_image_url($selectedEquipment['image_path'])) ?>" alt="<?= e($selectedEquipment['name']) ?>" style="width:86px;height:62px;object-fit:cover;border-radius:10px;border:2px solid var(--ink);">
        <div style="flex:1;">
          <div class="mono" style="font-size:0.78rem;font-weight:700;color:var(--blue);"><?= e($selectedEquipment['code']) ?></div>
          <div style="font-weight:700;"><?= e($selectedEquipment['name']) ?></div>
          <span class="badge <?= e($selectedAvail['badge_class']) ?>" style="margin-top:4px;"><?= e($selectedAvail['badge_label']) ?></span>
        </div>
      </div>
    <?php endif; ?>

    <form method="post" action="booking.php" id="bookingForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="edit_booking_id" value="<?= $editBooking ? (int) $editBooking['id'] : '' ?>">

      <div class="form-group">
        <label class="form-label" for="equipment_id">อุปกรณ์ / เครื่องมือ <span class="required">*</span></label>
        <select name="equipment_id" id="equipment_id" required>
          <option value="">-- เลือกอุปกรณ์ --</option>
          <?php foreach ($allEquipment as $eq): ?>
            <?php
              $eqId = (int) $eq['id'];
              if ($eq['status'] !== 'available') {
                  $stText = equipment_status_label($eq['status']);
              } elseif (isset($occupiedMap[$eqId])) {
                  $stText = 'ไม่ว่าง - กำลังใช้งาน/ถูกจอง';
              } else {
                  $stText = 'ว่าง - พร้อมจอง';
              }
            ?>
            <option value="<?= $eqId ?>" <?= $selectedEqId === $eqId ? 'selected' : '' ?>>
              [<?= e($eq['code']) ?>] <?= e($eq['name']) ?> (<?= e($stText) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div id="conflictAlert" class="alert" style="display:none;"></div>

      <!-- Existing / Inline User Picker -->
      <div data-user-mode-group>
        <div class="form-group">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
            <label class="form-label" style="margin:0;">ข้อมูลผู้ใช้งาน <span class="required">*</span></label>
            <a href="<?= e(app_url('register.php')) ?>" style="font-size:0.84rem;font-weight:700;text-decoration:underline;">ยังไม่มีชื่อ? ไปหน้าสมัครสมาชิก &rarr;</a>
          </div>
          <div style="display:flex;gap:16px;margin-top:6px;flex-wrap:wrap;">
            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:0.9rem;font-weight:600;">
              <input type="radio" name="user_mode" value="existing" checked> เลือกจากรายชื่อสมาชิก
            </label>
            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:0.9rem;font-weight:600;">
              <input type="radio" name="user_mode" value="new"> กรอกชื่อใหม่ด่วน
            </label>
          </div>
        </div>

        <div data-user-existing>
          <div class="form-group">
            <select name="user_id" id="user_id">
              <option value="">-- เลือกผู้ใช้งานจากรายชื่อ --</option>
              <?php foreach ($allUsers as $u): ?>
                <option value="<?= (int) $u['id'] ?>"
                        data-code="<?= e($u['user_code']) ?>"
                        data-type="<?= e(user_type_label($u['user_type'] ?? 'student')) ?>"
                        data-dept="<?= e($u['department']) ?>"
                        data-phone="<?= e($u['phone']) ?>"
                        <?= $formUserId === (int) $u['id'] ? 'selected' : '' ?>>
                  <?= e($u['user_code']) ?> — <?= e($u['full_name']) ?> [<?= e(user_type_label($u['user_type'] ?? 'student')) ?>]
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="user-preview-box" data-user-preview></div>
        </div>

        <div data-user-new style="display:none;padding:14px;background:var(--cream);border:2px solid var(--ink);border-radius:14px;margin-bottom:14px;">
          <div class="form-group" style="margin-bottom:10px;">
            <label class="form-label">ประเภทผู้ใช้งาน</label>
            <div class="user-type-grid">
              <?php foreach (USER_TYPES as $utKey => $utLabel): ?>
                <label class="user-type-option">
                  <input type="radio" name="new_user_type" value="<?= e($utKey) ?>" <?= $utKey === 'student' ? 'checked' : '' ?>>
                  <span class="user-type-card" style="padding:8px 6px;font-size:0.86rem;"><?= e($utLabel) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="form-grid">
            <div class="form-group" style="margin-bottom:8px;">
              <label class="form-label">ชื่อ <span class="required">*</span></label>
              <input type="text" name="new_first_name" placeholder="ชื่อจริง">
            </div>
            <div class="form-group" style="margin-bottom:8px;">
              <label class="form-label">นามสกุล <span class="required">*</span></label>
              <input type="text" name="new_last_name" placeholder="นามสกุล">
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label">เบอร์โทรศัพท์</label>
              <input type="text" name="new_phone" placeholder="08x-xxx-xxxx">
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label">แผนก / สาขา</label>
              <input type="text" name="new_department" placeholder="เช่น คณะวิทยาศาสตร์">
            </div>
          </div>
        </div>
      </div>

      <?php if ($editBooking): ?>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="booking_date">วันที่จอง</label>
            <input type="date" id="booking_date" name="booking_date" value="<?= e($formDate) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="start_time">เวลาเริ่มใช้งาน</label>
            <input type="time" id="start_time" name="start_time" value="<?= e($formStart) ?>" required>
          </div>
        </div>
      <?php else: ?>
        <div class="duration-pill" style="margin-bottom:14px;">
          บันทึกเข้าใช้ทันที: วันที่ <?= e(format_thai_date(date('Y-m-d'))) ?> &bull; เวลาเริ่ม <?= e(date('H:i')) ?> น. (ไม่จำกัดเวลาจนกว่าจะกดออก)
        </div>
      <?php endif; ?>

      <div style="margin-bottom:14px;">
        <div style="font-size:0.84rem;font-weight:700;color:var(--ink-muted);margin-bottom:6px;">สถานะปัจจุบันของอุปกรณ์ที่เลือก:</div>
        <div id="daySlotsBox" style="background:var(--cream);border:2px solid var(--ink);border-radius:12px;padding:10px;">
          <span style="color:var(--ink-muted);font-size:0.85rem;">เลือกอุปกรณ์เพื่อตรวจสอบสถานะว่าง</span>
        </div>
      </div>

      <div style="background:var(--cream);border:2px solid var(--ink);border-radius:14px;padding:12px 14px;margin-bottom:14px;">
        <div style="font-size:0.9rem;font-weight:800;border-bottom:2px solid var(--ink);padding-bottom:6px;margin-bottom:10px;text-align:center;">
          ตัวอย่างสาร
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 110px;gap:10px;">
          <div>
            <label class="form-label" style="font-size:0.82rem;">ชนิด</label>
            <input type="text" name="sample_type" value="<?= e($editBooking['sample_type'] ?? '') ?>" placeholder="เช่น ไมโครพลาสติก">
          </div>
          <div>
            <label class="form-label" style="font-size:0.82rem;">ลักษณะ</label>
            <input type="text" name="sample_characteristic" value="<?= e($editBooking['sample_characteristic'] ?? '') ?>" placeholder="เช่น ตัวอย่างน้ำ">
          </div>
          <div>
            <label class="form-label" style="font-size:0.82rem;">จำนวน</label>
            <input type="text" name="sample_quantity" value="<?= e($editBooking['sample_quantity'] ?? '') ?>" placeholder="เช่น 5">
          </div>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="purpose">วัตถุประสงค์ / รายละเอียดงาน</label>
        <textarea id="purpose" name="purpose" placeholder="ระบุงานหรือโปรเจกต์ที่ต้องการใช้งาน..."><?= e($formPurpose) ?></textarea>
      </div>

      <button type="submit" class="btn btn-yellow" style="width:100%;">
        <?= $editBooking ? 'บันทึกการแก้ไขการจอง' : 'ยืนยันจอง / เริ่มใช้งานอุปกรณ์' ?>
      </button>
    </form>
  </div>

  <!-- Active & Recent Bookings List -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">รายการจองและการใช้งานปัจจุบัน</h2>
    </div>

    <form method="get" action="booking.php" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
      <select name="filter_eq" style="flex:1;min-width:150px;">
        <option value="">-- อุปกรณ์ทั้งหมด --</option>
        <?php foreach ($allEquipment as $eq): ?>
          <option value="<?= (int) $eq['id'] ?>" <?= $fEq === (int) $eq['id'] ? 'selected' : '' ?>><?= e($eq['code']) ?> <?= e($eq['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="filter_status" style="width:auto;">
        <option value="">-- ทุกสถานะ --</option>
        <?php foreach (BOOKING_STATUSES as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-outline btn-sm">กรอง</button>
      <?php if ($fEq || $fStatus): ?>
        <a href="booking.php" class="btn btn-outline btn-sm">รีเซ็ต</a>
      <?php endif; ?>
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>วันที่ / เวลา</th>
            <th>อุปกรณ์</th>
            <th>ผู้ใช้งาน</th>
            <th>สถานะ</th>
            <th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($bookingsList)): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--ink-muted);padding:24px;">ยังไม่มีรายการจอง</td></tr>
          <?php else: ?>
            <?php foreach ($bookingsList as $b): ?>
              <tr>
                <td>
                  <div style="font-weight:700;"><?= e(format_thai_date($b['booking_date'])) ?></div>
                  <div class="mono" style="font-size:0.8rem;color:var(--ink-muted);">
                    <?= $b['end_time'] ? e($b['start_time'] . ' - ' . $b['end_time']) : e('เริ่ม ' . $b['start_time'] . ' (ไม่จำกัด)') ?>
                  </div>
                </td>
                <td>
                  <div style="font-weight:700;"><?= e($b['eq_name']) ?></div>
                  <div class="mono" style="font-size:0.78rem;color:var(--blue);"><?= e($b['eq_code']) ?></div>
                </td>
                <td>
                  <div style="font-weight:600;"><?= e($b['user_name']) ?></div>
                  <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($b['user_code']) ?> • <?= e(user_type_label($b['user_type'] ?? 'student')) ?></div>
                </td>
                <td>
                  <span class="badge <?= e(booking_status_class($b['status'])) ?>"><?= e(booking_status_label($b['status'])) ?></span>
                </td>
                <td>
                  <div class="actions-row">
                    <?php if ($b['status'] === 'confirmed'): ?>
                      <form method="post" action="booking.php" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="complete">
                        <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                        <button type="submit" class="btn btn-success btn-sm">ออกจากอุปกรณ์ / คืนเครื่อง</button>
                      </form>
                      <?php if (is_admin_logged_in()): ?>
                        <a href="booking.php?edit_id=<?= (int) $b['id'] ?>" class="btn btn-outline btn-sm">แก้ไข</a>
                        <form method="post" action="booking.php" onsubmit="return confirm('แอดมินยืนยันยกเลิกการจองของผู้ใช้นี้?');" style="display:inline;">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="cancel">
                          <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                          <button type="submit" class="btn btn-danger btn-sm">ยกเลิก (Admin)</button>
                        </form>
                      <?php endif; ?>
                    <?php else: ?>
                      <span style="font-size:0.8rem;color:var(--ink-muted);">-</span>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
