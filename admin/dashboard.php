<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin('../login.php');

$pdo = get_db();

$totalEq = (int) $pdo->query('SELECT COUNT(*) FROM equipment')->fetchColumn();
$availEq = (int) $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'available'")->fetchColumn();
$maintEq = (int) $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'maintenance'")->fetchColumn();
$disabledEq = (int) $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'disabled'")->fetchColumn();

$totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

$today = date('Y-m-d');
$upcomingBookingsCount = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed' AND booking_date >= '{$today}'")->fetchColumn();

$usageStats = $pdo->query('SELECT COUNT(*) AS cnt, COALESCE(SUM(duration_minutes), 0) AS total_min FROM usage_logs')->fetch();
$totalLogs = (int) ($usageStats['cnt'] ?? 0);
$totalMinutes = (int) ($usageStats['total_min'] ?? 0);

// Top used equipment
$topEquipment = $pdo->query("
    SELECT e.code, e.name, COUNT(l.id) AS usage_count, COALESCE(SUM(l.duration_minutes), 0) AS total_minutes
    FROM equipment e
    LEFT JOIN usage_logs l ON l.equipment_id = e.id
    GROUP BY e.id, e.code, e.name
    ORDER BY total_minutes DESC, usage_count DESC
    LIMIT 6
")->fetchAll();
$maxMin = max(1, (int) max(array_column($topEquipment, 'total_minutes') ?: [1]));

// Top users
$topUsers = $pdo->query("
    SELECT u.user_code, u.full_name, u.department, COUNT(l.id) AS usage_count, COALESCE(SUM(l.duration_minutes), 0) AS total_minutes
    FROM users u
    LEFT JOIN usage_logs l ON l.user_id = u.id
    GROUP BY u.id, u.user_code, u.full_name, u.department
    ORDER BY total_minutes DESC, usage_count DESC
    LIMIT 5
")->fetchAll();

// Upcoming bookings list
$upcomingBookings = $pdo->prepare("
    SELECT b.*, e.code AS eq_code, e.name AS eq_name, u.full_name AS user_name
    FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    JOIN users u ON u.id = b.user_id
    WHERE b.status = 'confirmed' AND b.booking_date >= ?
    ORDER BY b.booking_date ASC, b.start_time ASC
    LIMIT 6
");
$upcomingBookings->execute([$today]);
$upcomingList = $upcomingBookings->fetchAll();

$pageTitle = 'Dashboard สรุปภาพรวมระบบ';
$activePage = 'admin_dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Dashboard สรุปภาพรวมระบบ</h1>
    <p class="page-subtitle">ภาพรวมสถานะอุปกรณ์ ผู้ใช้งานที่กำลังใช้เครื่อง และสถิติการใช้งาน</p>
  </div>
  <div class="actions-row">
    <a href="equipment.php" class="btn btn-primary">+ จัดการอุปกรณ์</a>
    <a href="admins.php" class="btn btn-yellow">ตั้งบัญชีแอดมิน</a>
    <a href="reports.php" class="btn btn-outline">รายงาน & Export Excel / PDF</a>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">อุปกรณ์ทั้งหมด</div>
    <div class="kpi-value"><?= $totalEq ?></div>
    <div class="kpi-sub">พร้อมใช้ <?= $availEq ?> | ซ่อม <?= $maintEq ?> | ปิด <?= $disabledEq ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">ผู้ใช้งานในระบบ</div>
    <div class="kpi-value"><?= $totalUsers ?></div>
    <div class="kpi-sub">เลือกจากรายชื่อได้ทันที</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">กำลังจอง / ใช้งานอยู่</div>
    <div class="kpi-value"><?= $upcomingBookingsCount ?></div>
    <div class="kpi-sub">รายการที่ยังไม่กดออกจากเครื่อง</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">บันทึกการใช้งานสะสม</div>
    <div class="kpi-value"><?= $totalLogs ?> <span style="font-size:0.95rem;font-weight:500;">ครั้ง</span></div>
    <div class="kpi-sub">รวมเวลา <?= e(format_duration($totalMinutes)) ?></div>
  </div>
</div>

<div class="split-grid" style="margin-bottom:22px;">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">สถิติเวลาการใช้งานแยกตามอุปกรณ์</h2>
      <a href="reports.php" class="btn btn-outline btn-sm">ดูรายงานละเอียด</a>
    </div>
    <div class="bar-chart">
      <?php foreach ($topEquipment as $item): ?>
        <?php $pct = (int) round(((int) $item['total_minutes'] / $maxMin) * 100); ?>
        <div class="bar-row">
          <div style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= e($item['name']) ?>">
            <strong><?= e($item['code']) ?></strong> <?= e($item['name']) ?>
          </div>
          <div class="bar-track">
            <div class="bar-fill" style="width:<?= $pct ?>%;"></div>
          </div>
          <div style="text-align:right;font-weight:600;font-size:0.82rem;">
            <?= e(format_duration((int) $item['total_minutes'])) ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">ผู้ใช้งานสูงสุด (Top Users)</h2>
      <a href="users.php" class="btn btn-outline btn-sm">จัดการผู้ใช้</a>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>รหัส</th>
            <th>ชื่อ-นามสกุล</th>
            <th>จำนวนครั้ง</th>
            <th>เวลารวม</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($topUsers as $tu): ?>
            <tr>
              <td><?= e($tu['user_code']) ?></td>
              <td>
                <div style="font-weight:600;"><?= e($tu['full_name']) ?></div>
                <div style="font-size:0.78rem;color:var(--text-muted);"><?= e($tu['department']) ?></div>
              </td>
              <td><?= (int) $tu['usage_count'] ?></td>
              <td><strong><?= e(format_duration((int) $tu['total_minutes'])) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2 class="card-title">ผู้ใช้งานที่กำลังจอง / ใช้อุปกรณ์อยู่</h2>
    <div class="actions-row">
      <a href="equipment.php" class="btn btn-outline btn-sm">จัดการอุปกรณ์ / กดออกให้ผู้ใช้</a>
      <a href="bookings.php" class="btn btn-outline btn-sm">ดูรายการจองทั้งหมด</a>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>วันที่เข้าใช้</th>
          <th>เวลาเริ่ม</th>
          <th>อุปกรณ์</th>
          <th>ผู้ใช้งาน</th>
          <th>วัตถุประสงค์</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($upcomingList)): ?>
          <tr><td colspan="5" style="text-align:center;color:var(--ink-muted);">ไม่มีอุปกรณ์ที่ถูกจองค้างอยู่ (ว่างทั้งหมด)</td></tr>
        <?php else: ?>
          <?php foreach ($upcomingList as $ub): ?>
            <tr>
              <td><?= e(format_thai_date($ub['booking_date'])) ?></td>
              <td><strong class="mono"><?= $ub['end_time'] ? e($ub['start_time'] . ' - ' . $ub['end_time']) : e('เริ่ม ' . $ub['start_time'] . ' น.') ?></strong></td>
              <td><?= e($ub['eq_code']) ?> — <?= e($ub['eq_name']) ?></td>
              <td><?= e($ub['user_name']) ?></td>
              <td><?= e($ub['purpose'] ?: '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
