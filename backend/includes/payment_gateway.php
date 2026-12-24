<?php
// ==================================================
// لایه ارتباط با درگاه پرداخت (زیبال)
// این فایل تنها جایی است که باید هنگام تعویض درگاه پرداخت
// ویرایش شود. بقیه پروژه با توابع gateway_request_payment() و
// gateway_verify_payment() کار می‌کند و از جزئیات درگاه بی‌خبر است.
// ==================================================

require_once __DIR__ . '/../config/payment.php';

/**
 * شناسه مرچنت مورد استفاده.
 * در حالت آزمایشی (sandbox) از مرچنت تست زیبال استفاده می‌شود.
 */
function gateway_merchant_id(): string
{
    if (PAYMENT_MODE !== 'live') {
        return 'zibal';
    }

    $merchant = trim((string)PAYMENT_MERCHANT_ID);
    if ($merchant === '' || $merchant === 'PAYMENT_MERCHANT_ID_PLACEHOLDER') {
        return '';
    }

    return $merchant;
}

/**
 * ارسال درخواست JSON به درگاه. در صورت خطای ارتباطی یا پاسخ نامعتبر null برمی‌گرداند.
 */
function gateway_post_json(string $url, array $payload): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        error_log('PAYMENT GATEWAY CURL ERROR: ' . $curlError);
        return null;
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        error_log('PAYMENT GATEWAY INVALID RESPONSE: ' . $response);
        return null;
    }

    return $decoded;
}

/**
 * درخواست شروع پرداخت به درگاه.
 * @return array{ok:bool, authority?:string, pay_url?:string, error?:string}
 */
function gateway_request_payment(int $amountToman, string $description, string $callbackUrl, ?int $orderId = null): array
{
    $merchant = gateway_merchant_id();

    if ($merchant === '' || PAYMENT_GATEWAY_REQUEST_URL === '' || PAYMENT_GATEWAY_START_URL === '') {
        return ['ok' => false, 'error' => 'درگاه پرداخت هنوز پیکربندی نشده است.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'افزونه cURL روی هاست فعال نیست.'];
    }

    $payload = [
        'merchant' => $merchant,
        'amount' => $amountToman * 10, // درگاه مبلغ را به ریال دریافت می‌کند
        'callbackUrl' => $callbackUrl,
        'description' => $description,
    ];
    if ($orderId !== null) {
        $payload['orderId'] = (string)$orderId;
    }

    $result = gateway_post_json(PAYMENT_GATEWAY_REQUEST_URL, $payload);

    if ($result === null) {
        return ['ok' => false, 'error' => 'ارتباط با درگاه پرداخت برقرار نشد.'];
    }

    if ((int)($result['result'] ?? 0) === 100 && !empty($result['trackId'])) {
        $trackId = (string)$result['trackId'];

        return [
            'ok' => true,
            'authority' => $trackId,
            'pay_url' => PAYMENT_GATEWAY_START_URL . $trackId,
        ];
    }

    error_log('PAYMENT GATEWAY REQUEST FAILED: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
    return ['ok' => false, 'error' => (string)($result['message'] ?? 'درگاه پرداخت درخواست را رد کرد.')];
}

/**
 * تایید پرداخت بعد از بازگشت کاربر از درگاه.
 * اگر خطا مربوط به ارتباط یا تنظیمات باشد و نتیجه پرداخت مشخص نباشد، retry برابر true است
 * و نباید سفارش را ناموفق کرد.
 * @return array{ok:bool, ref_id?:string, error?:string, retry?:bool}
 */
function gateway_verify_payment(string $authority, int $amountToman, ?int $orderId = null): array
{
    $merchant = gateway_merchant_id();

    if ($merchant === '' || PAYMENT_GATEWAY_VERIFY_URL === '') {
        return ['ok' => false, 'retry' => true, 'error' => 'درگاه پرداخت هنوز پیکربندی نشده است.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'retry' => true, 'error' => 'افزونه cURL روی هاست فعال نیست.'];
    }

    $result = gateway_post_json(PAYMENT_GATEWAY_VERIFY_URL, [
        'merchant' => $merchant,
        'trackId' => (int)$authority,
    ]);

    if ($result === null) {
        return ['ok' => false, 'retry' => true, 'error' => 'ارتباط با درگاه برای تایید پرداخت برقرار نشد.'];
    }

    $code = (int)($result['result'] ?? 0);

    // ۱۰۰ = تایید موفق، ۲۰۱ = قبلاً تایید شده است
    if ($code !== 100 && $code !== 201) {
        error_log('PAYMENT GATEWAY VERIFY FAILED: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
        $message = (string)($result['message'] ?? 'پرداخت توسط درگاه تایید نشد.');

        // ۲۰۲ = پرداخت انجام نشده یا ناموفق، ۲۰۳ = شناسه پیگیری نامعتبر
        if ($code === 202 || $code === 203) {
            return ['ok' => false, 'error' => $message];
        }

        return ['ok' => false, 'retry' => true, 'error' => $message];
    }

    // مبلغ پرداخت‌شده باید دقیقاً با مبلغ سفارش (به ریال) برابر باشد
    if (isset($result['amount']) && (int)$result['amount'] !== $amountToman * 10) {
        error_log('PAYMENT AMOUNT MISMATCH: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
        return ['ok' => false, 'error' => 'مبلغ پرداخت‌شده با مبلغ سفارش مطابقت ندارد.'];
    }

    // شماره سفارش ثبت‌شده نزد درگاه باید با سفارش فعلی یکی باشد
    if (
        $orderId !== null &&
        isset($result['orderId']) &&
        (string)$result['orderId'] !== '' &&
        (string)$result['orderId'] !== (string)$orderId
    ) {
        error_log('PAYMENT ORDER MISMATCH: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
        return ['ok' => false, 'error' => 'شماره سفارش پرداخت با سفارش فعلی مطابقت ندارد.'];
    }

    $ref = (string)($result['refNumber'] ?? '');
    if ($ref === '') {
        $ref = $authority;
    }

    return ['ok' => true, 'ref_id' => $ref];
}