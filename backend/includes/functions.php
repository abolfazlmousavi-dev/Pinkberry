<?php
// توابع کمکی مشترک برای کل بک‌اند

function json_response(bool $success, $data = null, ?string $message = null, int $httpCode = 200): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    $payload = ['success' => $success];
    if ($message !== null) {
        $payload['message'] = $message;
    }
    if ($data !== null) {
        $payload['data'] = $data;
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function get_json_body(): array
{
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

function pb_request_is_bot(): bool
{
    $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    return $ua === '' || (bool)preg_match('/bot|crawler|spider|slurp|bingpreview|headless|facebookexternalhit|preview/i', $ua);
}

function pb_visitor_hash(): string
{
    $cookieName = 'pb_visitor_id';
    $visitorId = trim((string)($_COOKIE[$cookieName] ?? ''));
    if ($visitorId === '' || !preg_match('/^[a-f0-9]{32}$/', $visitorId)) {
        $visitorId = random_token(16);
        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        setcookie($cookieName, $visitorId, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    return hash('sha256', $visitorId);
}

function pb_normalize_page(string $page): string
{
    $page = trim($page);
    if ($page === '') return '/';
    $page = '/' . ltrim($page, '/');
    return substr(preg_replace('/[\x00-\x1F\x7F]/', '', $page), 0, 255);
}

function pb_mark_presence(PDO $pdo, string $visitorHash, string $page): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO visitor_presence (visitor_hash, page, last_seen_at)
         VALUES (?, ?, CURRENT_TIMESTAMP)
         ON CONFLICT(visitor_hash) DO UPDATE SET
           page = excluded.page,
           last_seen_at = CURRENT_TIMESTAMP"
    );
    $stmt->execute([$visitorHash, $page]);
}

// اعتبارسنجی رمز عبور طبق قوانین پروژه (۸ تا ۱۶ کاراکتر، فقط حروف/عدد/نشانه لاتین)
function validate_password(string $password): ?string
{
    $len = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
    if ($len < 8 || $len > 16) {
        return 'رمز عبور باید بین ۸ تا ۱۶ کاراکتر باشد.';
    }
    if (!preg_match('/^[\x21-\x7E]+$/', $password)) {
        return 'فرمت رمز عبور نامعتبر است. لطفاً از حروف و اعداد انگلیسی استفاده کنید.';
    }
    return null; // معتبر
}

function validate_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// جلوگیری از XSS هنگام echo کردن مقادیر در HTML سمت سرور (در صورت نیاز)
function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// نرخ محدودسازی تلاش‌های ورود بر اساس IP (جلوگیری از Brute force ساده)
function rate_limit_check(string $key, int $maxAttempts, int $windowSeconds): bool
{
    $dir = sys_get_temp_dir() . '/pinkberry_rate_limit';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        // اگر فضای موقت قابل نوشتن نبود، سرویس اصلی نباید به‌خاطر محدودکننده از کار بیفتد.
        return true;
    }

    $file = $dir . '/' . md5($key) . '.json';
    $now = time();
    $handle = @fopen($file, 'c+');
    if (!$handle) return true;

    try {
        if (!flock($handle, LOCK_EX)) return true;
        rewind($handle);
        $contents = stream_get_contents($handle);
        $attempts = json_decode($contents ?: '[]', true);
        if (!is_array($attempts)) $attempts = [];
        $attempts = array_values(array_filter($attempts, static function ($t) use ($now, $windowSeconds) {
            return is_numeric($t) && (int)$t > $now - $windowSeconds;
        }));
        if (count($attempts) >= $maxAttempts) {
            flock($handle, LOCK_UN);
            fclose($handle);
            return false;
        }
        $attempts[] = $now;
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($attempts));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
        return true;
    } catch (Throwable $e) {
        @flock($handle, LOCK_UN);
        @fclose($handle);
        return true;
    }
}
