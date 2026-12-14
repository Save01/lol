<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = get_db();

// Handle POST Actions from Modal / My Equipment / Index Return Button
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || !empty($_POST['ajax']);

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'คำขอไม่ถูกต้อง (CSRF token)'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token)');
        header('Location: ' . app_url('index.php#catalog'));
        exit;
    }

    $action = $_POST['action'] ?? '';
    $member = current_member();

    if ($action === 'quick_book') {
        if (!$member) {
            $err = 'กรุณาเข้าสู่ระบบด้วยเบอร์โทรก่อนทำการจองอุปกรณ์';
            if ($wantsJson) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => $err, 'redirect' => app_url('login.php')], JSON_UNESCAPED_UNICODE);
                exit;
            }
            set_flash('error', $err);
            header('Location: ' . app_url('login.php'));
            exit;
        }

        $equipmentId = (int) ($_POST['equipment_id'] ?? 0);
        $sampleType = trim((string) ($_POST['sample_type'] ?? ''));
        $sampleChar = trim((string) ($_POST['sample_characteristic'] ?? ''));
        $sampleQty = trim((string) ($_POST['sample_quantity'] ?? ''));
        $purpose = trim((string) ($_POST['purpose'] ?? ''));

        $avail = get_equipment_availability($pdo, $equipmentId);
        if (!$avail['can_book']) {
            if ($wantsJson) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => $avail['reason']], JSON_UNESCAPED_UNICODE);
                exit;
            }
            set_flash('error', $avail['reason']);
            header('Location: ' . app_url('index.php#catalog'));
            exit;
        }

        $ins = $pdo->prepare("INSERT INTO bookings (equipment_id, user_id, booking_date, start_time, end_time, sample_type, sample_characteristic, sample_quantity, purpose, status) VALUES (?, ?, ?, ?, '', ?, ?, ?, ?, 'confirmed')");
        $ins->execute([$equipmentId, $member['id'], date('Y-m-d'), date('H:i'), $sampleType, $sampleChar, $sampleQty, $purpose]);

        set_flash('success', 'จองอุปกรณ์สำเร็จ! ข้อมูลถูกเพิ่มในหน้า "อุปกรณ์ของฉัน" แล้ว (เมื่อใช้เสร็จสามารถกดคืนเครื่องได้ทันที)');
        $targetUrl = app_url('my_equipment.php');
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'redirect' => $targetUrl], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . $targetUrl);
        exit;
    }

    if ($action === 'return_equipment') {
        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        $returnTo = trim((string) ($_POST['return_to'] ?? 'index.php#catalog'));
        if (!str_starts_with($returnTo, 'index.php') && !str_starts_with($returnTo, 'my_equipment.php')) {
            $returnTo = 'index.php#catalog';
        }

        $onlyUserId = is_admin_logged_in() ? null : ($member ? (int) $member['id'] : 0);
        if ($bookingId > 0 && ($onlyUserId === null || $onlyUserId > 0)) {
            $ok = complete_booking_and_log(
                $pdo,
                $bookingId,
                $onlyUserId,
                is_admin_logged_in() && !$member ? 'แอดมินกดคืนเครื่องให้' : 'ผู้ใช้กดคืนเครื่อง / เลิกใช้งาน'
            );
            if ($ok) {
                set_flash('success', 'คืนเครื่อง / เลิกใช้งานเรียบร้อยแล้ว อุปกรณ์กลับสู่สถานะว่างพร้อมจอง');
            } else {
                set_flash('error', 'ไม่พบรายการจองที่สามารถคืนได้');
            }
        } else {
            set_flash('error', 'กรุณาเข้าสู่ระบบก่อนดำเนินการ');
        }

        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'redirect' => app_url($returnTo)], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . app_url($returnTo));
        exit;
    }

    header('Location: ' . app_url('index.php'));
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';
if (!in_array($action, ['check_availability', 'check_conflict'], true)) {
    echo json_encode(['error' => 'Unknown action'], JSON_UNESCAPED_UNICODE);
    exit;
}

$equipmentId = (int) ($_GET['equipment_id'] ?? 0);
$excludeId = !empty($_GET['exclude_id']) ? (int) $_GET['exclude_id'] : null;

if ($equipmentId <= 0) {
    echo json_encode(['can_book' => false, 'reason' => 'กรุณาเลือกอุปกรณ์', 'active_bookings' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$avail = get_equipment_availability($pdo, $equipmentId, $excludeId);

$sqlActive = "SELECT b.id, b.booking_date, b.start_time, b.end_time, u.full_name AS user_name
              FROM bookings b
              JOIN users u ON u.id = b.user_id
              WHERE b.equipment_id = ?
                AND b.status = 'confirmed'";
$activeParams = [$equipmentId];
if ($excludeId !== null) {
    $sqlActive .= ' AND b.id != ?';
    $activeParams[] = $excludeId;
}
$sqlActive .= ' ORDER BY b.booking_date ASC, b.start_time ASC';
$stmtActive = $pdo->prepare($sqlActive);
$stmtActive->execute($activeParams);
$activeBookings = $stmtActive->fetchAll();
foreach ($activeBookings as &$ab) {
    $ab['booking_date_thai'] = format_thai_date($ab['booking_date']);
    $ab['time_display'] = $ab['end_time'] ? ($ab['start_time'] . ' - ' . $ab['end_time']) : ('เริ่ม ' . $ab['start_time'] . ' (ไม่จำกัดเวลา)');
}

echo json_encode([
    'can_book' => $avail['can_book'],
    'reason' => $avail['reason'],
    'badge_label' => $avail['badge_label'],
    'badge_class' => $avail['badge_class'],
    'active_bookings' => $activeBookings,
], JSON_UNESCAPED_UNICODE);
