document.addEventListener('DOMContentLoaded', () => {
  // 1. Equipment Detail Modal on index.php
  const modal = document.getElementById('equipmentModal');
  if (modal) {
    const closeBtn = modal.querySelector('[data-close-modal]');
    const closeModal = () => modal.classList.remove('open');

    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeModal();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && modal.classList.contains('open')) closeModal();
    });

    document.querySelectorAll('[data-equipment-id]').forEach((card) => {
      const openHandler = async () => {
        const eqId = card.getAttribute('data-equipment-id');
        if (!eqId) return;
        await openEquipmentModal(eqId, modal);
      };
      card.addEventListener('click', openHandler);
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          openHandler();
        }
      });
    });

    const urlParams = new URLSearchParams(window.location.search);
    const openEqId = urlParams.get('open_eq');
    if (openEqId) {
      openEquipmentModal(openEqId, modal);
    }
  }

  // 1b. Quick Status Filter Pills on Equipment Catalog
  const statusPills = document.querySelectorAll('[data-status-filter]');
  const eqCards = document.querySelectorAll('.equipment-card[data-eq-state]');
  if (statusPills.length && eqCards.length) {
    statusPills.forEach((pill) => {
      pill.addEventListener('click', () => {
        statusPills.forEach((p) => p.classList.remove('active'));
        pill.classList.add('active');
        const target = pill.getAttribute('data-status-filter');
        eqCards.forEach((card) => {
          const state = card.getAttribute('data-eq-state');
          card.style.display = (target === 'all' || state === target) ? 'flex' : 'none';
        });
      });
    });
  }

  // 1c. Back to top button
  const backTopBtn = document.getElementById('backToTop');
  if (backTopBtn) {
    window.addEventListener('scroll', () => {
      backTopBtn.classList.toggle('show', window.scrollY > 360);
    });
    backTopBtn.addEventListener('click', () => {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }

  // 1d. Centered Return Equipment Confirmation Modal
  const returnModal = document.getElementById('returnConfirmModal');
  if (returnModal) {
    const returnText = document.getElementById('returnConfirmText');
    const cancelBtn = document.getElementById('returnCancelBtn');
    const confirmBtn = document.getElementById('returnConfirmBtn');
    const closeIconBtn = returnModal.querySelector('[data-close-return-modal]');
    let pendingReturnForm = null;

    const closeReturnModal = () => {
      returnModal.classList.remove('open');
      returnModal.setAttribute('aria-hidden', 'true');
      pendingReturnForm = null;
    };

    if (cancelBtn) cancelBtn.addEventListener('click', closeReturnModal);
    if (closeIconBtn) closeIconBtn.addEventListener('click', closeReturnModal);
    returnModal.addEventListener('click', (e) => {
      if (e.target === returnModal) closeReturnModal();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && returnModal.classList.contains('open')) closeReturnModal();
    });

    if (confirmBtn) {
      confirmBtn.addEventListener('click', () => {
        if (!pendingReturnForm) return;
        const formToSubmit = pendingReturnForm;
        closeReturnModal();
        HTMLFormElement.prototype.submit.call(formToSubmit);
      });
    }

    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (form && form.matches && form.matches('form[data-return-confirm]')) {
        e.preventDefault();
        pendingReturnForm = form;
        const eqLabel = form.getAttribute('data-eq-label') || 'อุปกรณ์นี้';
        if (returnText) {
          returnText.textContent = `คุณต้องการคืน "${eqLabel}" และสิ้นสุดการใช้งานตอนนี้ใช่หรือไม่?`;
        }
        returnModal.classList.add('open');
        returnModal.setAttribute('aria-hidden', 'false');
      }
    });
  }

  // 2. Segmented Filter for Section 4 Notification Collage
  const filterBtns = document.querySelectorAll('[data-collage-filter]');
  const collageCards = document.querySelectorAll('[data-collage-cat]');
  if (filterBtns.length && collageCards.length) {
    filterBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        filterBtns.forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        const target = btn.getAttribute('data-collage-filter');
        collageCards.forEach((c) => {
          if (target === 'all' || c.getAttribute('data-collage-cat') === target) {
            c.classList.remove('dimmed');
          } else {
            c.classList.add('dimmed');
          }
        });
      });
    });
  }

  // 3. Interactive Specimen Card Buttons (Section 4 & 6)
  document.querySelectorAll('[data-specimen-action]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const card = btn.closest('.specimen-card, .example-dark-preview');
      const statusText = btn.getAttribute('data-specimen-result');
      const targetEl = card ? card.querySelector('[data-specimen-status]') : null;
      if (targetEl && statusText) {
        targetEl.textContent = statusText;
        targetEl.style.color = '#FFD21F';
      }
      btn.textContent = 'ดำเนินการแล้ว ✓';
      btn.classList.add('primary');
    });
  });

  // 4. Copy Pill Buttons (Section 6)
  document.querySelectorAll('[data-copy-text]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const txt = btn.getAttribute('data-copy-text') || '';
      try {
        await navigator.clipboard.writeText(txt);
      } catch (_) {
        // Fallback ignored in non-HTTPS environments
      }
      const orig = btn.textContent;
      btn.textContent = 'Copied!';
      btn.style.background = '#FFD21F';
      setTimeout(() => {
        btn.textContent = orig;
        btn.style.background = '';
      }, 1500);
    });
  });

  // 5. Toggle Existing User vs New User form
  document.querySelectorAll('[data-user-mode-group]').forEach((group) => {
    const radios = group.querySelectorAll('input[name="user_mode"]');
    const existingBox = group.querySelector('[data-user-existing]');
    const newBox = group.querySelector('[data-user-new]');
    const selectEl = group.querySelector('select[name="user_id"]');
    const previewEl = group.querySelector('[data-user-preview]');

    const updateMode = () => {
      const checked = group.querySelector('input[name="user_mode"]:checked');
      const mode = checked ? checked.value : 'existing';
      if (existingBox) existingBox.style.display = mode === 'existing' ? 'block' : 'none';
      if (newBox) newBox.style.display = mode === 'new' ? 'block' : 'none';
    };

    const updateUserPreview = () => {
      if (!selectEl || !previewEl) return;
      const opt = selectEl.options[selectEl.selectedIndex];
      if (!opt || !opt.value) {
        previewEl.innerHTML = 'กรุณาเลือกผู้ใช้งานจากรายชื่อ หรือกด <strong>สมัครสมาชิก</strong> เพื่อลงทะเบียนใหม่';
        return;
      }
      const code = opt.getAttribute('data-code') || '-';
      const type = opt.getAttribute('data-type') || 'นักศึกษา';
      const dept = opt.getAttribute('data-dept') || '-';
      const phone = opt.getAttribute('data-phone') || '-';
      previewEl.innerHTML = `<strong>รหัส:</strong> ${escapeHtml(code)} | <strong>ประเภท:</strong> ${escapeHtml(type)} | <strong>แผนก/สาขา:</strong> ${escapeHtml(dept)} | <strong>เบอร์โทร:</strong> ${escapeHtml(phone)}`;
    };

    radios.forEach((r) => r.addEventListener('change', updateMode));
    if (selectEl) selectEl.addEventListener('change', updateUserPreview);
    updateMode();
    updateUserPreview();
  });

  // 6. Auto duration calculator (Usage Log & Booking preview)
  document.querySelectorAll('[data-duration-calc]').forEach((container) => {
    const startInput = container.querySelector('[data-start-time]');
    const endInput = container.querySelector('[data-end-time]');
    const outputEl = container.querySelector('[data-duration-output]');

    const calc = () => {
      if (!startInput || !endInput || !outputEl) return;
      const s = startInput.value;
      const e = endInput.value;
      if (!s || !e) {
        outputEl.textContent = 'ยังไม่ได้ระบุเวลาครบ (คำนวณอัตโนมัติเมื่อกรอกเวลาเข้า-ออก)';
        return;
      }
      const [sh, sm] = s.split(':').map(Number);
      const [eh, em] = e.split(':').map(Number);
      const diff = (eh * 60 + em) - (sh * 60 + sm);
      if (diff <= 0) {
        outputEl.textContent = 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้น';
        outputEl.style.color = '#E34E4E';
        return;
      }
      outputEl.style.color = '';
      const h = Math.floor(diff / 60);
      const m = diff % 60;
      const parts = [];
      if (h > 0) parts.push(`${h} ชม.`);
      if (m > 0) parts.push(`${m} นาที`);
      outputEl.textContent = `ระยะเวลาใช้งาน: ${parts.join(' ')} (${diff} นาที)`;
    };

    if (startInput) startInput.addEventListener('input', calc);
    if (endInput) endInput.addEventListener('input', calc);
    calc();
  });

  // 7. Live Equipment Availability Checker (No Time Limit - Available Only)
  const bookingForm = document.getElementById('bookingForm');
  if (bookingForm) {
    const eqSelect = bookingForm.querySelector('[name="equipment_id"]');
    const excludeInput = bookingForm.querySelector('[name="edit_booking_id"]');
    const alertBox = document.getElementById('conflictAlert');
    const slotsBox = document.getElementById('daySlotsBox');
    const submitBtn = bookingForm.querySelector('button[type="submit"]');

    const checkAvailability = async () => {
      const eqId = eqSelect ? eqSelect.value : '';
      const excludeId = excludeInput ? excludeInput.value : '';

      if (!eqId) {
        if (alertBox) alertBox.style.display = 'none';
        if (slotsBox) slotsBox.innerHTML = '<span style="color:#4A4A48;font-size:0.85rem;">เลือกอุปกรณ์เพื่อตรวจสอบสถานะว่าง</span>';
        if (submitBtn) submitBtn.disabled = false;
        return;
      }

      try {
        const params = new URLSearchParams({
          action: 'check_availability',
          equipment_id: eqId,
          exclude_id: excludeId || '',
        });
        const base = window.APP_BASE_URL || '';
        const res = await fetch(`${base}/api/bookings.php?${params.toString()}`);
        const data = await res.json();

        if (slotsBox) {
          if (data.active_bookings && data.active_bookings.length > 0) {
            slotsBox.innerHTML = data.active_bookings.map((b) =>
              `<div style="display:flex;justify-content:space-between;padding:7px 12px;background:#fff;border:2px solid #111;border-radius:10px;margin-bottom:6px;font-size:0.85rem;">
                <span class="mono"><strong>${escapeHtml(b.booking_date_thai)} • ${escapeHtml(b.time_display)}</strong></span>
                <span style="font-weight:700;">${escapeHtml(b.user_name)}</span>
              </div>`
            ).join('');
          } else {
            slotsBox.innerHTML = '<div style="color:#065F46;font-size:0.86rem;font-weight:700;">ไม่มีคิวจองค้างอยู่ — อุปกรณ์ว่าง พร้อมให้ลงทะเบียนจอง</div>';
          }
        }

        if (alertBox) {
          if (data.can_book) {
            alertBox.className = 'alert alert-success';
            alertBox.textContent = data.reason || 'สถานะอุปกรณ์ว่าง สามารถลงทะเบียนจองได้ (ไม่จำกัดเวลา)';
            alertBox.style.display = 'flex';
            if (submitBtn) submitBtn.disabled = false;
          } else {
            alertBox.className = 'alert alert-danger';
            alertBox.textContent = data.reason || 'อุปกรณ์ไม่ว่าง ไม่สามารถจองได้ในขณะนี้';
            alertBox.style.display = 'flex';
            if (submitBtn) submitBtn.disabled = true;
          }
        }
      } catch (err) {
        console.error(err);
      }
    };

    if (eqSelect) eqSelect.addEventListener('change', checkAvailability);
    checkAvailability();
  }

  // 8. Image Preview on Admin Equipment page
  const imgInput = document.getElementById('equipmentImageInput');
  const imgPreview = document.getElementById('equipmentImagePreview');
  if (imgInput && imgPreview) {
    imgInput.addEventListener('change', (e) => {
      const file = e.target.files && e.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (ev) => {
        imgPreview.src = ev.target.result;
      };
      reader.readAsDataURL(file);
    });
  }
});

async function openEquipmentModal(eqId, modal) {
  const base = window.APP_BASE_URL || '';
  const bodyEl = modal.querySelector('[data-modal-body]');
  const titleEl = modal.querySelector('[data-modal-title]');
  titleEl.textContent = 'กำลังโหลดข้อมูลอุปกรณ์...';
  bodyEl.innerHTML = '<p style="font-weight:600;">กรุณารอสักครู่...</p>';
  modal.classList.add('open');

  try {
    const res = await fetch(`${base}/api/equipment.php?id=${encodeURIComponent(eqId)}`);
    const data = await res.json();
    if (!data.equipment) {
      titleEl.textContent = 'ไม่พบข้อมูล';
      bodyEl.innerHTML = '<p>ไม่พบอุปกรณ์ที่เลือก</p>';
      return;
    }

    const eq = data.equipment;
    titleEl.textContent = `${eq.code} — ${eq.name}`;

    const isAvailable = Boolean(eq.can_book);
    const bookedByMe = Boolean(eq.booked_by_me);
    const badgeLabel = eq.availability_badge_label || eq.status_label;
    const badgeCls = eq.availability_badge_class || 'badge-neutral';

    const upcomingHtml = (data.upcoming_bookings && data.upcoming_bookings.length > 0)
      ? data.upcoming_bookings.map((b) =>
          `<div style="display:flex;justify-content:space-between;padding:7px 4px;border-bottom:1px solid #D6D1C7;font-size:0.85rem;">
            <span><strong>${escapeHtml(b.booking_date_thai)}</strong> <span class="mono">(${escapeHtml(b.time_display)})</span></span>
            <span style="font-weight:600;">${escapeHtml(b.user_name)}</span>
          </div>`
        ).join('')
      : '<div style="color:#4A4A48;font-size:0.86rem;padding:8px 0;">ยังไม่มีผู้จองใช้งาน (อุปกรณ์ว่าง)</div>';

    let actionAreaHtml = '';
    if (bookedByMe && eq.my_booking_id) {
      const eqLabel = `${eq.code} — ${eq.name}`;
      actionAreaHtml = `
        <form method="post" action="${base}/api/bookings.php" data-return-confirm data-eq-label="${escapeHtml(eqLabel)}">
          <input type="hidden" name="csrf_token" value="${escapeHtml(window.CSRF_TOKEN || '')}">
          <input type="hidden" name="action" value="return_equipment">
          <input type="hidden" name="booking_id" value="${escapeHtml(eq.my_booking_id)}">
          <input type="hidden" name="return_to" value="index.php#catalog">
          <button type="submit" class="btn btn-return-big">คืนเครื่อง / เลิกใช้งานอุปกรณ์นี้</button>
        </form>
      `;
    } else if (isAvailable) {
      if (window.CURRENT_MEMBER) {
        actionAreaHtml = `
          <div style="background:#F8F6F0;border:2px solid #111111;border-radius:14px;padding:14px;">
            <div style="font-size:0.86rem;font-weight:700;margin-bottom:8px;">
              ผู้จอง: ${escapeHtml(window.CURRENT_MEMBER.full_name)} (${escapeHtml(window.CURRENT_MEMBER.user_code)} • ${escapeHtml(window.CURRENT_MEMBER.user_type_label)})
            </div>
            <form method="post" action="${base}/api/bookings.php">
              <input type="hidden" name="csrf_token" value="${escapeHtml(window.CSRF_TOKEN || '')}">
              <input type="hidden" name="action" value="quick_book">
              <input type="hidden" name="equipment_id" value="${escapeHtml(eq.id)}">
              <div style="background:#FFFFFF;border:2px solid #111111;border-radius:12px;padding:10px 12px;margin-bottom:10px;">
                <div style="font-size:0.88rem;font-weight:800;border-bottom:2px solid #111111;padding-bottom:6px;margin-bottom:10px;text-align:center;">
                  ตัวอย่างสาร
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr 92px;gap:8px;">
                  <div>
                    <label class="form-label" style="font-size:0.78rem;">ชนิด</label>
                    <input type="text" name="sample_type" placeholder="เช่น ไมโครพลาสติก">
                  </div>
                  <div>
                    <label class="form-label" style="font-size:0.78rem;">ลักษณะ</label>
                    <input type="text" name="sample_characteristic" placeholder="เช่น ตัวอย่างน้ำ">
                  </div>
                  <div>
                    <label class="form-label" style="font-size:0.78rem;">จำนวน</label>
                    <input type="text" name="sample_quantity" placeholder="เช่น 5">
                  </div>
                </div>
              </div>
              <div class="form-group" style="margin-bottom:10px;">
                <input type="text" name="purpose" placeholder="วัตถุประสงค์การใช้งาน (ไม่บังคับ)...">
              </div>
              <button type="submit" class="btn btn-yellow" style="width:100%;font-size:1rem;">กดจองอุปกรณ์นี้เลย &rarr;</button>
            </form>
          </div>
        `;
      } else {
        actionAreaHtml = `
          <div style="background:#F8F6F0;border:2px solid #111111;border-radius:14px;padding:14px;">
            <div style="font-size:0.88rem;font-weight:700;margin-bottom:10px;">กรุณาเข้าสู่ระบบด้วยเบอร์โทรก่อนกดจองอุปกรณ์</div>
            <div class="actions-row">
              <a href="${base}/login.php" class="btn btn-yellow">เข้าสู่ระบบด้วยเบอร์โทร &rarr;</a>
              <a href="${base}/register.php" class="btn btn-outline">สมัครสมาชิก</a>
            </div>
          </div>
        `;
      }
    } else {
      actionAreaHtml = `
        <button type="button" class="btn btn-outline" disabled style="width:100%;" title="${escapeHtml(eq.availability_reason || '')}">
          จองไม่ได้ (${escapeHtml(badgeLabel)})
        </button>
      `;
    }

    bodyEl.innerHTML = `
      <div class="modal-eq-layout">
        <div>
          <img src="${escapeHtml(eq.image_url)}" alt="${escapeHtml(eq.name)}" class="modal-eq-img">
          <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <span class="badge ${escapeHtml(badgeCls)}">${escapeHtml(badgeLabel)}</span>
          </div>
          <div style="margin-top:10px;font-size:0.88rem;font-weight:600;">
            สถานที่ตั้ง: ${escapeHtml(eq.location || '-')}
          </div>
        </div>
        <div>
          <h4 style="margin:0 0 6px;font-size:1.02rem;">รายละเอียดอุปกรณ์</h4>
          <p style="margin:0 0 14px;color:#4A4A48;font-size:0.92rem;">${escapeHtml(eq.description || 'ไม่มีรายละเอียดเพิ่มเติม')}</p>
          <h4 style="margin:0 0 6px;font-size:1.02rem;">ข้อมูลจำเพาะ (Specifications)</h4>
          <div class="spec-box" style="margin-bottom:16px;">${escapeHtml(eq.specifications || '-')}</div>
          <h4 style="margin:0 0 6px;font-size:1.02rem;">สถานะการจองปัจจุบัน</h4>
          <div style="background:#F8F6F0;border:2px solid #111111;border-radius:14px;padding:8px 14px;margin-bottom:16px;max-height:130px;overflow-y:auto;">
            ${upcomingHtml}
          </div>
          ${actionAreaHtml}
        </div>
      </div>
    `;
  } catch (err) {
    titleEl.textContent = 'เกิดข้อผิดพลาด';
    bodyEl.innerHTML = '<p>ไม่สามารถโหลดข้อมูลได้</p>';
  }
}

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}
