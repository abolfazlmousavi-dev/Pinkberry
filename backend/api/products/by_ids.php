<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

$ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')));
if (empty($ids)) {
    json_response(true, []);
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = db()->prepare(
    "SELECT p.id, p.name, p.slug, p.price, p.discount_percent, p.stock,
            (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id
             ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS image
     FROM products p WHERE p.id IN ($placeholders) AND p.is_active = 1"
);
$stmt->execute($ids);
$products = $stmt->fetchAll();

foreach ($products as &$p) {
    $p['final_price'] = (int)round($p['price'] * (100 - $p['discount_percent']) / 100);
    $p['price'] = (int)$p['price'];
    $p['in_stock'] = $p['stock'] > 0;
    $p['stock'] = (int)$p['stock'];
}

json_response(true, $products);
