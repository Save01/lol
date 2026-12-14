<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();
$member = current_member();

$activeBookings = [];
$historyBookings = [];

if ($member) {
    $activeBookings = get_member_active_bookings($pdo, $member['id']);

    $hStmt = $pdo->prepare("
        SELECT b.*, e.code AS eq_code, e.name AS eq_name, e.location AS eq_location
        FROM bookings b
        JOIN equipment e ON e.id = b.equipment_id
        WHERE b.user_id = ? AND b.status != 'confirmed'
        ORDER BY b.id DESC
        LIMIT 30
    ");
    $hStmt->execute([$member['id']]);
    $historyBookings = $hStmt->fetchAll();
}

$pageTitle = 'อุปกรณ์ของฉัน';
$activePage = 'my_equipment';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">อุปกรณ์ของฉัน</h1>
    <p class="page-subtitle">รายการอุปกรณ์ที่คุณกำลังจองใช้งานอยู่ และปุ่มกดคืนเครื่องเมื่อใช้งานเสร็จ</p>
  </div>
  <a href="<?= e(app_url('index.php')) ?>#catalog" class="btn btn-yellow">ดูอุปกรณ์ทั้งหมด &rarr;</a>
</div>

<?php if (!$member): ?>
  <div class="card" style="max-width:620px;margin:16px auto;text-align:center;padding:38px 26px;">
    <h2 class="card-title" style="margin-bottom:10px;">กรุณาเข้าสู่ระบบด้วยเบอร์โทรศัพท์</h2>
    <p style="margin:0 0 22px;color:var(--ink-muted);">
      เข้าสู่ระบบด้วยเบอร์โทรที่สมัครสมาชิกไว้ เพื่อดูรายการอุปกรณ์ที่คุณจองและกดคืนเครื่องเมื่อใช้งานเสร็จ
    </p>
    <div class="actions-row" style="justify-content:center;">
      <a href="<?= e(app_url('login.php')) ?>" class="btn btn-yellow">เข้าสู่ระบบด้วยเบอร์โทร &rarr;</a>
      <a href="<?= e(app_url('register.php')) ?>" class="btn btn-outline">สมัครสมาชิกใหม่</a>
    </div>
  </div>
<?php else: ?>
  <div class="card" style="background:var(--sky);margin-bottom:24px;padding:16px 22px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
      <div>
        <span class="mono" style="font-weight:700;background:var(--white);padding:3px 10px;border-radius:999px;border:2px solid var(--ink);margin-right:8px;"><?= e($member['user_code']) ?></span>
        <strong style="font-size:1.08rem;"><?= e($member['full_name']) ?></strong>
        <span class="badge badge-warning" style="margin-left:6px;"><?= e(user_type_label($member['user_type'])) ?></span>
      </div>
      <div class="mono" style="font-size:0.88rem;font-weight:700;">
        โทร: <?= e($member['phone']) ?>
      </div>
    </div>
  </div>

  <?php if (empty($activeBookings)): ?>
    <div class="card" style="text-align:center;padding:42px 24px;margin-bottom:28px;">
      <h2 class="card-title" style="margin-bottom:8px;">ยังไม่มีอุปกรณ์ที่คุณกำลังจองอยู่ในขณะนี้</h2>
      <p style="margin:0 0 20px;color:var(--ink-muted);">ไปที่หน้าอุปกรณ์ทั้งหมด แล้วคลิกที่รูปอุปกรณ์ที่สถานะ "ว่าง / พร้อมจอง" เพื่อกดจองได้เลย</p>
      <a href="<?= e(app_url('index.php')) ?>#catalog" class="btn btn-yellow">ไปหน้าอุปกรณ์ทั้งหมด &rarr;</a>
    </div>
  <?php else: ?>
    <h2 style="margin:0 0 14px;font-size:1.3rem;">อุปกรณ์ที่กำลังจอง / ใช้งานอยู่ (<?= count($activeBookings) ?> รายการ)</h2>
    <div class="equipment-grid" style="margin-bottom:32px;">
      <?php foreach ($activeBookings as $ab): ?>
        <div class="card" style="padding:0;overflow:hidden;display:flex;flex-direction:column;">
          <div class="equipment-thumb">
            <img src="<?= e(equipment_image_url($ab['eq_image'])) ?>" alt="<?= e($ab['eq_name']) ?>">
            <span class="equipment-code-float"><?= e($ab['eq_code']) ?></span>
            <span class="badge badge-info equipment-status-float">กำลังจอง / ใช้งานอยู่</span>
          </div>
          <div class="equipment-body" style="gap:10px;">
            <h3 class="equipment-name"><?= e($ab['eq_name']) ?></h3>
            <div style="font-size:0.88rem;color:var(--ink-muted);">
              <div><strong>สถานที่:</strong> <?= e($ab['eq_location'] ?: '-') ?></div>
              <div><strong>เริ่มใช้งาน:</strong> <?= e(format_thai_date($ab['booking_date'])) ?> เวลา <span class="mono"><?= e($ab['start_time']) ?> น.</span> (ไม่จำกัดเวลา)</div>
              <?php if (!empty($ab['sample_type']) || !empty($ab['sample_characteristic']) || !empty($ab['sample_quantity'])): ?>
                <div style="margin-top:6px;padding:7px 10px;background:var(--cream);border:1.5px solid var(--ink);border-radius:10px;color:var(--ink);">
                  <strong>ตัวอย่างสาร:</strong>
                  ชนิด: <?= e($ab['sample_type'] ?: '-') ?> &bull;
                  ลักษณะ: <?= e($ab['sample_characteristic'] ?: '-') ?> &bull;
                  จำนวน: <?= e($ab['sample_quantity'] ?: '-') ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($ab['purpose'])): ?>
                <div style="margin-top:4px;"><strong>วัตถุประสงค์:</strong> <?= e($ab['purpose']) ?></div>
              <?php endif; ?>
            </div>

            <form method="post" action="<?= e(app_url('api/bookings.php')) ?>" data-return-confirm data-eq-label="<?= e($ab['eq_code'] . ' — ' . $ab['eq_name']) ?>" style="margin-top:auto;padding-top:10px;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="return_equipment">
              <input type="hidden" name="booking_id" value="<?= (int) $ab['id'] ?>">
              <input type="hidden" name="return_to" value="my_equipment.php">
              <button type="submit" class="btn btn-return-big" style="width:100%;">
                คืนเครื่อง / เลิกใช้งานอุปกรณ์นี้
              </button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">ประวัติการจองและการคืนเครื่องของฉัน</h2>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>วันที่</th>
            <th>เวลา</th>
            <th>อุปกรณ์</th>
            <th>ตัวอย่างสาร (ชนิด / ลักษณะ / จำนวน)</th>
            <th>วัตถุประสงค์</th>
            <th>สถานะ</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($historyBookings)): ?>
            <tr><td colspan="6" style="text-align:center;color:var(--ink-muted);padding:20px;">ยังไม่มีประวัติที่ผ่านมา</td></tr>
          <?php else: ?>
            <?php foreach ($historyBookings as $hb): ?>
              <tr>
                <td><?= e(format_thai_date($hb['booking_date'])) ?></td>
                <td class="mono"><?= e($hb['start_time']) ?> - <?= e($hb['end_time'] ?: '-') ?></td>
                <td><strong class="mono"><?= e($hb['eq_code']) ?></strong> <?= e($hb['eq_name']) ?></td>
                <td>
                  <?php if (!empty($hb['sample_type']) || !empty($hb['sample_characteristic']) || !empty($hb['sample_quantity'])): ?>
                    <div>ชนิด: <?= e($hb['sample_type'] ?: '-') ?></div>
                    <div style="font-size:0.8rem;color:var(--ink-muted);">ลักษณะ: <?= e($hb['sample_characteristic'] ?: '-') ?> | จำนวน: <?= e($hb['sample_quantity'] ?: '-') ?></div>
                  <?php else: ?>
                    -
                  <?php endif; ?>
                </td>
                <td><?= e($hb['purpose'] ?: '-') ?></td>
                <td><span class="badge <?= e(booking_status_class($hb['status'])) ?>"><?= e(booking_status_label($hb['status'])) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
