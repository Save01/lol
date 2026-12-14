<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return (BASE_URL !== '' ? BASE_URL : '') . '/' . $clean;
}

function equipment_status_label(string $status): string
{
    return EQUIPMENT_STATUSES[$status] ?? $status;
}

function equipment_status_class(string $status): string
{
    return match ($status) {
        'available' => 'badge-success',
        'maintenance' => 'badge-warning',
        'disabled' => 'badge-danger',
        default => 'badge-neutral',
    };
}

function booking_status_label(string $status): string
{
    return BOOKING_STATUSES[$status] ?? $status;
}

function booking_status_class(string $status): string
{
    return match ($status) {
        'confirmed' => 'badge-info',
        'completed' => 'badge-success',
        'cancelled' => 'badge-danger',
        default => 'badge-neutral',
    };
}

function user_type_label(?string $userType): string
{
    if (!$userType) {
        return 'นักศึกษา';
    }
    return USER_TYPES[$userType] ?? $userType;
}

/**
 * Returns map [equipment_id => ['holder' => string, 'source' => 'booking'|'usage']]
 * for equipment currently occupied by an active confirmed booking or open usage log.
 */
function get_occupied_equipment_map(PDO $pdo, ?int $excludeBookingId = null): array
{
    $occupied = [];

    $sqlB = "SELECT b.id AS booking_id, b.equipment_id, b.user_id, u.full_name, b.booking_date, b.start_time
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             WHERE b.status = 'confirmed'";
    $params = [];
    if ($excludeBookingId !== null) {
        $sqlB .= ' AND b.id != ?';
        $params[] = $excludeBookingId;
    }
    $stmtB = $pdo->prepare($sqlB);
    $stmtB->execute($params);
    foreach ($stmtB->fetchAll() as $row) {
        $occupied[(int) $row['equipment_id']] = [
            'holder' => $row['full_name'],
            'user_id' => (int) $row['user_id'],
            'source' => 'booking',
            'booking_id' => (int) $row['booking_id'],
            'log_id' => null,
            'detail' => 'จองโดย ' . $row['full_name'] . ' (เริ่ม ' . $row['start_time'] . ' น.)',
        ];
    }

    $stmtU = $pdo->query("SELECT l.id AS log_id, l.equipment_id, l.user_id, u.full_name, l.use_date, l.start_time
                          FROM usage_logs l
                          JOIN users u ON u.id = l.user_id
                          WHERE l.end_time IS NULL OR l.end_time = ''");
    foreach ($stmtU->fetchAll() as $row) {
        $eqId = (int) $row['equipment_id'];
        $existingBookingId = $occupied[$eqId]['booking_id'] ?? null;
        $occupied[$eqId] = [
            'holder' => $row['full_name'],
            'user_id' => (int) $row['user_id'],
            'source' => 'usage',
            'booking_id' => $existingBookingId,
            'log_id' => (int) $row['log_id'],
            'detail' => 'กำลังใช้งานโดย ' . $row['full_name'] . ' (เริ่ม ' . $row['start_time'] . ' น.)',
        ];
    }

    return $occupied;
}

function normalize_phone(string $phone): string
{
    return preg_replace('/[^0-9]/', '', $phone) ?? '';
}

function find_user_by_phone(PDO $pdo, string $phone): ?array
{
    $clean = trim($phone);
    $digits = normalize_phone($clean);
    if ($clean === '' && $digits === '') {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE phone = ? LIMIT 1');
    $stmt->execute([$clean]);
    $exact = $stmt->fetch();
    if ($exact) {
        return $exact;
    }

    if ($digits !== '') {
        $all = $pdo->query('SELECT * FROM users ORDER BY id DESC')->fetchAll();
        foreach ($all as $u) {
            if (normalize_phone((string) ($u['phone'] ?? '')) === $digits) {
                return $u;
            }
        }
    }
    return null;
}

function find_admin_by_phone(PDO $pdo, string $phone): ?array
{
    $clean = trim($phone);
    $digits = normalize_phone($clean);
    if ($clean === '' && $digits === '') {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM admins WHERE phone = ? LIMIT 1');
    $stmt->execute([$clean]);
    $exact = $stmt->fetch();
    if ($exact) {
        return $exact;
    }

    if ($digits !== '') {
        $all = $pdo->query('SELECT * FROM admins ORDER BY id DESC')->fetchAll();
        foreach ($all as $a) {
            if (normalize_phone((string) ($a['phone'] ?? '')) === $digits) {
                return $a;
            }
        }
    }
    return null;
}

function get_member_active_bookings(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        return [];
    }
    $stmt = $pdo->prepare("
        SELECT b.*, e.code AS eq_code, e.name AS eq_name, e.location AS eq_location, e.image_path AS eq_image
        FROM bookings b
        JOIN equipment e ON e.id = b.equipment_id
        WHERE b.user_id = ? AND b.status = 'confirmed'
        ORDER BY b.id DESC
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function complete_booking_and_log(PDO $pdo, int $bookingId, ?int $onlyUserId = null, string $note = ''): bool
{
    $sql = "SELECT * FROM bookings WHERE id = ? AND status = 'confirmed'";
    $params = [$bookingId];
    if ($onlyUserId !== null) {
        $sql .= ' AND user_id = ?';
        $params[] = $onlyUserId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $booking = $stmt->fetch();
    if (!$booking) {
        return false;
    }

    $nowDate = date('Y-m-d');
    $nowTime = date('H:i');

    $pdo->prepare("UPDATE bookings SET status = 'completed', end_time = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$nowTime, $bookingId]);

    $chkLog = $pdo->prepare('SELECT id FROM usage_logs WHERE booking_id = ?');
    $chkLog->execute([$bookingId]);
    if (!$chkLog->fetchColumn()) {
        $dur = is_valid_time_range($booking['start_time'], $nowTime)
            ? calculate_duration_minutes($booking['start_time'], $nowTime)
            : 0;
        $finalNote = $note !== '' ? $note : 'ผู้ใช้ออกจากอุปกรณ์เรียบร้อย';
        $pdo->prepare('INSERT INTO usage_logs (equipment_id, user_id, booking_id, use_date, start_time, end_time, duration_minutes, sample_type, sample_characteristic, sample_quantity, purpose, condition_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                (int) $booking['equipment_id'],
                (int) $booking['user_id'],
                $bookingId,
                $booking['booking_date'] ?: $nowDate,
                $booking['start_time'],
                $nowTime,
                $dur,
                $booking['sample_type'] ?? '',
                $booking['sample_characteristic'] ?? '',
                $booking['sample_quantity'] ?? '',
                $booking['purpose'] ?? '',
                $finalNote,
            ]);
    }
    return true;
}

/**
 * Checks if an equipment is free and eligible for booking right now (no time limit).
 */
function get_equipment_availability(PDO $pdo, int $equipmentId, ?int $excludeBookingId = null): array
{
    $stmt = $pdo->prepare('SELECT id, code, name, status FROM equipment WHERE id = ?');
    $stmt->execute([$equipmentId]);
    $eq = $stmt->fetch();

    if (!$eq) {
        return [
            'can_book' => false,
            'reason' => 'ไม่พบข้อมูลอุปกรณ์',
            'badge_label' => 'ไม่พบข้อมูล',
            'badge_class' => 'badge-danger',
            'occupied_by' => null,
        ];
    }

    if ($eq['status'] !== 'available') {
        return [
            'can_book' => false,
            'reason' => 'อุปกรณ์ "' . $eq['name'] . '" อยู่ในสถานะ "' . equipment_status_label($eq['status']) . '" ไม่สามารถจองได้',
            'badge_label' => equipment_status_label($eq['status']),
            'badge_class' => equipment_status_class($eq['status']),
            'occupied_by' => null,
        ];
    }

    $occupied = get_occupied_equipment_map($pdo, $excludeBookingId);
    if (isset($occupied[$equipmentId])) {
        $occ = $occupied[$equipmentId];
        return [
            'can_book' => false,
            'reason' => 'อุปกรณ์ไม่ว่าง — ' . $occ['detail'] . ' (ต้องรอคืนเครื่องหรือยกเลิกคิวก่อน)',
            'badge_label' => $occ['source'] === 'usage' ? 'ไม่ว่าง (กำลังใช้งาน)' : 'ไม่ว่าง (ถูกจองแล้ว)',
            'badge_class' => 'badge-danger',
            'occupied_by' => $occ['holder'],
        ];
    }

    return [
        'can_book' => true,
        'reason' => 'สถานะอุปกรณ์ว่าง สามารถลงทะเบียนจองได้ (ไม่จำกัดเวลา)',
        'badge_label' => 'ว่าง / พร้อมจอง',
        'badge_class' => 'badge-success',
        'occupied_by' => null,
    ];
}

function calculate_duration_minutes(?string $startTime, ?string $endTime): int
{
    if (!$startTime || !$endTime) {
        return 0;
    }
    $startParts = explode(':', $startTime);
    $endParts = explode(':', $endTime);
    if (count($startParts) < 2 || count($endParts) < 2) {
        return 0;
    }
    $startMin = ((int) $startParts[0] * 60) + (int) $startParts[1];
    $endMin = ((int) $endParts[0] * 60) + (int) $endParts[1];
    return max(0, $endMin - $startMin);
}

function format_duration(int $minutes): string
{
    if ($minutes <= 0) {
        return '-';
    }
    $hours = intdiv($minutes, 60);
    $mins = $minutes % 60;
    if ($hours > 0 && $mins > 0) {
        return "{$hours} ชม. {$mins} นาที";
    }
    if ($hours > 0) {
        return "{$hours} ชม.";
    }
    return "{$mins} นาที";
}

function format_thai_date(?string $dateStr): string
{
    if (!$dateStr) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return $dateStr;
    }
    $months = [
        1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
        5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
        9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
    ];
    $day = (int) date('j', $ts);
    $month = $months[(int) date('n', $ts)] ?? '';
    $yearBe = (int) date('Y', $ts) + 543;
    return "{$day} {$month} {$yearBe}";
}

function is_valid_time_range(string $startTime, string $endTime): bool
{
    if (!preg_match('/^\d{2}:\d{2}$/', $startTime) || !preg_match('/^\d{2}:\d{2}$/', $endTime)) {
        return false;
    }
    return strcmp($endTime, $startTime) > 0;
}

/**
 * Checks whether a booking overlaps any non-cancelled booking for the same equipment and date.
 */
function find_booking_conflict(
    PDO $pdo,
    int $equipmentId,
    string $date,
    string $startTime,
    string $endTime,
    ?int $excludeBookingId = null
): ?array {
    $sql = "SELECT b.*, u.full_name AS user_name, u.user_code
            FROM bookings b
            JOIN users u ON u.id = b.user_id
            WHERE b.equipment_id = ?
              AND b.booking_date = ?
              AND b.status != 'cancelled'
              AND b.start_time < ?
              AND b.end_time > ?";
    $params = [$equipmentId, $date, $endTime, $startTime];

    if ($excludeBookingId !== null) {
        $sql .= ' AND b.id != ?';
        $params[] = $excludeBookingId;
    }
    $sql .= ' ORDER BY b.start_time ASC LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_all_categories(PDO $pdo): array
{
    $dbCats = $pdo->query("SELECT DISTINCT category FROM equipment WHERE category != '' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
    $merged = array_unique(array_merge(DEFAULT_CATEGORIES, $dbCats));
    return array_values($merged);
}

function equipment_image_url(?string $imagePath): string
{
    if ($imagePath && file_exists(__DIR__ . '/../' . ltrim($imagePath, '/'))) {
        return app_url($imagePath);
    }
    return app_url('uploads/equipment/placeholder.svg');
}

/**
 * Handles uploaded image for equipment; returns ['path' => string, 'error' => ?string].
 */
function handle_equipment_image_upload(string $fieldName, string $existingPath = ''): array
{
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['path' => $existingPath, 'error' => null];
    }

    $file = $_FILES[$fieldName];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['path' => $existingPath, 'error' => 'อัปโหลดรูปภาพไม่สำเร็จ (รหัสข้อผิดพลาด ' . $file['error'] . ')'];
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        return ['path' => $existingPath, 'error' => 'ไฟล์รูปภาพต้องมีขนาดไม่เกิน 5 MB'];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
    if (!in_array($ext, $allowedExt, true)) {
        return ['path' => $existingPath, 'error' => 'รองรับเฉพาะไฟล์รูปภาพ .jpg, .jpeg, .png, .webp, .gif, .svg'];
    }

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0777, true);
    }

    $newName = 'eq_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = UPLOAD_DIR . $newName;
    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['path' => $existingPath, 'error' => 'ไม่สามารถบันทึกไฟล์รูปภาพได้'];
    }

    return ['path' => UPLOAD_WEB_PATH . $newName, 'error' => null];
}

/**
 * Resolves an existing user_id or creates a new user from form input.
 * Returns ['user_id' => int, 'error' => ?string].
 */
function resolve_or_create_user(PDO $pdo, array $data): array
{
    $mode = $data['user_mode'] ?? 'existing';
    if ($mode === 'existing') {
        $userId = (int) ($data['user_id'] ?? 0);
        if ($userId <= 0) {
            return ['user_id' => 0, 'error' => 'กรุณาเลือกผู้ใช้งานจากรายชื่อ'];
        }
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        if (!$stmt->fetchColumn()) {
            return ['user_id' => 0, 'error' => 'ไม่พบข้อมูลผู้ใช้งานที่เลือก'];
        }
        return ['user_id' => $userId, 'error' => null];
    }

    $userCode = trim((string) ($data['new_user_code'] ?? ''));
    $firstName = trim((string) ($data['new_first_name'] ?? ''));
    $lastName = trim((string) ($data['new_last_name'] ?? ''));
    $fullName = trim((string) ($data['new_full_name'] ?? ''));
    if ($fullName === '' && ($firstName !== '' || $lastName !== '')) {
        $fullName = trim($firstName . ' ' . $lastName);
    } elseif ($fullName !== '' && $firstName === '') {
        $parts = preg_split('/\s+/', $fullName, 2);
        $firstName = $parts[0] ?? $fullName;
        $lastName = $parts[1] ?? '';
    }

    $userType = trim((string) ($data['new_user_type'] ?? 'student'));
    if (!array_key_exists($userType, USER_TYPES)) {
        $userType = 'student';
    }
    $department = trim((string) ($data['new_department'] ?? ''));
    $phone = trim((string) ($data['new_phone'] ?? ''));
    $email = trim((string) ($data['new_email'] ?? ''));

    if ($fullName === '') {
        return ['user_id' => 0, 'error' => 'กรุณากรอกชื่อ-นามสกุลผู้ใช้ใหม่'];
    }

    if ($userCode === '') {
        $nextNum = ((int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM users')->fetchColumn()) + 1;
        $userCode = 'U-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM users WHERE user_code = ?');
    $checkStmt->execute([$userCode]);
    if ($checkStmt->fetchColumn()) {
        return ['user_id' => 0, 'error' => "รหัสผู้ใช้ {$userCode} มีอยู่ในระบบแล้ว กรุณาเลือกจากรายชื่อผู้ใช้เก่า"];
    }

    $ins = $pdo->prepare('INSERT INTO users (user_code, first_name, last_name, full_name, user_type, department, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $ins->execute([$userCode, $firstName, $lastName, $fullName, $userType, $department, $phone, $email]);
    return ['user_id' => (int) $pdo->lastInsertId(), 'error' => null];
}

function build_history_filters(array $input, string $dateColumn): array
{
    $where = ['1=1'];
    $params = [];

    $equipmentId = (int) ($input['equipment_id'] ?? 0);
    if ($equipmentId > 0) {
        $where[] = 't.equipment_id = ?';
        $params[] = $equipmentId;
    }

    $userId = (int) ($input['user_id'] ?? 0);
    if ($userId > 0) {
        $where[] = 't.user_id = ?';
        $params[] = $userId;
    }

    $dateFrom = trim((string) ($input['date_from'] ?? ''));
    if ($dateFrom !== '') {
        $where[] = "t.{$dateColumn} >= ?";
        $params[] = $dateFrom;
    }

    $dateTo = trim((string) ($input['date_to'] ?? ''));
    if ($dateTo !== '') {
        $where[] = "t.{$dateColumn} <= ?";
        $params[] = $dateTo;
    }

    $q = trim((string) ($input['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(e.name LIKE ? OR e.code LIKE ? OR u.full_name LIKE ? OR u.user_code LIKE ? OR t.purpose LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    return [implode(' AND ', $where), $params];
}
