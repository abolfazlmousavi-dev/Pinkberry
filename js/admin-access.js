// ==================================================
// تنظیمات ورود مخفی مدیریت — این بخش تنها محل تغییر دو کد است.
//
// کد اول را در جستجوی محصولات وارد کنید تا پنجره مخفی باز شود.
// کد دوم را داخل همان پنجره وارد کنید تا رابط مدیریت داخل index.html باز شود.
//
// نکته امنیتی: کدهای این فایل در مرورگر قابل مشاهده‌اند و «رمز امنیتی واقعی»
// محسوب نمی‌شوند. امنیت واقعی با نشست مدیر و بررسی سمت سرور انجام می‌شود.
// ==================================================
window.PB_ADMIN_ACCESS = {
  requireLogin: true,
  // کد اول — برای باز کردن پنجره مخفی از جستجوی محصولات
  searchCode: 'N7rQ-4kL9-Px2W',
  // کد دوم — برای باز کردن رابط پنل داخل همین صفحه
  panelCode: 'Zx8!mQ2#vR6@tL9'
};

// باز کردن پنجره دومرحله‌ای مدیریت در همان صفحه اصلی.
window.pbOpenEmbeddedAdminGate = function () {
  const root = document.getElementById('pb-admin-embedded');
  if (!root) {
    // اگر کاربر از صفحه‌ای غیر از index.html به کد رسید، او را به صفحه اصلی برگردان.
    window.location.href = (window.__pbRoot || '/') + 'index.html#admin-access';
    return;
  }

  let backdrop = document.getElementById('pb-admin-access-modal');
  if (!backdrop) {
    backdrop = document.createElement('div');
    backdrop.id = 'pb-admin-access-modal';
    backdrop.className = 'modal-backdrop';
    backdrop.setAttribute('aria-hidden', 'true');
    backdrop.innerHTML = `
      <div class="modal-box admin-access-modal" role="dialog" aria-modal="true" aria-labelledby="pb-admin-title"><button type="button" class="modal-close" id="pb-admin-modal-close" aria-label="بستن پنجره" title="بستن"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
        <div class="admin-access-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="M12 3l8 4v5c0 4.8-3.4 7.9-8 9-4.6-1.1-8-4.2-8-9V7z"/>
            <path d="M9.5 12l1.7 1.7 3.6-4"/>
          </svg>
        </div>
        <h2 class="modal-title" id="pb-admin-title">دسترسی مدیریت</h2>
        <p class="modal-subtitle">کد دوم را وارد کنید تا پنل مدیریت داخل همین صفحه باز شود.</p>
        <div class="form-msg" id="pb-admin-msg" role="status"></div>
        <form id="pb-admin-access-form">
          <div class="field">
            <label for="pb-admin-panel-code">کد ورود پنل</label>
            <input id="pb-admin-panel-code" type="password" autocomplete="off" required>
          </div>
          <button class="btn btn-primary btn-block" type="submit">باز کردن پنل مدیریت</button>
        </form>
      </div>`;
    document.body.appendChild(backdrop);
    backdrop.addEventListener('click', (event) => {
      if (event.target === backdrop) window.pbCloseEmbeddedAdminGate();
    });
    document.getElementById('pb-admin-modal-close')?.addEventListener('click', () => window.pbCloseEmbeddedAdminGate());
    document.getElementById('pb-admin-access-form').addEventListener('submit', (event) => {
      event.preventDefault();
      const input = document.getElementById('pb-admin-panel-code');
      const msg = document.getElementById('pb-admin-msg');
      if (input.value !== String(window.PB_ADMIN_ACCESS.panelCode || '')) {
        msg.textContent = 'کد ورود پنل صحیح نیست.';
        msg.className = 'form-msg error';
        input.select();
        return;
      }
      window.pbCloseEmbeddedAdminGate();
      window.__pbAdminGateOpen = true;
      root.style.display = 'block';
      window.pbInitEmbeddedAdmin?.();
      root.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  backdrop.classList.add('open');
  backdrop.setAttribute('aria-hidden', 'false');
  const input = document.getElementById('pb-admin-panel-code');
  input.value = '';
  setTimeout(() => input.focus(), 50);
};

window.pbCloseEmbeddedAdminGate = function () {
  const backdrop = document.getElementById('pb-admin-access-modal');
  if (!backdrop) return;
  backdrop.classList.remove('open');
  backdrop.setAttribute('aria-hidden', 'true');
};

// پشتیبانی از بازگشت امن به index.html از صفحه‌های دیگر؛ این مسیر اطلاعات محرمانه‌ای
// در URL نمی‌گذارد و فقط پنجره ورود دومرحله‌ای را نمایش می‌دهد.
document.addEventListener('DOMContentLoaded', () => {
  if (window.location.hash === '#admin-access') {
    window.history.replaceState({}, document.title, window.location.pathname + window.location.search);
    window.pbOpenEmbeddedAdminGate();
  }
});
