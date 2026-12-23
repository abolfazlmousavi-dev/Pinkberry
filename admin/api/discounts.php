<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_require();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

$body = get_json_body();
$scope = $body['scope'] ?? ''; // all | products | category
$percent = max(0, min(100, (int)($body['discount_percent'] ?? 0)));

if ($scope === 'all') {
    $pdo->prepare('UPDATE products SET discount_percent = ?')->execute([$percent]);
} elseif ($scope === 'products') {
    $ids = array_map('intval', $body['product_ids'] ?? []);
    if (empty($ids)) {
        json_response(false, null, 'حداقل یک محصول را انتخاب کنید.', 422);
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $pdo->prepare("UPDATE products SET discount_percent = ? WHERE id IN ($placeholders)")
        ->execute([$percent, ...$ids]);
} elseif ($scope === 'category') {
    $categoryId = (int)($body['category_id'] ?? 0);
    if ($categoryId <= 0) {
        json_response(false, null, 'دسته‌بندی نامعتبر است.', 422);
    }
    $pdo->prepare('UPDATE products SET discount_percent = ? WHERE category_id = ?')->execute([$percent, $categoryId]);
} else {
    json_response(false, null, 'محدوده تخفیف نامعتبر است.', 422);
}

admin_log((int)$admin['id'], 'اعمال تخفیف گروهی', "scope=$scope,percent=$percent");
json_response(true, null, 'تخفیف با موفقیت اعمال شد.');
