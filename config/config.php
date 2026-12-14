<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Bangkok');

define('APP_NAME', 'ระบบจองอุปกรณ์ห้องปฏิบัติการ มรภ.บ้านสมเด็จเจ้าพระยา');
define('APP_SHORT_NAME', 'BSRU LabEquip');

// Database configuration (XAMPP MySQL primary, SQLite fallback if MySQL is offline)
define('DB_DRIVER', 'auto'); // 'auto', 'mysql', or 'sqlite'
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'lol_equipment_booking');
define('DB_USER', 'root');
define('DB_PASS', '');
define('SQLITE_PATH', __DIR__ . '/../database/equipment_booking.sqlite');

// Base path helper (works whether accessed via /LOL or built-in PHP server root)
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$rootDir = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
$docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');

if ($docRoot !== '' && str_starts_with(strtolower($rootDir), strtolower($docRoot))) {
    $relativeBase = substr($rootDir, strlen($docRoot));
    $relativeBase = '/' . trim($relativeBase, '/');
    if ($relativeBase === '/') {
        $relativeBase = '';
    }
} else {
    $relativeBase = '';
}
define('BASE_URL', $relativeBase);

define('UPLOAD_DIR', __DIR__ . '/../uploads/equipment/');
define('UPLOAD_WEB_PATH', 'uploads/equipment/');

const EQUIPMENT_STATUSES = [
    'available' => 'พร้อมใช้',
    'maintenance' => 'ซ่อม',
    'disabled' => 'ปิดใช้งาน',
];

const BOOKING_STATUSES = [
    'confirmed' => 'ยืนยันจอง',
    'completed' => 'คืนเครื่อง/ใช้งานแล้ว',
    'cancelled' => 'ยกเลิก',
];

const USER_TYPES = [
    'student' => 'นักศึกษา',
    'staff' => 'บุคลากร',
    'general' => 'บุคคลทั่วไป',
];

const DEFAULT_CATEGORIES = [
    'เครื่องมือวัดและทดสอบ',
    'อุปกรณ์ห้องปฏิบัติการ',
    'เครื่องมือช่างและวิศวกรรม',
    'อุปกรณ์อิเล็กทรอนิกส์',
    'เครื่องจักรและงานผลิต',
    'อื่นๆ',
];
