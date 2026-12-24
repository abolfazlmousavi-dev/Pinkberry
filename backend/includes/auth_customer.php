<?php
// احراز هویت مشتریان بر اساس کوکی امن + جدول user_sessions
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../config/admin.php'; // برای CUSTOMER_SESSION_LIFETIME

const CUSTOMER_COOKIE_NAME = 'pb_session';

function customer_start_session(int $userId): void
{
    $token = random_token();
    $expiresAt = date('Y-m-d H:i:s', time() + CUSTOMER_SESSION_LIFETIME);

    $stmt = db()->prepare(
        'INSERT INTO user_sessions (user_id, session_token, user_agent, ip_address, expires_at) VALUES (?,?,?,?,?)'
    );
    $stmt->execute([
        $userId,
        $token,
        $_SERVER['HTTP_USER_AGENT'] ?? null,
        $_SERVER['REMOTE_ADDR'] ?? null,
        $expiresAt,
    ]);

    $isHttps = isset($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off' && $_SERVER['HTTPS'] !== '';
    if (!$isHttps && !empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $isHttps = strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
    }
    setcookie(CUSTOMER_COOKIE_NAME, $token, [
        'expires' => time() + CUSTOMER_SESSION_LIFETIME,
        'path' => '/',
        'secure' => $isHttps,   // در HTTPS به صورت خودکار امن می‌شود
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function customer_current(): ?array
{
    $token = $_COOKIE[CUSTOMER_COOKIE_NAME] ?? null;
    if (!$token) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT u.* FROM user_sessions s
         JOIN users u ON u.id = s.user_id
         WHERE s.session_token = ? AND s.expires_at > CURRENT_TIMESTAMP AND u.is_active = 1'
    );
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function customer_require(): array
{
    $user = customer_current();
    if (!$user) {
        json_response(false, null, 'برای انجام این عملیات باید وارد حساب کاربری خود شوید.', 401);
    }
    return $user;
}

function customer_logout(): void
{
    $token = $_COOKIE[CUSTOMER_COOKIE_NAME] ?? null;
    if ($token) {
        $stmt = db()->prepare('DELETE FROM user_sessions WHERE session_token = ?');
        $stmt->execute([$token]);
    }
    setcookie(CUSTOMER_COOKIE_NAME, '', ['expires' => time() - 3600, 'path' => '/']);
}
