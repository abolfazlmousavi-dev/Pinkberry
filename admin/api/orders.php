<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_require();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

// فقط سفارش‌های واقعا پرداخت‌شده در صف اصلی پیگیری نمایش داده می‌شوند
const FULFILLABLE_STATUSES = ['paid', 'preparing', 'shipped', 'delivered'];

if ($method === 'GET' && !isset($_GET['id'])) {
    $placeholders = implode(',', array_fill(0, count(FULFILLABLE_STATUSES), '?'));

    $stmt = $pdo->prepare(
        "SELECT o.*, u.mobile AS customer_mobile
         FROM orders o
         JOIN users u ON u.id = o.user_id
         WHERE o.status IN ($placeholders)
         ORDER BY CASE o.status WHEN 'paid' THEN 0 WHEN 'preparing' THEN 1 WHEN 'shipped' THEN 2 WHEN 'delivered' THEN 3 ELSE 4 END, o.created_at DESC"
    );

    $stmt->execute(FULFILLABLE_STATUSES);
    json_response(true, $stmt->fetchAll());
}

if ($method === 'GET' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];

    $stmt = $pdo->prepare(
        'SELECT o.*, u.mobile AS customer_mobile
         FROM orders o
         JOIN users u ON u.id = o.user_id
         WHERE o.id = ?'
    );

    $stmt->execute([$id]);

    $order = $stmt->fetch();

    if (!$order) {
        json_response(false, null, 'سفارش یافت نشد.', 404);
    }

    $items = $pdo->prepare(
        'SELECT oi.product_name, oi.unit_price, oi.quantity,
                p.id AS product_id, p.slug AS product_slug,
                (SELECT pi.image_path FROM product_images pi WHERE pi.product_id=p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS product_image
         FROM order_items oi
         LEFT JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = ?'
    );

    $items->execute([$id]);
    $order['items'] = $items->fetchAll();

    json_response(true, $order);
}

if ($method === 'POST') {
    $body = get_json_body();

    $orderId = (int)($body['id'] ?? 0);
    $action = $body['action'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);

    $order = $stmt->fetch();

    if (!$order) {
        json_response(false, null, 'سفارش یافت نشد.', 404);
    }

    if ($action === 'update_status') {
        $newStatus = $body['status'] ?? '';

        $allowed = ['preparing', 'shipped', 'delivered'];

        if (!in_array($newStatus, $allowed, true)) {
            json_response(false, null, 'وضعیت انتخاب‌شده نامعتبر است.', 422);
        }

        $pdo->prepare(
            'UPDATE orders SET status = ? WHERE id = ?'
        )->execute([
            $newStatus,
            $orderId
        ]);

        $labels = [
            'preparing' => 'در حال آماده‌سازی',
            'shipped' => 'ارسال‌شده',
            'delivered' => 'تحویل‌شده'
        ];

        $pdo->prepare(
            'INSERT INTO notifications
             (user_id, type, title, message, related_order_id)
             VALUES (?, \'order\', ?, ?, ?)'
        )->execute([
            $order['user_id'],
            'به‌روزرسانی وضعیت سفارش',
            'سفارش شما به وضعیت «' . $labels[$newStatus] . '» تغییر یافت.',
            $orderId
        ]);

        admin_log(
            (int)$admin['id'],
            'تغییر وضعیت سفارش',
            "order_id=$orderId,status=$newStatus"
        );

        json_response(true, null, 'وضعیت سفارش به‌روزرسانی شد.');
    }

    if ($action === 'set_tracking_code') {
        $code = trim($body['tracking_code'] ?? '');
        $url = trim($body['tracking_url'] ?? '');

        if ($code === '') {
            json_response(false, null, 'کد رهگیری نمی‌تواند خالی باشد.', 422);
        }

        // کد رهگیری فقط به سفارش و مشتری مرتبط ذخیره می‌شود؛ هیچ‌گاه عمومی نمی‌شود.
        $pdo->prepare(
            'UPDATE orders
             SET tracking_code = ?, tracking_url = ?
             WHERE id = ?'
        )->execute([
            $code,
            $url ?: null,
            $orderId
        ]);

        $pdo->prepare(
            'INSERT INTO notifications
             (user_id, type, title, message, related_order_id)
             VALUES (?, \'order\', ?, ?, ?)'
        )->execute([
            $order['user_id'],
            'کد رهگیری مرسوله ثبت شد',
            'کد رهگیری سفارش شما: ' . $code,
            $orderId
        ]);

        admin_log(
            (int)$admin['id'],
            'ثبت کد رهگیری',
            "order_id=$orderId"
        );

        json_response(
            true,
            null,
            'کد رهگیری ثبت و برای مشتری ارسال شد.'
        );
    }

    if ($action === 'send_message') {
        $message = trim($body['message'] ?? '');

        if ($message === '') {
            json_response(false, null, 'متن پیام نمی‌تواند خالی باشد.', 422);
        }

        $pdo->prepare(
            'INSERT INTO notifications
             (user_id, type, title, message, related_order_id)
             VALUES (?, \'order\', \'پیام جدید درباره سفارش شما\', ?, ?)'
        )->execute([
            $order['user_id'],
            $message,
            $orderId
        ]);

        admin_log(
            (int)$admin['id'],
            'ارسال پیام سفارش',
            "order_id=$orderId"
        );

        json_response(true, null, 'پیام برای مشتری ارسال شد.');
    }

    json_response(false, null, 'عملیات نامعتبر است.', 422);
}

json_response(false, null, 'روش درخواست پشتیبانی نمی‌شود.', 405);
