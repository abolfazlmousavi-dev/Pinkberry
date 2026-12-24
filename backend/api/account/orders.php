<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

$user = customer_require();

$stmt = db()->prepare(
    'SELECT id, status, total_amount, tracking_code, created_at FROM orders
     WHERE user_id = ? ORDER BY created_at DESC'
);
$stmt->execute([$user['id']]);
$orders = $stmt->fetchAll();

foreach ($orders as &$o) {
    $o['total_amount'] = (int)$o['total_amount'];
}

json_response(true, $orders);
