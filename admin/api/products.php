<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_require();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $search = trim($_GET['q'] ?? '');

    $sql = 'SELECT p.*, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id';

    $params = [];

    if ($search !== '') {
        // جستجو بر اساس نام، توضیحات، دسته‌بندی یا شناسه عددی یکتای محصول
        $sql .= ' WHERE (p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ? OR CAST(p.id AS TEXT) = ?)';
        $term = '%' . $search . '%';
        $params[] = $term; $params[] = $term; $params[] = $term; $params[] = $search;
    }

    $sql .= ' ORDER BY p.created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $imageStmt = $pdo->prepare(
        'SELECT id, image_path, is_primary, sort_order
         FROM product_images WHERE product_id = ?
         ORDER BY is_primary DESC, sort_order ASC, id ASC'
    );
    foreach ($rows as &$row) {
        $imageStmt->execute([(int)$row['id']]);
        $row['images'] = $imageStmt->fetchAll();
    }
    unset($row);

    json_response(true, $rows);
}

if ($method === 'POST') {
    $body = get_json_body();

    $id = (int)($body['id'] ?? 0);
    $name = trim($body['name'] ?? '');
    $description = trim($body['description'] ?? '');
    $price = (int)($body['price'] ?? 0);
    $discount = max(0, min(100, (int)($body['discount_percent'] ?? 0)));
    $stock = max(0, (int)($body['stock'] ?? 0));
    $categoryId = !empty($body['category_id']) ? (int)$body['category_id'] : null;
    $isActive = !empty($body['is_active']) ? 1 : 0;

    if ($name === '' || $price <= 0) {
        json_response(false, null, 'نام محصول و قیمت الزامی است.', 422);
    }

    $slug = trim($body['slug'] ?? '')
        ?: preg_replace(
            '/[^a-z0-9\-]/',
            '',
            strtolower(str_replace(' ', '-', $name))
        ) . '-' . substr(md5(uniqid()), 0, 6);

    if ($id > 0) {
        // ویرایش محصول موجود
        $stmt = $pdo->prepare(
            'UPDATE products
             SET name=?, slug=?, description=?, price=?, discount_percent=?,
                 stock=?, category_id=?, is_active=?
             WHERE id=?'
        );

        $stmt->execute([
            $name,
            $slug,
            $description,
            $price,
            $discount,
            $stock,
            $categoryId,
            $isActive,
            $id
        ]);

        admin_log(
            (int)$admin['id'],
            'ویرایش محصول',
            'product_id=' . $id
        );

        json_response(
            true,
            ['id' => $id],
            'محصول با موفقیت ویرایش شد.'
        );
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO products
             (name, slug, description, price, discount_percent, stock, category_id, is_active)
             VALUES (?,?,?,?,?,?,?,?)'
        );

        $stmt->execute([
            $name,
            $slug,
            $description,
            $price,
            $discount,
            $stock,
            $categoryId,
            $isActive
        ]);

        $newId = $pdo->lastInsertId();

        admin_log(
            (int)$admin['id'],
            'افزودن محصول جدید',
            'product_id=' . $newId
        );

        json_response(
            true,
            ['id' => $newId],
            'محصول با موفقیت اضافه شد.'
        );
    }
}

if ($method === 'DELETE') {
    $body = get_json_body();
    $id = (int)($body['id'] ?? 0);

    if ($id <= 0) {
        json_response(false, null, 'شناسه محصول نامعتبر است.', 422);
    }

    // محصول حذف می‌شود اما سفارش‌های تاریخی (order_items) دست‌نخورده باقی می‌مانند
    // چون product_name/unit_price در order_items به‌صورت مستقل ذخیره شده‌اند.
    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);

    admin_log(
        (int)$admin['id'],
        'حذف محصول',
        'product_id=' . $id
    );

    json_response(true, null, 'محصول حذف شد.');
}

json_response(false, null, 'روش درخواست پشتیبانی نمی‌شود.', 405);
