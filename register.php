<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();

$createdUser = null;
$formData = [
    'user_type' => 'student',
    'first_name' => '',
    'last_name' => '',
    'phone' => '',
    'user_code' => '',
    'department' => '',
    'email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token ไม่ตรงกัน)');
        header('Location: register.php');
        exit;
    }

    $formData['user_type'] = trim((string) ($_POST['user_type'] ?? 'student'));
    $formData['first_name'] = trim((string) ($_POST['first_name'] ?? ''));
    $formData['last_name'] = trim((string) ($_POST['last_name'] ?? ''));
    $formData['phone'] = trim((string) ($_POST['phone'] ?? ''));
    $formData['user_code'] = trim((string) ($_POST['user_code'] ?? ''));
    $formData['department'] = trim((string) ($_POST['department'] ?? ''));
    $formData['email'] = trim((string) ($_POST['email'] ?? ''));

    if (!array_key_exists($formData['user_type'], USER_TYPES)) {
        set_flash('error', 'กรุณาเลือกประเภทสมาชิก (นักศึกษา / บุคลากร / บุคคลทั่วไป)');
    } elseif ($formData['first_name'] === '' || $formData['last_name'] === '' || $formData['phone'] === '') {
        set_flash('error', 'กรุณากรอก ชื่อ นามสกุล และเบอร์โทรศัพท์ ให้ครบถ้วน');
    } else {
        $userCode = $formData['user_code'];
        if ($userCode === '') {
            $nextNum = ((int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM users')->fetchColumn()) + 1;
            $userCode = 'U-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
            while (true) {
                $chk = $pdo->prepare('SELECT id FROM users WHERE user_code = ?');
                $chk->execute([$userCode]);
                if (!$chk->fetchColumn()) {
                    break;
                }
                $nextNum++;
                $userCode = 'U-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
            }
        } else {
            $chk = $pdo->prepare('SELECT id FROM users WHERE user_code = ?');
            $chk->execute([$userCode]);
            if ($chk->fetchColumn()) {
                set_flash('error', "รหัสสมาชิก {$userCode} มีอยู่ในระบบแล้ว กรุณาใช้รหัสอื่นหรือเลือกรายชื่อเดิมในหน้าจอง");
                $userCode = '';
            }
        }

        if ($userCode !== '') {
            $fullName = $formData['first_name'] . ' ' . $formData['last_name'];
            $dept = $formData['department'] !== '' ? $formData['department'] : user_type_label($formData['user_type']);

            $ins = $pdo->prepare('INSERT INTO users (user_code, first_name, last_name, full_name, user_type, department, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([
                $userCode,
                $formData['first_name'],
                $formData['last_name'],
                $fullName,
                $formData['user_type'],
                $dept,
                $formData['phone'],
                $formData['email'],
            ]);
            $newId = (int) $pdo->lastInsertId();
            $createdUser = [
                'id' => $newId,
                'user_code' => $userCode,
                'full_name' => $fullName,
                'user_type' => $formData['user_type'],
                'phone' => $formData['phone'],
            ];
            set_flash('success', "สมัครสมาชิกสำเร็จ! สามารถใช้เบอร์ {$formData['phone']} เข้าสู่ระบบได้เลย");
            $formData = [
                'user_type' => 'student',
                'first_name' => '',
                'last_name' => '',
                'phone' => '',
                'user_code' => '',
                'department' => '',
                'email' => '',
            ];
        }
    }
}

$pageTitle = 'สมัครสมาชิกผู้ใช้งาน';
$activePage = 'register';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">สมัครสมาชิกผู้ใช้งาน</h1>
    <p class="page-subtitle">ลงทะเบียนครั้งเดียว แล้วใช้เบอร์โทรศัพท์เข้าสู่ระบบเพื่อจองอุปกรณ์ได้ทันที</p>
  </div>
  <div class="actions-row">
    <a href="<?= e(app_url('login.php')) ?>" class="btn btn-outline">เข้าสู่ระบบด้วยเบอร์โทร &rarr;</a>
  </div>
</div>

<div style="max-width:680px;margin:0 auto;">
  <?php if ($createdUser): ?>
    <div class="card" style="background:var(--sky);margin-bottom:24px;">
      <h2 class="card-title" style="margin-bottom:10px;">สมัครสมาชิกสำเร็จ!</h2>
      <p style="margin:0 0 14px;font-weight:600;">
        รหัส: <span class="mono"><?= e($createdUser['user_code']) ?></span> &bull;
        ชื่อ: <strong><?= e($createdUser['full_name']) ?></strong> &bull;
        ประเภท: <span class="badge badge-warning"><?= e(user_type_label($createdUser['user_type'])) ?></span> &bull;
        เบอร์โทร: <strong class="mono"><?= e($createdUser['phone']) ?></strong>
      </p>
      <div class="actions-row">
        <a href="<?= e(app_url('login.php?phone=' . urlencode($createdUser['phone']))) ?>" class="btn btn-yellow">ไปหน้าเข้าสู่ระบบ (กรอกเบอร์โทร) &rarr;</a>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">กรอกข้อมูลสมัครสมาชิก</h2>
      <span class="badge badge-warning">ใช้เวลาไม่ถึง 1 นาที</span>
    </div>

    <form method="post" action="register.php">
      <?= csrf_field() ?>

      <!-- 3 Tactile Buttons for User Type -->
      <div class="form-group">
        <label class="form-label">สถานะ / ประเภทผู้ใช้งาน <span class="required">*</span></label>
        <div class="user-type-grid">
          <label class="user-type-option">
            <input type="radio" name="user_type" value="student" <?= $formData['user_type'] === 'student' ? 'checked' : '' ?> required>
            <span class="user-type-card">
              <span class="user-type-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
              </span>
              <span>นักศึกษา</span>
            </span>
          </label>

          <label class="user-type-option">
            <input type="radio" name="user_type" value="staff" <?= $formData['user_type'] === 'staff' ? 'checked' : '' ?>>
            <span class="user-type-card">
              <span class="user-type-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>
              </span>
              <span>บุคลากร</span>
            </span>
          </label>

          <label class="user-type-option">
            <input type="radio" name="user_type" value="general" <?= $formData['user_type'] === 'general' ? 'checked' : '' ?>>
            <span class="user-type-card">
              <span class="user-type-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              </span>
              <span>บุคคลทั่วไป</span>
            </span>
          </label>
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="first_name">ชื่อ <span class="required">*</span></label>
          <input type="text" id="first_name" name="first_name" value="<?= e($formData['first_name']) ?>" placeholder="กรอกชื่อจริง" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="last_name">นามสกุล <span class="required">*</span></label>
          <input type="text" id="last_name" name="last_name" value="<?= e($formData['last_name']) ?>" placeholder="กรอกนามสกุล" required>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="phone">เบอร์โทรศัพท์ <span class="required">*</span></label>
        <input type="text" id="phone" name="phone" value="<?= e($formData['phone']) ?>" placeholder="เช่น 081-234-5678" required>
      </div>

      <div style="background:var(--cream);border:2px dashed var(--rule);border-radius:16px;padding:14px 16px;margin-bottom:18px;">
        <div style="font-size:0.84rem;font-weight:700;color:var(--ink-muted);margin-bottom:10px;">ข้อมูลเพิ่มเติม (ไม่บังคับ)</div>
        <div class="form-grid">
          <div class="form-group" style="margin-bottom:8px;">
            <label class="form-label" for="user_code">รหัสนักศึกษา / รหัสบุคลากร</label>
            <input type="text" id="user_code" name="user_code" value="<?= e($formData['user_code']) ?>" placeholder="เว้นว่างเพื่อสร้างรหัสอัตโนมัติ">
          </div>
          <div class="form-group" style="margin-bottom:8px;">
            <label class="form-label" for="department">คณะ / สาขา / หน่วยงาน</label>
            <input type="text" id="department" name="department" value="<?= e($formData['department']) ?>" placeholder="เช่น คณะวิทยาศาสตร์และเทคโนโลยี">
          </div>
          <div class="form-group full" style="margin-bottom:0;">
            <label class="form-label" for="email">อีเมล</label>
            <input type="email" id="email" name="email" value="<?= e($formData['email']) ?>" placeholder="name@example.com">
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-yellow" style="width:100%;font-size:1rem;">ยืนยันสมัครสมาชิก</button>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
