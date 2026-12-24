<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

if (!rate_limit_check('login_' . ($_SERVER['REMOTE_ADDR'] ?? ''), 8, 300)) {
    json_response(false, null, 'تعداد تلاش‌های ورود بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.', 429);
}

$body = get_json_body();
// ورود مشتری فقط با شماره موبایل و رمز عبور انجام می‌شود.
$mobile = trim($body['mobile'] ?? '');
$password = (string)($body['password'] ?? '');

if ($mobile === '' || $password === '') {
    json_response(false, null, 'لطفاً شماره موبایل و رمز عبور را وارد کنید.', 422);
}

$stmt = db()->prepare('SELECT * FROM users WHERE mobile = ?');
$stmt->execute([$mobile]);
$user = $stmt->fetch();

if (!$user || !$user['is_active'] || !password_verify($password, $user['password_hash'])) {
    json_response(false, null, 'شماره موبایل یا رمز عبور اشتباه است.', 401);
}

customer_start_session((int)$user['id']);

json_response(true, [
    'id' => $user['id'],
    'first_name' => $user['first_name'],
    'last_name' => $user['last_name'],
    'mobile' => $user['mobile'],
], 'ورود با موفقیت انجام شد.');
