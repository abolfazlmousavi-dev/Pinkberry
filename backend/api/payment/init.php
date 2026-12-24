<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';
require_once __DIR__ . '/../../includes/payment_gateway.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

$user = customer_require();
$body = get_json_body();
$orderId = (int)($body['order_id'] ?? 0);

$pdo = db();

$stmt = $pdo->prepare(
    "SELECT * FROM orders
     WHERE id = ? AND user_id = ? AND status = 'pending_payment'"
);
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    json_response(false, null, 'سفارش مورد نظر یافت نشد یا قبلاً پردازش شده است.', 404);
}

$amount = (int)$order['total_amount'];

// سفارش در callback از روی شناسه پیگیری درگاه (trackId) پیدا می‌شود،
// بنابراین آدرس بازگشت بدون پارامتر اضافه ارسال می‌شود.
$result = gateway_request_payment(
    $amount,
    'پرداخت سفارش #' . $orderId,
    PAYMENT_CALLBACK_URL,
    $orderId
);

if (!$result['ok']) {
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO payments (order_id, amount, status, gateway_response) VALUES (?, ?, 'failed', ?)")->execute([$orderId, $amount, $result['error'] ?? '']);

        $failStmt = $pdo->prepare("UPDATE orders SET status='failed', updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='pending_payment'");
        $failStmt->execute([$orderId]);

        // اگر شروع پرداخت از همان ابتدا شکست خورد، موجودی رزروشده فقط یک‌بار آزاد می‌شود.
        if ($failStmt->rowCount() === 1) {
            $itemsStmt = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL');
            $itemsStmt->execute([$orderId]);
            foreach ($itemsStmt->fetchAll() as $item) {
                $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?')->execute([(int)$item['quantity'], (int)$item['product_id']]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('PAYMENT INIT FAILURE ROLLBACK ERROR: '.$e->getMessage());
    }

    json_response(
        false,
        null,
        'اتصال به درگاه پرداخت با خطا مواجه شد. لطفاً دوباره تلاش کنید.',
        502
    );
}

$pdo->prepare(
    "INSERT INTO payments (order_id, amount, authority, status)
     VALUES (?, ?, ?, 'initiated')"
)->execute([
    $orderId,
    $amount,
    $result['authority']
]);

json_response(true, [
    'pay_url' => $result['pay_url']
]);