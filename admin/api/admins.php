<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$owner = admin_require_owner();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query(
        "SELECT id, role, mobile, email, is_active, last_seen_at,
                (last_seen_at IS NOT NULL AND last_seen_at >= datetime('now','-5 minutes')) AS is_online
         FROM admins ORDER BY CASE WHEN role = 'owner' THEN 0 ELSE 1 END, created_at ASC"
    );
    json_response(true, $stmt->fetchAll());
}

if ($method === 'POST') {
    $body = get_json_body();
    $action = $body['action'] ?? 'create';

    if ($action === 'update') {
        $id = (int)($body['id'] ?? 0);
        $mobile = trim((string)($body['mobile'] ?? ''));
        $email = trim((string)($body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if ($id <= 0 || $mobile === '' || $email === '') json_response(false, null, 'شماره موبایل و ایمیل الزامی هستند.', 422);
        if (!validate_email($email)) json_response(false, null, 'ایمیل نامعتبر است.', 422);
        $stmt = $pdo->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) json_response(false, null, 'حساب مورد نظر یافت نشد.', 404);
        $passwordHash = $target['password_hash'];
        if ($password !== '') {
            $passwordError = validate_password($password);
            if ($passwordError !== null) json_response(false, null, $passwordError, 422);
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        }
        try {
            $pdo->prepare('UPDATE admins SET mobile = ?, email = ?, password_hash = ? WHERE id = ?')->execute([$mobile, $email, $passwordHash, $id]);
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') json_response(false, null, 'این شماره موبایل یا ایمیل قبلاً استفاده شده است.', 409);
            throw $e;
        }
        $pdo->prepare('DELETE FROM admin_sessions WHERE admin_id = ?')->execute([$id]);
        admin_log((int)$owner['id'], 'ویرایش حساب مدیر/مالک', 'admin_id=' . $id);
        if ($id === (int)$owner['id']) {
            json_response(true, ['logged_out' => true], 'اطلاعات مالک ذخیره شد. برای ورود دوباره از اطلاعات جدید استفاده کنید.');
        }
        json_response(true, ['logged_out' => false], 'اطلاعات مدیر ذخیره شد.');
    }

    if ($action === 'create') {
        $mobile = trim((string)($body['mobile'] ?? ''));
        $email = trim((string)($body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if ($mobile === '' || $email === '' || $password === '') json_response(false, null, 'لطفاً اطلاعات الزامی را کامل کنید.', 422);
        if (!validate_email($email)) json_response(false, null, 'ایمیل نامعتبر است.', 422);
        $passwordError = validate_password($password);
        if ($passwordError !== null) json_response(false, null, $passwordError, 422);
        $hash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare("INSERT INTO admins (role, mobile, email, password_hash) VALUES ('admin', ?, ?, ?)");
            $stmt->execute([$mobile, $email, $hash]);
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') json_response(false, null, 'این شماره موبایل یا ایمیل قبلاً استفاده شده است.', 409);
            throw $e;
        }
        admin_log((int)$owner['id'], 'افزودن مدیر جدید', 'email=' . $email);
        json_response(true, ['id' => $pdo->lastInsertId()], 'مدیر جدید اضافه شد.');
    }

    if ($action === 'deactivate' || $action === 'activate') {
        $id = (int)($body['id'] ?? 0);
        if ($id === (int)$owner['id']) json_response(false, null, 'مالک سیستم نمی‌تواند خودش را غیرفعال کند.', 422);
        $active = $action === 'activate' ? 1 : 0;
        $pdo->prepare("UPDATE admins SET is_active = ? WHERE id = ? AND role = 'admin'")->execute([$active, $id]);
        $pdo->prepare('DELETE FROM admin_sessions WHERE admin_id = ?')->execute([$id]);
        admin_log((int)$owner['id'], $active ? 'فعال‌سازی مدیر' : 'غیرفعال‌سازی مدیر', 'admin_id=' . $id);
        json_response(true, null, $active ? 'دسترسی مدیر فعال شد.' : 'دسترسی مدیر غیرفعال شد.');
    }

    json_response(false, null, 'عملیات نامعتبر است.', 422);
}

json_response(false, null, 'روش درخواست پشتیبانی نمی‌شود.', 405);
