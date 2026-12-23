<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_require();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

$productId = (int)($_POST['product_id'] ?? 0);
$action = trim((string)($_POST['action'] ?? 'upload'));
$pdo = db();

if ($productId <= 0) {
    json_response(false, null, 'اطلاعات ارسالی ناقص است.', 422);
}

$productExists = $pdo->prepare('SELECT id FROM products WHERE id = ?');
$productExists->execute([$productId]);
if (!$productExists->fetch()) {
    json_response(false, null, 'محصول مورد نظر پیدا نشد.', 404);
}

if ($action === 'set_primary') {
    $imageId = (int)($_POST['image_id'] ?? 0);
    if ($imageId <= 0) json_response(false, null, 'شناسه تصویر نامعتبر است.', 422);
    $pdo->beginTransaction();
    try {
        $check = $pdo->prepare('SELECT id FROM product_images WHERE id = ? AND product_id = ?');
        $check->execute([$imageId, $productId]);
        if (!$check->fetch()) {
            $pdo->rollBack();
            json_response(false, null, 'تصویر مورد نظر پیدا نشد.', 404);
        }
        $pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = ?')->execute([$productId]);
        $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?')->execute([$imageId, $productId]);
        $pdo->commit();
        admin_log((int)$admin['id'], 'تغییر تصویر اصلی محصول', 'product_id=' . $productId . ',image_id=' . $imageId);
        json_response(true, ['image_id' => $imageId], 'تصویر اصلی تغییر کرد.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

if ($action === 'delete') {
    $imageId = (int)($_POST['image_id'] ?? 0);
    if ($imageId <= 0) json_response(false, null, 'شناسه تصویر نامعتبر است.', 422);
    $stmt = $pdo->prepare('SELECT * FROM product_images WHERE id = ? AND product_id = ?');
    $stmt->execute([$imageId, $productId]);
    $image = $stmt->fetch();
    if (!$image) json_response(false, null, 'تصویر مورد نظر پیدا نشد.', 404);

    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM product_images WHERE id = ? AND product_id = ?')->execute([$imageId, $productId]);
        $remaining = $pdo->prepare('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
        $remaining->execute([$productId]);
        $next = $remaining->fetch();
        if ($next) {
            $hasPrimary = $pdo->prepare('SELECT id FROM product_images WHERE product_id = ? AND is_primary = 1 LIMIT 1');
            $hasPrimary->execute([$productId]);
            if (!$hasPrimary->fetch()) {
                $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = ?')->execute([$next['id']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $storedPath = basename((string)$image['image_path']);
    $storedFile = __DIR__ . '/../../uploads/products/' . $storedPath;
    if (is_file($storedFile)) @unlink($storedFile);
    admin_log((int)$admin['id'], 'حذف تصویر محصول', 'product_id=' . $productId . ',image_id=' . $imageId);
    json_response(true, ['image_id' => $imageId], 'تصویر حذف شد.');
}

if ($action !== 'upload' || empty($_FILES['image'])) {
    json_response(false, null, 'تصویر برای آپلود ارسال نشده است.', 422);
}

$file = $_FILES['image'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    json_response(false, null, 'خطا در آپلود تصویر.', 422);
}

// اعتبارسنجی واقعی نوع فایل (نه فقط اعتماد به پسوند ارسالی)
$allowedMime = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!isset($allowedMime[$mime])) {
    json_response(false, null, 'فقط تصاویر JPG، PNG یا WEBP مجاز هستند.', 422);
}

if ($file['size'] > 5 * 1024 * 1024) {
    json_response(false, null, 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.', 422);
}

$ext = $allowedMime[$mime];

// نام فایل کاملاً تصادفی — نام اصلی فایل کاربر هرگز مورد اعتماد نیست
$safeName = bin2hex(random_bytes(16)) . '.' . $ext;

$uploadDir = __DIR__ . '/../../uploads/products/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$destination = $uploadDir . $safeName;

if (!move_uploaded_file($file['tmp_name'], $destination)) {
    json_response(false, null, 'ذخیره تصویر با خطا مواجه شد.', 500);
}

$publicPath = 'uploads/products/' . $safeName;

$requestedPrimary = !empty($_POST['is_primary']);
$existingCountStmt = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = ?');
$existingCountStmt->execute([$productId]);
$isPrimary = $requestedPrimary || (int)$existingCountStmt->fetchColumn() === 0;

if ($isPrimary) {
    $pdo->prepare(
        'UPDATE product_images SET is_primary = 0 WHERE product_id = ?'
    )->execute([$productId]);
}

$sortStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM product_images WHERE product_id = ?');
$sortStmt->execute([$productId]);
$sortOrder = (int)$sortStmt->fetchColumn();
$stmt = $pdo->prepare(
    'INSERT INTO product_images (product_id, image_path, is_primary, sort_order)
     VALUES (?,?,?,?)'
);

$stmt->execute([
    $productId,
    $publicPath,
    $isPrimary ? 1 : 0,
    $sortOrder
]);
$imageId = (int)$pdo->lastInsertId();

admin_log(
    (int)$admin['id'],
    'آپلود تصویر محصول',
    'product_id=' . $productId
);

json_response(
    true,
    ['id' => $imageId, 'path' => $publicPath, 'is_primary' => $isPrimary],
    'تصویر با موفقیت آپلود شد.'
);
