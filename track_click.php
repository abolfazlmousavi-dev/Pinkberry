<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

$body = get_json_body();
$productId = (int)($body['product_id'] ?? 0);

if ($productId > 0) {
    db()->prepare('UPDATE products SET click_count = click_count + 1 WHERE id = ?')->execute([$productId]);
}

json_response(true);
