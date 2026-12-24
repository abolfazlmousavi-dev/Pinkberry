<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

$user = customer_require();
$orderId = (int)($_GET['id'] ?? 0);

$pdo = db();
// شرط user_id = ? تضمین می‌کند مشتری فقط سفارش خودش را ببیند
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND user_id = ?');
$stmt->execute([$orderId, $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    json_response(false, null, 'سفارش مورد نظر یافت نشد.', 404);
}

$itemsStmt = $pdo->prepare('SELECT product_name, unit_price, quantity FROM order_items WHERE order_id = ?');
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll();

json_response(true, [
    'id' => $order['id'],
    'status' => $order['status'],
    'total_amount' => (int)$order['total_amount'],
    'tracking_code' => $order['tracking_code'],
    'tracking_url' => $order['tracking_url'],
    'ship_first_name' => $order['ship_first_name'],
    'ship_last_name' => $order['ship_last_name'],
    'ship_mobile' => $order['ship_mobile'],
    'ship_province' => $order['ship_province'],
    'ship_city' => $order['ship_city'],
    'ship_address_detail' => $order['ship_address_detail'],
    'created_at' => $order['created_at'],
    'items' => $items,
]);
