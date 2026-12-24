<?php
// این فایل در ابتدای هر endpoint بک‌اند include می‌شود.
require_once __DIR__ . '/../config/site.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/payment.php';
require_once __DIR__ . '/../config/admin.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

// هرگز خطاهای فنی PHP را مستقیم به کاربر نمایش نده
if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    error_reporting(0);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

set_exception_handler(function (Throwable $e) {
    error_log('UNCAUGHT: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_response(false, null, 'خطای سرور رخ داد. لطفاً بعداً دوباره تلاش کنید.', 500);
});

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');

// نشست‌ها با کوکی احراز هویت می‌شوند؛ درخواست‌های cross-site را قبل از
// رسیدن به endpointهای تغییردهنده رد می‌کنیم. درخواست‌های same-origin
// و کلاینت‌های قدیمی که Origin ارسال نمی‌کنند بدون تغییر کار می‌کنند.
if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    $fetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
    if ($origin !== '') {
        $originHost = parse_url($origin, PHP_URL_HOST);
        $requestHost = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
        if (!$originHost || strcasecmp((string)$originHost, $requestHost) !== 0) {
            json_response(false, null, 'درخواست از مبدأ نامعتبر رد شد.', 403);
        }
    } elseif ($fetchSite === 'cross-site') {
        json_response(false, null, 'درخواست از مبدأ نامعتبر رد شد.', 403);
    }
}
