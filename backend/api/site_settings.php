<?php
// ==================================================
// تنظیمات عمومی قابل نمایش سایت
// این endpoint فقط اطلاعات عمومی فروشگاه را برمی‌گرداند و
// هیچ رمز عبور، کلید API یا اطلاعات حساس را نمایش نمی‌دهد.
// ==================================================
require_once __DIR__ . '/../includes/bootstrap.php';
header('Cache-Control: public, max-age=30, stale-while-revalidate=60');

$allowed = [
    'store_name', 'about_text', 'phone', 'mobile', 'email',
    'address', 'instagram', 'telegram', 'footer_text'
];

$pdo = db();
$placeholders = implode(',', array_fill(0, count($allowed), '?'));
$stmt = $pdo->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ($placeholders)");
$stmt->execute($allowed);
$out = [];
foreach ($stmt->fetchAll() as $row) $out[$row['setting_key']] = $row['setting_value'];

json_response(true, $out);
