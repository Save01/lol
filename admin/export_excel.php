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

$filename = ($reportType === 'bookings' ? 'booking_report_' : 'usage_report_') . date('Ymd_His') . '.xls';

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <style>
    table { border-collapse: collapse; width: 100%; font-family: Tahoma, sans-serif; font-size: 12pt; }
    th, td { border: 1px solid #475569; padding: 6px 8px; text-align: left; }
    th { background: #e2e8f0; font-weight: bold; }
    .title { font-size: 14pt; font-weight: bold; }
  </style>
</head>
<body>
  <table>
    <tr>
      <td colspan="12" class="title">
        <?= $reportType === 'bookings' ? 'รายงานประวัติการจองคิวอุปกรณ์' : 'รายงานประวัติการใช้งานอุปกรณ์' ?>
        (ออกรายงานเมื่อ <?= e(format_thai_date(date('Y-m-d'))) ?> <?= date('H:i') ?> น.)
      </td>
    </tr>
    <tr>
      <th rowspan="2">ลำดับ</th>
      <th rowspan="2">วันที่</th>
      <th rowspan="2">เวลาเริ่ม</th>
      <th rowspan="2">เวลาสิ้นสุด</th>
      <th rowspan="2">ระยะเวลา (นาที)</th>
      <th rowspan="2">รหัสอุปกรณ์</th>
      <th rowspan="2">ชื่ออุปกรณ์</th>
      <th rowspan="2">ผู้ใช้งาน</th>
      <th colspan="3" style="text-align:center;">ตัวอย่างสาร</th>
      <th rowspan="2"><?= $reportType === 'bookings' ? 'สถานะ / วัตถุประสงค์' : 'วัตถุประสงค์ / สภาพเครื่อง' ?></th>
    </tr>
    <tr>
      <th>ชนิด</th>
      <th>ลักษณะ</th>
      <th>จำนวน</th>
    </tr>
    <?php $sumMin = 0; ?>
    <?php foreach ($rows as $i => $r): ?>
      <?php
        $dCol = $reportType === 'bookings' ? $r['booking_date'] : $r['use_date'];
        $durMin = $reportType === 'bookings'
            ? calculate_duration_minutes($r['start_time'], $r['end_time'])
            : (int) ($r['duration_minutes'] ?? 0);
        $sumMin += $durMin;
        $note = $reportType === 'bookings'
            ? booking_status_label($r['status']) . ' - ' . ($r['purpose'] ?? '')
            : trim(($r['purpose'] ?? '') . ' ' . ($r['condition_note'] ?? ''));
      ?>
      <tr>
        <td><?= $i + 1 ?></td>
        <td><?= e($dCol) ?></td>
        <td><?= e($r['start_time']) ?></td>
        <td><?= e($r['end_time'] ?: '-') ?></td>
        <td><?= $durMin ?></td>
        <td><?= e($r['eq_code']) ?></td>
        <td><?= e($r['eq_name']) ?></td>
        <td><?= e($r['user_code'] . ' ' . $r['user_name']) ?></td>
        <td><?= e(($r['sample_type'] ?? '') ?: '-') ?></td>
        <td><?= e(($r['sample_characteristic'] ?? '') ?: '-') ?></td>
        <td><?= e(($r['sample_quantity'] ?? '') ?: '-') ?></td>
        <td><?= e($note) ?></td>
      </tr>
    <?php endforeach; ?>
    <tr>
      <td colspan="4"><strong>รวมทั้งหมด <?= count($rows) ?> รายการ</strong></td>
      <td><strong><?= $sumMin ?> นาที (<?= e(format_duration($sumMin)) ?>)</strong></td>
      <td colspan="7"></td>
    </tr>
  </table>
</body>
</html>
