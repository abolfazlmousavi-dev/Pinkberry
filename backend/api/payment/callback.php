<?php
// این فایل توسط مرورگر کاربر (نه Ajax) پس از بازگشت از درگاه فراخوانی می‌شود
// و در انتها کاربر را با ریدایرکت به صفحه نتیجه سفارش هدایت می‌کند.

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/payment_gateway.php';

// درگاه شناسه پیگیری را با نام trackId برمی‌گرداند. سفارش از روی همین شناسه پیدا می‌شود
// و نتیجه نهایی فقط بر اساس تایید (Verify) درگاه تعیین می‌شود، نه پارامترهای آدرس.
$authority = trim((string)($_GET['trackId'] ?? ($_GET['trackid'] ?? '')));

/**
 * هدایت به صفحه نتیجه. وضعیت‌ها: success, failed, pending (در حال بررسی)
 */
function redirect_to_result(int $orderId, string $status): void
{
    if (!in_array($status, ['success', 'failed', 'pending'], true)) {
        $status = 'failed';
    }

    header(
        'Location: ' . SITE_URL .
        '/order-result.html?order_id=' . $orderId .
        '&status=' . $status
    );
    exit;
}

/**
 * موجودی رزروشده سفارش را به انبار برمی‌گرداند.
 */
function release_order_stock(PDO $pdo, int $orderId): void
{
    $itemsStmt = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id=? AND product_id IS NOT NULL');
    $itemsStmt->execute([$orderId]);

    foreach ($itemsStmt->fetchAll() as $item) {
        $pdo->prepare('UPDATE products SET stock=stock+? WHERE id=?')->execute([(int)$item['quantity'], (int)$item['product_id']]);
    }
}

/**
 * سفارش را از pending_payment به paid منتقل می‌کند.
 * تغییر وضعیت با UPDATE شرطی انجام می‌شود تا حتی با چند callback هم‌زمان
 * فقط یک درخواست بتواند آن را نهایی کند.
 * خروجی true یعنی سفارش در وضعیت paid است.
 */
function finalize_paid_order(PDO $pdo, array $order, int $paymentId, string $refId): bool
{
    $orderId = (int)$order['id'];

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        try {
            $pdo->beginTransaction();

            $orderUpdate = $pdo->prepare(
                "UPDATE orders
                 SET status = 'paid', updated_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND status = 'pending_payment'"
            );
            $orderUpdate->execute([$orderId]);

            if ($orderUpdate->rowCount() === 1) {
                $pdo->prepare(
                    "UPDATE payments
                     SET status = 'verified', ref_id = ?
                     WHERE id = ?"
                )->execute([
                    $refId,
                    $paymentId
                ]);

                $pdo->prepare(
                    "INSERT INTO notifications
                     (user_id, type, title, message, related_order_id)
                     VALUES (?, 'order', ?, ?, ?)"
                )->execute([
                    $order['user_id'],
                    'پرداخت سفارش موفق بود',
                    'پرداخت سفارش شماره ' . $orderId .
                    ' با موفقیت انجام شد. کد پیگیری تراکنش: ' .
                    $refId,
                    $orderId,
                ]);

                $pdo->commit();
                return true;
            }

            // callback دیگری سفارش را قبلاً نهایی کرده یا وضعیت سفارش تغییر کرده است
            $checkStmt = $pdo->prepare('SELECT status FROM orders WHERE id = ?');
            $checkStmt->execute([$orderId]);
            $currentStatus = (string)$checkStmt->fetchColumn();

            if ($currentStatus !== 'paid') {
                // پرداخت تایید شده ولی سفارش دیگر در انتظار پرداخت نیست؛ برای پیگیری مدیر ثبت می‌شود.
                $pdo->prepare(
                    "UPDATE payments
                     SET status = 'verified', ref_id = ?
                     WHERE id = ?"
                )->execute([
                    $refId,
                    $paymentId
                ]);
                error_log('PAYMENT VERIFIED BUT ORDER NOT PENDING: order ' . $orderId . ' status ' . $currentStatus . ' ref ' . $refId);
            }

            $pdo->commit();
            return $currentStatus === 'paid';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('PAYMENT COMMIT ERROR: ' . $e->getMessage());

            if ($attempt < 3) {
                usleep(200000);
            }
        }
    }

    error_log('PAYMENT FINALIZE FAILED: order ' . $orderId . ' ref ' . $refId);
    return false;
}

if ($authority === '' || !ctype_digit($authority)) {
    redirect_to_result(0, 'failed');
}

$pdo = null;
$orderId = 0;

try {
    $pdo = db();

    $paymentStmt = $pdo->prepare(
        'SELECT * FROM payments
         WHERE authority = ?
         ORDER BY id DESC
         LIMIT 1'
    );
    $paymentStmt->execute([$authority]);
    $payment = $paymentStmt->fetch();

    if (!$payment) {
        redirect_to_result(0, 'failed');
    }

    $orderId = (int)$payment['order_id'];

    $orderStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch();

    if (!$order) {
        redirect_to_result($orderId, 'failed');
    }

    // جلوگیری از پردازش تکراری (Replay)
    if ($order['status'] === 'paid') {
        redirect_to_result($orderId, 'success');
    }

    if ($order['status'] !== 'pending_payment') {
        redirect_to_result($orderId, 'failed');
    }

    /*
     * درخواست تایید به درگاه خارج از تراکنش دیتابیس انجام می‌شود
     * تا قفل دیتابیس در زمان انتظار برای پاسخ درگاه نگه داشته نشود.
     */
    $verify = gateway_verify_payment(
        $authority,
        (int)$order['total_amount'],
        $orderId
    );

    if (!$verify['ok']) {
        // خطای ارتباط یا تنظیمات: نتیجه پرداخت نامشخص است، سفارش و موجودی دست‌نخورده می‌ماند.
        if (!empty($verify['retry'])) {
            error_log('PAYMENT VERIFY UNRESOLVED: order ' . $orderId . ' ' . ($verify['error'] ?? ''));
            redirect_to_result($orderId, 'pending');
        }

        $pdo->beginTransaction();

        try {
            $pdo->prepare("UPDATE payments SET status='failed', gateway_response=? WHERE id=? AND status='initiated'")->execute([$verify['error'] ?? '', $payment['id']]);

            $failStmt = $pdo->prepare("UPDATE orders SET status='failed', updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='pending_payment'");
            $failStmt->execute([$orderId]);

            if ($failStmt->rowCount() === 1) {
                // فقط یک‌بار موجودی رزروشده را آزاد می‌کنیم تا callback تکراری موجودی را دوباره زیاد نکند.
                release_order_stock($pdo, $orderId);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('PAYMENT FAILURE UPDATE ERROR: ' . $e->getMessage());
        }

        redirect_to_result($orderId, 'failed');
    }

    /*
     * Verify موفق بوده است؛ سفارش فقط یک‌بار به paid منتقل می‌شود.
     * اگر نهایی‌سازی انجام نشود، پرداخت انجام شده و باید به‌صورت «در حال بررسی» نمایش داده شود.
     */
    $paid = finalize_paid_order(
        $pdo,
        $order,
        (int)$payment['id'],
        (string)$verify['ref_id']
    );

    redirect_to_result($orderId, $paid ? 'success' : 'pending');
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('PAYMENT CALLBACK ERROR: ' . $e->getMessage());
    redirect_to_result($orderId, 'pending');
}
