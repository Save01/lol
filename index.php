<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = get_db();
$memberUser = current_member();
$myActiveBookings = $memberUser ? get_member_active_bookings($pdo, $memberUser['id']) : [];

$q = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

$where = ['1=1'];
$params = [];

if ($q !== '') {
    $where[] = '(name LIKE ? OR code LIKE ? OR description LIKE ? OR location LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '' && array_key_exists($status, EQUIPMENT_STATUSES)) {
    $where[] = 'status = ?';
    $params[] = $status;
}

$sql = 'SELECT * FROM equipment WHERE ' . implode(' AND ', $where) . ' ORDER BY code ASC, id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$equipmentList = $stmt->fetchAll();

// Live summary for hero & telemetry strip
$occupiedMap = get_occupied_equipment_map($pdo);
$heroEqs = $pdo->query('SELECT * FROM equipment ORDER BY id ASC LIMIT 2')->fetchAll();
$allEqStatusRows = $pdo->query("SELECT id, status FROM equipment")->fetchAll();
$totalEqCount = count($allEqStatusRows);
$availCount = 0;
$busyCount = 0;
$unavailCount = 0;
foreach ($allEqStatusRows as $eqRow) {
    if ($eqRow['status'] !== 'available') {
        $unavailCount++;
    } elseif (isset($occupiedMap[(int) $eqRow['id']])) {
        $busyCount++;
    } else {
        $availCount++;
    }
}
$todayCount = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed'")->fetchColumn();
$totalUsageMin = (int) $pdo->query('SELECT COALESCE(SUM(duration_minutes), 0) FROM usage_logs')->fetchColumn();

$pageTitle = 'ศูนย์เครื่องมือวิทยาศาสตร์ มรภ.บ้านสมเด็จเจ้าพระยา';
$activePage = 'home';
require_once __DIR__ . '/includes/header.php';
?>

<!-- =========================================================
     SECTION 1: HERO (PALE SKY-BLUE #9DD2F7 + CLOUDS + SPECIMEN)
     ========================================================= -->
<section class="hero-section">
  <div class="container hero-grid">
    <div>
      <div class="hero-eyebrow">
        <span class="hero-eyebrow-dot"></span>
        <span>ศูนย์เครื่องมือวิทยาศาสตร์ • มหาวิทยาลัยราชภัฏบ้านสมเด็จเจ้าพระยา</span>
      </div>
      <h1 class="hero-title">
        เช็กสถานะเครื่องแล็บ<br>
        <mark>ว่างปุ๊บ กดใช้ปั๊บ</mark> ไม่ต้องเขียนสมุด
      </h1>
      <p class="hero-copy">
        ระบบลงทะเบียนใช้อุปกรณ์ห้องปฏิบัติการแบบเรียลไทม์ เช็กสถานะเครื่องว่างได้ทันที คลิกรูปอุปกรณ์เพื่อกรอกข้อมูลตัวอย่างสาร (ชนิด ลักษณะ จำนวน) แล้วกดเข้าใช้งานโดยไม่จำกัดเวลา พร้อมปุ่มคืนเครื่องในหน้าอุปกรณ์ของฉัน
      </p>
      <div class="hero-cta-row">
        <a href="#catalog" class="btn btn-yellow">ดูรูปอุปกรณ์ &amp; กดใช้เลย &darr;</a>
        <?php if ($memberUser): ?>
          <a href="<?= e(app_url('my_equipment.php')) ?>" class="btn btn-white">อุปกรณ์ของฉัน (<?= count($myActiveBookings) ?>)</a>
        <?php else: ?>
          <a href="<?= e(app_url('login.php')) ?>" class="btn btn-white">เข้าสู่ระบบด้วยเบอร์โทร</a>
          <a href="<?= e(app_url('register.php')) ?>" class="btn btn-dark">สมัครสมาชิก</a>
        <?php endif; ?>
      </div>
      <div class="hero-reassure">
        ว่างพร้อมใช้งาน <?= $availCount ?> เครื่อง &bull; กำลังใช้งานอยู่ <?= $todayCount ?> เครื่อง &bull; ใช้งานได้ไม่จำกัดเวลาจนกว่าจะกดคืน
      </div>
    </div>

    <div class="hero-visual-wrap">
      <!-- Original Hand-drawn Cloud (Top Right) -->
      <svg class="hero-cloud-top" width="128" height="72" viewBox="0 0 128 72" fill="none" aria-hidden="true">
        <path d="M24 58 H104 C116 58 124 49 124 38 C124 27 115 19 103 20 C99 9 88 2 75 2 C60 2 48 11 45 24 C42 22 38 21 34 21 C20 21 10 31 10 43 C10 52 16 58 24 58 Z" fill="#FFFFFF" stroke="#111111" stroke-width="2.5"/>
      </svg>

      <!-- Original Lab Mascot Character (Beaker Buddy with Safety Goggles) -->
      <svg class="hero-mascot" width="84" height="86" viewBox="0 0 84 86" fill="none" aria-hidden="true">
        <path d="M28 14 H56 V26 L68 62 C70 69 65 76 57 76 H27 C19 76 14 69 16 62 L28 26 V14 Z" fill="#FFD21F" stroke="#111111" stroke-width="2.5" stroke-linejoin="round"/>
        <rect x="24" y="8" width="36" height="8" rx="4" fill="#FFFFFF" stroke="#111111" stroke-width="2.5"/>
        <rect x="22" y="34" width="18" height="13" rx="6" fill="#FFFFFF" stroke="#111111" stroke-width="2.5"/>
        <rect x="44" y="34" width="18" height="13" rx="6" fill="#FFFFFF" stroke="#111111" stroke-width="2.5"/>
        <line x1="40" y1="40" x2="44" y2="40" stroke="#111111" stroke-width="2.5"/>
        <circle cx="31" cy="40" r="3" fill="#111111"/>
        <circle cx="53" cy="40" r="3" fill="#111111"/>
        <path d="M35 55 Q42 61 49 55" stroke="#111111" stroke-width="2.5" stroke-linecap="round"/>
      </svg>

      <!-- Large Product Specimen Card -->
      <div class="hero-specimen-card">
        <div class="specimen-topbar">
          <div class="specimen-dots">
            <span style="background:var(--red);"></span>
            <span style="background:var(--yellow);"></span>
            <span style="background:var(--green);"></span>
          </div>
          <span class="mono" style="font-size:0.78rem;font-weight:700;">BSRU-LAB // LIVE CATALOG</span>
        </div>

        <div class="specimen-mini-grid">
          <?php foreach ($heroEqs as $heq): ?>
            <?php
              $hId = (int) $heq['id'];
              if ($heq['status'] !== 'available') {
                  $hBadgeLbl = equipment_status_label($heq['status']);
                  $hBadgeCls = equipment_status_class($heq['status']);
              } elseif (isset($occupiedMap[$hId])) {
                  $hBadgeLbl = 'ไม่ว่าง (ถูกจองแล้ว)';
                  $hBadgeCls = 'badge-danger';
              } else {
                  $hBadgeLbl = 'ว่าง / พร้อมจอง';
                  $hBadgeCls = 'badge-success';
              }
            ?>
            <div class="specimen-mini-item">
              <img src="<?= e(equipment_image_url($heq['image_path'])) ?>" alt="<?= e($heq['name']) ?>">
              <div class="mono" style="font-size:0.72rem;font-weight:700;color:var(--blue);"><?= e($heq['code']) ?></div>
              <div style="font-size:0.84rem;font-weight:700;line-height:1.25;"><?= e($heq['name']) ?></div>
              <div>
                <span class="badge <?= e($hBadgeCls) ?>" style="font-size:0.7rem;padding:2px 8px;">
                  <?= e($hBadgeLbl) ?>
                </span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="specimen-dark-bar">
          <div>
            <span class="dot dot-green" style="margin-right:6px;"></span>
            <span class="mono">REALTIME STATUS • UNLIMITED USE</span>
          </div>
          <a href="#catalog" class="btn btn-yellow btn-sm">ดูรูปอุปกรณ์ &rarr;</a>
        </div>
      </div>

      <!-- Original Hand-drawn Cloud (Bottom Left) -->
      <svg class="hero-cloud-bottom" width="112" height="62" viewBox="0 0 112 62" fill="none" aria-hidden="true">
        <path d="M20 52 H92 C102 52 108 45 108 36 C108 27 100 20 90 21 C86 11 76 5 64 5 C51 5 41 13 38 24 C34 22 30 22 26 22 C15 22 8 30 8 40 C8 47 13 52 20 52 Z" fill="#FFFFFF" stroke="#111111" stroke-width="2.5"/>
      </svg>
    </div>
  </div>
</section>

<!-- Scalloped Cloud Boundary (Sky Blue -> Warm Cream) -->
<div class="scallop-wave" style="background:var(--sky);">
  <svg viewBox="0 0 1200 44" preserveAspectRatio="none" aria-hidden="true">
    <path d="M0,44 L0,24 Q30,2 60,24 Q90,2 120,24 Q150,2 180,24 Q210,2 240,24 Q270,2 300,24 Q330,2 360,24 Q390,2 420,24 Q450,2 480,24 Q510,2 540,24 Q570,2 600,24 Q630,2 660,24 Q690,2 720,24 Q750,2 780,24 Q810,2 840,24 Q870,2 900,24 Q930,2 960,24 Q990,2 1020,24 Q1050,2 1080,24 Q1110,2 1140,24 Q1170,2 1200,24 L1200,44 Z" fill="#F8F6F0" stroke="#111111" stroke-width="2.5"/>
    <rect x="0" y="40" width="1200" height="6" fill="#F8F6F0"/>
  </svg>
</div>

<!-- =========================================================
     SECTION 2: CLICKABLE EQUIPMENT GRID
     ========================================================= -->
<section class="cream-section" id="catalog">
  <div class="container">
    <div class="quick-actions-center">
      <?php if ($memberUser): ?>
        <a href="<?= e(app_url('my_equipment.php')) ?>" class="btn btn-white">ไปที่หน้า อุปกรณ์ของฉัน &rarr;</a>
      <?php else: ?>
        <a href="<?= e(app_url('login.php')) ?>" class="btn btn-white">เข้าสู่ระบบด้วยเบอร์โทรเพื่อจองอุปกรณ์ &rarr;</a>
      <?php endif; ?>
      <div class="reassurance-line">คลิกที่การ์ดรูปอุปกรณ์ด้านล่างเพื่อดูสเปคเต็ม และกดจองได้ทันทีในหน้าต่างที่เด้งขึ้นมา</div>
    </div>

    <?php if (!empty($myActiveBookings)): ?>
      <div class="active-return-banner">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
          <div>
            <h3 style="margin:0;font-size:1.3rem;">อุปกรณ์ที่คุณกำลังจอง / ใช้งานอยู่ (<?= count($myActiveBookings) ?> รายการ)</h3>
            <div style="font-size:0.88rem;font-weight:600;">ใช้งานเสร็จแล้วกดปุ่มสีเขียวด้านล่างเพื่อคืนเครื่อง / เลิกใช้งานได้ทันที</div>
          </div>
          <a href="<?= e(app_url('my_equipment.php')) ?>" class="btn btn-dark btn-sm">เปิดหน้าอุปกรณ์ของฉัน &rarr;</a>
        </div>
        <div style="display:grid;gap:12px;">
          <?php foreach ($myActiveBookings as $mb): ?>
            <div class="active-return-item">
              <div>
                <span class="mono" style="font-weight:700;color:var(--blue);margin-right:8px;"><?= e($mb['eq_code']) ?></span>
                <strong style="font-size:1.02rem;"><?= e($mb['eq_name']) ?></strong>
                <div style="font-size:0.84rem;color:var(--ink-muted);">เริ่มใช้งานเวลา <?= e($mb['start_time']) ?> น. (<?= e(format_thai_date($mb['booking_date'])) ?>)</div>
              </div>
              <form method="post" action="<?= e(app_url('api/bookings.php')) ?>" data-return-confirm data-eq-label="<?= e($mb['eq_code'] . ' — ' . $mb['eq_name']) ?>" style="min-width:260px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="return_equipment">
                <input type="hidden" name="booking_id" value="<?= (int) $mb['id'] ?>">
                <input type="hidden" name="return_to" value="index.php#catalog">
                <button type="submit" class="btn btn-return-big">คืนเครื่อง / เลิกใช้งาน <?= e($mb['eq_code']) ?></button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- Quick Live Filter Pills -->
    <?php if (!empty($equipmentList)): ?>
      <div class="quick-filter-pills" role="group" aria-label="ตัวกรองสถานะด่วน">
        <button type="button" class="filter-pill active" data-status-filter="all">
          <span>ทั้งหมด (<?= count($equipmentList) ?>)</span>
        </button>
        <button type="button" class="filter-pill" data-status-filter="vacant">
          <span class="dot dot-green"></span>
          <span>ว่าง / พร้อมจอง (<?= $availCount ?>)</span>
        </button>
        <button type="button" class="filter-pill" data-status-filter="busy">
          <span class="dot dot-blue"></span>
          <span>กำลังใช้งาน (<?= $busyCount ?>)</span>
        </button>
        <button type="button" class="filter-pill" data-status-filter="unavailable">
          <span class="dot dot-orange"></span>
          <span>ซ่อม / ปิดใช้งาน (<?= $unavailCount ?>)</span>
        </button>
      </div>
    <?php endif; ?>

    <?php if (empty($equipmentList)): ?>
      <div class="card" style="text-align:center;padding:48px 20px;">
        <h3 style="margin:0 0 8px;">ไม่พบอุปกรณ์ที่ตรงกับเงื่อนไข</h3>
        <p style="margin:0 0 16px;color:var(--ink-muted);">ลองปรับคำค้นหาหรือเลือกสถานะอื่น</p>
        <a href="index.php#catalog" class="btn btn-yellow">แสดงอุปกรณ์ทั้งหมด</a>
      </div>
    <?php else: ?>
      <div class="equipment-grid">
        <?php foreach ($equipmentList as $eq): ?>
          <?php
            $eqId = (int) $eq['id'];
            $occ = $occupiedMap[$eqId] ?? null;
            $bookedByMe = ($memberUser && $occ && !empty($occ['user_id']) && (int) $occ['user_id'] === (int) $memberUser['id'] && !empty($occ['booking_id']));
            if ($eq['status'] !== 'available') {
                $cardState = 'unavailable';
                $cardBadgeLbl = equipment_status_label($eq['status']);
                $cardBadgeCls = equipment_status_class($eq['status']);
            } elseif ($bookedByMe) {
                $cardState = 'busy';
                $cardBadgeLbl = 'คุณกำลังจอง/ใช้งานอยู่';
                $cardBadgeCls = 'badge-info';
            } elseif ($occ) {
                $cardState = 'busy';
                $cardBadgeLbl = $occ['source'] === 'usage' ? 'ไม่ว่าง (กำลังใช้งาน)' : 'ไม่ว่าง (ถูกจองแล้ว)';
                $cardBadgeCls = 'badge-danger';
            } else {
                $cardState = 'vacant';
                $cardBadgeLbl = 'ว่าง / พร้อมจอง';
                $cardBadgeCls = 'badge-success';
            }
          ?>
          <article class="equipment-card" data-equipment-id="<?= $eqId ?>" data-eq-state="<?= e($cardState) ?>" tabindex="0" role="button" aria-label="ดูรายละเอียด <?= e($eq['name']) ?>">
            <div class="equipment-thumb">
              <img src="<?= e(equipment_image_url($eq['image_path'])) ?>" alt="<?= e($eq['name']) ?>">
              <span class="equipment-code-float"><?= e($eq['code']) ?></span>
              <span class="badge <?= e($cardBadgeCls) ?> equipment-status-float">
                <?= e($cardBadgeLbl) ?>
              </span>
            </div>
            <div class="equipment-body">
              <h3 class="equipment-name"><?= e($eq['name']) ?></h3>
              <p class="equipment-desc"><?= e($eq['description']) ?></p>
              <?php if ($occ && !$bookedByMe): ?>
                <div class="holder-pill">
                  <span class="dot dot-red"></span>
                  <span><?= e($occ['detail']) ?></span>
                </div>
              <?php endif; ?>
              <div class="equipment-meta">
                <span style="display:inline-flex;align-items:center;gap:5px;">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                  <?= e($eq['location'] ?: '-') ?>
                </span>
                <span style="background:var(--yellow);padding:3px 10px;border-radius:999px;border:2px solid var(--ink);font-size:0.78rem;">ดูสเปค &amp; จอง &rarr;</span>
              </div>
              <?php if ($bookedByMe): ?>
                <form method="post" action="<?= e(app_url('api/bookings.php')) ?>" onclick="event.stopPropagation();" data-return-confirm data-eq-label="<?= e($eq['code'] . ' — ' . $eq['name']) ?>" style="margin-top:10px;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="return_equipment">
                  <input type="hidden" name="booking_id" value="<?= (int) $occ['booking_id'] ?>">
                  <input type="hidden" name="return_to" value="index.php#catalog">
                  <button type="submit" class="btn btn-return-big" style="padding:11px 16px;font-size:0.96rem;">
                    คืนเครื่อง / เลิกใช้งาน
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- =========================================================
     LIVE LAB TELEMETRY STRIP
     ========================================================= -->
<section class="cream-section" style="padding-top:0;padding-bottom:36px;">
  <div class="container">
    <div class="lab-telemetry-strip">
      <div class="telemetry-stat">
        <div class="telemetry-label">อุปกรณ์ทั้งหมดในศูนย์</div>
        <div class="telemetry-num"><?= $totalEqCount ?> <span style="font-size:0.95rem;">เครื่อง</span></div>
      </div>
      <div class="telemetry-stat" style="background:#D7F9E3;">
        <div class="telemetry-label">ว่าง / พร้อมใช้งานตอนนี้</div>
        <div class="telemetry-num"><?= $availCount ?> <span style="font-size:0.95rem;">เครื่อง</span></div>
      </div>
      <div class="telemetry-stat" style="background:var(--yellow);">
        <div class="telemetry-label">กำลังใช้งานอยู่ขณะนี้</div>
        <div class="telemetry-num"><?= $busyCount ?> <span style="font-size:0.95rem;">เครื่อง</span></div>
      </div>
      <div class="telemetry-stat">
        <div class="telemetry-label">เวลาใช้งานสะสมทั้งหมด</div>
        <div class="telemetry-num" style="font-size:1.45rem;margin-top:8px;"><?= e(format_duration($totalUsageMin)) ?></div>
      </div>
    </div>
  </div>
</section>

<!-- =========================================================
     SECTION 3: HOW IT WORKS (3 STEP CARDS)
     ========================================================= -->
<section class="cream-section" id="how-it-works" style="padding-top:24px;">
  <div class="container">
    <div class="section-split-header">
      <h2 class="section-heading-xl" style="margin:0;">ใช้งานง่ายใน 3 ขั้นตอน</h2>
      <p class="section-split-copy">
        ลดขั้นตอนสมุดจดกระดาษในห้องปฏิบัติการ ทั้งนักศึกษา บุคลากร และบุคคลทั่วไปสามารถเข้าสู่ระบบด้วยเบอร์โทรแล้วกดใช้อุปกรณ์ที่ว่างได้ทันที
      </p>
    </div>

    <div class="steps-grid">
      <div class="step-card">
        <div class="step-circle">1</div>
        <h3 class="step-title">เข้าสู่ระบบด้วยเบอร์โทร</h3>
        <p class="step-body">สมัครสมาชิกด้วยชื่อ นามสกุล เบอร์โทร และเลือกสถานะ (นักศึกษา / บุคลากร / บุคคลทั่วไป) ครั้งถัดไปกรอกแค่เบอร์โทรก็เข้าใช้งานได้เลย</p>
      </div>
      <div class="step-card">
        <div class="step-circle">2</div>
        <h3 class="step-title">คลิกรูป &amp; กรอกตัวอย่างสาร</h3>
        <p class="step-body">คลิกที่รูปอุปกรณ์ที่สถานะ "ว่าง / พร้อมจอง" กรอกตัวอย่างสาร (ชนิด ลักษณะ จำนวน) แล้วกดจองเข้าใช้งานได้ทันทีโดยไม่จำกัดเวลา</p>
      </div>
      <div class="step-card">
        <div class="step-circle">3</div>
        <h3 class="step-title">กดคืนเครื่อง &amp; สรุปรายงาน</h3>
        <p class="step-body">กดปุ่มใหญ่ "คืนเครื่อง / เลิกใช้งาน" ได้ทั้งบนหน้าหลักและหน้า "อุปกรณ์ของฉัน" (หากลืม แอดมินสามารถกดออกให้ได้) พร้อมรายงาน Excel / PDF</p>
      </div>
    </div>
  </div>
</section>

<!-- =========================================================
     SECTION 4: QUESTIONS / FAQ (TWO-COLUMN, THIN RULES)
     ========================================================= -->
<section class="cream-section" id="faq" style="padding-top:24px;padding-bottom:72px;">
  <div class="container">
    <h2 class="section-heading-xl" style="margin-bottom:20px;">คำถามที่พบบ่อย (FAQ)</h2>

    <div class="faq-2col">
      <div class="faq-item">
        <h3 class="faq-q">ต้องสมัครสมาชิกใหม่ทุกครั้งที่ใช้งานหรือไม่?</h3>
        <p class="faq-a">ไม่ต้องครับ สมัครสมาชิกครั้งเดียวโดยกรอกชื่อ นามสกุล เบอร์โทร และเลือกสถานะ (นักศึกษา / บุคลากร / บุคคลทั่วไป) ครั้งถัดไปกรอกเฉพาะเบอร์โทรก็เข้าสู่ระบบได้เลย</p>
      </div>
      <div class="faq-item">
        <h3 class="faq-q">ต้องรอคิวหรือจองวันเวลาล่วงหน้าหรือไม่?</h3>
        <p class="faq-a">ไม่ต้องครับ ระบบออกแบบให้เช็กสถานะแบบเรียลไทม์ เมื่ออุปกรณ์ขึ้นสถานะ "ว่าง / พร้อมจอง" สามารถคลิกที่รูป กรอกตัวอย่างสาร (ชนิด ลักษณะ จำนวน) แล้วกดใช้ได้ทันทีโดยไม่จำกัดเวลา</p>
      </div>
      <div class="faq-item">
        <h3 class="faq-q">ถ้าผู้ใช้ใช้งานเสร็จแล้วลืมกดออกจากอุปกรณ์ ต้องทำอย่างไร?</h3>
        <p class="faq-a">แอดมินสามารถกดออกจากอุปกรณ์ให้ผู้ใช้ หรือกดยกเลิกการจองของผู้ใช้ได้จากหน้าจัดการอุปกรณ์และระบบหลังบ้าน เพื่อคืนสถานะอุปกรณ์ให้กลับมาว่างทันที</p>
      </div>
      <div class="faq-item">
        <h3 class="faq-q">สมุดบันทึกการใช้งานคำนวณเวลาให้อย่างไร?</h3>
        <p class="faq-a">เมื่อกรอกเวลาเริ่มต้นและเวลาสิ้นสุด ระบบจะคำนวณชั่วโมงและนาทีให้อัตโนมัติทันที หรือกดลงชื่อเข้าใช้ก่อนแล้วค่อยมากด "ลงชื่อออก" เมื่อใช้งานเสร็จ</p>
      </div>
      <div class="faq-item">
        <h3 class="faq-q">ใครสามารถแก้ไขหรือลบประวัติการใช้งานได้บ้าง?</h3>
        <p class="faq-a">เฉพาะผู้ดูแลระบบ (Admin) ที่ล็อกอินแล้วเท่านั้น เพื่อป้องกันการแก้ไขข้อมูลการใช้งานย้อนหลังโดยไม่ได้รับอนุญาต</p>
      </div>
      <div class="faq-item">
        <h3 class="faq-q">สามารถส่งออกรายงานเป็นไฟล์อะไรได้บ้าง?</h3>
        <p class="faq-a">Admin สามารถกรองประวัติตามอุปกรณ์ ผู้ใช้ หรือช่วงวันที่ แล้วส่งออกเป็นไฟล์ Excel (.xls รองรับภาษาไทย UTF-8) และหน้าพิมพ์เอกสาร PDF ได้ทันที</p>
      </div>
    </div>
  </div>
</section>

<!-- Equipment Detail Modal -->
<div class="modal-backdrop" id="equipmentModal" aria-hidden="true">
  <div class="modal-dialog" role="dialog" aria-modal="true">
    <div class="modal-header">
      <h2 class="modal-title" data-modal-title>รายละเอียดอุปกรณ์</h2>
      <button type="button" class="modal-close" data-close-modal aria-label="ปิด">&times;</button>
    </div>
    <div class="modal-body" data-modal-body></div>
  </div>
</div>

<button type="button" id="backToTop" class="back-to-top" aria-label="กลับขึ้นด้านบน">&uarr;</button>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
