<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? APP_NAME;
$activePage = $activePage ?? '';
$isLandingPage = ($activePage === 'home');
$isAdmin = is_admin_logged_in();
$adminUser = current_admin();
$isMember = is_member_logged_in();
$memberUser = current_member();
$myActiveCount = 0;
if ($isMember && $memberUser) {
    $pdoNav = get_db();
    $cntStmt = $pdoNav->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ? AND status = 'confirmed'");
    $cntStmt->execute([$memberUser['id']]);
    $myActiveCount = (int) $cntStmt->fetchColumn();
}
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> - <?= e(APP_SHORT_NAME) ?></title>
  <?php $cssVer = @filemtime(__DIR__ . '/../assets/css/style.css') ?: time(); ?>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>?v=<?= $cssVer ?>">
  <script>
    window.APP_BASE_URL = <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>;
    window.CSRF_TOKEN = <?= json_encode(csrf_token(), JSON_UNESCAPED_SLASHES) ?>;
    window.CURRENT_MEMBER = <?= json_encode($memberUser ? [
        'id' => $memberUser['id'],
        'full_name' => $memberUser['full_name'],
        'user_code' => $memberUser['user_code'],
        'user_type_label' => user_type_label($memberUser['user_type']),
        'phone' => $memberUser['phone'],
    ] : null, JSON_UNESCAPED_UNICODE) ?>;
  </script>
</head>
<body>
  <header class="site-header <?= $isLandingPage ? '' : 'subpage-header' ?>">
    <div class="container navbar-inner">
      <a href="<?= e(app_url('index.php')) ?>" class="brand">
        <span class="brand-logo-wrap">
          <img src="<?= e(app_url('assets/img/bsru-logo.png')) ?>" alt="โลโก้ มรภ.บ้านสมเด็จเจ้าพระยา">
        </span>
        <span class="brand-text-group">
          <span><?= e(APP_SHORT_NAME) ?></span>
          <span class="brand-sub">มรภ.บ้านสมเด็จเจ้าพระยา</span>
        </span>
      </a>

      <nav class="nav-links">
        <a href="<?= e(app_url('index.php')) ?>#catalog" class="nav-link <?= $activePage === 'home' ? 'active' : '' ?>">อุปกรณ์ทั้งหมด</a>
        <a href="<?= e(app_url('my_equipment.php')) ?>" class="nav-link <?= $activePage === 'my_equipment' ? 'active' : '' ?>">
          อุปกรณ์ของฉัน<?php if ($myActiveCount > 0): ?> <span class="badge badge-warning" style="padding:1px 7px;font-size:0.74rem;"><?= $myActiveCount ?></span><?php endif; ?>
        </a>
        <a href="<?= e(app_url('usage_log.php')) ?>" class="nav-link <?= $activePage === 'usage_log' ? 'active' : '' ?>">บันทึกการใช้งาน</a>
        <?php if (!$isMember && !$isAdmin): ?>
          <a href="<?= e(app_url('register.php')) ?>" class="nav-link <?= $activePage === 'register' ? 'active' : '' ?>">สมัครสมาชิก</a>
        <?php endif; ?>
        <?php if ($isLandingPage): ?>
          <a href="#how-it-works" class="nav-link">ขั้นตอน</a>
          <a href="#faq" class="nav-link">FAQ</a>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
          <a href="<?= e(app_url('admin/dashboard.php')) ?>" class="nav-link <?= $activePage === 'admin_dashboard' ? 'active' : '' ?>">Dashboard</a>
          <a href="<?= e(app_url('admin/equipment.php')) ?>" class="nav-link <?= $activePage === 'admin_equipment' ? 'active' : '' ?>">อุปกรณ์</a>
          <a href="<?= e(app_url('admin/users.php')) ?>" class="nav-link <?= $activePage === 'admin_users' ? 'active' : '' ?>">ผู้ใช้</a>
          <a href="<?= e(app_url('admin/admins.php')) ?>" class="nav-link <?= $activePage === 'admin_admins' ? 'active' : '' ?>">แอดมิน</a>
          <a href="<?= e(app_url('admin/bookings.php')) ?>" class="nav-link <?= $activePage === 'admin_bookings' ? 'active' : '' ?>">รายการจอง</a>
          <a href="<?= e(app_url('admin/usage_logs.php')) ?>" class="nav-link <?= $activePage === 'admin_logs' ? 'active' : '' ?>">ประวัติ</a>
          <a href="<?= e(app_url('admin/reports.php')) ?>" class="nav-link <?= $activePage === 'admin_reports' ? 'active' : '' ?>">รายงาน</a>
          <span class="nav-admin-pill"><?= e($adminUser['full_name'] ?? 'ผู้ดูแลระบบ') ?></span>
          <a href="<?= e(app_url('logout.php')) ?>" class="btn btn-white btn-sm">ออกจากระบบ</a>
        <?php elseif ($isMember && $memberUser): ?>
          <span class="nav-admin-pill"><?= e($memberUser['full_name']) ?> (<?= e(user_type_label($memberUser['user_type'])) ?>)</span>
          <a href="<?= e(app_url('logout.php')) ?>" class="btn btn-white btn-sm">ออกจากระบบ</a>
        <?php else: ?>
          <a href="<?= e(app_url('login.php')) ?>" class="btn btn-dark btn-sm <?= $activePage === 'login' ? 'active' : '' ?>">เข้าสู่ระบบ / สมาชิก</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <?php if (!$isLandingPage): ?>
  <main class="main-content">
    <div class="container">
      <?php foreach ($flashes as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>">
          <span><?= e($f['message']) ?></span>
        </div>
      <?php endforeach; ?>
  <?php else: ?>
    <?php if (!empty($flashes)): ?>
      <div style="background:var(--sky);padding-top:10px;">
        <div class="container">
          <?php foreach ($flashes as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>">
              <span><?= e($f['message']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
