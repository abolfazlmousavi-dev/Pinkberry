<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

$pdo = db();

$category = trim($_GET['category'] ?? '');
$search   = trim($_GET['q'] ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));
$minPrice = max(0, (int)($_GET['min_price'] ?? 0));
$maxPrice = max(0, (int)($_GET['max_price'] ?? 0));
$perPage  = 24;
$offset   = ($page - 1) * $perPage;

$where = ['p.is_active = 1'];
$params = [];

if ($category !== '') {
    $where[] = 'c.slug = ?';
    $params[] = $category;
}
if ($search !== '') {
    // جستجو فقط به نام محدود نیست؛ دسته‌بندی و توضیحات هم بررسی می‌شوند
    // تا عباراتی مثل «گردنبند» نتایج مرتبط بیشتری برگردانند.
    $where[] = '(p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ?)';
    $term = '%' . $search . '%';
    $params[] = $term; $params[] = $term; $params[] = $term;
}
if ($minPrice > 0) { $where[] = 'ROUND(p.price * (100 - p.discount_percent) / 100) >= ?'; $params[] = $minPrice; }
if ($maxPrice > 0) { $where[] = 'ROUND(p.price * (100 - p.discount_percent) / 100) <= ?'; $params[] = $maxPrice; }

$whereSql = implode(' AND ', $where);

$sql = "SELECT p.id, p.name, p.slug, p.price, p.discount_percent, p.stock,
               (SELECT image_path FROM product_images pi WHERE pi.product_id = p.id
                ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS image
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE $whereSql
        ORDER BY p.created_at DESC
        LIMIT $perPage OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

foreach ($products as &$p) {
    $final = round($p['price'] * (100 - $p['discount_percent']) / 100);
    $p['final_price'] = (int)$final;
    $p['price'] = (int)$p['price'];
    $p['discount_percent'] = (int)$p['discount_percent'];
    $p['in_stock'] = $p['stock'] > 0;
    unset($p['stock']);
}

json_response(true, $products);
