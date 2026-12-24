// ==================================================
// لایه ارتباط با بک‌اند (fetch wrapper)
// آدرس پایه API؛ چون فرانت و بک روی یک دامنه هستند نیازی به CORS نیست.
// ==================================================

// ==================================================
// لایه ارتباط با بک‌اند
// مسیر API به‌صورت خودکار از محل نصب پروژه تشخیص داده می‌شود؛
// بنابراین پروژه هم در ریشه دامنه و هم داخل یک پوشه کار می‌کند.
// ==================================================
function detectProjectRoot() {
  const path = window.location.pathname || '/';
  const markerIndex = path.search(/\/(?:admin|account)(?:\/|$)/i);
  if (markerIndex >= 0) return path.slice(0, markerIndex + 1);
  const fileIndex = path.lastIndexOf('/');
  return path.slice(0, fileIndex + 1);
}

const PB_ROOT = detectProjectRoot();
const API_BASE = `${PB_ROOT}backend/api`;
const ADMIN_API_BASE = `${PB_ROOT}admin/api`;
window.__pbRoot = PB_ROOT;

function getApiBase(base) { return base.replace(/\/$/, ''); }

function setPbButtonLoading(button, loading) {
  if (!button || !button.matches('button')) return;
  if (loading) {
    if (button.dataset.pbLoading === '1') return;
    button.dataset.pbLoading = '1';
    button.dataset.pbWasDisabled = button.disabled ? '1' : '0';
    button.disabled = true;
    button.classList.add('is-loading');
  } else if (button.dataset.pbLoading === '1') {
    button.disabled = button.dataset.pbWasDisabled === '1';
    button.classList.remove('is-loading');
    delete button.dataset.pbLoading;
    delete button.dataset.pbWasDisabled;
  }
}

async function apiRequest(path, { method = 'GET', body = null, isForm = false } = {}) {
  const activeButton = document.activeElement?.closest?.('button');
  const shouldShowButtonLoading = !!activeButton && !!activeButton.closest('#pb-admin-embedded, .admin-shell');
  if (shouldShowButtonLoading) setPbButtonLoading(activeButton, true);
  const opts = { method, credentials: 'include' };
  if (body !== null) {
    if (isForm) opts.body = body;
    else {
      opts.headers = { 'Content-Type': 'application/json' };
      opts.body = JSON.stringify(body);
    }
  }
  try {
    const res = await fetch(path, opts);
    let data;
    try { data = await res.json(); }
    catch (e) { return { success: false, message: 'پاسخ نامعتبر از سرور دریافت شد.' }; }
    return data;
  } catch (e) {
    return { success: false, message: 'ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.' };
  } finally {
    if (shouldShowButtonLoading) setPbButtonLoading(activeButton, false);
  }
}

function apiUploadWithProgress(path, formData, onProgress) {
  const activeButton = document.activeElement?.closest?.('button');
  const shouldShowButtonLoading = !!activeButton && !!activeButton.closest('#pb-admin-embedded, .admin-shell');
  if (shouldShowButtonLoading) setPbButtonLoading(activeButton, true);
  return new Promise((resolve) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', path, true);
    xhr.withCredentials = true;
    xhr.upload.addEventListener('progress', (event) => {
      if (event.lengthComputable && typeof onProgress === 'function') onProgress(event.loaded, event.total);
    });
    xhr.onload = () => {
      let data;
      try { data = JSON.parse(xhr.responseText || '{}'); }
      catch (e) { data = { success: false, message: 'پاسخ نامعتبر از سرور دریافت شد.' }; }
      if (shouldShowButtonLoading) setPbButtonLoading(activeButton, false);
      resolve(data);
    };
    xhr.onerror = () => {
      if (shouldShowButtonLoading) setPbButtonLoading(activeButton, false);
      resolve({ success: false, message: 'ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.' });
    };
    xhr.send(formData);
  });
}

const api = {
  get: (path) => apiRequest(`${getApiBase(API_BASE)}/${path.replace(/^\/+/, '')}`),
  post: (path, body) => apiRequest(`${getApiBase(API_BASE)}/${path.replace(/^\/+/, '')}`, { method: 'POST', body }),
  del: (path, body) => apiRequest(`${getApiBase(API_BASE)}/${path.replace(/^\/+/, '')}`, { method: 'DELETE', body }),
  upload: (path, formData, onProgress) => onProgress ? apiUploadWithProgress(`${getApiBase(API_BASE)}/${path.replace(/^\/+/, '')}`, formData, onProgress) : apiRequest(`${getApiBase(API_BASE)}/${path.replace(/^\/+/, '')}`, { method: 'POST', body: formData, isForm: true }),
};

const adminApi = {
  get: (path) => apiRequest(`${getApiBase(ADMIN_API_BASE)}/${path.replace(/^\/+/, '')}`),
  post: (path, body) => apiRequest(`${getApiBase(ADMIN_API_BASE)}/${path.replace(/^\/+/, '')}`, { method: 'POST', body }),
  del: (path, body) => apiRequest(`${getApiBase(ADMIN_API_BASE)}/${path.replace(/^\/+/, '')}`, { method: 'DELETE', body }),
  upload: (path, formData, onProgress) => onProgress ? apiUploadWithProgress(`${getApiBase(ADMIN_API_BASE)}/${path.replace(/^\/+/, '')}`, formData, onProgress) : apiRequest(`${getApiBase(ADMIN_API_BASE)}/${path.replace(/^\/+/, '')}`, { method: 'POST', body: formData, isForm: true }),
};

function formatPrice(n) { return Number(n).toLocaleString('fa-IR') + ' تومان'; }
function formatDate(iso) {
  try { return new Date(String(iso).replace(' ', 'T')).toLocaleDateString('fa-IR', { year:'numeric', month:'long', day:'numeric' }); }
  catch (e) { return iso; }
}
const STATUS_LABELS = { pending_payment:'در انتظار پرداخت', paid:'پرداخت‌شده', preparing:'در حال آماده‌سازی', shipped:'ارسال‌شده', delivered:'تحویل‌شده', failed:'ناموفق', canceled:'لغو‌شده', open:'باز', pending:'در حال انتظار', answered:'پاسخ داده‌شده', closed:'بسته‌شده' };
function statusLabel(s) { return STATUS_LABELS[s] || s; }

