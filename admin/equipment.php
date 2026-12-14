<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin('../login.php');

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token)');
        header('Location: equipment.php');
        exit;
    }

    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('DELETE FROM equipment WHERE id = ?');
            $stmt->execute([$id]);
            set_flash('success', 'ลบอุปกรณ์เรียบร้อยแล้ว');
        }
        header('Location: equipment.php');
        exit;
    }

    if ($action === 'quick_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = trim((string) ($_POST['status'] ?? ''));
        if ($id > 0 && array_key_exists($status, EQUIPMENT_STATUSES)) {
            $stmt = $pdo->prepare('UPDATE equipment SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $stmt->execute([$status, $id]);
            set_flash('success', 'อัปเดตสถานะเป็น "' . equipment_status_label($status) . '" แล้ว');
        }
        header('Location: equipment.php');
        exit;
    }

    if ($action === 'cancel_booking') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        if ($bookingId > 0) {
            $stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'confirmed'");
            $stmt->execute([$bookingId]);
            set_flash('success', 'แอดมินยกเลิกการจองของผู้ใช้เรียบร้อยแล้ว (อุปกรณ์กลับสู่สถานะว่าง)');
        }
        header('Location: equipment.php');
        exit;
    }

    if ($action === 'force_checkout') {
        $bookingId = !empty($_POST['booking_id']) ? (int) $_POST['booking_id'] : 0;
        $logId = !empty($_POST['log_id']) ? (int) $_POST['log_id'] : 0;
        $nowTime = date('H:i');

        if ($logId > 0) {
            $lStmt = $pdo->prepare('SELECT * FROM usage_logs WHERE id = ?');
            $lStmt->execute([$logId]);
            $log = $lStmt->fetch();
            if ($log) {
                $dur = is_valid_time_range($log['start_time'], $nowTime)
                    ? calculate_duration_minutes($log['start_time'], $nowTime)
                    : 0;
                $pdo->prepare('UPDATE usage_logs SET end_time = ?, duration_minutes = ?, condition_note = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                    ->execute([$nowTime, $dur, trim(($log['condition_note'] ?? '') . ' [แอดมินกดออกให้]'), $logId]);
            }
        }
        if ($bookingId > 0) {
            $pdo->prepare("UPDATE bookings SET status = 'completed', end_time = CASE WHEN end_time IS NULL OR end_time = '' THEN ? ELSE end_time END, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'confirmed'")
                ->execute([$nowTime, $bookingId]);
        }
        set_flash('success', 'แอดมินกดออกจากอุปกรณ์ให้ผู้ใช้เรียบร้อยแล้ว (อุปกรณ์กลับสู่สถานะว่าง)');
        header('Location: equipment.php');
        exit;
    }

    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $specifications = trim((string) ($_POST['specifications'] ?? ''));
        $status = trim((string) ($_POST['status'] ?? 'available'));
        if (!array_key_exists($status, EQUIPMENT_STATUSES)) {
            $status = 'available';
        }

        if ($code === '' || $name === '') {
            set_flash('error', 'กรุณากรอกรหัสและชื่ออุปกรณ์ให้ครบถ้วน');
            header('Location: equipment.php' . ($id ? '?edit_id=' . $id : ''));
            exit;
        }

        $existingPath = '';
        if ($id) {
            $old = $pdo->prepare('SELECT image_path FROM equipment WHERE id = ?');
            $old->execute([$id]);
            $existingPath = (string) ($old->fetchColumn() ?: '');
        }

        $uploadRes = handle_equipment_image_upload('image', $existingPath);
        if ($uploadRes['error']) {
            set_flash('error', $uploadRes['error']);
            header('Location: equipment.php' . ($id ? '?edit_id=' . $id : ''));
            exit;
        }
        $imagePath = $uploadRes['path'];

        $dupSql = 'SELECT id FROM equipment WHERE code = ?' . ($id ? ' AND id != ?' : '');
        $dupStmt = $pdo->prepare($dupSql);
        $dupStmt->execute($id ? [$code, $id] : [$code]);
        if ($dupStmt->fetchColumn()) {
            set_flash('error', "รหัสอุปกรณ์ {$code} มีอยู่ในระบบแล้ว");
            header('Location: equipment.php' . ($id ? '?edit_id=' . $id : ''));
            exit;
        }

        if ($id) {
            $upd = $pdo->prepare('UPDATE equipment SET code = ?, name = ?, category = ?, location = ?, description = ?, specifications = ?, image_path = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $upd->execute([$code, $name, '', $location, $description, $specifications, $imagePath, $status, $id]);
            set_flash('success', 'แก้ไขข้อมูลอุปกรณ์เรียบร้อยแล้ว');
        } else {
            $ins = $pdo->prepare('INSERT INTO equipment (code, name, category, location, description, specifications, image_path, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$code, $name, '', $location, $description, $specifications, $imagePath, $status]);
            set_flash('success', 'เพิ่มอุปกรณ์ใหม่เรียบร้อยแล้ว');
        }
        header('Location: equipment.php');
        exit;
    }
}

$editItem = null;
if (!empty($_GET['edit_id'])) {
    $eStmt = $pdo->prepare('SELECT * FROM equipment WHERE id = ?');
    $eStmt->execute([(int) $_GET['edit_id']]);
    $editItem = $eStmt->fetch() ?: null;
}

$q = trim((string) ($_GET['q'] ?? ''));
$fStatus = trim((string) ($_GET['status'] ?? ''));

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(name LIKE ? OR code LIKE ? OR location LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($fStatus !== '' && array_key_exists($fStatus, EQUIPMENT_STATUSES)) {
    $where[] = 'status = ?';
    $params[] = $fStatus;
}

$listStmt = $pdo->prepare('SELECT * FROM equipment WHERE ' . implode(' AND ', $where) . ' ORDER BY code ASC, id ASC');
$listStmt->execute($params);
$equipmentList = $listStmt->fetchAll();

$occupiedMap = get_occupied_equipment_map($pdo);

$pageTitle = 'จัดการอุปกรณ์และเครื่องมือ (เฉพาะ Admin)';
$activePage = 'admin_equipment';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">จัดการอุปกรณ์ / เครื่องมือ (เฉพาะแอดมิน)</h1>
    <p class="page-subtitle">เพิ่ม ลบ แก้ไขข้อมูล อัปโหลดรูปอุปกรณ์ ตั้งสถานะ และยกเลิกการจองหรือกดออกจากอุปกรณ์ให้ผู้ใช้</p>
  </div>
  <a href="<?= e(app_url('index.php')) ?>" class="btn btn-outline">ดูหน้าแสดงผลผู้ใช้</a>
</div>

<div class="split-grid">
  <!-- Add / Edit Form -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= $editItem ? 'แก้ไขอุปกรณ์: ' . e($editItem['code']) : 'เพิ่มอุปกรณ์ใหม่' ?></h2>
      <?php if ($editItem): ?>
        <a href="equipment.php" class="btn btn-outline btn-sm">+ เพิ่มรายการใหม่</a>
      <?php endif; ?>
    </div>

    <form method="post" action="equipment.php" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editItem ? (int) $editItem['id'] : '' ?>">

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="code">รหัสอุปกรณ์ <span class="required">*</span></label>
          <input type="text" id="code" name="code" value="<?= e($editItem['code'] ?? '') ?>" placeholder="เช่น EQ-007" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="eq_status">สถานะอุปกรณ์ <span class="required">*</span></label>
          <select id="eq_status" name="status">
            <?php foreach (EQUIPMENT_STATUSES as $stK => $stL): ?>
              <option value="<?= e($stK) ?>" <?= ($editItem['status'] ?? 'available') === $stK ? 'selected' : '' ?>><?= e($stL) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="name">ชื่ออุปกรณ์ <span class="required">*</span></label>
        <input type="text" id="name" name="name" value="<?= e($editItem['name'] ?? '') ?>" placeholder="เช่น เครื่องวัดค่าความเป็นกรด-ด่าง (pH Meter)" required>
      </div>

      <div class="form-group">
        <label class="form-label" for="location">สถานที่ตั้ง / ห้อง</label>
        <input type="text" id="location" name="location" value="<?= e($editItem['location'] ?? '') ?>" placeholder="เช่น ห้องปฏิบัติการ A-101">
      </div>

      <div class="form-group">
        <label class="form-label" for="equipmentImageInput">รูปภาพอุปกรณ์ (.jpg, .png, .webp, .svg)</label>
        <input type="file" id="equipmentImageInput" name="image" accept=".jpg,.jpeg,.png,.webp,.gif,.svg">
        <div style="margin-top:8px;">
          <img id="equipmentImagePreview" src="<?= e(equipment_image_url($editItem['image_path'] ?? '')) ?>" alt="Preview" style="width:140px;height:96px;object-fit:cover;border-radius:8px;border:2px solid var(--ink);">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="description">รายละเอียดสินค้า / อุปกรณ์</label>
        <textarea id="description" name="description" placeholder="คำอธิบายการใช้งานและจุดเด่นของอุปกรณ์..."><?= e($editItem['description'] ?? '') ?></textarea>
      </div>

      <div class="form-group">
        <label class="form-label" for="specifications">ข้อมูลจำเพาะ (Specifications)</label>
        <textarea id="specifications" name="specifications" placeholder="ระบุสเปคแต่ละบรรทัด..."><?= e($editItem['specifications'] ?? '') ?></textarea>
      </div>

      <button type="submit" class="btn btn-yellow" style="width:100%;">
        <?= $editItem ? 'บันทึกการแก้ไขอุปกรณ์' : 'เพิ่มอุปกรณ์เข้าระบบ' ?>
      </button>
    </form>
  </div>

  <!-- Equipment List -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">รายการอุปกรณ์ทั้งหมด (<?= count($equipmentList) ?>)</h2>
    </div>

    <form method="get" action="equipment.php" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="ค้นหาชื่อ/รหัส/สถานที่..." style="flex:1;min-width:140px;">
      <select name="status" style="width:auto;">
        <option value="">-- ทุกสถานะ --</option>
        <?php foreach (EQUIPMENT_STATUSES as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-outline btn-sm">ค้นหา</button>
      <?php if ($q !== '' || $fStatus !== ''): ?>
        <a href="equipment.php" class="btn btn-outline btn-sm">ล้าง</a>
      <?php endif; ?>
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>รูป</th>
            <th>รหัส / ชื่ออุปกรณ์</th>
            <th>ผู้จอง / กำลังใช้</th>
            <th>สถานะด่วน</th>
            <th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($equipmentList)): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--ink-muted);padding:24px;">ไม่พบอุปกรณ์</td></tr>
          <?php else: ?>
            <?php foreach ($equipmentList as $eq): ?>
              <?php $occ = $occupiedMap[(int) $eq['id']] ?? null; ?>
              <tr>
                <td><img src="<?= e(equipment_image_url($eq['image_path'])) ?>" alt="" class="thumb-sm"></td>
                <td>
                  <div class="mono" style="font-weight:700;color:var(--blue);"><?= e($eq['code']) ?></div>
                  <div style="font-weight:700;"><?= e($eq['name']) ?></div>
                  <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($eq['location'] ?: '-') ?></div>
                </td>
                <td>
                  <?php if ($occ): ?>
                    <div style="font-size:0.82rem;font-weight:700;margin-bottom:6px;"><?= e($occ['detail']) ?></div>
                    <div class="actions-row">
                      <?php if (!empty($occ['booking_id'])): ?>
                        <form method="post" action="equipment.php" onsubmit="return confirm('ยืนยันยกเลิกการจองของผู้ใช้รายนี้?');" style="display:inline;">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="cancel_booking">
                          <input type="hidden" name="booking_id" value="<?= (int) $occ['booking_id'] ?>">
                          <button type="submit" class="btn btn-danger btn-sm">ยกเลิกการจอง</button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="equipment.php" onsubmit="return confirm('ยืนยันกดออกจากอุปกรณ์ให้ผู้ใช้รายนี้?');" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="force_checkout">
                        <input type="hidden" name="booking_id" value="<?= (int) ($occ['booking_id'] ?? 0) ?>">
                        <input type="hidden" name="log_id" value="<?= (int) ($occ['log_id'] ?? 0) ?>">
                        <button type="submit" class="btn btn-success btn-sm">กดออกให้ผู้ใช้</button>
                      </form>
                    </div>
                  <?php else: ?>
                    <span class="badge badge-success">ว่าง</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="post" action="equipment.php" style="display:flex;gap:4px;align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="quick_status">
                    <input type="hidden" name="id" value="<?= (int) $eq['id'] ?>">
                    <select name="status" onchange="this.form.submit()" style="padding:4px 8px;font-size:0.82rem;width:auto;">
                      <?php foreach (EQUIPMENT_STATUSES as $stK => $stL): ?>
                        <option value="<?= e($stK) ?>" <?= $eq['status'] === $stK ? 'selected' : '' ?>><?= e($stL) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </form>
                </td>
                <td>
                  <div class="actions-row">
                    <a href="equipment.php?edit_id=<?= (int) $eq['id'] ?>" class="btn btn-outline btn-sm">แก้ไข</a>
                    <form method="post" action="equipment.php" onsubmit="return confirm('ยืนยันลบอุปกรณ์นี้? (ประวัติจองและการใช้ของอุปกรณ์นี้จะถูกลบด้วย)');" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $eq['id'] ?>">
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
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
