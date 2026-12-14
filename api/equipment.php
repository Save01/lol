<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['error' => 'Invalid equipment id'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare('SELECT * FROM equipment WHERE id = ?');
$stmt->execute([$id]);
$eq = $stmt->fetch();

if (!$eq) {
    echo json_encode(['error' => 'Equipment not found'], JSON_UNESCAPED_UNICODE);
    exit;
}

$avail = get_equipment_availability($pdo, $id);
$occupiedMap = get_occupied_equipment_map($pdo);
$member = current_member();
$occ = $occupiedMap[$id] ?? null;

$bookedByMe = false;
$myBookingId = null;
if ($member && $occ && !empty($occ['user_id']) && (int) $occ['user_id'] === (int) $member['id'] && !empty($occ['booking_id'])) {
    $bookedByMe = true;
    $myBookingId = (int) $occ['booking_id'];
}

$eq['image_url'] = equipment_image_url($eq['image_path'] ?? '');
$eq['status_label'] = equipment_status_label($eq['status']);
$eq['can_book'] = $avail['can_book'];
$eq['availability_reason'] = $avail['reason'];
$eq['availability_badge_label'] = $bookedByMe ? 'คุณกำลังใช้งาน/จองอยู่' : $avail['badge_label'];
$eq['availability_badge_class'] = $bookedByMe ? 'badge-info' : $avail['badge_class'];
$eq['booked_by_me'] = $bookedByMe;
$eq['my_booking_id'] = $myBookingId;

$bStmt = $pdo->prepare("
    SELECT b.id, b.booking_date, b.start_time, b.end_time, b.purpose, u.full_name AS user_name
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    WHERE b.equipment_id = ?
      AND b.status = 'confirmed'
    ORDER BY b.booking_date ASC, b.start_time ASC
    LIMIT 10
");
$bStmt->execute([$id]);
$upcoming = $bStmt->fetchAll();
foreach ($upcoming as &$b) {
    $b['booking_date_thai'] = format_thai_date($b['booking_date']);
    $b['time_display'] = $b['end_time'] ? ($b['start_time'] . ' - ' . $b['end_time']) : ('เริ่ม ' . $b['start_time'] . ' (ไม่จำกัดเวลา)');
}

echo json_encode([
    'equipment' => $eq,
    'upcoming_bookings' => $upcoming,
], JSON_UNESCAPED_UNICODE);
