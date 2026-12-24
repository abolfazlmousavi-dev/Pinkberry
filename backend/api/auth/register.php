<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

if (!rate_limit_check('register_' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 600)) {
    json_response(false, null, 'تعداد تلاش‌های شما زیاد بوده است. کمی بعد دوباره تلاش کنید.', 429);
}

$body = get_json_body();

// طبق مشخصات پروژه: نام و شماره موبایل و رمز عبور الزامی‌اند، نام خانوادگی اختیاری است.
$firstName = trim($body['first_name'] ?? '');
$lastName  = trim($body['last_name'] ?? '');
$mobile    = trim($body['mobile'] ?? '');
$password  = (string)($body['password'] ?? '');

if ($firstName === '' || $mobile === '' || $password === '') {
    json_response(false, null, 'لطفاً نام، شماره موبایل و رمز عبور را وارد کنید.', 422);
}

if (!preg_match('/^09\d{9}$/', $mobile)) {
    json_response(false, null, 'شماره موبایل واردشده معتبر نیست.', 422);
}

$passwordError = validate_password($password);
if ($passwordError !== null) {
    json_response(false, null, $passwordError, 422);
}

$pdo = db();

$check = $pdo->prepare('SELECT id FROM users WHERE mobile = ?');
$check->execute([$mobile]);
if ($check->fetch()) {
    json_response(false, null, 'حسابی با این شماره موبایل قبلاً ثبت شده است.', 409);
}

$hash = password_hash($password, PASSWORD_DEFAULT);

// رفع اشکال قبلی: ستون last_name اکنون در دیتابیس nullable است، بنابراین
// رشته خالی را به NULL تبدیل می‌کنیم تا INSERT با خطا مواجه نشود.
$lastNameValue = $lastName !== '' ? $lastName : null;

$insert = $pdo->prepare(
    'INSERT INTO users (first_name, last_name, mobile, password_hash) VALUES (?,?,?,?)'
);
$insert->execute([$firstName, $lastNameValue, $mobile, $hash]);
$userId = (int)$pdo->lastInsertId();

// ورود خودکار پس از ثبت‌نام موفق (ایجاد واقعی نشست در دیتابیس، نه پیام ساختگی)
customer_start_session($userId);

json_response(true, [
    'id' => $userId,
    'first_name' => $firstName,
    'last_name' => $lastNameValue,
    'mobile' => $mobile,
], 'ثبت‌نام با موفقیت انجام شد.');
