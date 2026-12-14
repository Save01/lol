<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();

$prefillPhone = trim((string) ($_GET['phone'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token ไม่ตรงกัน)');
        header('Location: login.php');
        exit;
    }

    $phoneInput = trim((string) ($_POST['phone'] ?? ''));
    if ($phoneInput === '') {
        set_flash('error', 'กรุณากรอกเบอร์โทรศัพท์ที่สมัครสมาชิกไว้');
        header('Location: login.php');
        exit;
    }

    // Check Admin accounts by phone number seamlessly (no separate admin login UI)
    $admin = find_admin_by_phone($pdo, $phoneInput);
    if ($admin) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_username'] = $admin['username'] ?: ($admin['admin_code'] ?? $admin['phone']);
        $_SESSION['admin_full_name'] = $admin['full_name'];

        $linkedMember = find_user_by_phone($pdo, $phoneInput);
        if ($linkedMember) {
            set_member_session($linkedMember);
        }

        set_flash('success', 'เข้าสู่ระบบสำเร็จ ยินดีต้อนรับ ' . $admin['full_name']);
        header('Location: admin/dashboard.php');
        exit;
    }

    // Check regular Member accounts by phone number
    $member = find_user_by_phone($pdo, $phoneInput);
    if ($member) {
        session_regenerate_id(true);
        unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_full_name']);
        set_member_session($member);
        set_flash('success', 'เข้าสู่ระบบสำเร็จ ยินดีต้อนรับ ' . $member['full_name'] . ' — คลิกที่รูปอุปกรณ์เพื่อจองได้เลย');
        header('Location: index.php#catalog');
        exit;
    }

    set_flash('error', 'ไม่พบเบอร์โทรศัพท์ "' . $phoneInput . '" ในระบบ กรุณาตรวจสอบเบอร์โทรหรือสมัครสมาชิกใหม่');
    header('Location: login.php?phone=' . urlencode($phoneInput));
    exit;
}

$pageTitle = 'เข้าสู่ระบบ';
$activePage = 'login';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">เข้าสู่ระบบ</h1>
    <p class="page-subtitle">กรอกเพียงเบอร์โทรศัพท์ที่สมัครไว้เพื่อเข้าสู่ระบบและเริ่มใช้งาน</p>
  </div>
  <a href="<?= e(app_url('register.php')) ?>" class="btn btn-yellow">+ สมัครสมาชิกใหม่</a>
</div>

<div style="max-width:520px;margin:18px auto 40px;">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">เข้าสู่ระบบด้วยเบอร์โทรศัพท์</h2>
      <a href="<?= e(app_url('register.php')) ?>" class="btn btn-outline btn-sm">สมัครสมาชิก</a>
    </div>

    <form method="post" action="login.php">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label" for="member_phone">เบอร์โทรศัพท์ที่สมัครไว้ <span class="required">*</span></label>
        <input type="text" id="member_phone" name="phone" value="<?= e($prefillPhone) ?>" placeholder="เช่น 081-234-5678 หรือ 0812345678" required autofocus>
      </div>
      <p style="margin:0 0 18px;font-size:0.86rem;color:var(--ink-muted);">
        กรอกเบอร์โทรศัพท์ที่ลงทะเบียนไว้ ระบบจะพาเข้าสู่หน้าใช้งานของบัญชีคุณโดยอัตโนมัติ
      </p>
      <button type="submit" class="btn btn-yellow" style="width:100%;font-size:1rem;">เข้าสู่ระบบ &rarr;</button>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
