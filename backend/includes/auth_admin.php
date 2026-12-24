<?php
// احراز هویت پنل مدیریت — کاملاً مجزا از نشست مشتریان
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../config/admin.php';

const ADMIN_COOKIE_NAME = 'pb_admin_session';

function admin_ensure_owner(): void
{
    // اگر دیتابیس تازه ساخته/ریست شده باشد و هنوز مالک وجود نداشته باشد،
    // حساب مالک اولیه از تنظیمات backend/config/local.php ساخته می‌شود.
    // این کار باعث می‌شود پس از ریست دیتابیس نیازی به اسکریپت نصب جداگانه نباشد.
    $stmt = db()->query("SELECT * FROM admins WHERE role = 'owner' LIMIT 1");
    $owner = $stmt->fetch();

    if ($owner) {
        // اطلاعات حسابی که از داخل پنل ویرایش شده‌اند، نباید در هر درخواست با local.php بازنویسی شوند.
        // برای بازیابی دستی مالک از مقادیر local.php، LOCAL_ADMIN_FORCE_SYNC را موقتاً true کنید.
        if (defined('LOCAL_ADMIN_FORCE_SYNC') && LOCAL_ADMIN_FORCE_SYNC) {
            $needsUpdate =
                (string)$owner['mobile'] !== (string)TEMP_ADMIN_MOBILE ||
                (string)$owner['email'] !== (string)TEMP_ADMIN_EMAIL ||
                !password_verify((string)TEMP_ADMIN_PASSWORD, (string)$owner['password_hash']);

            if ($needsUpdate) {
                $hash = password_hash(TEMP_ADMIN_PASSWORD, PASSWORD_DEFAULT);
                db()->prepare(
                    'UPDATE admins SET mobile = ?, email = ?, password_hash = ?, is_active = 1 WHERE id = ?'
                )->execute([TEMP_ADMIN_MOBILE, TEMP_ADMIN_EMAIL, $hash, $owner['id']]);
                db()->prepare('DELETE FROM admin_sessions WHERE admin_id = ?')->execute([$owner['id']]);
            }
        }
        return;
    }

    $hash = password_hash(TEMP_ADMIN_PASSWORD, PASSWORD_DEFAULT);
    $insert = db()->prepare(
        "INSERT INTO admins (role, mobile, email, password_hash, is_active) VALUES ('owner', ?, ?, ?, 1)"
    );
    try {
        $insert->execute([TEMP_ADMIN_MOBILE, TEMP_ADMIN_EMAIL, $hash]);
    } catch (PDOException $e) {
        // اگر همزمان درخواست دیگری مالک را ساخته باشد، درخواست فعلی ادامه می‌دهد.
        if ((string)$e->getCode() !== '23000') {
            throw $e;
        }
    }
}


function admin_request_ip(): string
{
    return trim((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

function admin_request_ua(): string
{
    return trim((string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));
}

function admin_is_blocked(string $email = '', string $mobile = ''): bool
{
    $pdo = db();
    $ip = admin_request_ip();
    $uaHash = hash('sha256', admin_request_ua());
    $stmt = $pdo->prepare("SELECT id FROM admin_access_blocks WHERE (ip_address IS NOT NULL AND ip_address = ?) OR (email IS NOT NULL AND email <> '' AND email = ?) OR (mobile IS NOT NULL AND mobile <> '' AND mobile = ?) OR (user_agent_hash IS NOT NULL AND user_agent_hash = ?) LIMIT 1");
    $stmt->execute([$ip, $email, $mobile, $uaHash]);
    return (bool)$stmt->fetch();
}

function admin_record_login_attempt(string $mobile, string $email, bool $success): void
{
    $pdo = db();
    $ip = admin_request_ip();
    $ua = admin_request_ua();
    $pdo->prepare('INSERT INTO admin_login_attempts (mobile,email,ip_address,user_agent,success) VALUES (?,?,?,?,?)')
        ->execute([$mobile ?: null, $email ?: null, $ip, $ua, $success ? 1 : 0]);

    // بعد از ورود موفق، تلاش‌های ناموفق قدیمی همان حساب/دستگاه نباید باعث قفل ماندن حساب شوند.
    if ($success) {
        $pdo->prepare(
            "DELETE FROM admin_login_attempts
             WHERE success = 0 AND created_at >= datetime('now', '-5 minutes')
             AND (ip_address = ? OR email = ? OR mobile = ?)"
        )->execute([$ip, $email, $mobile]);
    }
}

function admin_failed_attempts_count(string $email, string $mobile): int
{
    $since = date('Y-m-d H:i:s', time() - 300);
    $stmt = db()->prepare('SELECT COUNT(*) FROM admin_login_attempts WHERE success=0 AND created_at >= ? AND (ip_address=? OR email=? OR mobile=?)');
    $stmt->execute([$since, admin_request_ip(), $email, $mobile]);
    return (int)$stmt->fetchColumn();
}

function admin_start_session(int $adminId): void
{
    $token = random_token();
    $expiresAt = date('Y-m-d H:i:s', time() + ADMIN_SESSION_LIFETIME);

    $stmt = db()->prepare(
        'INSERT INTO admin_sessions (admin_id, session_token, expires_at) VALUES (?,?,?)'
    );
    $stmt->execute([$adminId, $token, $expiresAt]);

    db()->prepare('UPDATE admins SET last_seen_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$adminId]);

    $isHttps = isset($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off' && $_SERVER['HTTPS'] !== '';
    if (!$isHttps && !empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $isHttps = strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
    }
    // سازگاری با هاست‌های قدیمی‌تر: آرایه گزینه‌های setcookie فقط در PHP 7.3+ وجود دارد.
    // بنابراین کوکی را با امضای قدیمی می‌سازیم تا ورود روی PHP 7.0 تا 8.x نیز کار کند.
    // SameSite به‌صورت هدر جداگانه اضافه می‌شود تا در نسخه‌های قدیمی PHP هم برقرار بماند.
    $cookieValue = rawurlencode($token);
    // مسیر کوکی را بر اساس محل نصب پروژه تعیین می‌کنیم تا پنل در ریشه یا زیرپوشه هر دو درست کار کند.
    $scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/admin/api/login.php'));
    $projectRoot = preg_replace('#/admin/api/[^/]*$#i', '/', $scriptPath);
    if (!is_string($projectRoot) || $projectRoot === '') { $projectRoot = '/'; }
    $cookieParts = [
        ADMIN_COOKIE_NAME . '=' . $cookieValue,
        'Path=' . rtrim($projectRoot, '/') . '/',
        'Max-Age=' . ADMIN_SESSION_LIFETIME,
        'HttpOnly',
        'SameSite=Strict',
    ];
    if ($isHttps) $cookieParts[] = 'Secure';
    header('Set-Cookie: ' . implode('; ', $cookieParts), false);
}

function admin_current(): ?array
{
    $token = isset($_COOKIE[ADMIN_COOKIE_NAME]) ? rawurldecode((string)$_COOKIE[ADMIN_COOKIE_NAME]) : null;
    if (!$token) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT a.* FROM admin_sessions s
         JOIN admins a ON a.id = s.admin_id
         WHERE s.session_token = ? AND s.expires_at > CURRENT_TIMESTAMP AND a.is_active = 1'
    );
    $stmt->execute([$token]);
    $admin = $stmt->fetch();
    if ($admin) {
        // به‌روزرسانی آخرین بازدید برای وضعیت آنلاین واقعی
        db()->prepare('UPDATE admins SET last_seen_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$admin['id']]);
    }
    return $admin ?: null;
}

function admin_require(): array
{
    $admin = admin_current();
    if (!$admin) {
        json_response(false, null, 'ابتدا وارد پنل مدیریت شوید.', 401);
    }
    return $admin;
}

function admin_require_owner(): array
{
    $admin = admin_require();
    if ($admin['role'] !== 'owner') {
        json_response(false, null, 'این عملیات فقط برای مالک سیستم مجاز است.', 403);
    }
    return $admin;
}

function admin_log(int $adminId, string $action, ?string $details = null): void
{
    if ($adminId <= 0) return;
    $stmt = db()->prepare('INSERT INTO admin_activity_log (admin_id, action, details) VALUES (?,?,?)');
    $stmt->execute([$adminId, $action, $details]);
}

function admin_logout(): void
{
    $token = isset($_COOKIE[ADMIN_COOKIE_NAME]) ? rawurldecode((string)$_COOKIE[ADMIN_COOKIE_NAME]) : null;
    if ($token) {
        db()->prepare('DELETE FROM admin_sessions WHERE session_token = ?')->execute([$token]);
    }
    $scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/admin/api/logout.php'));
    $projectRoot = preg_replace('#/admin/api/[^/]*$#i', '/', $scriptPath);
    if (!is_string($projectRoot) || $projectRoot === '') { $projectRoot = '/'; }
    header('Set-Cookie: ' . ADMIN_COOKIE_NAME . '=; Path=' . rtrim($projectRoot, '/') . '/; Max-Age=0; HttpOnly; SameSite=Strict', false);
}
