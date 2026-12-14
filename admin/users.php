<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin('../login.php');

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'คำขอไม่ถูกต้อง (CSRF token)');
        header('Location: users.php');
        exit;
    }

    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $del->execute([$id]);
            set_flash('success', 'ลบข้อมูลผู้ใช้เรียบร้อยแล้ว');
        }
        header('Location: users.php');
        exit;
    }

    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $userCode = trim((string) ($_POST['user_code'] ?? ''));
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? ''));
        $userType = trim((string) ($_POST['user_type'] ?? 'student'));
        if (!array_key_exists($userType, USER_TYPES)) {
            $userType = 'student';
        }
        $department = trim((string) ($_POST['department'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));

        $fullName = trim($firstName . ' ' . $lastName);

        if ($userCode === '' || $firstName === '' || $lastName === '') {
            set_flash('error', 'กรุณากรอกรหัสผู้ใช้ ชื่อ และนามสกุล');
            header('Location: users.php' . ($id ? '?edit_id=' . $id : ''));
            exit;
        }

        $dupSql = 'SELECT id FROM users WHERE user_code = ?' . ($id ? ' AND id != ?' : '');
        $dupStmt = $pdo->prepare($dupSql);
        $dupStmt->execute($id ? [$userCode, $id] : [$userCode]);
        if ($dupStmt->fetchColumn()) {
            set_flash('error', "รหัสผู้ใช้ {$userCode} มีอยู่ในระบบแล้ว");
            header('Location: users.php' . ($id ? '?edit_id=' . $id : ''));
            exit;
        }

        if ($id) {
            $upd = $pdo->prepare('UPDATE users SET user_code = ?, first_name = ?, last_name = ?, full_name = ?, user_type = ?, department = ?, phone = ?, email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $upd->execute([$userCode, $firstName, $lastName, $fullName, $userType, $department, $phone, $email, $id]);
            set_flash('success', 'แก้ไขข้อมูลผู้ใช้เรียบร้อยแล้ว');
        } else {
            $ins = $pdo->prepare('INSERT INTO users (user_code, first_name, last_name, full_name, user_type, department, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$userCode, $firstName, $lastName, $fullName, $userType, $department, $phone, $email]);
            set_flash('success', 'เพิ่มผู้ใช้ใหม่เรียบร้อยแล้ว');
        }
        header('Location: users.php');
        exit;
    }
}

$editUser = null;
if (!empty($_GET['edit_id'])) {
    $eStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $eStmt->execute([(int) $_GET['edit_id']]);
    $editUser = $eStmt->fetch() ?: null;
}

$editFirst = $editUser['first_name'] ?? '';
$editLast = $editUser['last_name'] ?? '';
if ($editUser && $editFirst === '' && $editUser['full_name'] !== '') {
    $parts = preg_split('/\s+/', $editUser['full_name'], 2);
    $editFirst = $parts[0] ?? '';
    $editLast = $parts[1] ?? '';
}

$q = trim((string) ($_GET['q'] ?? ''));
$fType = trim((string) ($_GET['user_type'] ?? ''));
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(user_code LIKE ? OR full_name LIKE ? OR department LIKE ? OR phone LIKE ? OR email LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($fType !== '' && array_key_exists($fType, USER_TYPES)) {
    $where[] = 'user_type = ?';
    $params[] = $fType;
}

$stmt = $pdo->prepare('SELECT * FROM users WHERE ' . implode(' AND ', $where) . ' ORDER BY user_code ASC, id ASC');
$stmt->execute($params);
$usersList = $stmt->fetchAll();

$pageTitle = 'จัดการข้อมูลผู้ใช้งาน';
$activePage = 'admin_users';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">จัดการข้อมูลผู้ใช้งาน</h1>
    <p class="page-subtitle">ดู เพิ่ม ลบ แก้ไขรายชื่อสมาชิก (นักศึกษา / บุคลากร / บุคคลทั่วไป)</p>
  </div>
  <a href="<?= e(app_url('register.php')) ?>" class="btn btn-yellow">ดูหน้าสมัครสมาชิก</a>
</div>

<div class="split-grid">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= $editUser ? 'แก้ไขผู้ใช้: ' . e($editUser['user_code']) : 'เพิ่มผู้ใช้งานใหม่' ?></h2>
      <?php if ($editUser): ?>
        <a href="users.php" class="btn btn-outline btn-sm">+ เพิ่มผู้ใช้ใหม่</a>
      <?php endif; ?>
    </div>

    <form method="post" action="users.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editUser ? (int) $editUser['id'] : '' ?>">

      <div class="form-group">
        <label class="form-label">ประเภทผู้ใช้งาน <span class="required">*</span></label>
        <div class="user-type-grid">
          <?php $curType = $editUser['user_type'] ?? 'student'; ?>
          <?php foreach (USER_TYPES as $utKey => $utLabel): ?>
            <label class="user-type-option">
              <input type="radio" name="user_type" value="<?= e($utKey) ?>" <?= $curType === $utKey ? 'checked' : '' ?>>
              <span class="user-type-card" style="padding:10px 6px;font-size:0.88rem;"><?= e($utLabel) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="user_code">รหัสผู้ใช้ / รหัสนักศึกษา <span class="required">*</span></label>
        <input type="text" id="user_code" name="user_code" value="<?= e($editUser['user_code'] ?? '') ?>" placeholder="เช่น U-006" required>
      </div>
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="first_name">ชื่อ <span class="required">*</span></label>
          <input type="text" id="first_name" name="first_name" value="<?= e($editFirst) ?>" placeholder="ชื่อจริง" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="last_name">นามสกุล <span class="required">*</span></label>
          <input type="text" id="last_name" name="last_name" value="<?= e($editLast) ?>" placeholder="นามสกุล" required>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="department">แผนก / คณะ / หน่วยงาน</label>
        <input type="text" id="department" name="department" value="<?= e($editUser['department'] ?? '') ?>" placeholder="เช่น คณะวิทยาศาสตร์และเทคโนโลยี">
      </div>
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="phone">เบอร์โทรศัพท์</label>
          <input type="text" id="phone" name="phone" value="<?= e($editUser['phone'] ?? '') ?>" placeholder="08x-xxx-xxxx">
        </div>
        <div class="form-group">
          <label class="form-label" for="email">อีเมล</label>
          <input type="email" id="email" name="email" value="<?= e($editUser['email'] ?? '') ?>" placeholder="name@example.com">
        </div>
      </div>

      <button type="submit" class="btn btn-yellow" style="width:100%;">
        <?= $editUser ? 'บันทึกการแก้ไขผู้ใช้' : 'เพิ่มผู้ใช้งาน' ?>
      </button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">รายชื่อผู้ใช้งานทั้งหมด (<?= count($usersList) ?>)</h2>
    </div>

    <form method="get" action="users.php" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="ค้นหารหัส ชื่อ เบอร์โทร..." style="flex:1;min-width:140px;">
      <select name="user_type" style="width:auto;">
        <option value="">-- ทุกประเภท --</option>
        <?php foreach (USER_TYPES as $utK => $utL): ?>
          <option value="<?= e($utK) ?>" <?= $fType === $utK ? 'selected' : '' ?>><?= e($utL) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-outline btn-sm">ค้นหา</button>
      <?php if ($q !== '' || $fType !== ''): ?>
        <a href="users.php" class="btn btn-outline btn-sm">ล้าง</a>
      <?php endif; ?>
    </form>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>รหัส</th>
            <th>ชื่อ-นามสกุล</th>
            <th>ประเภท</th>
            <th>ติดต่อ / แผนก</th>
            <th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($usersList)): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--ink-muted);padding:24px;">ไม่พบข้อมูลผู้ใช้</td></tr>
          <?php else: ?>
            <?php foreach ($usersList as $u): ?>
              <tr>
                <td><strong class="mono"><?= e($u['user_code']) ?></strong></td>
                <td><strong><?= e($u['full_name']) ?></strong></td>
                <td><span class="badge badge-info"><?= e(user_type_label($u['user_type'] ?? 'student')) ?></span></td>
                <td>
                  <div><?= e($u['phone'] ?: '-') ?></div>
                  <div style="font-size:0.78rem;color:var(--ink-muted);"><?= e($u['department'] ?: '-') ?></div>
                </td>
                <td>
                  <div class="actions-row">
                    <a href="users.php?edit_id=<?= (int) $u['id'] ?>" class="btn btn-outline btn-sm">แก้ไข</a>
                    <form method="post" action="users.php" onsubmit="return confirm('ยืนยันลบผู้ใช้นี้?');" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                      <button type="submit" class="btn btn-danger btn-sm">ลบ</button>
                    </form>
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
