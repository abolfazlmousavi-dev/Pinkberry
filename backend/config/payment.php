<?php
// ==================================================
// تنظیمات درگاه پرداخت (زیبال)
// این فایل داخل پوشه config است و از بیرون قابل دسترسی نیست.
// برای تغییر مقادیر می‌توان از متغیرهای محیطی سرور نیز استفاده کرد.
// ==================================================
$localConfig = __DIR__ . '/local.php';
if (is_readable($localConfig)) {
    require_once $localConfig;
}

define('PAYMENT_MERCHANT_ID', getenv('PAYMENT_MERCHANT_ID') ?: '6ad1eddf3c3054aff9029e55');
define('PAYMENT_API_KEY', getenv('PAYMENT_API_KEY') ?: (defined('LOCAL_PAYMENT_API_KEY') ? LOCAL_PAYMENT_API_KEY : ''));
define('PAYMENT_SECRET', getenv('PAYMENT_SECRET') ?: (defined('LOCAL_PAYMENT_SECRET') ? LOCAL_PAYMENT_SECRET : ''));
define('PAYMENT_CALLBACK_URL', getenv('PAYMENT_CALLBACK_URL') ?: (defined('SITE_URL') ? SITE_URL . '/backend/api/payment/callback.php' : ''));
define('PAYMENT_MODE', getenv('PAYMENT_MODE') ?: 'live');
define('PAYMENT_GATEWAY_REQUEST_URL', getenv('PAYMENT_GATEWAY_REQUEST_URL') ?: 'https://gateway.zibal.ir/v1/request');
define('PAYMENT_GATEWAY_VERIFY_URL', getenv('PAYMENT_GATEWAY_VERIFY_URL') ?: 'https://gateway.zibal.ir/v1/verify');
define('PAYMENT_GATEWAY_START_URL', getenv('PAYMENT_GATEWAY_START_URL') ?: 'https://gateway.zibal.ir/start/');