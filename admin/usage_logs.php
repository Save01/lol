<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin('../login.php');

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token)');
        header('Location: usage_logs.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM usage_logs WHERE id = ?')->execute([$id]);
        set_flash('success', 'ลบรายการบันทึกการใช้งานเรียบร้อยแล้ว');
        header('Location: usage_logs.php');
        exit;
    }

    if ($action === 'force_checkout' && $id > 0) {
        $endTime = trim((string) ($_POST['end_time'] ?? date('H:i')));
        $conditionNote = trim((string) ($_POST['condition_note'] ?? ''));
        $stmt = $pdo->prepare('SELECT * FROM usage_logs WHERE id = ?');
        $stmt->execute([$id]);
        $log = $stmt->fetch();
        if ($log) {
            if (!is_valid_time_range($log['start_time'], $endTime)) {
                set_flash('error', "เวลาออก ({$endTime}) ต้องมากกว่าเวลาเริ่ม ({$log['start_time']})");
            } else {
                $dur = calculate_duration_minutes($log['start_time'], $endTime);
                $note = $conditionNote !== '' ? $conditionNote : trim(($log['condition_note'] ?? '') . ' [แอดมินกดออกให้]');
                $pdo->prepare('UPDATE usage_logs SET end_time = ?, duration_minutes = ?, condition_note = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                    ->execute([$endTime, $dur, $note, $id]);
                if (!empty($log['booking_id'])) {
                    $pdo->prepare("UPDATE bookings SET status = 'completed', end_time = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$endTime, (int) $log['booking_id']]);
                }
                set_flash('success', 'แอดมินกดออกจากอุปกรณ์ให้ผู้ใช้เรียบร้อยแล้ว (รวมเวลา ' . format_duration($dur) . ')');
            }
        }
        header('Location: usage_logs.php');
        exit;
    }

    if ($action === 'update' && $id > 0) {
        $equipmentId = (int) ($_POST['equipment_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $useDate = trim((string) ($_POST['use_date'] ?? ''));
        $startTime = trim((string) ($_POST['start_time'] ?? ''));
        $endTime = trim((string) ($_POST['end_time'] ?? ''));
        $sampleType = trim((string) ($_POST['sample_type'] ?? ''));
        $sampleChar = trim((string) ($_POST['sample_characteristic'] ?? ''));
        $sampleQty = trim((string) ($_POST['sample_quantity'] ?? ''));
        $purpose = trim((string) ($_POST['purpose'] ?? ''));
        $conditionNote = trim((string) ($_POST['condition_note'] ?? ''));

        if ($equipmentId <= 0 || $userId <= 0 || $useDate === '' || $startTime === '') {
            set_flash('error', 'กรุณากรอกข้อมูลให้ครบถ้วน');
            header('Location: usage_logs.php?edit_id=' . $id);
            exit;
        }

        $durationMinutes = 0;
        if ($endTime !== '') {
            if (!is_valid_time_range($startTime, $endTime)) {
                set_flash('error', 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้น');
                header('Location: usage_logs.php?edit_id=' . $id);
                exit;
            }
            $durationMinutes = calculate_duration_minutes($startTime, $endTime);
        } else {
            $endTime = null;
        }

        $upd = $pdo->prepare('UPDATE usage_logs SET equipment_id = ?, user_id = ?, use_date = ?, start_time = ?, end_time = ?, duration_minutes = ?, sample_type = ?, sample_characteristic = ?, sample_quantity = ?, purpose = ?, condition_note = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $upd->execute([$equipmentId, $userId, $useDate, $startTime, $endTime, $durationMinutes, $sampleType, $sampleChar, $sampleQty, $purpose, $conditionNote, $id]);
        set_flash('success', 'แก้ไขบันทึกการใช้งานเรียบร้อยแล้ว');
        header('Location: usage_logs.php');
        exit;
    }
}

$editLog = null;
if (!empty($_GET['edit_id'])) {
    $eStmt = $pdo->prepare('SELECT * FROM usage_logs WHERE id = ?');
    $eStmt->execute([(int) $_GET['edit_id']]);
    $editLog = $eStmt->fetch() ?: null;
}

[$whereSql, $params] = build_history_filters($_GET, 'use_date');
$sql = "SELECT t.*, e.code AS eq_code, e.name AS eq_name, u.user_code, u.full_name AS user_name, u.department
        FROM usage_logs t
        JOIN equipment e ON e.id = t.equipment_id
        JOIN users u ON u.id = t.user_id
        WHERE {$whereSql}
        ORDER BY t.use_date DESC, t.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$allEquipment = $pdo->query('SELECT id, code, name FROM equipment ORDER BY code ASC')->fetchAll();
$allUsers = $pdo->query('SELECT id, user_code, full_name FROM users ORDER BY full_name ASC')->fetchAll();

$activeUsageLogs = $pdo->query("
    SELECT l.*, e.code AS eq_code, e.name AS eq_name, u.user_code, u.full_name AS user_name
    FROM usage_logs l
    JOIN equipment e ON e.id = l.equipment_id
    JOIN users u ON u.id = l.user_id
    WHERE l.end_time IS NULL OR l.end_time = ''
    ORDER BY l.use_date DESC, l.start_time DESC
")->fetchAll();

$pageTitle = 'ประวัติการใช้งานทั้งหมด (Admin)';
$activePage = 'admin_logs';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">ประวัติและจัดการบันทึกการใช้งาน (Admin)</h1>
    <p class="page-subtitle">ค้นหา กรองตามเครื่อง ผู้ใช้ วันที่ กดออกจากอุปกรณ์ให้ผู้ใช้ และแก้ไข / ลบรายการ</p>
  </div>
  <a href="<?= e(app_url('usage_log.php')) ?>" class="btn btn-primary">+ บันทึกการใช้งานใหม่</a>
</div>

<?php if (!empty($activeUsageLogs)): ?>
  <div class="card" style="margin-bottom:22px;background:var(--sky);">
    <div class="card-header">
      <h2 class="card-title">กำลังใช้งานอยู่ (ผู้ใช้ยังไม่กดออก — แอดมินกดออกให้ได้)</h2>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>อุปกรณ์</th>
            <th>ผู้ใช้งาน</th>
            <th>วันที่ / เวลาเริ่ม</th>
            <th>แอดมินกดออกให้</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($activeUsageLogs as $act): ?>
            <tr>
              <td><strong><?= e($act['eq_code']) ?></strong> — <?= e($act['eq_name']) ?></td>
              <td><?= e($act['user_name']) ?> (<?= e($act['user_code']) ?>)</td>
              <td><?= e(format_thai_date($act['use_date'])) ?> เวลา <?= e($act['start_time']) ?> น.</td>
              <td>
                <form method="post" action="usage_logs.php" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="force_checkout">
                  <input type="hidden" name="id" value="<?= (int) $act['id'] ?>">
                  <input type="time" name="end_time" value="<?= e(date('H:i')) ?>" style="width:120px;" required>
                  <input type="text" name="condition_note" placeholder="หมายเหตุ (เช่น แอดมินกดออกให้)" style="width:210px;">
                  <button type="submit" class="btn btn-success btn-sm">กดออกให้ผู้ใช้</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php if ($editLog): ?>
  <div class="card" style="margin-bottom:22px;border-color:#93c5fd;">
    <div class="card-header">
      <h2 class="card-title">แก้ไขบันทึกการใช้งาน #<?= (int) $editLog['id'] ?></h2>
      <a href="usage_logs.php" class="btn btn-outline btn-sm">ยกเลิก</a>
    </div>
    <form method="post" action="usage_logs.php" data-duration-calc>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= (int) $editLog['id'] ?>">

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">อุปกรณ์</label>
          <select name="equipment_id" required>
            <?php foreach ($allEquipment as $eq): ?>
              <option value="<?= (int) $eq['id'] ?>" <?= (int) $editLog['equipment_id'] === (int) $eq['id'] ? 'selected' : '' ?>>
                <?= e($eq['code']) ?> — <?= e($eq['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">ผู้ใช้งาน</label>
          <select name="user_id" required>
            <?php foreach ($allUsers as $u): ?>
              <option value="<?= (int) $u['id'] ?>" <?= (int) $editLog['user_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                <?= e($u['user_code']) ?> — <?= e($u['full_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">วันที่ใช้งาน</label>
          <input type="date" name="use_date" value="<?= e($editLog['use_date']) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">ระยะเวลา (คำนวณอัตโนมัติ)</label>
          <div class="duration-pill" data-duration-output>-</div>
        </div>
        <div class="form-group">
          <label class="form-label">เวลาเริ่ม</label>
          <input type="time" name="start_time" value="<?= e($editLog['start_time']) ?>" data-start-time required>
        </div>
        <div class="form-group">
          <label class="form-label">เวลาสิ้นสุด</label>
          <input type="time" name="end_time" value="<?= e($editLog['end_time'] ?? '') ?>" data-end-time>
        </div>
        <div class="form-group full" style="background:var(--cream);border:2px solid var(--ink);border-radius:14px;padding:12px 14px;margin-bottom:4px;">
          <div style="font-size:0.88rem;font-weight:800;border-bottom:2px solid var(--ink);padding-bottom:6px;margin-bottom:10px;text-align:center;">ตัวอย่างสาร</div>
          <div style="display:grid;grid-template-columns:1fr 1fr 110px;gap:10px;">
            <div>
              <label class="form-label" style="font-size:0.8rem;">ชนิด</label>
              <input type="text" name="sample_type" value="<?= e($editLog['sample_type'] ?? '') ?>">
            </div>
            <div>
              <label class="form-label" style="font-size:0.8rem;">ลักษณะ</label>
              <input type="text" name="sample_characteristic" value="<?= e($editLog['sample_characteristic'] ?? '') ?>">
            </div>
            <div>
              <label class="form-label" style="font-size:0.8rem;">จำนวน</label>
              <input type="text" name="sample_quantity" value="<?= e($editLog['sample_quantity'] ?? '') ?>">
            </div>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">วัตถุประสงค์</label>
          <input type="text" name="purpose" value="<?= e($editLog['purpose']) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">หมายเหตุ / สภาพเครื่อง</label>
          <input type="text" name="condition_note" value="<?= e($editLog['condition_note']) ?>">
        </div>
      </div>

      <button type="submit" class="btn btn-primary">บันทึกการแก้ไข</button>
    </form>
  </div>
<?php endif; ?>

<form method="get" action="usage_logs.php" class="filter-bar">
  <div class="filter-group">
    <label>ค้นหา</label>
    <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="ชื่อเครื่อง / ผู้ใช้ / งาน...">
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
    <label>ผู้ใช้งาน</label>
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
  <div class="actions-row">
    <button type="submit" class="btn btn-primary">กรอง</button>
    <a href="usage_logs.php" class="btn btn-outline">รีเซ็ต</a>
  </div>
</form>

<div class="card">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>วันที่</th>
          <th>เวลา</th>
          <th>ระยะเวลา</th>
          <th>อุปกรณ์</th>
          <th>ผู้ใช้งาน</th>
          <th>ตัวอย่างสาร (ชนิด / ลักษณะ / จำนวน)</th>
          <th>วัตถุประสงค์ / สภาพเครื่อง</th>
          <th>จัดการ</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($logs)): ?>
          <tr><td colspan="9" style="text-align:center;color:var(--text-muted);padding:24px;">ไม่พบประวัติการใช้งาน</td></tr>
        <?php else: ?>
          <?php foreach ($logs as $l): ?>
            <tr>
              <td><?= (int) $l['id'] ?></td>
              <td><?= e(format_thai_date($l['use_date'])) ?></td>
              <td><?= e($l['start_time']) ?> - <?= $l['end_time'] ? e($l['end_time']) : '<span class="badge badge-info">กำลังใช้</span>' ?></td>
              <td><strong><?= $l['end_time'] ? e(format_duration((int) $l['duration_minutes'])) : '-' ?></strong></td>
              <td><strong><?= e($l['eq_code']) ?></strong> <?= e($l['eq_name']) ?></td>
              <td><?= e($l['user_name']) ?> <span style="color:var(--text-muted);font-size:0.8rem;">(<?= e($l['user_code']) ?>)</span></td>
              <td>
                <?php if (!empty($l['sample_type']) || !empty($l['sample_characteristic']) || !empty($l['sample_quantity'])): ?>
                  <div><strong>ชนิด:</strong> <?= e($l['sample_type'] ?: '-') ?></div>
                  <div style="font-size:0.8rem;color:var(--ink-muted);"><strong>ลักษณะ:</strong> <?= e($l['sample_characteristic'] ?: '-') ?> | <strong>จำนวน:</strong> <?= e($l['sample_quantity'] ?: '-') ?></div>
                <?php else: ?>
                  -
                <?php endif; ?>
              </td>
              <td>
                <div><?= e($l['purpose'] ?: '-') ?></div>
                <?php if ($l['condition_note']): ?>
                  <div style="font-size:0.78rem;color:var(--text-muted);"><?= e($l['condition_note']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <div class="actions-row">
                  <a href="usage_logs.php?edit_id=<?= (int) $l['id'] ?>" class="btn btn-outline btn-sm">แก้ไข</a>
                  <form method="post" action="usage_logs.php" onsubmit="return confirm('ยืนยันลบรายการนี้หรือไม่?');" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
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
