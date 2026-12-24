// ==================================================
// اپلیکیشن پنل مدیریت پینک‌بری (تک‌صفحه‌ای)
// نکته امنیتی مهم: نمایش/عدم‌نمایش این رابط کاربری هیچ نقش
// امنیتی ندارد. تمام endpointهای backend در admin/api/ به‌طور
// مستقل احراز هویت و سطح دسترسی را بررسی می‌کنند.
// ==================================================

window.__pbAdminJsLoaded = true;

let currentAdmin = null;
let adminCategories = [];
let adminUiBound = false;
let dashboardTimer = null;
let dashboardRequestActive = false;
let adminImageState = { existing: [], pending: [], primaryKey: null, productId: null };

async function initAdminApp() {
  const embeddedRoot = document.getElementById('pb-admin-embedded');
  if (embeddedRoot && window.__pbAdminGateOpen !== true) {
    embeddedRoot.style.display = 'none';
    return;
  }
  if (embeddedRoot) embeddedRoot.style.display = 'block';

  // Bind UI events BEFORE any network request. A slow/broken me.php request
  // must never make admin buttons (including "افزودن مدیر جدید") dead.
  if (!adminUiBound) {
    adminUiBound = true;
    document.getElementById('admin-login-form')?.addEventListener('submit', handleLogin);
    document.getElementById('admin-logout-link')?.addEventListener('click', handleLogout);
    document.getElementById('admin-menu-toggle')?.addEventListener('click', () => {
      document.getElementById('admin-sidebar')?.classList.toggle('open');
    });
    document.querySelectorAll('#admin-nav a[data-view]').forEach((link) => {
      link.addEventListener('click', (event) => {
        event.preventDefault();
        switchView(link.dataset.view);
      });
    });
    document.getElementById('add-product-btn')?.addEventListener('click', () => openProductModal());
    document.getElementById('product-search')?.addEventListener('input', debounce(loadProducts, 350));
    document.getElementById('add-admin-btn')?.addEventListener('click', () => openAdminModal());
    document.getElementById('add-category-btn')?.addEventListener('click', () => openCategoryModal());
    document.getElementById('save-settings-btn')?.addEventListener('click', saveSettings);
    document.querySelectorAll('#ticket-filter-row button').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('#ticket-filter-row button').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        loadTickets(btn.dataset.status);
      });
    });
    document.getElementById('modal-backdrop')?.addEventListener('click', (e) => {
      if (e.target.id === 'modal-backdrop') closeModal();
    });
  }

  try {
    const me = await adminApi.get('me.php');
    if (me.success && me.data && me.data.logged_in) {
      currentAdmin = me.data;
      showApp();
    } else {
      showLogin();
    }
  } catch (error) {
    currentAdmin = null;
    showLogin();
  }
}
document.addEventListener('DOMContentLoaded', initAdminApp);
window.pbInitEmbeddedAdmin = initAdminApp;

function debounce(fn, ms) {
  let t;
  return (...a) => {
    clearTimeout(t);
    t = setTimeout(() => fn(...a), ms);
  };
}

function escapeHtml(str) {
  const d = document.createElement('div');
  d.textContent = str ?? '';
  return d.innerHTML;
}

function adminAssetUrl(path) {
  if (!path) return `${window.__pbRoot || ''}assets/images/placeholder-product.svg`;
  if (/^(?:https?:)?\/\//i.test(path) || /^(?:data:|blob:)/i.test(path) || String(path).startsWith('/')) return path;
  return `${window.__pbRoot || ''}${String(path).replace(/^\.\//, '')}`;
}

function formatPrice(n) {
  return Number(n).toLocaleString('fa-IR') + ' تومان';
}

function formatDate(iso) {
  try {
    return new Date(String(iso).replace(' ', 'T')).toLocaleDateString('fa-IR');
  } catch (e) {
    return iso;
  }
}

// نام‌گذاری جداگانه برای جلوگیری از تداخل با ثابت هم‌نام در js/api.js
const ADMIN_STATUS_LABELS = {
  pending_payment: 'در انتظار پرداخت',
  paid: 'پرداخت‌شده',
  preparing: 'در حال آماده‌سازی',
  shipped: 'ارسال‌شده',
  delivered: 'تحویل‌شده',
  failed: 'ناموفق',
  canceled: 'لغو‌شده',
  open: 'باز',
  pending: 'در حال انتظار',
  answered: 'پاسخ داده‌شده',
  closed: 'بسته‌شده'
};

function adminStatusLabel(s) {
  return ADMIN_STATUS_LABELS[s] || s;
}

function showLogin() {
  document.getElementById('login-view').style.display = 'flex';
  document.getElementById('app-view').style.display = 'none';
}

async function showApp() {
  document.getElementById('login-view').style.display = 'none';
  document.getElementById('app-view').style.display = 'flex';

  if (currentAdmin.role !== 'owner') {
    document.getElementById('nav-admins-link').style.display = 'none';
  }

  await Promise.all([loadDashboard(), loadCategories()]);
  startDashboardPolling();
}

async function handleLogin(e) {
  e.preventDefault();

  const msg = document.getElementById('login-msg');
  msg.className = 'form-msg';

  const res = await adminApi.post('login.php', {
    mobile: document.getElementById('al-mobile').value.trim(),
    email: document.getElementById('al-email').value.trim(),
    password: document.getElementById('al-password').value,
  });

  if (res.success) {
    // بعد از دریافت پاسخ موفق، کوکی نشست را هم از خود سرور تأیید می‌کنیم؛
    // این مرحله خطاهای مسیر/کوکی را شفاف می‌کند و جلوی نمایش پنل بدون نشست واقعی را می‌گیرد.
    const me = await adminApi.get('me.php');
    if (!me.success || !me.data || !me.data.logged_in) {
      msg.textContent = 'ورود انجام شد اما نشست مدیریتی در مرورگر ثبت نشد. مسیر پنل/کوکی را بررسی کنید.';
      msg.className = 'form-msg error';
      return;
    }
    currentAdmin = me.data;
    await showApp();
  } else {
    msg.textContent = res.message || 'ورود ناموفق بود.';
    msg.className = 'form-msg error';
  }
}

async function handleLogout(e) {
  e.preventDefault();

  await adminApi.post('logout.php', {});
  stopDashboardPolling();
  currentAdmin = null;
  showLogin();
}

const VIEW_TITLES = {
  dashboard: 'داشبورد',
  products: 'محصولات',
  orders: 'سفارش‌ها',
  tickets: 'تیکت‌های پشتیبانی',
  admins: 'مدیریت ادمین‌ها',
  categories: 'مدیریت دسته‌بندی‌ها',
  settings: 'تنظیمات فروشگاه',
  security: 'امنیت ورود'
};

function switchView(view) {
  const targetView = document.getElementById('view-' + view);
  if (!targetView || !VIEW_TITLES[view]) return;

  document.querySelectorAll('.admin-view').forEach((v) => v.classList.remove('active'));
  targetView.classList.add('active');

  document.querySelectorAll('#admin-nav a[data-view]').forEach((a) => {
    a.classList.toggle('active', a.dataset.view === view);
  });

  document.getElementById('view-title').textContent = VIEW_TITLES[view];
  document.getElementById('admin-sidebar').classList.remove('open');

  if (view === 'dashboard') startDashboardPolling();
  else stopDashboardPolling();
  if (view === 'products') loadProducts();
  if (view === 'categories') loadCategories();
  if (view === 'orders') loadOrders();
  if (view === 'tickets') loadTickets('all');
  if (view === 'admins') loadAdmins();
  if (view === 'settings') loadSettings();
  if (view === 'security') loadSecurity();
}

// ---------------- داشبورد ----------------
async function loadDashboard() {
  if (dashboardRequestActive) return;
  dashboardRequestActive = true;
  try {
    const res = await adminApi.get('dashboard_stats.php');
    const grid = document.getElementById('stat-grid');
    if (!res.success) {
      grid.innerHTML = '<p>خطا در دریافت آمار.</p>';
      return;
    }
    const s = res.data || {};
    const cards = [
      ['بازدید امروز', Number(s.visits_today || 0).toLocaleString('fa-IR'), ''],
      ['بازدید این هفته', Number(s.visits_week || 0).toLocaleString('fa-IR'), ''],
      ['بازدید این ماه', Number(s.visits_month || 0).toLocaleString('fa-IR'), ''],
      ['بازدید کل سایت', Number(s.visits_total || 0).toLocaleString('fa-IR'), 'visits-total'],
      ['کاربران ثبت‌نام‌شده', Number(s.users_total || 0).toLocaleString('fa-IR'), ''],
      ['کاربران آنلاین', Number(s.visitors_online || 0).toLocaleString('fa-IR'), ''],
      ['کل سفارش‌ها', Number(s.orders_total || 0).toLocaleString('fa-IR'), 'orders-total'],
      ['فروش کل', Number(s.total_revenue || 0).toLocaleString('fa-IR') + ' تومان', ''],
    ];
    grid.innerHTML = cards.map(([lbl, num, action]) => `
      <div class="stat-card ${action ? 'is-clickable' : ''}" ${action ? `tabindex="0" role="button" data-stat-action="${action}"` : ''}><div class="num">${escapeHtml(num)}</div><div class="lbl">${escapeHtml(lbl)}</div></div>
    `).join('');
    grid.querySelector('[data-stat-action="orders-total"]')?.addEventListener('click', () => {
      showModal(`<h2 style="margin-top:0;">جزئیات سفارش‌ها</h2><div class="stat-grid" style="margin:0"><div class="stat-card"><div class="num">${Number(s.orders_today||0).toLocaleString('fa-IR')}</div><div class="lbl">امروز</div></div><div class="stat-card"><div class="num">${Number(s.orders_week||0).toLocaleString('fa-IR')}</div><div class="lbl">این هفته</div></div><div class="stat-card"><div class="num">${Number(s.orders_month||0).toLocaleString('fa-IR')}</div><div class="lbl">این ماه</div></div><div class="stat-card"><div class="num">${Number(s.orders_total||0).toLocaleString('fa-IR')}</div><div class="lbl">کل سفارش‌ها</div></div></div>`);
    });
    grid.querySelector('[data-stat-action="orders-total"]')?.addEventListener('keydown', (e) => { if(e.key==='Enter'||e.key===' '){e.preventDefault(); e.currentTarget.click();} });
    grid.querySelector('[data-stat-action="visits-total"]')?.addEventListener('click', () => {
      showModal(`<h2 style="margin-top:0;">بازدیدهای واقعی</h2><p style="color:var(--ink-500);line-height:1.9;margin-bottom:0;">این عدد بر اساس بازدیدکننده‌های یکتای واقعی ثبت می‌شود؛ باز کردن چند صفحه توسط یک نفر، چند بازدید حساب نمی‌شود.</p>`);
    });
    grid.querySelector('[data-stat-action="visits-total"]')?.addEventListener('keydown', (e) => { if(e.key==='Enter'||e.key===' '){e.preventDefault(); e.currentTarget.click();} });
    const updated = document.getElementById('dashboard-updated-at');
    if (updated) updated.textContent = 'آخرین به‌روزرسانی: ' + formatDateTime(new Date().toISOString());
  } finally {
    dashboardRequestActive = false;
  }
}

function formatDateTime(value) {
  try {
    return new Date(String(value).replace(' ', 'T')).toLocaleString('fa-IR', {
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', second: '2-digit'
    });
  } catch (e) {
    return String(value || '');
  }
}

function startDashboardPolling() {
  stopDashboardPolling();
  loadDashboard();
  dashboardTimer = window.setInterval(() => {
    if (document.visibilityState !== 'hidden' && document.getElementById('view-dashboard')?.classList.contains('active')) {
      loadDashboard();
    }
  }, 10000);
}

function stopDashboardPolling() {
  if (dashboardTimer) window.clearInterval(dashboardTimer);
  dashboardTimer = null;
}

// ---------------- دسته‌بندی‌ها ----------------
async function loadCategories() {
  const res = await adminApi.get('categories.php');
  const el = document.getElementById('categories-table');
  if (!res.success) {
    if (el) el.innerHTML = `<p style="color:var(--ink-500)">${escapeHtml(res.message || 'خطا در دریافت دسته‌بندی‌ها.')}</p>`;
    return;
  }
  adminCategories = Array.isArray(res.data) ? res.data : [];
  if (!el) return;
  if (!adminCategories.length) {
    el.innerHTML = '<p style="color:var(--ink-500)">هنوز دسته‌بندی‌ای ساخته نشده است.</p>';
    return;
  }
  el.innerHTML = `<table class="data-table"><thead><tr><th>نام</th><th>تصویر</th><th></th></tr></thead><tbody>${adminCategories.map(c => `
    <tr><td>${escapeHtml(c.name)}</td><td>${c.image_path ? '<span>ثبت شده</span>' : '—'}</td>
    <td><button class="btn btn-sm btn-outline" onclick="openCategoryModal(${JSON.stringify(c).replace(/"/g,'&quot;')})">ویرایش</button> <button class="btn btn-sm btn-danger" onclick="deleteCategory(${Number(c.id)})">حذف</button></td></tr>`).join('')}</tbody></table>`;
}

function openCategoryModal(c) {
  c = c || {};
  showModal(`
    <h2 style="margin-top:0;">${c.id ? 'ویرایش دسته‌بندی' : 'افزودن دسته‌بندی'}</h2>
    <div class="form-msg" id="cm-msg"></div>
    <div class="field"><label>نام دسته‌بندی</label><input id="cm-name" maxlength="150" value="${escapeHtml(c.name || '')}"></div>
    <div class="field"><label>لینک تصویر (اختیاری)</label><input id="cm-image" placeholder="assets/images/categories/rings.jpg" maxlength="255" value="${escapeHtml(c.image_path || '')}"></div>
    <button class="btn btn-primary btn-block" onclick="createCategory(${Number(c.id || 0)})">ذخیره</button>
  `);
}

async function createCategory(id = 0) {
  const msg = document.getElementById('cm-msg');
  const res = await adminApi.post('categories.php', {
    id,
    name: document.getElementById('cm-name').value.trim(),
    image_path: document.getElementById('cm-image').value.trim()
  });
  if (res.success) { closeModal(); await loadCategories(); }
  else { msg.textContent = res.message || 'ایجاد دسته‌بندی ناموفق بود.'; msg.className = 'form-msg error'; }
}

async function deleteCategory(id) {
  if (!confirm('این دسته‌بندی حذف شود؟ محصولات آن حذف نمی‌شوند.')) return;
  const res = await adminApi.del('categories.php', { id });
  if (!res.success) alert(res.message || 'حذف دسته‌بندی ناموفق بود.');
  await loadCategories();
}

// ---------------- تنظیمات فروشگاه ----------------
async function loadSettings() {
  const res = await adminApi.get('settings.php');
  if (!res.success) return;
  const s = res.data || {};
  const map = {store_name:'set-store-name', phone:'set-phone', mobile:'set-mobile', email:'set-email', address:'set-address', about_text:'set-about', instagram:'set-instagram', telegram:'set-telegram', footer_text:'set-footer'};
  Object.keys(map).forEach(k => { const el=document.getElementById(map[k]); if(el) el.value=s[k]||''; });
}
async function saveSettings() {
  const msg=document.getElementById('settings-msg');
  const body={
    store_name:document.getElementById('set-store-name').value.trim(), phone:document.getElementById('set-phone').value.trim(),
    mobile:document.getElementById('set-mobile').value.trim(), email:document.getElementById('set-email').value.trim(),
    address:document.getElementById('set-address').value.trim(), about_text:document.getElementById('set-about').value.trim(),
    instagram:document.getElementById('set-instagram').value.trim(), telegram:document.getElementById('set-telegram').value.trim(),
    footer_text:document.getElementById('set-footer').value.trim()
  };
  const res=await adminApi.post('settings.php',body);
  msg.textContent=res.message|| (res.success?'ذخیره شد.':'ذخیره تنظیمات ناموفق بود.'); msg.className='form-msg '+(res.success?'success':'error');
}


// ---------------- محصولات ----------------
async function loadProducts() {
  const q = document.getElementById('product-search').value.trim();
  const res = await adminApi.get('products.php?q=' + encodeURIComponent(q));
  const el = document.getElementById('products-table');

  if (!res.success || res.data.length === 0) {
    el.innerHTML = '<p style="color:var(--ink-500)">محصولی یافت نشد.</p>';
    return;
  }

  el.innerHTML = `
    <table class="data-table">
      <thead>
        <tr>
          <th>شناسه محصول</th>
          <th>نام</th>
          <th>قیمت</th>
          <th>تخفیف</th>
          <th>موجودی</th>
          <th>وضعیت</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        ${res.data.map((p) => `
          <tr>
            <td>${escapeHtml(p.id)}</td>
            <td>${escapeHtml(p.name)}</td>
            <td>${formatPrice(p.price)}</td>
            <td>${escapeHtml(p.discount_percent)}%</td>
            <td>${escapeHtml(p.stock)}</td>
            <td>${p.is_active == 1 ? 'فعال' : 'غیرفعال'}</td>
            <td>
              <button
                class="btn btn-sm btn-outline product-edit-btn"
                data-product-id="${escapeHtml(p.id)}"
              >ویرایش</button>
              <button
                class="btn btn-sm btn-danger product-delete-btn"
                data-product-id="${escapeHtml(p.id)}"
              >حذف</button>
            </td>
          </tr>
        `).join('')}
      </tbody>
    </table>
  `;

  el.querySelectorAll('.product-edit-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = Number(btn.dataset.productId);
      const product = res.data.find((p) => Number(p.id) === id);
      if (product) openProductModal(product);
    });
  });

  el.querySelectorAll('.product-delete-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      deleteProduct(Number(btn.dataset.productId));
    });
  });
}

function openProductModal(p) {
  p = p || {};
  adminImageState = {
    existing: Array.isArray(p.images) ? p.images.map((image) => ({
      id: Number(image.id),
      path: image.image_path || image.path,
      is_primary: Number(image.is_primary) === 1 || image.is_primary === true
    })) : [],
    pending: [],
    primaryKey: null,
    productId: Number(p.id || 0)
  };

  showModal(`
    <h2 style="margin-top:0;">${p.id ? 'ویرایش محصول' : 'افزودن محصول'}</h2>
    <div class="form-msg" id="pm-msg"></div>

    <div class="field">
      <label>نام محصول</label>
      <input id="pm-name" value="${p.name ? escapeHtml(p.name) : ''}">
    </div>

    <div class="field">
      <label>توضیحات</label>
      <textarea id="pm-desc" rows="3">${p.description ? escapeHtml(p.description) : ''}</textarea>
    </div>

    <div class="field">
      <label>قیمت (تومان)</label>
      <input id="pm-price" type="number" value="${p.price || ''}">
    </div>

    <div class="field">
      <label>درصد تخفیف (۰ تا ۱۰۰)</label>
      <input id="pm-discount" type="number" value="${p.discount_percent || 0}">
    </div>

    <div class="field">
      <label>موجودی</label>
      <input id="pm-stock" type="number" value="${p.stock || 0}">
    </div>

    <div class="field">
      <label>دسته‌بندی</label>
      <select id="pm-category">
        <option value="">بدون دسته‌بندی</option>
        ${adminCategories.map(c => `<option value="${Number(c.id)}" ${Number(p.category_id) === Number(c.id) ? 'selected' : ''}>${escapeHtml(c.name)}</option>`).join('')}
      </select>
    </div>

    <div class="field">
      <label>تصاویر محصول</label>
      <div class="product-image-manager" id="pm-image-manager"></div>
    </div>

    <div class="field">
      <label>فعال باشد؟</label>
      <select id="pm-active">
        <option value="1" ${p.is_active != 0 ? 'selected' : ''}>فعال</option>
        <option value="0" ${p.is_active == 0 ? 'selected' : ''}>غیرفعال</option>
      </select>
    </div>

    <div class="pb-upload-progress" id="pm-upload-progress" hidden><div class="pb-upload-progress-head"><span id="pm-upload-label">در حال آپلود تصاویر...</span><strong id="pm-upload-percent">0٪</strong></div><div class="pb-upload-progress-bar"><div class="pb-upload-progress-fill" id="pm-upload-fill"></div></div></div>
    <button class="btn btn-primary btn-block" id="pm-save-btn">ذخیره</button>
  `);

  renderAdminImageManager();
  document.getElementById('pm-save-btn').addEventListener('click', () => {
    saveProduct(p.id || null);
  });
}

function renderAdminImageManager() {
  const root = document.getElementById('pm-image-manager');
  if (!root) return;
  const existing = adminImageState.existing;
  const pending = adminImageState.pending;
  if (!adminImageState.primaryKey && !existing.some((image) => image.is_primary) && pending[0]) {
    adminImageState.primaryKey = pending[0].key;
  }
  root.innerHTML = `
    <div class="image-upload-card" id="pm-dropzone">
      <div class="image-upload-copy"><strong>تصاویر محصول</strong><span>چند تصویر را انتخاب کنید؛ اولین تصویر در محصول جدید اصلی می‌شود.</span></div>
      <label class="btn btn-outline btn-sm image-select-label" for="pm-images">انتخاب تصاویر</label>
      <input id="pm-images" type="file" accept="image/jpeg,image/png,image/webp" multiple hidden>
    </div>
    <div class="admin-image-grid">
      ${existing.map((image) => `
        <article class="admin-image-card ${image.is_primary ? 'is-primary' : ''}">
          <img src="${escapeHtml(adminAssetUrl(image.path))}" alt="تصویر محصول" loading="lazy" onerror="this.src='${escapeHtml(adminAssetUrl('assets/images/placeholder-product.svg'))}'">
          <span class="image-primary-label">${image.is_primary ? 'تصویر اصلی' : 'تصویر گالری'}</span>
          <div class="image-card-actions">
            ${image.is_primary ? '' : `<button type="button" class="btn btn-sm btn-outline" data-image-action="set-primary" data-image-id="${image.id}">اصلی</button>`}
            <button type="button" class="btn btn-sm btn-danger" data-image-action="delete" data-image-id="${image.id}">حذف</button>
          </div>
        </article>
      `).join('')}
      ${pending.map((image) => `
        <article class="admin-image-card pending-image ${image.key === adminImageState.primaryKey ? 'is-primary' : ''}">
          <img src="${escapeHtml(image.preview)}" alt="${escapeHtml(image.file.name)}">
          <span class="image-primary-label">${image.key === adminImageState.primaryKey ? 'تصویر اصلی جدید' : 'تصویر جدید'}</span>
          <div class="image-card-actions">
            ${image.key === adminImageState.primaryKey ? '' : `<button type="button" class="btn btn-sm btn-outline" data-image-action="set-pending-primary" data-image-key="${escapeHtml(image.key)}">اصلی</button>`}
            <button type="button" class="btn btn-sm btn-danger" data-image-action="delete-pending" data-image-key="${escapeHtml(image.key)}">حذف</button>
          </div>
        </article>
      `).join('')}
    </div>
    ${existing.length || pending.length ? '' : '<p class="image-manager-empty">هنوز تصویری اضافه نشده است.</p>'}
  `;
  root.querySelector('#pm-images')?.addEventListener('change', (event) => {
    Array.from(event.target.files || []).forEach((file) => {
      const key = `new-${Date.now()}-${Math.random().toString(16).slice(2)}`;
      adminImageState.pending.push({ key, file, preview: URL.createObjectURL(file) });
    });
    if (!adminImageState.primaryKey && adminImageState.pending[0]) adminImageState.primaryKey = adminImageState.pending[0].key;
    renderAdminImageManager();
  });
  root.querySelectorAll('[data-image-action="set-primary"]').forEach((button) => {
    button.addEventListener('click', () => updateExistingPrimary(Number(button.dataset.imageId)));
  });
  root.querySelectorAll('[data-image-action="delete"]').forEach((button) => {
    button.addEventListener('click', () => deleteExistingImage(Number(button.dataset.imageId)));
  });
  root.querySelectorAll('[data-image-action="set-pending-primary"]').forEach((button) => {
    button.addEventListener('click', () => {
      adminImageState.primaryKey = button.dataset.imageKey;
      renderAdminImageManager();
    });
  });
  root.querySelectorAll('[data-image-action="delete-pending"]').forEach((button) => {
    button.addEventListener('click', () => {
      const removed = adminImageState.pending.find((image) => image.key === button.dataset.imageKey);
      if (removed) URL.revokeObjectURL(removed.preview);
      adminImageState.pending = adminImageState.pending.filter((image) => image.key !== button.dataset.imageKey);
      if (adminImageState.primaryKey === button.dataset.imageKey) {
        adminImageState.primaryKey = adminImageState.pending[0]?.key || null;
      }
      renderAdminImageManager();
    });
  });
}

async function updateExistingPrimary(imageId) {
  if (!adminImageState.productId) return;
  const form = new FormData();
  form.append('product_id', String(adminImageState.productId));
  form.append('action', 'set_primary');
  form.append('image_id', String(imageId));
  const res = await adminApi.upload('product_image_upload.php', form);
  if (!res.success) { alert(res.message || 'تغییر تصویر اصلی ناموفق بود.'); return; }
  adminImageState.existing.forEach((image) => { image.is_primary = image.id === imageId; });
  renderAdminImageManager();
}

async function deleteExistingImage(imageId) {
  if (!adminImageState.productId || !confirm('این تصویر حذف شود؟')) return;
  const form = new FormData();
  form.append('product_id', String(adminImageState.productId));
  form.append('action', 'delete');
  form.append('image_id', String(imageId));
  const res = await adminApi.upload('product_image_upload.php', form);
  if (!res.success) { alert(res.message || 'حذف تصویر ناموفق بود.'); return; }
  adminImageState.existing = adminImageState.existing.filter((image) => image.id !== imageId);
  if (!adminImageState.existing.some((image) => image.is_primary) && adminImageState.existing[0]) {
    adminImageState.existing[0].is_primary = true;
  }
  renderAdminImageManager();
}

async function saveProduct(id) {
  const msg = document.getElementById('pm-msg');
  const saveBtn = document.getElementById('pm-save-btn');
  const progress = document.getElementById('pm-upload-progress');
  const progressFill = document.getElementById('pm-upload-fill');
  const progressPercent = document.getElementById('pm-upload-percent');
  const progressLabel = document.getElementById('pm-upload-label');

  const res = await adminApi.post('products.php', {
    id: id,
    name: document.getElementById('pm-name').value.trim(),
    description: document.getElementById('pm-desc').value.trim(),
    price: document.getElementById('pm-price').value,
    discount_percent: document.getElementById('pm-discount').value,
    stock: document.getElementById('pm-stock').value,
    category_id: document.getElementById('pm-category').value || null,
    is_active: document.getElementById('pm-active').value,
  });

  if (!res.success) {
    msg.textContent = res.message || 'ذخیره محصول ناموفق بود.';
    msg.className = 'form-msg error';
    return;
  }

  const productId = Number(res.data?.id || id);
  const files = adminImageState.pending.slice();
  if (files.length > 0 && productId > 0) {
    const newPrimary = adminImageState.primaryKey;
    const hasSavedImages = adminImageState.existing.length > 0;
    const ordered = newPrimary
      ? [...files.filter((image) => image.key === newPrimary), ...files.filter((image) => image.key !== newPrimary)]
      : files;
    const totalBytes = ordered.reduce((sum, item) => sum + Number(item.file.size || 0), 0) || 1;
    let completedBytes = 0;
    progress.hidden = false;
    if (saveBtn) saveBtn.disabled = true;

    for (let i = 0; i < ordered.length; i++) {
      const item = ordered[i];
      progressLabel.textContent = `در حال آپلود تصویر ${i + 1} از ${ordered.length}`;
      const fd = new FormData();
      fd.append('product_id', String(productId));
      fd.append('is_primary', newPrimary === item.key && (!hasSavedImages || newPrimary === item.key) ? '1' : '0');
      fd.append('image', item.file);
      const uploadRes = await adminApi.upload('product_image_upload.php', fd, (loaded, total) => {
        const percent = Math.min(100, Math.round(((completedBytes + loaded) / totalBytes) * 100));
        if (progressFill) progressFill.style.width = `${percent}%`;
        if (progressPercent) progressPercent.textContent = `${percent}٪`;
      });
      if (!uploadRes.success) {
        if (saveBtn) saveBtn.disabled = false;
        progressLabel.textContent = 'آپلود کامل نشد';
        msg.textContent = uploadRes.message || 'محصول ذخیره شد اما یکی از تصاویر آپلود نشد.';
        msg.className = 'form-msg error';
        loadProducts();
        return;
      }
      completedBytes += Number(item.file.size || 0);
    }
    if (progressFill) progressFill.style.width = '100%';
    if (progressPercent) progressPercent.textContent = '۱۰۰٪';
    progressLabel.textContent = 'آپلود تصاویر کامل شد';
  }

  closeModal();
  loadProducts();
}

async function deleteProduct(id) {
  if (!confirm('محصول حذف شود؟ سفارش‌های قبلی حذف نخواهند شد.')) return;

  await adminApi.del('products.php', { id });
  loadProducts();
}

// ---------------- سفارش‌ها ----------------
async function loadOrders() {
  const res = await adminApi.get('orders.php');
  const el = document.getElementById('orders-table');
  if (!res.success || !res.data || res.data.length === 0) {
    el.innerHTML = '<p style="color:var(--ink-500)">سفارشی ثبت نشده است.</p>';
    return;
  }
  const groups = [
    ['paid', 'پرداخت‌شده — سفارش‌های جدید'],
    ['preparing', 'در حال بررسی / آماده‌سازی'],
    ['shipped', 'ارسال‌شده'],
    ['delivered', 'تحویل‌شده']
  ];
  const rows = (orders) => `<table class="data-table"><thead><tr><th># سفارش</th><th>مشتری</th><th>مبلغ</th><th>وضعیت</th><th>کد رهگیری</th><th></th></tr></thead><tbody>${orders.map(o => `<tr><td>${escapeHtml(o.id)}</td><td>${escapeHtml(o.ship_first_name || '')} ${escapeHtml(o.ship_last_name || '')}<br><small>${escapeHtml(o.ship_mobile || o.customer_mobile || '')}</small></td><td>${formatPrice(o.total_amount)}</td><td><span class="status-chip status-${escapeHtml(o.status)}">${escapeHtml(adminStatusLabel(o.status))}</span></td><td>${o.tracking_code ? escapeHtml(o.tracking_code) : '—'}</td><td><button class="btn btn-sm btn-outline" onclick="openOrderModal(${Number(o.id)})">مشاهده سبد / مدیریت</button></td></tr>`).join('')}</tbody></table>`;
  el.innerHTML = groups.map(([status, title]) => {
    const list = res.data.filter(o => o.status === status);
    return list.length ? `<section class="orders-status-group" style="margin-bottom:24px"><h3>${title} <small>(${list.length.toLocaleString('fa-IR')})</small></h3>${rows(list)}</section>` : '';
  }).join('') || '<p style="color:var(--ink-500)">سفارشی ثبت نشده است.</p>';
}

async function openOrderModal(id) {
  const res = await adminApi.get('orders.php?id=' + encodeURIComponent(id));
  if (!res.success) return;

  const o = res.data;

  showModal(`
    <h2 style="margin-top:0;">سفارش #${escapeHtml(o.id)}</h2>
    <div class="form-msg" id="om-msg"></div>

    <div class="order-customer-details" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin:12px 0 20px;padding:14px;background:var(--surface-2,var(--surface));border:1px solid var(--line);border-radius:12px">
      <div><strong>نام:</strong> ${escapeHtml(o.ship_first_name || '—')}</div>
      <div><strong>نام خانوادگی:</strong> ${escapeHtml(o.ship_last_name || '—')}</div>
      <div><strong>شماره تماس:</strong> ${escapeHtml(o.ship_mobile || o.customer_mobile || '—')}</div>
      <div><strong>کد پستی:</strong> ${escapeHtml(o.ship_postal_code || '—')}</div>
      <div><strong>استان:</strong> ${escapeHtml(o.ship_province || '—')}</div>
      <div><strong>شهر:</strong> ${escapeHtml(o.ship_city || '—')}</div>
      <div style="grid-column:1/-1"><strong>آدرس دقیق:</strong> ${escapeHtml(o.ship_address_detail || '—')}</div>
      ${o.ship_lat && o.ship_lng ? `<div style="grid-column:1/-1"><a href="https://www.google.com/maps?q=${encodeURIComponent(o.ship_lat + ',' + o.ship_lng)}" target="_blank" rel="noopener">مشاهده موقعیت روی نقشه</a></div>` : ''}
    </div>

    <div class="field">
      <label>محصولات سفارش</label>
      <div class="order-products-list">
        ${(o.items || []).map((item) => `
          <div style="display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--line);">
            ${item.product_image ? `<img src="${escapeHtml((window.__pbRoot || '') + item.product_image)}" alt="${escapeHtml(item.product_name)}" style="width:64px;height:64px;object-fit:cover;border-radius:8px;flex:0 0 auto">` : ''}
            <div style="min-width:0;flex:1">
              ${item.product_id && item.product_slug
                ? `<a href="${escapeHtml((window.__pbRoot || '') + 'product.html?slug=' + encodeURIComponent(item.product_slug))}" target="_blank" rel="noopener">${escapeHtml(item.product_name)}</a>`
                : `<span>${escapeHtml(item.product_name)}</span>`}
              <div style="font-size:.9em;margin-top:4px">شناسه محصول: ${item.product_id ? escapeHtml(item.product_id) : 'حذف‌شده/نامشخص'} — تعداد: ${escapeHtml(item.quantity)} — قیمت واحد: ${formatPrice(item.unit_price)}</div>
            </div>
          </div>
        `).join('') || '<p>محصولی برای این سفارش ثبت نشده است.</p>'}
      </div>
    </div>

    <div class="field">
      <label>تغییر وضعیت سفارش</label>
      <select id="om-status">
        <option value="preparing" ${o.status === 'preparing' ? 'selected' : ''}>در حال آماده‌سازی</option>
        <option value="shipped" ${o.status === 'shipped' ? 'selected' : ''}>ارسال‌شده</option>
        <option value="delivered" ${o.status === 'delivered' ? 'selected' : ''}>تحویل‌شده</option>
      </select>
    </div>

    <button class="btn btn-outline" onclick="updateOrderStatus(${Number(o.id)})">
      به‌روزرسانی وضعیت
    </button>

    <hr style="margin:18px 0; border:none; border-top:1px solid var(--line);">

    <div class="field">
      <label>ثبت کد رهگیری مرسوله</label>
      <input id="om-tracking" value="${o.tracking_code ? escapeHtml(o.tracking_code) : ''}">
    </div>

    <button class="btn btn-outline" onclick="setTrackingCode(${Number(o.id)})">
      ثبت کد رهگیری
    </button>

    <hr style="margin:18px 0; border:none; border-top:1px solid var(--line);">

    <div class="field">
      <label>ارسال پیام به مشتری</label>
      <textarea id="om-message" rows="2"></textarea>
    </div>

    <button class="btn btn-outline" onclick="sendOrderMessage(${Number(o.id)})">
      ارسال پیام
    </button>
  `);
}

async function updateOrderStatus(id) {
  const status = document.getElementById('om-status').value;
  const res = await adminApi.post('orders.php', {
    id,
    action: 'update_status',
    status
  });

  handleModalResult(res, loadOrders);
}

async function setTrackingCode(id) {
  const tracking_code = document.getElementById('om-tracking').value.trim();

  const res = await adminApi.post('orders.php', {
    id,
    action: 'set_tracking_code',
    tracking_code
  });

  handleModalResult(res, loadOrders);
}

async function sendOrderMessage(id) {
  const message = document.getElementById('om-message').value.trim();

  const res = await adminApi.post('orders.php', {
    id,
    action: 'send_message',
    message
  });

  handleModalResult(res, loadOrders);
}

function handleModalResult(res, refreshFn) {
  const msg =
    document.getElementById('om-msg') ||
    document.getElementById('tm-msg');

  if (res.success) {
    closeModal();
    refreshFn();
  } else if (msg) {
    msg.textContent = res.message || 'عملیات ناموفق بود.';
    msg.className = 'form-msg error';
  }
}

// ---------------- تیکت‌ها ----------------
async function loadTickets(status) {
  const res = await adminApi.get('tickets.php?status=' + encodeURIComponent(status));
  const el = document.getElementById('tickets-table');

  if (!res.success || res.data.length === 0) {
    el.innerHTML = '<p style="color:var(--ink-500)">تیکتی یافت نشد.</p>';
    return;
  }

  el.innerHTML = `
    <table class="data-table">
      <thead>
        <tr>
          <th>موضوع</th>
          <th>مشتری</th>
          <th>تاریخ</th>
          <th>وضعیت</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        ${res.data.map((t) => `
          <tr>
            <td>${escapeHtml(t.title)}</td>
            <td>
              ${escapeHtml(t.first_name)}
              ${escapeHtml(t.last_name || '')}
              — ${escapeHtml(t.mobile)}
            </td>
            <td>${escapeHtml(formatDate(t.created_at))}</td>
            <td>
              <span class="status-chip status-${escapeHtml(t.status)}">
                ${escapeHtml(adminStatusLabel(t.status))}
              </span>
            </td>
            <td>
              <button class="btn btn-sm btn-outline" onclick="openTicketModal(${Number(t.id)})">
                مشاهده
              </button>
            </td>
          </tr>
        `).join('')}
      </tbody>
    </table>
  `;
}

async function openTicketModal(id) {
  const res = await adminApi.get('tickets.php?id=' + encodeURIComponent(id));
  if (!res.success) return;
  const t = res.data;
  const replies = Array.isArray(t.replies) ? t.replies : [];
  const all = [{sender_type:'customer',message:t.message,created_at:t.created_at}, ...replies];
  const timeOf = (v) => { try { return new Date(String(v).replace(' ','T')).toLocaleTimeString('fa-IR',{hour:'2-digit',minute:'2-digit'}); } catch(e){return '';} };
  showModal(`
    <div class="admin-ticket-chat">
      <div class="admin-ticket-chat-head">
        <div><h2 style="margin:0">${escapeHtml(t.title)}</h2><small>${escapeHtml(t.first_name||'')} ${escapeHtml(t.last_name||'')} — ${escapeHtml(t.mobile||'')}</small></div>
        <span class="status-chip status-${escapeHtml(t.status)}">${escapeHtml(adminStatusLabel(t.status))}</span>
      </div>
      <div class="admin-ticket-chat-body">
        ${all.map(r => `<div class="admin-chat-bubble ${r.sender_type==='admin'?'admin':'customer'}"><div>${escapeHtml(r.message)}</div><small>${r.sender_type==='admin'?'پشتیبانی':'مشتری'} • ${escapeHtml(formatDate(r.created_at))} • ${timeOf(r.created_at)}</small></div>`).join('')}
      </div>
       ${t.status === 'closed'
         ? '<div class="form-msg error" style="display:block">این تیکت بسته شده است و امکان ارسال پیام یا بازگشایی آن وجود ندارد.</div>'
         : `<div class="field"><label>پاسخ پشتیبانی</label><textarea id="tm-reply" rows="3" placeholder="پیام خود را بنویسید..."></textarea></div>
       <button class="btn btn-primary" onclick="replyTicket(${Number(t.id)})">ارسال پاسخ</button>
       <div class="field" style="margin-top:14px"><label>وضعیت تیکت</label><select id="tm-status"><option value="open" ${t.status==='open'?'selected':''}>باز</option><option value="pending" ${t.status==='pending'?'selected':''}>در حال انتظار</option><option value="answered" ${t.status==='answered'?'selected':''}>پاسخ‌داده‌شده</option><option value="closed" ${t.status==='closed'?'selected':''}>بسته</option></select></div>
       <button class="btn btn-outline" onclick="updateTicketStatus(${Number(t.id)})">ذخیره وضعیت</button>`}
      <div class="form-msg" id="tm-msg"></div>
    </div>
  `);
}

async function replyTicket(id) {
  const message = document.getElementById('tm-reply').value.trim();
  if (!message) return;

  const res = await adminApi.post('tickets.php', {
    id,
    action: 'reply',
    message
  });

  handleModalResult(res, () => loadTickets('all'));
}

async function updateTicketStatus(id) {
  const status = document.getElementById('tm-status').value;

  const res = await adminApi.post('tickets.php', {
    id,
    action: 'update_status',
    status
  });

  handleModalResult(res, () => loadTickets('all'));
}

// ---------------- مدیران (فقط مالک) ----------------
async function loadAdmins() {
  if (currentAdmin?.role !== 'owner') return;
  const res = await adminApi.get('admins.php');
  const el = document.getElementById('admins-table');
  if (!res.success) {
    el.innerHTML = `<p style="color:var(--ink-500)">${escapeHtml(res.message || 'خطا در دریافت مدیران.')}</p>`;
    return;
  }
  window.__pbAdmins = Array.isArray(res.data) ? res.data : [];
  el.innerHTML = `
    <table class="data-table"><thead><tr><th>نقش</th><th>موبایل</th><th>ایمیل</th><th>وضعیت</th><th>آخرین فعالیت</th><th></th></tr></thead>
    <tbody>${res.data.map((a) => `
      <tr>
        <td>${a.role === 'owner' ? 'مالک' : 'مدیر'}</td>
        <td>${escapeHtml(a.mobile)}</td><td>${escapeHtml(a.email)}</td>
        <td>${a.is_active == 1 ? (a.is_online ? 'آنلاین' : 'فعال') : 'غیرفعال'}</td>
        <td>${a.last_seen_at ? escapeHtml(formatDate(a.last_seen_at)) : '—'}</td>
        <td>
          <button class="btn btn-sm btn-outline" onclick="openAdminEditModal(${Number(a.id)})">ویرایش</button>
          ${a.role !== 'owner' ? (a.is_active == 1 ? `<button class="btn btn-sm btn-danger" onclick="toggleAdmin(${Number(a.id)}, 'deactivate')">غیرفعال‌سازی</button>` : `<button class="btn btn-sm btn-outline" onclick="toggleAdmin(${Number(a.id)}, 'activate')">فعال‌سازی</button>`) : ''}
        </td>
      </tr>`).join('')}
    </tbody></table>`;
}

function openAdminModal() {
  showModal(`
    <h2 style="margin-top:0;">افزودن مدیر جدید</h2>
    <div class="form-msg" id="am-create-msg"></div>
    <form id="admin-create-form" novalidate>
      <div class="field">
        <label for="ac-mobile">شماره موبایل</label>
        <input id="ac-mobile" type="tel" inputmode="tel" autocomplete="tel" required>
      </div>
      <div class="field">
        <label for="ac-email">ایمیل</label>
        <input id="ac-email" type="email" autocomplete="email" required>
      </div>
      <div class="field">
        <label for="ac-password">رمز عبور</label>
        <input id="ac-password" type="password" autocomplete="new-password" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block" id="create-admin-submit">افزودن مدیر</button>
    </form>
  `);

  const form = document.getElementById('admin-create-form');
  if (!form) return;

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const msg = document.getElementById('am-create-msg');
    const submit = document.getElementById('create-admin-submit');
    const mobile = document.getElementById('ac-mobile')?.value.trim() || '';
    const email = document.getElementById('ac-email')?.value.trim() || '';
    const password = document.getElementById('ac-password')?.value || '';

    if (!mobile || !email || !password) {
      if (msg) {
        msg.textContent = 'لطفاً شماره موبایل، ایمیل و رمز عبور را کامل کنید.';
        msg.className = 'form-msg error';
      }
      return;
    }

    if (submit) setPbButtonLoading(submit, true);
    try {
      const res = await adminApi.post('admins.php', {
        action: 'create',
        mobile,
        email,
        password
      });

      if (res.success) {
        closeModal();
        await loadAdmins();
      } else if (msg) {
        msg.textContent = res.message || 'افزودن مدیر ناموفق بود.';
        msg.className = 'form-msg error';
      }
    } catch (error) {
      if (msg) {
        msg.textContent = 'افزودن مدیر انجام نشد. لطفاً دوباره تلاش کنید.';
        msg.className = 'form-msg error';
      }
    } finally {
      if (submit) setPbButtonLoading(submit, false);
    }
  });

  document.getElementById('ac-mobile')?.focus();
}

function openAdminEditModal(id) {
  const admin = (window.__pbAdmins || []).find(a => Number(a.id) === Number(id));
  if (!admin) return;
  showModal(`
    <h2 style="margin-top:0;">ویرایش ${admin.role === 'owner' ? 'مالک' : 'مدیر'}</h2>
    <div class="form-msg" id="am-edit-msg"></div>
    <div class="field"><label>شماره موبایل</label><input id="ae-mobile" autocomplete="tel" value="${escapeHtml(admin.mobile || '')}"></div>
    <div class="field"><label>ایمیل</label><input id="ae-email" type="email" autocomplete="email" value="${escapeHtml(admin.email || '')}"></div>
    <div class="field"><label>رمز عبور جدید (اختیاری)</label><input id="ae-password" type="password" autocomplete="new-password" placeholder="فقط اگر می‌خواهید تغییر کند"></div>
    <button class="btn btn-primary btn-block" onclick="updateAdminAccount(${Number(admin.id)})">ذخیره تغییرات</button>
  `);
}

async function updateAdminAccount(id) {
  const msg = document.getElementById('am-edit-msg');
  const res = await adminApi.post('admins.php', {
    action: 'update', id,
    mobile: document.getElementById('ae-mobile').value.trim(),
    email: document.getElementById('ae-email').value.trim(),
    password: document.getElementById('ae-password').value
  });
  if (res.success) {
    closeModal();
    if (res.data?.logged_out) {
      currentAdmin = null;
      showLogin();
      return;
    }
    await loadAdmins();
  } else {
    msg.textContent = res.message || 'ویرایش حساب ناموفق بود.';
    msg.className = 'form-msg error';
  }
}

async function toggleAdmin(id, action) {
  await adminApi.post('admins.php', { action, id });
  loadAdmins();
}

// ---------------- مودال عمومی ----------------
function showModal(html) {
  const box = document.getElementById('modal-box');
  box.innerHTML = `<button type="button" class="modal-close" id="admin-modal-close" aria-label="بستن پنجره" title="بستن"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>${html}`;
  document.getElementById('admin-modal-close')?.addEventListener('click', closeModal);
  document.getElementById('modal-backdrop').classList.add('open');
}

function closeModal() {
  document.getElementById('modal-backdrop').classList.remove('open');
}
async function loadSecurity(){const el=document.getElementById('security-table');if(!el)return;const res=await adminApi.get('security.php');if(!res.success){el.innerHTML='<p>'+escapeHtml(res.message||'خطا در دریافت اطلاعات امنیتی.')+'</p>';return;}const attempts=res.data.attempts||[],blocks=res.data.blocks||[];el.innerHTML=`<div style="overflow:auto"><table class="data-table"><thead><tr><th>زمان</th><th>موبایل</th><th>ایمیل</th><th>IP</th><th>نتیجه</th><th></th></tr></thead><tbody>${attempts.map(a=>`<tr><td>${escapeHtml(formatDate(a.created_at))}</td><td>${escapeHtml(a.mobile||'—')}</td><td>${escapeHtml(a.email||'—')}</td><td>${escapeHtml(a.ip_address||'—')}</td><td>${a.success==1?'<span class="status-chip status-paid">موفق</span>':'<span class="status-chip status-failed">ناموفق</span>'}</td><td>${a.success==1?'—':`<button class="btn btn-sm btn-danger" onclick='blockLoginAttempt(${JSON.stringify(a).replace(/'/g,"&apos;")})'>مسدود کردن</button>`}</td></tr>`).join('')}</tbody></table></div><h3 style="margin-top:28px">مسدودی‌های فعال</h3><div style="overflow:auto"><table class="data-table"><thead><tr><th>IP</th><th>ایمیل</th><th>موبایل</th><th>دلیل</th><th></th></tr></thead><tbody>${blocks.map(b=>`<tr><td>${escapeHtml(b.ip_address||'—')}</td><td>${escapeHtml(b.email||'—')}</td><td>${escapeHtml(b.mobile||'—')}</td><td>${escapeHtml(b.reason||'—')}</td><td><button class="btn btn-sm btn-outline" onclick="unblockAccess(${Number(b.id)})">رفع مسدودی</button></td></tr>`).join('')}</tbody></table></div>`;}
async function blockLoginAttempt(a){if(!confirm('این دسترسی مسدود شود؟'))return;const res=await adminApi.post('security.php',{action:'block',ip_address:a.ip_address,email:a.email,mobile:a.mobile,user_agent:a.user_agent,reason:'مسدودسازی توسط مدیر'});if(!res.success)alert(res.message||'خطا');else loadSecurity();}
async function unblockAccess(id){const res=await adminApi.post('security.php',{action:'unblock',id});if(!res.success)alert(res.message||'خطا');else loadSecurity();}
