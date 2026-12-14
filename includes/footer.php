<?php
$isLandingPage = ($activePage ?? '') === 'home';
if (!$isLandingPage): ?>
    </div>
  </main>
<?php endif; ?>

  <div class="site-footer-wrap">
    <!-- Scalloped Cloud Wave Transition -->
    <div class="scallop-wave" style="background:var(--cream);">
      <svg viewBox="0 0 1200 44" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0,44 L0,24 Q30,2 60,24 Q90,2 120,24 Q150,2 180,24 Q210,2 240,24 Q270,2 300,24 Q330,2 360,24 Q390,2 420,24 Q450,2 480,24 Q510,2 540,24 Q570,2 600,24 Q630,2 660,24 Q690,2 720,24 Q750,2 780,24 Q810,2 840,24 Q870,2 900,24 Q930,2 960,24 Q990,2 1020,24 Q1050,2 1080,24 Q1110,2 1140,24 Q1170,2 1200,24 L1200,44 Z" fill="#9DD2F7" stroke="#111111" stroke-width="2.5"/>
        <rect x="0" y="40" width="1200" height="6" fill="#9DD2F7"/>
      </svg>
    </div>
    <footer class="site-footer">
      <div class="container footer-inner">
        <a href="<?= e(app_url('index.php')) ?>" class="brand">
          <span class="brand-logo-wrap">
            <img src="<?= e(app_url('assets/img/bsru-logo.png')) ?>" alt="BSRU Logo">
          </span>
          <span class="brand-text-group">
            <span><?= e(APP_SHORT_NAME) ?></span>
            <span class="brand-sub">ศูนย์เครื่องมือวิทยาศาสตร์ มรภ.บ้านสมเด็จเจ้าพระยา</span>
          </span>
        </a>

        <div class="footer-links">
          <a href="<?= e(app_url('index.php')) ?>#catalog">อุปกรณ์ทั้งหมด</a>
          <a href="<?= e(app_url('my_equipment.php')) ?>">อุปกรณ์ของฉัน</a>
          <a href="<?= e(app_url('usage_log.php')) ?>">บันทึกการใช้งาน</a>
          <a href="<?= e(app_url('register.php')) ?>">สมัครสมาชิก</a>
          <a href="<?= e(app_url('login.php')) ?>">เข้าสู่ระบบ / สมาชิก</a>
        </div>

        <div class="footer-copy">
          &copy; <?= date('Y') + 543 ?> มหาวิทยาลัยราชภัฏบ้านสมเด็จเจ้าพระยา • DB: <?= e(strtoupper(get_db_driver())) ?>
        </div>
      </div>
    </footer>
  </div>

  <!-- Centered Return Confirmation Modal -->
  <div class="modal-backdrop" id="returnConfirmModal" aria-hidden="true" style="z-index:120;">
    <div class="modal-dialog" role="dialog" aria-modal="true" style="max-width:460px;">
      <div class="modal-header">
        <h2 class="modal-title">ต้องการคืนเครื่องหรือไม่?</h2>
        <button type="button" class="modal-close" data-close-return-modal aria-label="ปิด">&times;</button>
      </div>
      <div class="modal-body" style="text-align:center;">
        <div style="width:62px;height:62px;margin:0 auto 14px;border-radius:18px;background:var(--yellow);border:2.5px solid var(--ink);box-shadow:3px 3px 0 var(--ink);display:flex;align-items:center;justify-content:center;">
          <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#111111" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14l-4-4 4-4"/><path d="M5 10h11a4 4 0 1 1 0 8h-1"/></svg>
        </div>
        <h3 style="margin:0 0 8px;font-size:1.22rem;">ต้องการคืนเครื่องหรือไม่?</h3>
        <p id="returnConfirmText" style="margin:0 0 22px;color:var(--ink-muted);font-size:0.95rem;font-weight:600;">
          กรุณายืนยันการคืนอุปกรณ์และสิ้นสุดการใช้งาน
        </p>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <button type="button" class="btn btn-success" id="returnCancelBtn" style="width:100%;padding:12px 14px;">
            กลับไปใช้เครื่องต่อ
          </button>
          <button type="button" class="btn btn-danger" id="returnConfirmBtn" style="width:100%;padding:12px 14px;">
            ยืนยันคืนเครื่อง
          </button>
        </div>
      </div>
    </div>
  </div>

  <?php $jsVer = @filemtime(__DIR__ . '/../assets/js/app.js') ?: time(); ?>
  <script src="<?= e(app_url('assets/js/app.js')) ?>?v=<?= $jsVer ?>"></script>
</body>
</html>
