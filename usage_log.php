<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token ไม่ตรงกัน)');
        header('Location: usage_log.php');
        exit;
    }

    $action = $_POST['action'] ?? 'create';

    // Only Admin can delete usage log entries
    if ($action === 'delete') {
        if (!is_admin_logged_in()) {
            set_flash('error', 'เฉพาะผู้ดูแลระบบ (Admin) เท่านั้นที่สามารถลบรายการได้');
            header('Location: usage_log.php');
            exit;
        }
        $logId = (int) ($_POST['log_id'] ?? 0);
        if ($logId > 0) {
            $del = $pdo->prepare('DELETE FROM usage_logs WHERE id = ?');
            $del->execute([$logId]);
            set_flash('success', 'ลบรายการบันทึกการใช้งานเรียบร้อยแล้ว');
        }
        header('Location: usage_log.php');
        exit;
    }

    // Check-out an active usage log
    if ($action === 'checkout') {
        $logId = (int) ($_POST['log_id'] ?? 0);
        $endTime = trim((string) ($_POST['end_time'] ?? date('H:i')));
        $conditionNote = trim((string) ($_POST['condition_note'] ?? ''));

        $stmt = $pdo->prepare('SELECT * FROM usage_logs WHERE id = ?');
        $stmt->execute([$logId]);
        $log = $stmt->fetch();

        if ($log) {
            if (!is_valid_time_range($log['start_time'], $endTime)) {
                set_flash('error', "เวลาเลิกใช้งาน ({$endTime}) ต้องมากกว่าเวลาเริ่มใช้งาน ({$log['start_time']})");
            } else {
                $dur = calculate_duration_minutes($log['start_time'], $endTime);
                $upd = $pdo->prepare('UPDATE usage_logs SET end_time = ?, duration_minutes = ?, condition_note = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                $upd->execute([$endTime, $dur, $conditionNote !== '' ? $conditionNote : $log['condition_note'], $logId]);
                set_flash('success', 'บันทึกเวลาเลิกใช้งานเรียบร้อย (รวมระยะเวลา ' . format_duration($dur) . ')');
            }
        }
        header('Location: usage_log.php');
        exit;
    }

    // Create new usage log entry
    if ($action === 'create') {
        $equipmentId = (int) ($_POST['equipment_id'] ?? 0);
        $bookingId = !empty($_POST['booking_id']) ? (int) $_POST['booking_id'] : null;
        $useDate = trim((string) ($_POST['use_date'] ?? date('Y-m-d')));
        $startTime = trim((string) ($_POST['start_time'] ?? ''));
        $endTime = trim((string) ($_POST['end_time'] ?? ''));
        $sampleType = trim((string) ($_POST['sample_type'] ?? ''));
        $sampleChar = trim((string) ($_POST['sample_characteristic'] ?? ''));
        $sampleQty = trim((string) ($_POST['sample_quantity'] ?? ''));
        $purpose = trim((string) ($_POST['purpose'] ?? ''));
        $conditionNote = trim((string) ($_POST['condition_note'] ?? ''));

        $eqStmt = $pdo->prepare('SELECT * FROM equipment WHERE id = ?');
        $eqStmt->execute([$equipmentId]);
        $eq = $eqStmt->fetch();

        if (!$eq) {
            set_flash('error', 'กรุณาเลือกอุปกรณ์');
            header('Location: usage_log.php');
            exit;
        }
        if ($eq['status'] !== 'available') {
            set_flash('error', 'อุปกรณ์ "' . $eq['name'] . '" อยู่ในสถานะ ' . equipment_status_label($eq['status']) . ' ไม่สามารถบันทึกใช้งานได้');
            header('Location: usage_log.php?equipment_id=' . $equipmentId);
            exit;
        }
        if ($useDate === '' || $startTime === '') {
            set_flash('error', 'กรุณาระบุวันที่และเวลาเริ่มต้น');
            header('Location: usage_log.php?equipment_id=' . $equipmentId);
            exit;
        }

        $durationMinutes = 0;
        if ($endTime !== '') {
            if (!is_valid_time_range($startTime, $endTime)) {
                set_flash('error', 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้น');
                header('Location: usage_log.php?equipment_id=' . $equipmentId);
                exit;
            }
            $durationMinutes = calculate_duration_minutes($startTime, $endTime);
        } else {
            $endTime = null;
        }

        $userRes = resolve_or_create_user($pdo, $_POST);
        if ($userRes['error']) {
            set_flash('error', $userRes['error']);
            header('Location: usage_log.php?equipment_id=' . $equipmentId);
            exit;
        }
        $userId = $userRes['user_id'];

        $ins = $pdo->prepare('INSERT INTO usage_logs (equipment_id, user_id, booking_id, use_date, start_time, end_time, duration_minutes, sample_type, sample_characteristic, sample_quantity, purpose, condition_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([$equipmentId, $userId, $bookingId, $useDate, $startTime, $endTime, $durationMinutes, $sampleType, $sampleChar, $sampleQty, $purpose, $conditionNote]);

        if ($bookingId) {
            $pdo->prepare("UPDATE bookings SET status = 'completed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$bookingId]);
        }

        $msg = $endTime
            ? 'บันทึกการใช้งานเรียบร้อย (คำนวณระยะเวลาอัตโนมัติ: ' . format_duration($durationMinutes) . ')'
            : 'ลงชื่อเริ่มใช้งานเรียบร้อย (อย่าลืมกด "ลงชื่อออก" เมื่อใช้งานเสร็จ)';
        set_flash('success', $msg);
        header('Location: usage_log.php');
        exit;
    }
}

// Pre-fill from booking or equipment
$prefillBooking = null;
if (!empty($_GET['booking_id'])) {
    $bStmt = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
    $bStmt->execute([(int) $_GET['booking_id']]);
    $prefillBooking = $bStmt->fetch() ?: null;
}

$selectedEqId = $prefillBooking ? (int) $prefillBooking['equipment_id'] : (int) ($_GET['equipment_id'] ?? 0);
$selectedUserId = $prefillBooking ? (int) $prefillBooking['user_id'] : (int) ($_GET['user_id'] ?? 0);
$prefillDate = $prefillBooking['booking_date'] ?? date('Y-m-d');
$prefillStart = $prefillBooking['start_time'] ?? date('H:i');
$prefillEnd = $prefillBooking['end_time'] ?? '';
$prefillPurpose = $prefillBooking['purpose'] ?? '';

$allEquipment = $pdo->query('SELECT * FROM equipment ORDER BY code ASC')->fetchAll();
$allUsers = $pdo->query('SELECT * FROM users ORDER BY full_name ASC')->fetchAll();

// Active (not yet checked out) logs
$activeLogs = $pdo->query("
    SELECT l.*, e.code AS eq_code, e.name AS eq_name, u.user_code, u.full_name AS user_name
    FROM usage_logs l
    JOIN equipment e ON e.id = l.equipment_id
    JOIN users u ON u.id = l.user_id
    WHERE l.end_time IS NULL OR l.end_time = ''
    ORDER BY l.use_date DESC, l.start_time DESC
")->fetchAll();

// Recent usage logs
$recentLogs = $pdo->query("
    SELECT l.*, e.code AS eq_code, e.name AS eq_name, u.user_code, u.full_name AS user_name, u.department
    FROM usage_logs l
    JOIN equipment e ON e.id = l.equipment_id
    JOIN users u ON u.id = l.user_id
    ORDER BY l.use_date DESC, l.id DESC
    LIMIT 40
")->fetchAll();

$pageTitle = 'บันทึกการใช้งานอุปกรณ์ (สมุดบันทึกดิจิทัล)';
$activePage = 'usage_log';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">บันทึกการใช้งานอุปกรณ์ (แทนสมุดเดิม)</h1>
    <p class="page-subtitle">กรอกข้อมูลเมื่อมาใช้งานเครื่อง ระบบคำนวณระยะเวลาให้อัตโนมัติ (การแก้ไข/ลบรายการจำกัดเฉพาะ Admin)</p>
  </div>
  <?php if (is_admin_logged_in()): ?>
    <a href="<?= e(app_url('admin/usage_logs.php')) ?>" class="btn btn-outline">จัดการบันทึกทั้งหมด (Admin)</a>
  <?php endif; ?>
</div>

<?php if (!empty($activeLogs)): ?>
  <div class="card" style="margin-bottom:22px;border-color:#93c5fd;background:#eff6ff;">
    <div class="card-header" style="border-bottom-color:#bfdbfe;">
      <h2 class="card-title" style="color:#1e40af;">กำลังใช้งานอยู่ในขณะนี้ (รอลงชื่อออก / Check-out)</h2>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>อุปกรณ์</th>
            <th>ผู้ใช้งาน</th>
            <th>วันที่ / เวลาเริ่ม</th>
            <th>บันทึกเวลาออกและสภาพเครื่อง</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($activeLogs as $act): ?>
            <tr>
              <td><strong><?= e($act['eq_code']) ?></strong> — <?= e($act['eq_name']) ?></td>
              <td><?= e($act['user_name']) ?> (<?= e($act['user_code']) ?>)</td>
              <td><?= e(format_thai_date($act['use_date'])) ?> เวลา <?= e($act['start_time']) ?> น.</td>
              <td>
                <form method="post" action="usage_log.php" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="checkout">
                  <input type="hidden" name="log_id" value="<?= (int) $act['id'] ?>">
                  <input type="time" name="end_time" value="<?= e(date('H:i')) ?>" style="width:120px;" required>
                  <input type="text" name="condition_note" placeholder="สภาพเครื่องหลังใช้..." style="width:200px;">
                  <button type="submit" class="btn btn-success btn-sm">ลงชื่อออก (คำนวณเวลา)</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="split-grid">
  <!-- Usage Log Form -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">ลงทะเบียนเข้าใช้งานอุปกรณ์</h2>
    </div>

    <form method="post" action="usage_log.php" data-duration-calc>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <?php if ($prefillBooking): ?>
        <input type="hidden" name="booking_id" value="<?= (int) $prefillBooking['id'] ?>">
        <div class="alert alert-info">กำลังบันทึกการใช้งานจากคิวจอง #<?= (int) $prefillBooking['id'] ?></div>
      <?php endif; ?>

      <div class="form-group">
        <label class="form-label" for="log_equipment_id">อุปกรณ์ที่ใช้งาน <span class="required">*</span></label>
        <select name="equipment_id" id="log_equipment_id" required>
          <option value="">-- เลือกอุปกรณ์ --</option>
          <?php foreach ($allEquipment as $eq): ?>
            <option value="<?= (int) $eq['id'] ?>" <?= $selectedEqId === (int) $eq['id'] ? 'selected' : '' ?>>
              [<?= e($eq['code']) ?>] <?= e($eq['name']) ?> (<?= e(equipment_status_label($eq['status'])) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div data-user-mode-group>
        <div class="form-group">
          <label class="form-label">ผู้ใช้งาน <span class="required">*</span></label>
          <div style="display:flex;gap:16px;margin-bottom:6px;">
            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:0.9rem;">
              <input type="radio" name="user_mode" value="existing" checked> เลือกผู้ใช้เก่าจากรายชื่อ
            </label>
            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:0.9rem;">
              <input type="radio" name="user_mode" value="new"> ผู้ใช้ใหม่
            </label>
          </div>
        </div>

        <div data-user-existing>
          <div class="form-group">
            <select name="user_id">
              <option value="">-- เลือกผู้ใช้งานจากรายชื่อ --</option>
              <?php foreach ($allUsers as $u): ?>
                <option value="<?= (int) $u['id'] ?>"
                        data-code="<?= e($u['user_code']) ?>"
                        data-type="<?= e(user_type_label($u['user_type'] ?? 'student')) ?>"
                        data-dept="<?= e($u['department']) ?>"
                        data-phone="<?= e($u['phone']) ?>"
                        <?= $selectedUserId === (int) $u['id'] ? 'selected' : '' ?>>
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
              <label class="form-label">เบอร์โทร</label>
              <input type="text" name="new_phone">
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label">แผนก / สาขา</label>
              <input type="text" name="new_department">
            </div>
          </div>
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group full">
          <label class="form-label" for="use_date">วันที่ใช้งาน <span class="required">*</span></label>
          <input type="date" id="use_date" name="use_date" value="<?= e($prefillDate) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="log_start">เวลาเริ่มใช้งาน <span class="required">*</span></label>
          <input type="time" id="log_start" name="start_time" value="<?= e($prefillStart) ?>" data-start-time required>
        </div>
        <div class="form-group">
          <label class="form-label" for="log_end">เวลาเลิกใช้งาน (เว้นว่างได้ถ้ากำลังเริ่มใช้)</label>
          <input type="time" id="log_end" name="end_time" value="<?= e($prefillEnd) ?>" data-end-time>
        </div>
      </div>

      <div class="duration-pill" style="margin-bottom:14px;" data-duration-output>
        ระยะเวลาใช้งาน: -
      </div>

      <div style="background:var(--cream);border:2px solid var(--ink);border-radius:14px;padding:12px 14px;margin-bottom:14px;">
        <div style="font-size:0.9rem;font-weight:800;border-bottom:2px solid var(--ink);padding-bottom:6px;margin-bottom:10px;text-align:center;">
          ตัวอย่างสาร
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 110px;gap:10px;">
          <div>
            <label class="form-label" style="font-size:0.82rem;">ชนิด</label>
            <input type="text" name="sample_type" value="<?= e($prefillBooking['sample_type'] ?? '') ?>" placeholder="เช่น ไมโครพลาสติก">
          </div>
          <div>
            <label class="form-label" style="font-size:0.82rem;">ลักษณะ</label>
            <input type="text" name="sample_characteristic" value="<?= e($prefillBooking['sample_characteristic'] ?? '') ?>" placeholder="เช่น ตัวอย่างน้ำ">
          </div>
          <div>
            <label class="form-label" style="font-size:0.82rem;">จำนวน</label>
            <input type="text" name="sample_quantity" value="<?= e($prefillBooking['sample_quantity'] ?? '') ?>" placeholder="เช่น 5">
          </div>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="log_purpose">งานที่ปฏิบัติ / วัตถุประสงค์</label>
        <input type="text" id="log_purpose" name="purpose" value="<?= e($prefillPurpose) ?>" placeholder="เช่น ทดสอบชิ้นงานตัวอย่าง">
      </div>

      <div class="form-group">
        <label class="form-label" for="condition_note">หมายเหตุ / สภาพอุปกรณ์หลังใช้งาน</label>
        <textarea id="condition_note" name="condition_note" placeholder="เช่น ปกติ ทำความสะอาดเรียบร้อย"></textarea>
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%;">บันทึกการใช้งาน</button>
    </form>
  </div>

  <!-- Recent Usage History -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">สมุดบันทึกการใช้งานล่าสุด</h2>
      <?php if (!is_admin_logged_in()): ?>
        <span class="badge badge-neutral">โหมดอ่าน (แก้ไข/ลบเฉพาะ Admin)</span>
      <?php endif; ?>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>วันที่ / เวลา</th>
            <th>ระยะเวลา</th>
            <th>อุปกรณ์</th>
            <th>ผู้ใช้งาน</th>
            <th>ตัวอย่างสาร</th>
            <th>หมายเหตุ</th>
            <?php if (is_admin_logged_in()): ?>
              <th>จัดการ (Admin)</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentLogs)): ?>
            <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:24px;">ยังไม่มีประวัติการใช้งาน</td></tr>
          <?php else: ?>
            <?php foreach ($recentLogs as $l): ?>
              <tr>
                <td>
                  <div style="font-weight:600;"><?= e(format_thai_date($l['use_date'])) ?></div>
                  <div style="font-size:0.82rem;color:var(--text-muted);">
                    <?= e($l['start_time']) ?> - <?= $l['end_time'] ? e($l['end_time']) : '<span class="badge badge-info">กำลังใช้งาน</span>' ?>
                  </div>
                </td>
                <td>
                  <strong><?= $l['end_time'] ? e(format_duration((int) $l['duration_minutes'])) : '-' ?></strong>
                </td>
                <td>
                  <div style="font-weight:600;"><?= e($l['eq_name']) ?></div>
                  <div style="font-size:0.78rem;color:var(--text-muted);"><?= e($l['eq_code']) ?></div>
                </td>
                <td>
                  <div><?= e($l['user_name']) ?></div>
                  <div style="font-size:0.78rem;color:var(--text-muted);"><?= e($l['user_code']) ?></div>
                </td>
                <td style="font-size:0.82rem;">
                  <?php if (!empty($l['sample_type']) || !empty($l['sample_characteristic']) || !empty($l['sample_quantity'])): ?>
                    <div><strong>ชนิด:</strong> <?= e($l['sample_type'] ?: '-') ?></div>
                    <div style="color:var(--ink-muted);">ลักษณะ: <?= e($l['sample_characteristic'] ?: '-') ?> | จำนวน: <?= e($l['sample_quantity'] ?: '-') ?></div>
                  <?php else: ?>
                    -
                  <?php endif; ?>
                </td>
                <td style="max-width:180px;font-size:0.84rem;">
                  <?= e($l['purpose'] ?: '-') ?>
                  <?php if ($l['condition_note']): ?>
                    <div style="color:var(--text-muted);font-size:0.78rem;"><?= e($l['condition_note']) ?></div>
                  <?php endif; ?>
                </td>
                <?php if (is_admin_logged_in()): ?>
                  <td>
                    <div class="actions-row">
                      <a href="<?= e(app_url('admin/usage_logs.php?edit_id=' . (int) $l['id'])) ?>" class="btn btn-outline btn-sm">แก้ไข</a>
                      <form method="post" action="usage_log.php" onsubmit="return confirm('ยืนยันลบรายการบันทึกการใช้งานนี้หรือไม่?');" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="log_id" value="<?= (int) $l['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">ลบ</button>
                      </form>
                    </div>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
