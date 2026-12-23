<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

admin_ensure_owner();

// اگر JavaScript فعال نباشد، فرم HTML به‌صورت application/x-www-form-urlencoded ارسال می‌شود.
// در حالت عادی پنل از JSON استفاده می‌کند و پاسخ JSON دریافت می‌کند.
$body = get_json_body();
if (!$body && !empty($_POST)) {
    $body = $_POST;
}
$isHtmlForm = !empty($_POST);
// طبق مشخصات پروژه: ورود مدیر نیازمند هر سه مقدار موبایل، ایمیل و رمز عبور است.
$mobile = trim($body['mobile'] ?? '');
$email = trim($body['email'] ?? '');
$password = (string)($body['password'] ?? '');

if (admin_is_blocked($email, $mobile)) {
    json_response(false, null, 'دسترسی این دستگاه/حساب به پنل مدیریت مسدود شده است.', 403);
}

$failedAttempts = admin_failed_attempts_count($email, $mobile);
if ($failedAttempts >= 5) {
    // زمان قفل فقط بر اساس آخرین تلاش ناموفق همین IP/حساب محاسبه می‌شود؛
    // خطای یک کاربر دیگر نباید ورود این حساب را قفل کند.
    $retryStmt = db()->prepare(
        "SELECT created_at FROM admin_login_attempts
         WHERE success = 0 AND created_at >= datetime('now', '-5 minutes')
         AND (ip_address = ? OR email = ? OR mobile = ?)
         ORDER BY id DESC LIMIT 1"
    );
    $retryStmt->execute([admin_request_ip(), $email, $mobile]);
    $lastFailedAt = $retryStmt->fetchColumn();
    $retry = $lastFailedAt ? 300 - (time() - strtotime((string)$lastFailedAt)) : 1;
    $retry = max(1, min(300, $retry));
    json_response(false, ['retry_after' => $retry], 'به‌دلیل چند تلاش ناموفق، ورود موقتاً قفل شده است. لطفاً چند دقیقه دیگر دوباره تلاش کنید.', 429);
}

if ($mobile === '' || $email === '' || $password === '') {
    if ($isHtmlForm) {
        // فرم بدون JavaScript هم باید فقط به index.html برگردد؛ فایل HTML جداگانه‌ای برای پنل وجود ندارد.
        header('Location: ../../index.html?login=error#admin-access', true, 303);
        exit;
    }
    json_response(false, null, 'لطفاً شماره موبایل، ایمیل و رمز عبور را کامل وارد کنید.', 422);
}

// هر سه مقدار باید متعلق به یک حساب مدیر باشند
$stmt = db()->prepare('SELECT * FROM admins WHERE mobile = ? AND email = ? AND is_active = 1');
$stmt->execute([$mobile, $email]);
$admin = $stmt->fetch();

if (!$admin || !password_verify($password, $admin['password_hash'])) {
    admin_record_login_attempt($mobile, $email, false);
    if ($isHtmlForm) {
        // در صورت خطا نیز مسیر مستقل مدیریت وجود ندارد و کاربر به همان صفحه اصلی برمی‌گردد.
        header('Location: ../../index.html?login=error#admin-access', true, 303);
        exit;
    }
    json_response(false, null, 'اطلاعات ورود نامعتبر است.', 401);
}

admin_record_login_attempt($mobile, $email, true);
admin_start_session((int)$admin['id']);
admin_log((int)$admin['id'], 'ورود به پنل مدیریت');

if ($isHtmlForm) {
    // پس از ورود استاندارد، گیت داخلی دوباره باز می‌شود و نشست مدیر در همان index.html خوانده می‌شود.
    header('Location: ../../index.html#admin-access', true, 303);
    exit;
}

json_response(true, ['id' => $admin['id'], 'role' => $admin['role'], 'email' => $admin['email'], 'mobile' => $admin['mobile']]);
