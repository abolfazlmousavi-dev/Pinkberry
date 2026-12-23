<?php
// ابزار موقت عیب‌یابی پرداخت - پس از استفاده حتماً حذف شود
$accessKey = 'pb-check-8431';
if (!isset($_GET['key']) || !hash_equals($accessKey, (string)$_GET['key'])) {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', '1');

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        echo "\n[خطای مرگبار] " . $e['message'] . "\n  فایل: " . $e['file'] . ' - خط ' . $e['line'] . "\n";
    }
});

$root = __DIR__;

echo "نسخه PHP: " . PHP_VERSION . "\n";
echo "cURL: " . (function_exists('curl_init') ? 'فعال' : 'غیرفعال') . "\n\n";

echo "--- بررسی وجود فایل‌های لازم ---\n";
$required = [
    'backend/config/payment.php',
    'backend/config/site.php',
    'backend/includes/bootstrap.php',
    'backend/includes/payment_gateway.php',
    'backend/api/payment/init.php',
    'backend/api/payment/callback.php',
    'order-result.html',
];
foreach ($required as $file) {
    echo (is_file($root . '/' . $file) ? 'OK     ' : 'نیست   ') . $file . "\n";
}

echo "\n--- فایل‌هایی که نام یا مسیرشان اشتباه است ---\n";
$expected = [
    'paymentgateway.php' => 'backend/includes/payment_gateway.php',
    'paymentconfig.php' => 'backend/config/payment.php',
    'orderresult.html' => 'order-result.html',
    'payment.php' => 'backend/config/payment.php',
    'init.php' => 'backend/api/payment/init.php',
    'callback.php' => 'backend/api/payment/callback.php',
];
$foundWrong = false;
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $fileInfo) {
    if (!$fileInfo->isFile()) {
        continue;
    }
    $relative = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($root) + 1));
    if (strpos($relative, 'uploads/') === 0 || strpos($relative, 'assets/') === 0) {
        continue;
    }
    $base = $fileInfo->getBasename();
    if (isset($expected[$base]) && $relative !== $expected[$base]) {
        echo "مسیر فعلی: $relative  ->  مسیر درست: " . $expected[$base] . "\n";
        $foundWrong = true;
    }
}
if (!$foundWrong) {
    echo "مورد اشتباهی پیدا نشد.\n";
}

echo "\n--- بارگذاری کد ---\n";
try {
    require_once $root . '/backend/includes/bootstrap.php';
    echo "bootstrap.php: OK\n";
    require_once $root . '/backend/includes/payment_gateway.php';
    echo "payment_gateway.php: OK\n";
} catch (Throwable $e) {
    echo 'خطا: ' . get_class($e) . ' - ' . $e->getMessage() . "\n";
    echo '  فایل: ' . $e->getFile() . ' - خط ' . $e->getLine() . "\n";
    exit;
}

echo "\n--- تنظیمات ---\n";
echo 'SITE_URL: ' . (defined('SITE_URL') ? SITE_URL : 'تعریف نشده') . "\n";
echo 'PAYMENT_MODE: ' . (defined('PAYMENT_MODE') ? PAYMENT_MODE : 'تعریف نشده') . "\n";
echo 'PAYMENT_CALLBACK_URL: ' . (defined('PAYMENT_CALLBACK_URL') ? PAYMENT_CALLBACK_URL : 'تعریف نشده') . "\n";
$merchant = function_exists('gateway_merchant_id') ? gateway_merchant_id() : '';
echo 'مرچنت: ' . ($merchant !== '' ? 'تنظیم شده (طول ' . strlen($merchant) . ')' : 'خالی') . "\n";

echo "\n--- تست ارتباط با زیبال ---\n";
if (!function_exists('gateway_post_json') || !function_exists('curl_init')) {
    echo "امکان تست وجود ندارد (تابع درگاه یا cURL در دسترس نیست).\n";
} else {
    $callback = defined('PAYMENT_CALLBACK_URL') && PAYMENT_CALLBACK_URL !== ''
        ? PAYMENT_CALLBACK_URL
        : 'https://pinkberry-accessory.ir/backend/api/payment/callback.php';

    $tests = ['مرچنت تست (zibal)' => 'zibal'];
    if ($merchant !== '') {
        $tests['مرچنت تنظیم‌شده'] = $merchant;
    }

    foreach ($tests as $label => $merchantId) {
        $response = gateway_post_json(PAYMENT_GATEWAY_REQUEST_URL, [
            'merchant' => $merchantId,
            'amount' => 10000,
            'callbackUrl' => $callback,
            'description' => 'تست اتصال',
        ]);
        if ($response === null) {
            echo "$label: ارتباط برقرار نشد (لاگ خطای PHP را ببینید)\n";
        } else {
            echo "$label: result=" . ($response['result'] ?? '?') . ' message=' . ($response['message'] ?? '') . "\n";
        }
    }
}

echo "\nپایان. این فایل را از هاست حذف کنید.\n";