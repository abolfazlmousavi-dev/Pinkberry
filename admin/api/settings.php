<?php
// ==================================================
// مدیریت تنظیمات فروشگاه
// مالک و مدیران مجاز می‌توانند متن‌ها و اطلاعات تماس عمومی را ویرایش کنند.
// کلیدهای درگاه پرداخت و رمزهای ورود عمداً در این صفحه قابل مشاهده نیستند.
// ==================================================
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_require();
$pdo = db();

$allowed = [
    'store_name' => ['label' => 'نام فروشگاه', 'max' => 120],
    'about_text' => ['label' => 'متن درباره ما', 'max' => 5000],
    'phone' => ['label' => 'تلفن ثابت', 'max' => 40],
    'mobile' => ['label' => 'شماره موبایل', 'max' => 40],
    'email' => ['label' => 'ایمیل', 'max' => 160],
    'address' => ['label' => 'آدرس', 'max' => 500],
    'instagram' => ['label' => 'اینستاگرام', 'max' => 255],
    'telegram' => ['label' => 'تلگرام', 'max' => 255],
    'footer_text' => ['label' => 'متن فوتر', 'max' => 500],
];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
    $out = [];
    foreach ($rows as $row) {
        if (isset($allowed[$row['setting_key']])) $out[$row['setting_key']] = $row['setting_value'];
    }
    json_response(true, $out);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = get_json_body();
    foreach ($allowed as $key => $meta) {
        if (!array_key_exists($key, $body)) continue;
        $value = trim((string)$body[$key]);
        if (strlen($value) > $meta['max']) {
            json_response(false, null, 'متن «' . $meta['label'] . '» بیش از حد طولانی است.', 422);
        }
        $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value');
        $stmt->execute([$key, $value]);
    }
    admin_log((int)$admin['id'], 'ویرایش تنظیمات فروشگاه');
    json_response(true, null, 'تنظیمات با موفقیت ذخیره شد.');
}

json_response(false, null, 'روش درخواست پشتیبانی نمی‌شود.', 405);
