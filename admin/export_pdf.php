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

$totalMinutes = 0;
foreach ($rows as $r) {
    $totalMinutes += $reportType === 'bookings'
        ? calculate_duration_minutes($r['start_time'], $r['end_time'])
        : (int) ($r['duration_minutes'] ?? 0);
}
$admin = current_admin();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>พิมพ์รายงาน PDF - <?= e(APP_NAME) ?></title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;600;700&display=swap');
    body {
      font-family: 'Noto Sans Thai', 'Segoe UI', Tahoma, sans-serif;
      color: #0f172a;
      margin: 0;
      padding: 24px;
      background: #f8fafc;
    }
    .toolbar {
      max-width: 1000px;
      margin: 0 auto 16px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 10px;
    }
    .btn {
      padding: 9px 16px;
      border-radius: 8px;
      border: 1px solid #cbd5e1;
      background: #fff;
      cursor: pointer;
      font-family: inherit;
      font-weight: 600;
      text-decoration: none;
      color: #0f172a;
    }
    .btn-primary {
      background: #2563eb;
      color: #fff;
      border-color: #2563eb;
    }
    .sheet {
      max-width: 1000px;
      margin: 0 auto;
      background: #fff;
      padding: 32px;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
    }
    .report-header {
      display: flex;
      justify-content: space-between;
      border-bottom: 2px solid #0f172a;
      padding-bottom: 12px;
      margin-bottom: 16px;
    }
    .report-title {
      margin: 0;
      font-size: 1.35rem;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.86rem;
      margin-top: 12px;
    }
    th, td {
      border: 1px solid #94a3b8;
      padding: 7px 8px;
      text-align: left;
      vertical-align: top;
    }
    th {
      background: #f1f5f9;
      font-weight: 700;
    }
    .summary {
      margin-top: 14px;
      display: flex;
      justify-content: space-between;
      font-weight: 700;
      font-size: 0.95rem;
    }
    .signatures {
      margin-top: 42px;
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 40px;
      text-align: center;
      font-size: 0.88rem;
    }
    @media print {
      body { background: #fff; padding: 0; }
      .toolbar { display: none; }
      .sheet { border: none; padding: 0; max-width: none; }
    }
  </style>
</head>
<body>
  <div class="toolbar">
    <a href="reports.php?type=<?= e($reportType) ?>" class="btn">&larr; กลับหน้ารายงาน</a>
    <button type="button" onclick="window.print()" class="btn btn-primary">บันทึกเป็น PDF / พิมพ์รายงาน</button>
  </div>

  <div class="sheet">
    <div class="report-header">
      <div>
        <h1 class="report-title"><?= $reportType === 'bookings' ? 'รายงานประวัติการจองคิวอุปกรณ์' : 'รายงานประวัติการใช้งานอุปกรณ์' ?></h1>
        <div style="font-size:0.86rem;color:#475569;"><?= e(APP_NAME) ?></div>
      </div>
      <div style="text-align:right;font-size:0.84rem;color:#475569;">
        <div>วันที่พิมพ์: <?= e(format_thai_date(date('Y-m-d'))) ?> <?= date('H:i') ?> น.</div>
        <div>ผู้พิมพ์รายงาน: <?= e($admin['full_name'] ?? 'Admin') ?></div>
      </div>
    </div>

    <div style="font-size:0.85rem;color:#334155;">
      <strong>เงื่อนไขตัวกรอง:</strong>
      วันที่ <?= e($_GET['date_from'] ?: 'ทั้งหมด') ?> ถึง <?= e($_GET['date_to'] ?: 'ทั้งหมด') ?>
      <?php if (!empty($_GET['q'])): ?> | คำค้นหา: "<?= e($_GET['q']) ?>"<?php endif; ?>
    </div>

    <table>
      <thead>
        <tr>
          <th rowspan="2" style="width:36px;">#</th>
          <th rowspan="2" style="width:95px;">วันที่</th>
          <th rowspan="2" style="width:88px;">เวลา</th>
          <th rowspan="2" style="width:80px;">ระยะเวลา</th>
          <th rowspan="2">อุปกรณ์</th>
          <th rowspan="2">ผู้ใช้งาน</th>
          <th colspan="3" style="text-align:center;">ตัวอย่างสาร</th>
          <th rowspan="2"><?= $reportType === 'bookings' ? 'สถานะ / วัตถุประสงค์' : 'วัตถุประสงค์ / หมายเหตุ' ?></th>
        </tr>
        <tr>
          <th>ชนิด</th>
          <th>ลักษณะ</th>
          <th style="width:55px;">จำนวน</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="10" style="text-align:center;padding:20px;">ไม่พบข้อมูล</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $i => $r): ?>
            <?php
              $dCol = $reportType === 'bookings' ? $r['booking_date'] : $r['use_date'];
              $durMin = $reportType === 'bookings'
                ? calculate_duration_minutes($r['start_time'], $r['end_time'])
                : (int) ($r['duration_minutes'] ?? 0);
            ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e(format_thai_date($dCol)) ?></td>
              <td><?= e($r['start_time']) ?> - <?= e($r['end_time'] ?: '-') ?></td>
              <td><?= e(format_duration($durMin)) ?></td>
              <td><?= e($r['eq_code']) ?> — <?= e($r['eq_name']) ?></td>
              <td><?= e($r['user_name']) ?> (<?= e($r['user_code']) ?>)</td>
              <td><?= e(($r['sample_type'] ?? '') ?: '-') ?></td>
              <td><?= e(($r['sample_characteristic'] ?? '') ?: '-') ?></td>
              <td style="text-align:center;"><?= e(($r['sample_quantity'] ?? '') ?: '-') ?></td>
              <td>
                <?php if ($reportType === 'bookings'): ?>
                  [<?= e(booking_status_label($r['status'])) ?>] <?= e($r['purpose'] ?: '-') ?>
                <?php else: ?>
                  <?= e($r['purpose'] ?: '-') ?>
                  <?= !empty($r['condition_note']) ? ' (' . e($r['condition_note']) . ')' : '' ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>

    <div class="summary">
      <span>รวมทั้งหมด: <?= count($rows) ?> รายการ</span>
      <span>ระยะเวลารวมสุทธิ: <?= e(format_duration($totalMinutes)) ?> (<?= $totalMinutes ?> นาที)</span>
    </div>

    <div class="signatures">
      <div>
        <div style="margin-bottom:36px;">ลงชื่อ .................................................... ผู้จัดทำรายงาน</div>
        <div>( <?= e($admin['full_name'] ?? 'ผู้ดูแลระบบ') ?> )</div>
      </div>
      <div>
        <div style="margin-bottom:36px;">ลงชื่อ .................................................... ผู้อนุมัติ / หัวหน้างาน</div>
        <div>( .................................................... )</div>
      </div>
    </div>
  </div>
</body>
</html>
