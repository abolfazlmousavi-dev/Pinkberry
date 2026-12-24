<?php
// ==================================================
// تنظیمات عمومی سایت
// ==================================================

// آدرس نهایی دامنه سایت (بعد از خرید دامنه واقعی این مقدار را عوض کنید)
$requestScheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
$requestHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$requestHost = preg_replace('/[^a-zA-Z0-9.:-]/', '', $requestHost);

// مسیر نصب پروژه را از محل اجرای اسکریپت تشخیص می‌دهیم تا نصب در /shop/ نیز درست باشد.
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$basePath = '';
if (preg_match('#^(.*?)/(?:backend|admin|account)(?:/|$)#i', $scriptName, $m)) {
    $basePath = rtrim($m[1], '/');
}
$detectedSiteUrl = $requestScheme . '://' . $requestHost . $basePath;
define('SITE_URL', rtrim(getenv('SITE_URL') ?: $detectedSiteUrl, '/'));

define('SITE_NAME', 'Pinkberry | پینک‌بری');

// وضعیت محیط: development یا production
// در production پیام‌های خطای فنی به‌هیچ‌وجه نمایش داده نمی‌شود.
define('APP_ENV', getenv('APP_ENV') ?: 'production');

// ==================================================
// نشان اعتماد (eNamad)
// کد HTML رسمی که از سایت enamad.ir دریافت می‌کنید را
// داخل فایل frontend، در بخش کامنت‌گذاری‌شده فوتر جایگزین کنید:
// index.html -> بخش "نماد اعتماد الکترونیکی"
// ==================================================
