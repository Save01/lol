<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin('../login.php');

$pdo = get_db();

$reportType = ($_GET['type'] ?? 'usage') === 'bookings' ? 'bookings' : 'usage';
$dateCol = $reportType === 'bookings' ? 'booking_date' : 'use_date';

[$whereSql, $params] = build_history_filters($_GET, $dateCol);

if ($reportType === 'bookings') {
    $sql = "SELECT t.*, e.code AS eq_code, e.name AS eq_name, e.category, u.user_code, u.full_name AS user_name, u.department
            FROM bookings t
            JOIN equipment e ON e.id = t.equipment_id
            JOIN users u ON u.id = t.user_id
            WHERE {$whereSql}
            ORDER BY t.booking_date DESC, t.start_time ASC";
} else {
    $sql = "SELECT t.*, e.code AS eq_code, e.name AS eq_name, e.category, u.user_code, u.full_name AS user_name, u.department
            FROM usage_logs t
            JOIN equipment e ON e.id = t.equipment_id
            JOIN users u ON u.id = t.user_id
            WHERE {$whereSql}
            ORDER BY t.use_date DESC, t.start_time DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalSessions = count($rows);
$totalMinutes = 0;
foreach ($rows as $r) {
    if ($reportType === 'bookings') {
        $totalMinutes += calculate_duration_minutes($r['start_time'], $r['end_time']);
    } else {
        $totalMinutes += (int) ($r['duration_minutes'] ?? 0);
    }
}

$allEquipment = $pdo->query('SELECT id, code, name FROM equipment ORDER BY code ASC')->fetchAll();
$allUsers = $pdo->query('SELECT id, user_code, full_name FROM users ORDER BY full_name ASC')->fetchAll();

$exportQuery = http_build_query([
    'type' => $reportType,
    'equipment_id' => $_GET['equipment_id'] ?? '',
    'user_id' => $_GET['user_id'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'q' => $_GET['q'] ?? '',
]);

$pageTitle = 'รายงานและส่งออกข้อมูล (Excel / PDF)';
$activePage = 'admin_reports';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">รายงานประวัติการใช้งานและการจอง</h1>
    <p class="page-subtitle">ค้นหา กรองตามอุปกรณ์ ผู้ใช้ ช่วงวันที่ และส่งออกเป็นไฟล์ Excel หรือ PDF</p>
  </div>
  <div class="actions-row">
    <a href="export_excel.php?<?= e($exportQuery) ?>" class="btn btn-success">ส่งออก Excel (.xls)</a>
    <a href="export_pdf.php?<?= e($exportQuery) ?>" target="_blank" class="btn btn-danger">ส่งออก PDF / พิมพ์รายงาน</a>
  </div>
</div>

<div class="tab-pills">
  <a href="reports.php?type=usage" class="tab-pill <?= $reportType === 'usage' ? 'active' : '' ?>" style="text-decoration:none;">รายงานประวัติการใช้งานจริง</a>
  <a href="reports.php?type=bookings" class="tab-pill <?= $reportType === 'bookings' ? 'active' : '' ?>" style="text-decoration:none;">รายงานประวัติการจองคิว</a>
</div>

<form method="get" action="reports.php" class="filter-bar">
  <input type="hidden" name="type" value="<?= e($reportType) ?>">
  <div class="filter-group">
    <label>คำค้นหา</label>
    <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="ชื่อเครื่อง / ผู้ใช้ / งาน...">
  </div>
  <div class="filter-group">
    <label>อุปกรณ์</label>
    <select name="equipment_id">
      <option value="">-- อุปกรณ์ทั้งหมด --</option>
      <?php foreach ($allEquipment as $eq): ?>
        <option value="<?= (int) $eq['id'] ?>" <?= ((int) ($_GET['equipment_id'] ?? 0)) === (int) $eq['id'] ? 'selected' : '' ?>><?= e($eq['code']) ?> <?= e($eq['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="filter-group">
    <label>ผู้ใช้งาน</label>
    <select name="user_id">
      <option value="">-- ผู้ใช้ทั้งหมด --</option>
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
    <button type="submit" class="btn btn-primary">สร้างรายงาน</button>
    <a href="reports.php?type=<?= e($reportType) ?>" class="btn btn-outline">รีเซ็ต</a>
  </div>
</form>

<div class="kpi-grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));">
  <div class="kpi-card">
    <div class="kpi-label">จำนวนรายการที่พบ</div>
    <div class="kpi-value"><?= $totalSessions ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">ระยะเวลารวมทั้งหมด</div>
    <div class="kpi-value"><?= e(format_duration($totalMinutes)) ?></div>
    <div class="kpi-sub">(<?= $totalMinutes ?> นาที)</div>
  </div>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th rowspan="2">#</th>
          <th rowspan="2">วันที่</th>
          <th rowspan="2">ช่วงเวลา</th>
          <th rowspan="2">ระยะเวลา</th>
          <th rowspan="2">รหัส / ชื่ออุปกรณ์</th>
          <th rowspan="2">ผู้ใช้งาน</th>
          <th colspan="3" style="text-align:center;border-left:1.5px solid var(--ink);border-right:1.5px solid var(--ink);">ตัวอย่างสาร</th>
          <th rowspan="2"><?= $reportType === 'bookings' ? 'สถานะ / วัตถุประสงค์' : 'วัตถุประสงค์ / สภาพเครื่อง' ?></th>
        </tr>
        <tr>
          <th style="border-left:1.5px solid var(--ink);">ชนิด</th>
          <th>ลักษณะ</th>
          <th style="border-right:1.5px solid var(--ink);">จำนวน</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="10" style="text-align:center;color:var(--text-muted);padding:24px;">ไม่พบข้อมูลตามเงื่อนไขที่เลือก</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $idx => $r): ?>
            <?php
              $dCol = $reportType === 'bookings' ? $r['booking_date'] : $r['use_date'];
              $durMin = $reportType === 'bookings'
                ? calculate_duration_minutes($r['start_time'], $r['end_time'])
                : (int) ($r['duration_minutes'] ?? 0);
            ?>
            <tr>
              <td><?= $idx + 1 ?></td>
              <td><?= e(format_thai_date($dCol)) ?></td>
              <td><?= e($r['start_time']) ?> - <?= e($r['end_time'] ?: ($reportType === 'bookings' ? 'ไม่จำกัดเวลา' : 'กำลังใช้')) ?></td>
              <td><strong><?= e(format_duration($durMin)) ?></strong></td>
              <td><strong><?= e($r['eq_code']) ?></strong> <?= e($r['eq_name']) ?></td>
              <td><?= e($r['user_name']) ?> (<?= e($r['user_code']) ?>)</td>
              <td><?= e(($r['sample_type'] ?? '') ?: '-') ?></td>
              <td><?= e(($r['sample_characteristic'] ?? '') ?: '-') ?></td>
              <td><?= e(($r['sample_quantity'] ?? '') ?: '-') ?></td>
              <td>
                <?php if ($reportType === 'bookings'): ?>
                  <span class="badge <?= e(booking_status_class($r['status'])) ?>"><?= e(booking_status_label($r['status'])) ?></span>
                  <div style="font-size:0.82rem;margin-top:4px;"><?= e($r['purpose'] ?: '-') ?></div>
                <?php else: ?>
                  <div><?= e($r['purpose'] ?: '-') ?></div>
                  <?php if (!empty($r['condition_note'])): ?>
                    <div style="font-size:0.78rem;color:var(--text-muted);"><?= e($r['condition_note']) ?></div>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
