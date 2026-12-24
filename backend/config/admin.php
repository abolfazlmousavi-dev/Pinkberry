<?php
// ==================================================
// اطلاعات ورود پنل مدیریت
// این رمز، رمز پنل مدیریت است و ربطی به رمز صندوق ایمیل ندارد.
// برای تغییر مشخصات، ترجیحاً backend/config/local.php را ویرایش کنید.
// ==================================================
$localConfig = __DIR__ . '/local.php';
if (is_readable($localConfig)) {
    require_once $localConfig;
}

define('TEMP_ADMIN_MOBILE', getenv('TEMP_ADMIN_MOBILE') ?: (defined('LOCAL_ADMIN_MOBILE') ? LOCAL_ADMIN_MOBILE : '09918182960'));
define('TEMP_ADMIN_EMAIL', getenv('TEMP_ADMIN_EMAIL') ?: (defined('LOCAL_ADMIN_EMAIL') ? LOCAL_ADMIN_EMAIL : 'frx9134@gmail.com'));
define('TEMP_ADMIN_PASSWORD', getenv('TEMP_ADMIN_PASSWORD') ?: (defined('LOCAL_ADMIN_PASSWORD') ? LOCAL_ADMIN_PASSWORD : 'CHANGE_THIS_PASSWORD'));

define('ADMIN_SESSION_LIFETIME', 12 * 60 * 60);
define('CUSTOMER_SESSION_LIFETIME', 30 * 24 * 60 * 60);
