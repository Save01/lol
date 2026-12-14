<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin('../login.php');

$pdo = get_db();
$currentAdmin = current_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token)');
        header('Location: admins.php');
        exit;
    }

    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $totalAdmins = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        if ($totalAdmins <= 1) {
            set_flash('error', 'ไม่สามารถลบแอดมินคนสุดท้ายในระบบได้');
            header('Location: admins.php');
            exit;
        }
        if ($currentAdmin && $id === (int) $currentAdmin['id']) {
            set_flash('error', 'ไม่สามารถลบบัญชีแอดมินที่กำลังใช้งานอยู่ได้');
            header('Location: admins.php');
            exit;
        }
        if ($id > 0) {
            $del = $pdo->prepare('DELETE FROM admins WHERE id = ?');
            $del->execute([$id]);
            set_flash('success', 'ลบบัญชีแอดมินเรียบร้อยแล้ว');
        }
        header('Location: admins.php');
        exit;
    }

    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $userType = trim((string) ($_POST['user_type'] ?? 'staff'));
        if (!array_key_exists($userType, USER_TYPES)) {
            $userType = 'staff';
        }
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? ''));
        $adminCode = trim((string) ($_POST['admin_code'] ?? ''));
        $faculty = trim((string) ($_POST['faculty'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));

        $fullName = trim($firstName . ' ' . $lastName);

        if ($phone === '' || $firstName === '' || $lastName === '') {
            set_flash('error', 'กรุณากรอกเบอร์โทรศัพท์ ชื่อ และนามสกุล');
            header('Location: admins.php' . ($id ? '?edit_id=' . $id : ''));
            exit;
        }

        // Duplicate phone check across admins
        $phoneDigits = normalize_phone($phone);
        $allAdmins = $pdo->query('SELECT id, phone FROM admins')->fetchAll();
        foreach ($allAdmins as $ex) {
            if ($id && (int) $ex['id'] === $id) {
                continue;
            }
            if ($ex['phone'] !== '' && normalize_phone((string) $ex['phone']) === $phoneDigits && $phoneDigits !== '') {
                set_flash('error', "เบอร์โทรศัพท์ {$phone} ถูกใช้กับบัญชีแอดมินอื่นแล้ว");
                header('Location: admins.php' . ($id ? '?edit_id=' . $id : ''));
                exit;
            }
        }

        $username = $adminCode !== '' ? $adminCode : ($phoneDigits !== '' ? $phoneDigits : 'adm_' . time());
        $dupUserSql = 'SELECT id FROM admins WHERE username = ?' . ($id ? ' AND id != ?' : '');
        $dupStmt = $pdo->prepare($dupUserSql);
        $dupStmt->execute($id ? [$username, $id] : [$username]);
        if ($dupStmt->fetchColumn()) {
            $username .= '_' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        if ($id) {
            $upd = $pdo->prepare('UPDATE admins SET admin_code = ?, first_name = ?, last_name = ?, full_name = ?, user_type = ?, faculty = ?, phone = ?, email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $upd->execute([$adminCode, $firstName, $lastName, $fullName, $userType, $faculty, $phone, $email, $id]);
            if ($currentAdmin && $id === (int) $currentAdmin['id']) {
                $_SESSION['admin_full_name'] = $fullName;
            }
            set_flash('success', 'แก้ไขข้อมูลบัญชีแอดมินเรียบร้อยแล้ว');
        } else {
            $pwHash = password_hash($phoneDigits !== '' ? $phoneDigits : bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
            $ins = $pdo->prepare('INSERT INTO admins (username, password_hash, admin_code, first_name, last_name, full_name, user_type, faculty, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$username, $pwHash, $adminCode, $firstName, $lastName, $fullName, $userType, $faculty, $phone, $email]);
            set_flash('success', 'เพิ่มบัญชีแอดมินใหม่เรียบร้อยแล้ว (ใช้เบอร์ ' . $phone . ' เข้าสู่ระบบได้เลย)');
        }
        header('Location: admins.php');
        exit;
    }
}

$editAdmin = null;
if (!empty($_GET['edit_id'])) {
    $eStmt = $pdo->prepare('SELECT * FROM admins WHERE id = ?');
    $eStmt->execute([(int) $_GET['edit_id']]);
    $editAdmin = $eStmt->fetch() ?: null;
}

$editFirst = $editAdmin['first_name'] ?? '';
$editLast = $editAdmin['last_name'] ?? '';
if ($editAdmin && $editFirst === '' && $editAdmin['full_name'] !== '') {
    $parts = preg_split('/\s+/', $editAdmin['full_name'], 2);
    $editFirst = $parts[0] ?? '';
    $editLast = $parts[1] ?? '';
}

$q = trim((string) ($_GET['q'] ?? ''));
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(admin_code LIKE ? OR full_name LIKE ? OR faculty LIKE ? OR phone LIKE ? OR email LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$stmt = $pdo->prepare('SELECT * FROM admins WHERE ' . implode(' AND ', $where) . ' ORDER BY id ASC');
$stmt->execute($params);
$adminsList = $stmt->fetchAll();

$pageTitle = 'จัดการบัญชีแอดมิน';
$activePage = 'admin_admins';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">จัดการข้อมูลและตั้งบัญชีแอดมิน</h1>
    <p class="page-subtitle">เพิ่ม ลบ แก้ไขบัญชีผู้ดูแลระบบ (เข้าสู่ระบบผ่านหน้าล็อกอินด้วยเบอร์โทรศัพท์ได้ทันที)</p>
  </div>
</div>

<div class="split-grid">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= $editAdmin ? 'แก้ไขบัญชีแอดมิน: ' . e($editAdmin['full_name']) : 'เพิ่มบัญชีแอดมินใหม่' ?></h2>
      <?php if ($editAdmin): ?>
        <a href="admins.php" class="btn btn-outline btn-sm">+ เพิ่มแอดมินใหม่</a>
      <?php endif; ?>
    </div>

    <form method="post" action="admins.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editAdmin ? (int) $editAdmin['id'] : '' ?>">

      <div class="form-group">
        <label class="form-label">ประเภท <span class="required">*</span></label>
        <div class="user-type-grid">
          <?php $curType = $editAdmin['user_type'] ?? 'staff'; ?>
          <?php foreach (USER_TYPES as $utKey => $utLabel): ?>
            <label class="user-type-option">
              <input type="radio" name="user_type" value="<?= e($utKey) ?>" <?= $curType === $utKey ? 'checked' : '' ?>>
              <span class="user-type-card" style="padding:10px 6px;font-size:0.88rem;"><?= e($utLabel) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="phone">เบอร์โทรศัพท์ (ใช้เข้าสู่ระบบ) <span class="required">*</span></label>
        <input type="text" id="phone" name="phone" value="<?= e($editAdmin['phone'] ?? '') ?>" placeholder="เช่น 099-999-9999" required>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="first_name">ชื่อ <span class="required">*</span></label>
          <input type="text" id="first_name" name="first_name" value="<?= e($editFirst) ?>" placeholder="เช่น ธัญวุฒิ" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="last_name">นามสกุล <span class="required">*</span></label>
          <input type="text" id="last_name" name="last_name" value="<?= e($editLast) ?>" placeholder="เช่น นามมนตรี" required>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="admin_code">รหัสนักศึกษาหรือรหัสบุคลากร</label>
        <input type="text" id="admin_code" name="admin_code" value="<?= e($editAdmin['admin_code'] ?? '') ?>" placeholder="เช่น 6621207009">
      </div>

      <div class="form-group">
        <label class="form-label" for="faculty">คณะ / หน่วยงาน</label>
        <input type="text" id="faculty" name="faculty" value="<?= e($editAdmin['faculty'] ?? '') ?>" placeholder="เช่น วิทยาศาสตร์และเทคโนโลยี">
      </div>

      <div class="form-group">
        <label class="form-label" for="email">อีเมล</label>
        <input type="email" id="email" name="email" value="<?= e($editAdmin['email'] ?? '') ?>" placeholder="เช่น 6621207009@bsru.ac.th">
      </div>

      <button type="submit" class="btn btn-yellow" style="width:100%;">
        <?= $editAdmin ? 'บันทึกการแก้ไขบัญชีแอดมิน' : 'เพิ่มบัญชีแอดมิน' ?>
      </button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">รายชื่อบัญชีแอดมินทั้งหมด (<?= count($adminsList) ?>)</h2>
    </div>

    <form method="get" action="admins.php" style="display:flex;gap:8px;margin-bottom:16px;">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="ค้นหาชื่อ รหัส เบอร์โทร คณะ อีเมล...">
      <button type="submit" class="btn btn-outline btn-sm">ค้นหา</button>
      <?php if ($q !== ''): ?>
        <a href="admins.php" class="btn btn-outline btn-sm">ล้าง</a>
      <?php endif; ?>
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>รหัส / ชื่อ-นามสกุล</th>
            <th>ประเภท</th>
            <th>เบอร์โทร (ล็อกอิน)</th>
            <th>คณะ / อีเมล</th>
            <th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($adminsList)): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--ink-muted);padding:24px;">ไม่พบข้อมูลแอดมิน</td></tr>
          <?php else: ?>
            <?php foreach ($adminsList as $adm): ?>
              <tr>
                <td>
                  <div class="mono" style="font-size:0.8rem;color:var(--blue);font-weight:700;"><?= e($adm['admin_code'] ?: $adm['username']) ?></div>
                  <div style="font-weight:700;"><?= e($adm['full_name']) ?></div>
                </td>
                <td><span class="badge badge-warning"><?= e(user_type_label($adm['user_type'] ?? 'staff')) ?></span></td>
                <td><strong class="mono"><?= e($adm['phone'] ?: '-') ?></strong></td>
                <td>
                  <div><?= e($adm['faculty'] ?: '-') ?></div>
                  <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($adm['email'] ?: '-') ?></div>
                </td>
                <td>
                  <div class="actions-row">
                    <a href="admins.php?edit_id=<?= (int) $adm['id'] ?>" class="btn btn-outline btn-sm">แก้ไข</a>
                    <?php if (!$currentAdmin || (int) $adm['id'] !== (int) $currentAdmin['id']): ?>
                      <form method="post" action="admins.php" onsubmit="return confirm('ยืนยันลบบัญชีแอดมินนี้?');" style="display:inline;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $adm['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">ลบ</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
