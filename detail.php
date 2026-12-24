<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

$slug = trim($_GET['slug'] ?? '');
if ($slug === '') {
    json_response(false, null, 'محصول مورد نظر یافت نشد.', 404);
}

$pdo = db();
$stmt = $pdo->prepare('SELECT * FROM products WHERE slug = ? AND is_active = 1');
$stmt->execute([$slug]);
$product = $stmt->fetch();

if (!$product) {
    json_response(false, null, 'محصول مورد نظر یافت نشد یا حذف شده است.', 404);
}

// هر بازدیدکننده برای یک محصول فقط یک بازدید در بازه کوتاه ثبت می‌کند.
// این مانع از شمردن refresh و درخواست‌های تکراری به‌عنوان بازدید واقعی می‌شود.
if (!pb_request_is_bot()) {
    try {
        $visitorHash = pb_visitor_hash();
        $viewStmt = $pdo->prepare(
            "SELECT id FROM product_views
             WHERE product_id = ? AND visitor_hash = ?
               AND viewed_at >= datetime('now', '-30 minutes')
             LIMIT 1"
        );
        $viewStmt->execute([(int)$product['id'], $visitorHash]);
        if (!$viewStmt->fetch()) {
            $pdo->prepare('INSERT INTO product_views (product_id, visitor_hash) VALUES (?, ?)')->execute([(int)$product['id'], $visitorHash]);
            $pdo->prepare('UPDATE products SET view_count = view_count + 1 WHERE id = ?')->execute([$product['id']]);
        }
    } catch (Throwable $e) {
        // آمار محصول نباید مانع نمایش خود محصول شود.
        error_log('PRODUCT ANALYTICS ERROR: ' . $e->getMessage());
    }
}

$imgStmt = $pdo->prepare('SELECT id, image_path, is_primary, sort_order FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC');
$imgStmt->execute([$product['id']]);
$images = $imgStmt->fetchAll();

$finalPrice = round($product['price'] * (100 - $product['discount_percent']) / 100);

json_response(true, [
    'id' => (int)$product['id'],
    'name' => $product['name'],
    'slug' => $product['slug'],
    'description' => $product['description'],
    'price' => (int)$product['price'],
    'discount_percent' => (int)$product['discount_percent'],
    'final_price' => (int)$finalPrice,
    'in_stock' => $product['stock'] > 0,
    'images' => array_map(function ($i) {
        return [
            'id' => (int)$i['id'],
            'path' => $i['image_path'],
            'is_primary' => (int)$i['is_primary'] === 1,
        ];
    }, $images),
]);
