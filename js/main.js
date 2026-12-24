// ==================================================
// رفتارهای مشترک هدر/سایت
// ==================================================

document.addEventListener('DOMContentLoaded', () => {
  // یک درخواست هم‌زمان بازدید را ثبت و وضعیت آنلاین را به‌روز می‌کند؛
  // درخواست تکراری قبلی حذف شده تا بار شبکه و زمان پاسخ اولیه کمتر شود.
  let presenceTimer = null;
  const sendPresence = () => api.post('track_visit.php', { page: location.pathname, presence: true }).catch(() => {});
  sendPresence();
  presenceTimer = window.setInterval(sendPresence, 30000);
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      if (presenceTimer) window.clearInterval(presenceTimer);
      presenceTimer = null;
    } else {
      sendPresence();
      if (!presenceTimer) presenceTimer = window.setInterval(sendPresence, 30000);
    }
  });

  // منوی موبایل
  const menuToggle = document.getElementById('menu-toggle');
  const mainNav = document.getElementById('main-nav');
  if (menuToggle && mainNav) {
    menuToggle.addEventListener('click', () => {
      mainNav.classList.toggle('open-mobile');
    });
  }

  // وضعیت ورود کاربر در هدر
  refreshAuthUI();
  loadGlobalSiteSettings();

  // اعلان‌ها
  // نکته مهم UX: زنگ اعلان همیشه در دسترس است و هیچ پیام یا اجباری
  // هنگام ورود کاربر به سایت نمایش داده نمی‌شود. بررسی ورود فقط
  // در لحظه کلیک روی زنگ انجام می‌شود.
  const bellBtn = document.getElementById('notif-bell');
  const notifPanel = document.getElementById('notif-panel');

  if (bellBtn && notifPanel) {
    bellBtn.addEventListener('click', async (e) => {
      e.stopPropagation();

      if (!window.__pbLoggedIn) {
        notifPanel.innerHTML = `
          <div class="notif-empty">
            <p style="margin:0 0 14px;">برای مشاهده اعلان‌ها ابتدا وارد حساب کاربری خود شوید.</p>
            <a href="${window.__pbPrefix || ''}login.html" class="btn btn-primary btn-sm">ورود / ثبت‌نام</a>
          </div>`;

        notifPanel.classList.add('open');
        return;
      }

      const isOpen = notifPanel.classList.toggle('open');

      if (isOpen) {
        await loadNotifications();
      }
    });

    document.addEventListener('click', (e) => {
      if (!notifPanel.contains(e.target) && e.target !== bellBtn) {
        notifPanel.classList.remove('open');
      }
    });
  }
});

window.__pbPrefix = window.__pbRoot || '/';


// --------------------------------------------------
// تنظیمات عمومی نمایش در تمام صفحات
// --------------------------------------------------
function normalizeSocialUrl(value, platform) {
  const raw = String(value || '').trim();
  if (!raw) return '';
  if (/^https?:\/\//i.test(raw)) return raw;
  if (platform === 'instagram') {
    const handle = raw.replace(/^@/, '').replace(/^instagram\.com\//i, '').replace(/^\/+/, '');
    return 'https://instagram.com/' + handle;
  }
  if (platform === 'telegram') {
    const handle = raw.replace(/^@/, '').replace(/^t\.me\//i, '').replace(/^telegram\.me\//i, '').replace(/^\/+/, '');
    return 'https://t.me/' + handle;
  }
  return raw;
}

window.renderSocialLinks = function renderSocialLinks(settings) {
  const items = [];
  const instagram = normalizeSocialUrl(settings?.instagram, 'instagram');
  const telegram = normalizeSocialUrl(settings?.telegram, 'telegram');
  if (instagram) items.push(`<a href="${escapeHtml(instagram)}" target="_blank" rel="noopener noreferrer" aria-label="اینستاگرام"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="1" fill="currentColor"/></svg><span>اینستاگرام</span></a>`);
  if (telegram) items.push(`<a href="${escapeHtml(telegram)}" target="_blank" rel="noopener noreferrer" aria-label="تلگرام"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 4L3.5 10.7c-.8.3-.8 1.4 0 1.7l4.6 1.7 1.7 5.1c.2.6 1 .8 1.4.3l2.5-2.7 4.7 3.5c.6.4 1.4.1 1.6-.6L22 5c.2-.7-.4-1.3-1-1z"/><path d="M8.2 14.1L17.5 7.8l-5.8 7.8"/></svg><span>تلگرام</span></a>`);
  return items.join('');
};

async function loadGlobalSiteSettings() {
  try {
    const res = await api.get('site_settings.php');
    if (!res.success) return;
    const s = res.data || {};
    document.querySelectorAll('#footer-store-name').forEach(el => { el.textContent = s.store_name || 'پینک‌بری'; });
    document.querySelectorAll('#footer-text').forEach(el => { el.textContent = s.footer_text || ''; });
    document.querySelectorAll('#footer-socials').forEach(el => { el.innerHTML = window.renderSocialLinks(s); });
  } catch (_) {}
}

window.__pbLoggedIn = false;

async function refreshAuthUI() {
  const res = await api.get('auth/me.php');

  const loginLink = document.getElementById('nav-login-link');
  const accountLink = document.getElementById('nav-account-link');
  const bellBtn = document.getElementById('notif-bell');

  // زنگ اعلان همیشه قابل مشاهده است؛ فقط رفتار کلیک بر اساس ورود تغییر می‌کند.
  if (bellBtn) bellBtn.style.display = '';

  if (res.success && res.data && res.data.logged_in) {
    window.__pbLoggedIn = true;

    if (loginLink) loginLink.style.display = 'none';
    if (accountLink) accountLink.style.display = '';

    loadUnreadCount();
  } else {
    
// --------------------------------------------------
// تنظیمات عمومی نمایش در تمام صفحات
// --------------------------------------------------
function normalizeSocialUrl(value, platform) {
  const raw = String(value || '').trim();
  if (!raw) return '';
  if (/^https?:\/\//i.test(raw)) return raw;
  if (platform === 'instagram') {
    const handle = raw.replace(/^@/, '').replace(/^instagram\.com\//i, '').replace(/^\/+/, '');
    return 'https://instagram.com/' + handle;
  }
  if (platform === 'telegram') {
    const handle = raw.replace(/^@/, '').replace(/^t\.me\//i, '').replace(/^telegram\.me\//i, '').replace(/^\/+/, '');
    return 'https://t.me/' + handle;
  }
  return raw;
}

window.renderSocialLinks = function renderSocialLinks(settings) {
  const items = [];
  const instagram = normalizeSocialUrl(settings?.instagram, 'instagram');
  const telegram = normalizeSocialUrl(settings?.telegram, 'telegram');
  if (instagram) items.push(`<a href="${escapeHtml(instagram)}" target="_blank" rel="noopener noreferrer" aria-label="اینستاگرام"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="1" fill="currentColor"/></svg><span>اینستاگرام</span></a>`);
  if (telegram) items.push(`<a href="${escapeHtml(telegram)}" target="_blank" rel="noopener noreferrer" aria-label="تلگرام"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 4L3.5 10.7c-.8.3-.8 1.4 0 1.7l4.6 1.7 1.7 5.1c.2.6 1 .8 1.4.3l2.5-2.7 4.7 3.5c.6.4 1.4.1 1.6-.6L22 5c.2-.7-.4-1.3-1-1z"/><path d="M8.2 14.1L17.5 7.8l-5.8 7.8"/></svg><span>تلگرام</span></a>`);
  return items.join('');
};

async function loadGlobalSiteSettings() {
  try {
    const res = await api.get('site_settings.php');
    if (!res.success) return;
    const s = res.data || {};
    document.querySelectorAll('#footer-store-name').forEach(el => { el.textContent = s.store_name || 'پینک‌بری'; });
    document.querySelectorAll('#footer-text').forEach(el => { el.textContent = s.footer_text || ''; });
    document.querySelectorAll('#footer-socials').forEach(el => { el.innerHTML = window.renderSocialLinks(s); });
  } catch (_) {}
}

window.__pbLoggedIn = false;

    if (loginLink) loginLink.style.display = '';
    if (accountLink) accountLink.style.display = 'none';
  }
}

async function loadUnreadCount() {
  const res = await api.get('account/notifications.php?scope=unread');

  const badge = document.getElementById('notif-badge');

  if (!badge) return;

  if (res.success) {
    const unread = Number(res.data?.unread ?? 0);

    badge.textContent = unread;
    badge.style.display = unread > 0 ? 'flex' : 'none';
  }
}

async function loadNotifications() {
  const panel = document.getElementById('notif-panel');

  panel.innerHTML =
    '<div class="dots-loader"><span></span><span></span><span></span></div>';

  const res = await api.get('account/notifications.php');

  const notifications = Array.isArray(res.data?.items) ? res.data.items : [];
  if (!res.success || notifications.length === 0) {
    panel.innerHTML = '<div class="notif-empty">اعلانی وجود ندارد.</div>';
    return;
  }

  panel.innerHTML = notifications
    .map(
      (n) => `
    <div class="notif-item">
      <div class="title">${escapeHtml(n.title)}</div>
      <div class="msg">${escapeHtml(n.message)}</div>
      <div class="time">${formatDate(n.created_at)}</div>
    </div>`
    )
    .join('');

  // خواندن اعلان‌ها یک تغییر دائمی در سرور است؛ localStorage در این مسیر استفاده نمی‌شود.
  await api.post('account/notifications.php', { action: 'mark_all_read' });
  const badge = document.getElementById('notif-badge');
  if (badge) { badge.textContent = ''; badge.style.display = 'none'; }
}

function escapeHtml(str) {
  const div = document.createElement('div');
  div.textContent = str;
  return div.innerHTML;
}

// ==================================================
// ورود دومرحله‌ای مخفی به پنل مدیریت از جستجوی محصولات.
// کدها در js/admin-access.js با توضیح فارسی مشخص شده‌اند.
// ==================================================
function pbAdminAccessConfig(){
  const c=window.PB_ADMIN_ACCESS;
  return {
    requireLogin: true,
    searchCode: c && typeof c.searchCode === 'string' ? c.searchCode.trim() : ''
  };
}

function pbOpenAdminLoginModal(){
  window.pbOpenEmbeddedAdminGate?.();
}

function pbTryAdminAccess(value){
  const cfg=pbAdminAccessConfig();
  if(!cfg.searchCode || String(value).trim()!==cfg.searchCode) return false;
  pbOpenAdminLoginModal();
  return true;
}

function pbBindAdminSearchEntry(){
  const pairs=[['home-search','home-search-submit'],['search-input','product-search-submit']];
  pairs.forEach(([inputId,buttonId])=>{
    const input=document.getElementById(inputId), button=document.getElementById(buttonId); if(!input)return;
    const submit=()=>{if(pbTryAdminAccess(input.value)) return; if(inputId==='search-input'){loadProducts?.();}else{loadHomeProducts?.();}};
    input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();submit();}});
    button?.addEventListener('click',submit);
  });
}


// اتصال ورود ویژه مدیریت به جستجوی محصولات
document.addEventListener('DOMContentLoaded', pbBindAdminSearchEntry);
