<?php
// ==================================================
// تنظیمات قابل تغییر پینک‌بری
// ==================================================
// مهم: اطلاعات دیتابیس عمداً در این فایل وجود ندارد.
// پروژه از SQLite استفاده می‌کند و دیتابیس خودش را به‌صورت خودکار می‌سازد.

// ---------- مدیر اصلی پنل ----------
// شماره موبایل ورود پنل مدیریت
// در صورت تغییر، حساب مالک موجود در دیتابیس باید با مقدار جدید به‌روزرسانی شود.
define('LOCAL_ADMIN_MOBILE', '09918182960');
// ایمیل ورود پنل مدیریت
define('LOCAL_ADMIN_EMAIL', 'frx9134@gmail.com');
// رمز عبور اولیه پنل مدیریت
define('LOCAL_ADMIN_PASSWORD', 'abol1389');
// برای بازیابی اجباری مالک از این مقادیر، موقتاً true کنید و بعد دوباره false بگذارید.
define('LOCAL_ADMIN_FORCE_SYNC', false);

// ---------- درگاه پرداخت ----------
// این مقادیر فقط زمانی لازم‌اند که کارفرما درگاه پرداخت واقعی داشته باشد.
// طبق مستندات درگاه انتخابی، مقادیر زیر را وارد کنید.
define('LOCAL_PAYMENT_MERCHANT_ID', '');
define('LOCAL_PAYMENT_API_KEY', '');
define('LOCAL_PAYMENT_SECRET', '');
define('LOCAL_PAYMENT_MODE', 'production');
define('LOCAL_PAYMENT_CALLBACK_URL', '');
define('LOCAL_PAYMENT_GATEWAY_REQUEST_URL', '');
define('LOCAL_PAYMENT_GATEWAY_VERIFY_URL', '');
define('LOCAL_PAYMENT_GATEWAY_START_URL', '');
