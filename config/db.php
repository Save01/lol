<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Returns a singleton PDO connection and ensures schema + seed data exist.
 */
function get_db(): PDO
{
    static $pdo = null;
    static $driver = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $tryMysql = (DB_DRIVER === 'auto' || DB_DRIVER === 'mysql');
    if ($tryMysql) {
        try {
            $dsnServer = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
            $opts = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 2,
            ];
            $serverPdo = new PDO($dsnServer, DB_USER, DB_PASS, $opts);
            $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $dsnDb = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
            $pdo = new PDO($dsnDb, DB_USER, DB_PASS, $opts);
            $driver = 'mysql';
        } catch (Throwable $e) {
            if (DB_DRIVER === 'mysql') {
                throw $e;
            }
        }
    }

    if (!$pdo instanceof PDO) {
        $dbDir = dirname(SQLITE_PATH);
        if (!is_dir($dbDir)) {
            mkdir($dbDir, 0777, true);
        }
        $pdo = new PDO('sqlite:' . SQLITE_PATH, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $driver = 'sqlite';
    }

    $GLOBALS['ACTIVE_DB_DRIVER'] = $driver;
    ensure_schema_and_seed($pdo, $driver);

    return $pdo;
}

function get_db_driver(): string
{
    if (!isset($GLOBALS['ACTIVE_DB_DRIVER'])) {
        get_db();
    }
    return (string) ($GLOBALS['ACTIVE_DB_DRIVER'] ?? 'sqlite');
}

function ensure_schema_and_seed(PDO $pdo, string $driver): void
{
    if ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS admins (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL DEFAULT '',
                admin_code VARCHAR(50) DEFAULT '',
                first_name VARCHAR(80) DEFAULT '',
                last_name VARCHAR(80) DEFAULT '',
                full_name VARCHAR(120) NOT NULL,
                user_type VARCHAR(20) NOT NULL DEFAULT 'staff',
                faculty VARCHAR(150) DEFAULT '',
                phone VARCHAR(40) DEFAULT '',
                email VARCHAR(120) DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS equipment (
                id INT AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(50) NOT NULL UNIQUE,
                name VARCHAR(150) NOT NULL,
                category VARCHAR(100) NOT NULL,
                location VARCHAR(150) DEFAULT '',
                description TEXT,
                specifications TEXT,
                image_path VARCHAR(255) DEFAULT '',
                status VARCHAR(20) NOT NULL DEFAULT 'available',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_code VARCHAR(50) NOT NULL UNIQUE,
                first_name VARCHAR(80) DEFAULT '',
                last_name VARCHAR(80) DEFAULT '',
                full_name VARCHAR(150) NOT NULL,
                user_type VARCHAR(20) NOT NULL DEFAULT 'student',
                department VARCHAR(120) DEFAULT '',
                phone VARCHAR(40) DEFAULT '',
                email VARCHAR(120) DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS bookings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                equipment_id INT NOT NULL,
                user_id INT NOT NULL,
                booking_date VARCHAR(10) NOT NULL,
                start_time VARCHAR(5) NOT NULL,
                end_time VARCHAR(5) NULL DEFAULT '',
                sample_type VARCHAR(150) DEFAULT '',
                sample_characteristic VARCHAR(200) DEFAULT '',
                sample_quantity VARCHAR(50) DEFAULT '',
                purpose VARCHAR(255) DEFAULT '',
                status VARCHAR(20) NOT NULL DEFAULT 'confirmed',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_bookings_eq FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE,
                CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS usage_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                equipment_id INT NOT NULL,
                user_id INT NOT NULL,
                booking_id INT NULL,
                use_date VARCHAR(10) NOT NULL,
                start_time VARCHAR(5) NOT NULL,
                end_time VARCHAR(5) NULL,
                duration_minutes INT NOT NULL DEFAULT 0,
                sample_type VARCHAR(150) DEFAULT '',
                sample_characteristic VARCHAR(200) DEFAULT '',
                sample_quantity VARCHAR(50) DEFAULT '',
                purpose VARCHAR(255) DEFAULT '',
                condition_note VARCHAR(255) DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_logs_eq FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE,
                CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT fk_logs_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS admins (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL DEFAULT '',
                admin_code TEXT DEFAULT '',
                first_name TEXT DEFAULT '',
                last_name TEXT DEFAULT '',
                full_name TEXT NOT NULL,
                user_type TEXT NOT NULL DEFAULT 'staff',
                faculty TEXT DEFAULT '',
                phone TEXT DEFAULT '',
                email TEXT DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS equipment (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                category TEXT NOT NULL,
                location TEXT DEFAULT '',
                description TEXT DEFAULT '',
                specifications TEXT DEFAULT '',
                image_path TEXT DEFAULT '',
                status TEXT NOT NULL DEFAULT 'available',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_code TEXT NOT NULL UNIQUE,
                first_name TEXT DEFAULT '',
                last_name TEXT DEFAULT '',
                full_name TEXT NOT NULL,
                user_type TEXT NOT NULL DEFAULT 'student',
                department TEXT DEFAULT '',
                phone TEXT DEFAULT '',
                email TEXT DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS bookings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                equipment_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                booking_date TEXT NOT NULL,
                start_time TEXT NOT NULL,
                end_time TEXT DEFAULT '',
                sample_type TEXT DEFAULT '',
                sample_characteristic TEXT DEFAULT '',
                sample_quantity TEXT DEFAULT '',
                purpose TEXT DEFAULT '',
                status TEXT NOT NULL DEFAULT 'confirmed',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            );
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS usage_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                equipment_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                booking_id INTEGER NULL,
                use_date TEXT NOT NULL,
                start_time TEXT NOT NULL,
                end_time TEXT NULL,
                duration_minutes INTEGER NOT NULL DEFAULT 0,
                sample_type TEXT DEFAULT '',
                sample_characteristic TEXT DEFAULT '',
                sample_quantity TEXT DEFAULT '',
                purpose TEXT DEFAULT '',
                condition_note TEXT DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL
            );
        ");
    }

    ensure_migrations($pdo, $driver);
    seed_initial_data($pdo);
}

function ensure_migrations(PDO $pdo, string $driver): void
{
    if ($driver === 'mysql') {
        $aCols = $pdo->query("SHOW COLUMNS FROM admins")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('admin_code', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN admin_code VARCHAR(50) DEFAULT '' AFTER password_hash");
        }
        if (!in_array('first_name', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN first_name VARCHAR(80) DEFAULT '' AFTER admin_code");
        }
        if (!in_array('last_name', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN last_name VARCHAR(80) DEFAULT '' AFTER first_name");
        }
        if (!in_array('user_type', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN user_type VARCHAR(20) NOT NULL DEFAULT 'staff' AFTER full_name");
        }
        if (!in_array('faculty', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN faculty VARCHAR(150) DEFAULT '' AFTER user_type");
        }
        if (!in_array('phone', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN phone VARCHAR(40) DEFAULT '' AFTER faculty");
        }
        if (!in_array('email', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN email VARCHAR(120) DEFAULT '' AFTER phone");
        }
        if (!in_array('updated_at', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }

        $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('first_name', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN first_name VARCHAR(80) DEFAULT '' AFTER user_code");
        }
        if (!in_array('last_name', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN last_name VARCHAR(80) DEFAULT '' AFTER first_name");
        }
        if (!in_array('user_type', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN user_type VARCHAR(20) NOT NULL DEFAULT 'student' AFTER full_name");
        }
        $pdo->exec("ALTER TABLE bookings MODIFY COLUMN end_time VARCHAR(5) NULL DEFAULT ''");

        $bCols = $pdo->query("SHOW COLUMNS FROM bookings")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('sample_type', $bCols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN sample_type VARCHAR(150) DEFAULT '' AFTER end_time");
        }
        if (!in_array('sample_characteristic', $bCols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN sample_characteristic VARCHAR(200) DEFAULT '' AFTER sample_type");
        }
        if (!in_array('sample_quantity', $bCols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN sample_quantity VARCHAR(50) DEFAULT '' AFTER sample_characteristic");
        }

        $lCols = $pdo->query("SHOW COLUMNS FROM usage_logs")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('sample_type', $lCols, true)) {
            $pdo->exec("ALTER TABLE usage_logs ADD COLUMN sample_type VARCHAR(150) DEFAULT '' AFTER duration_minutes");
        }
        if (!in_array('sample_characteristic', $lCols, true)) {
            $pdo->exec("ALTER TABLE usage_logs ADD COLUMN sample_characteristic VARCHAR(200) DEFAULT '' AFTER sample_type");
        }
        if (!in_array('sample_quantity', $lCols, true)) {
            $pdo->exec("ALTER TABLE usage_logs ADD COLUMN sample_quantity VARCHAR(50) DEFAULT '' AFTER sample_characteristic");
        }
    } else {
        $aCols = array_column($pdo->query("PRAGMA table_info(admins)")->fetchAll(), 'name');
        if (!in_array('admin_code', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN admin_code TEXT DEFAULT ''");
        }
        if (!in_array('first_name', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN first_name TEXT DEFAULT ''");
        }
        if (!in_array('last_name', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN last_name TEXT DEFAULT ''");
        }
        if (!in_array('user_type', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN user_type TEXT NOT NULL DEFAULT 'staff'");
        }
        if (!in_array('faculty', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN faculty TEXT DEFAULT ''");
        }
        if (!in_array('phone', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN phone TEXT DEFAULT ''");
        }
        if (!in_array('email', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN email TEXT DEFAULT ''");
        }
        if (!in_array('updated_at', $aCols, true)) {
            $pdo->exec("ALTER TABLE admins ADD COLUMN updated_at DATETIME");
        }

        $cols = array_column($pdo->query("PRAGMA table_info(users)")->fetchAll(), 'name');
        if (!in_array('first_name', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN first_name TEXT DEFAULT ''");
        }
        if (!in_array('last_name', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN last_name TEXT DEFAULT ''");
        }
        if (!in_array('user_type', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN user_type TEXT NOT NULL DEFAULT 'student'");
        }

        $bCols = array_column($pdo->query("PRAGMA table_info(bookings)")->fetchAll(), 'name');
        if (!in_array('sample_type', $bCols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN sample_type TEXT DEFAULT ''");
        }
        if (!in_array('sample_characteristic', $bCols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN sample_characteristic TEXT DEFAULT ''");
        }
        if (!in_array('sample_quantity', $bCols, true)) {
            $pdo->exec("ALTER TABLE bookings ADD COLUMN sample_quantity TEXT DEFAULT ''");
        }

        $lCols = array_column($pdo->query("PRAGMA table_info(usage_logs)")->fetchAll(), 'name');
        if (!in_array('sample_type', $lCols, true)) {
            $pdo->exec("ALTER TABLE usage_logs ADD COLUMN sample_type TEXT DEFAULT ''");
        }
        if (!in_array('sample_characteristic', $lCols, true)) {
            $pdo->exec("ALTER TABLE usage_logs ADD COLUMN sample_characteristic TEXT DEFAULT ''");
        }
        if (!in_array('sample_quantity', $lCols, true)) {
            $pdo->exec("ALTER TABLE usage_logs ADD COLUMN sample_quantity TEXT DEFAULT ''");
        }
    }
}

function seed_initial_data(PDO $pdo): void
{
    $chkAdmin = $pdo->prepare("SELECT id FROM admins WHERE phone = ? OR admin_code = ? LIMIT 1");
    $chkAdmin->execute(['099-999-9999', '6621207009']);
    if (!$chkAdmin->fetchColumn()) {
        $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash, admin_code, first_name, last_name, full_name, user_type, faculty, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            '6621207009',
            password_hash('0999999999', PASSWORD_DEFAULT),
            '6621207009',
            'ธัญวุฒิ',
            'นามมนตรี',
            'ธัญวุฒิ นามมนตรี',
            'staff',
            'วิทยาศาสตร์และเทคโนโลยี',
            '099-999-9999',
            '6621207009@bsru.ac.th',
        ]);
    }

    $chkAdminUser = $pdo->prepare("SELECT id FROM users WHERE phone = ? OR user_code = ? LIMIT 1");
    $chkAdminUser->execute(['099-999-9999', '6621207009']);
    if (!$chkAdminUser->fetchColumn()) {
        $uStmt = $pdo->prepare('INSERT INTO users (user_code, first_name, last_name, full_name, user_type, department, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $uStmt->execute([
            '6621207009',
            'ธัญวุฒิ',
            'นามมนตรี',
            'ธัญวุฒิ นามมนตรี',
            'staff',
            'วิทยาศาสตร์และเทคโนโลยี',
            '099-999-9999',
            '6621207009@bsru.ac.th',
        ]);
    }

    $eqCount = (int) $pdo->query('SELECT COUNT(*) FROM equipment')->fetchColumn();
    if ($eqCount === 0) {
        $items = [
            [
                'EQ-001',
                'กล้องจุลทรรศน์ดิจิทัล 4K (Digital Microscope)',
                'อุปกรณ์ห้องปฏิบัติการ',
                'ห้องปฏิบัติการ A-201',
                'กล้องจุลทรรศน์กำลังขยายสูงพร้อมกล้องบันทึกภาพ 4K สำหรับตรวจสอบชิ้นงานขนาดเล็กและวิเคราะห์พื้นผิววัสดุ',
                "กำลังขยาย: 40x - 2000x\nความละเอียดกล้อง: 4K UHD\nการเชื่อมต่อ: USB 3.0 / HDMI\nระบบไฟ: LED ปรับความสว่างได้",
                'uploads/equipment/microscope.svg',
                'available',
            ],
            [
                'EQ-002',
                'เครื่องพิมพ์ 3 มิติ (3D Printer Pro X)',
                'เครื่องจักรและงานผลิต',
                'ห้อง FabLab B-104',
                'เครื่องพิมพ์ 3 มิติความแม่นยำสูง รองรับเส้นใย PLA, PETG, ABS สำหรับสร้างชิ้นงานต้นแบบและอุปกรณ์ประกอบ',
                "พื้นที่พิมพ์: 250 x 250 x 260 mm\nความละเอียดชั้น: 0.05 - 0.30 mm\nหัวฉีด: 0.4 mm Direct Drive\nความเร็วสูงสุด: 300 mm/s",
                'uploads/equipment/printer3d.svg',
                'available',
            ],
            [
                'EQ-003',
                'ออสซิลโลสโคป 4 ช่องสัญญาณ (Oscilloscope 200MHz)',
                'เครื่องมือวัดและทดสอบ',
                'ห้องอิเล็กทรอนิกส์ C-302',
                'เครื่องวัดรูปคลื่นสัญญาณไฟฟ้า 4 แชนเนล ความเร็วสุ่ม 2 GSa/s พร้อมหน้าจอสัมผัสสีขนาดใหญ่',
                "แบนด์วิดท์: 200 MHz\nช่องสัญญาณ: 4 Analog Channels\nSample Rate: 2 GSa/s\nหน้าจอ: 10.1 นิ้ว Touch Screen",
                'uploads/equipment/oscilloscope.svg',
                'available',
            ],
            [
                'EQ-004',
                'เครื่องตัดเลเซอร์ CO2 (Laser Cutter 80W)',
                'เครื่องจักรและงานผลิต',
                'ห้อง FabLab B-105',
                'เครื่องตัดและแกะสลักเลเซอร์กำลังสูง สำหรับงานอะคริลิก ไม้ และหนัง พร้อมระบบดูดควันอัตโนมัติ',
                "กำลังเลเซอร์: 80W CO2\nพื้นที่ทำงาน: 600 x 400 mm\nความหนาตัดสูงสุด (อะคริลิก): 12 mm\nระบบระบายความร้อน: Water Chiller CW-5200",
                'uploads/equipment/lasercutter.svg',
                'maintenance',
            ],
            [
                'EQ-005',
                'เครื่องเหวี่ยงสารความเร็วสูง (Centrifuge)',
                'อุปกรณ์ห้องปฏิบัติการ',
                'ห้องปฏิบัติการ A-203',
                'เครื่องปั่นเหวี่ยงแยกสารควบคุมอุณหภูมิ สำหรับงานวิเคราะห์ตัวอย่างทางชีวภาพและเคมี',
                "ความเร็วรอบสูงสุด: 15,000 RPM\nความจุ: 24 x 1.5/2.0 mL\nช่วงอุณหภูมิ: -10°C ถึง +40°C\nตั้งเวลา: 1 - 99 นาที",
                'uploads/equipment/centrifuge.svg',
                'available',
            ],
            [
                'EQ-006',
                'สถานีหัวแร้งลมร้อนดิจิทัล (SMD Rework Station)',
                'อุปกรณ์อิเล็กทรอนิกส์',
                'ห้องอิเล็กทรอนิกส์ C-301',
                'ชุดบัดกรีและเป่าลมร้อน SMD ควบคุมอุณหภูมิแม่นยำสำหรับซ่อมบำรุงและประกอบแผงวงจร PCB',
                "กำลังไฟ: 750W\nอุณหภูมิหัวแร้ง: 200°C - 480°C\nอุณหภูมิลมร้อน: 100°C - 500°C\nระบบป้องกันไฟฟ้าสถิต (ESD Safe)",
                'uploads/equipment/solder.svg',
                'disabled',
            ],
        ];
        $stmt = $pdo->prepare('INSERT INTO equipment (code, name, category, location, description, specifications, image_path, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($items as $item) {
            $stmt->execute($item);
        }
    }

    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount === 0) {
        $users = [
            ['U-001', 'สมชาย', 'ใจดี', 'สมชาย ใจดี', 'student', 'วิศวกรรมไฟฟ้า', '081-234-5678', 'somchai@example.com'],
            ['U-002', 'กัลยา', 'ศรีสุข', 'กัลยา ศรีสุข', 'staff', 'วิทยาศาสตร์เคมี', '089-876-5432', 'kanlaya@example.com'],
            ['U-003', 'ธนากร', 'มั่นคง', 'ธนากร มั่นคง', 'student', 'วิศวกรรมเครื่องกล', '086-555-1122', 'thanakorn@example.com'],
            ['U-004', 'ปิยะนุช', 'วงศ์คำ', 'ปิยะนุช วงศ์คำ', 'staff', 'เทคโนโลยีชีวภาพ', '092-334-7788', 'piyanuch@example.com'],
            ['U-005', 'ณัฐวุฒิ', 'รุ่งเรือง', 'ณัฐวุฒิ รุ่งเรือง', 'general', 'บุคคลทั่วไป', '084-112-9900', 'nattawut@example.com'],
        ];
        $stmt = $pdo->prepare('INSERT INTO users (user_code, first_name, last_name, full_name, user_type, department, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($users as $u) {
            $stmt->execute($u);
        }
    }

    $bookingCount = (int) $pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
    if ($bookingCount === 0) {
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $bookings = [
            [1, 2, $yesterday, '09:00', '11:00', 'ส่องตรวจโครงสร้างผลึกตัวอย่าง Lab 3', 'completed'],
            [2, 5, $today, '13:00', '', 'พิมพ์ชิ้นงานต้นแบบโครงหุ่นยนต์ (ไม่จำกัดเวลา)', 'confirmed'],
            [3, 1, $yesterday, '10:00', '12:00', 'ทดสอบสัญญาณ PWM วงจรอินเวอร์เตอร์', 'completed'],
        ];
        $stmt = $pdo->prepare('INSERT INTO bookings (equipment_id, user_id, booking_date, start_time, end_time, purpose, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($bookings as $b) {
            $stmt->execute($b);
        }
    }

    $logCount = (int) $pdo->query('SELECT COUNT(*) FROM usage_logs')->fetchColumn();
    if ($logCount === 0) {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $twoDaysAgo = date('Y-m-d', strtotime('-2 days'));
        $logs = [
            [1, 2, null, $twoDaysAgo, '09:00', '11:30', 150, 'วิเคราะห์พื้นผิววัสดุโพลีเมอร์', 'อุปกรณ์ปกติ ทำความสะอาดเลนส์เรียบร้อย'],
            [2, 3, null, $yesterday, '10:00', '14:15', 255, 'พิมพ์ขายึดเซนเซอร์ต้นแบบ', 'เรียบร้อยดี เหลือเส้น PLA สีขาว ~60%'],
            [3, 1, null, $yesterday, '13:30', '15:00', 90, 'วัดสัญญาณวงจรขยายเสียง', 'ใช้งานปกติ'],
            [5, 4, null, date('Y-m-d'), '08:30', '09:45', 75, 'แยกตะกอนตัวอย่างน้ำ', 'ทำความสะอาดโถปั่นเรียบร้อย'],
        ];
        $stmt = $pdo->prepare('INSERT INTO usage_logs (equipment_id, user_id, booking_id, use_date, start_time, end_time, duration_minutes, purpose, condition_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($logs as $l) {
            $stmt->execute($l);
        }
    }
}
