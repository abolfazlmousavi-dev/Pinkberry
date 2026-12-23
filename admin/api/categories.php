<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_require();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    json_response(true, $pdo->query('SELECT * FROM categories ORDER BY name ASC')->fetchAll());
}

if ($method === 'POST') {
    $body = get_json_body();
    $name = trim($body['name'] ?? '');
    $imagePath = trim((string)($body['image_path'] ?? ''));
    if ($name === '') {
        json_response(false, null, 'نام دسته‌بندی الزامی است.', 422);
    }
    $id = (int)($body['id'] ?? 0);
    $slug = trim((string)($body['slug'] ?? ''));
    if ($slug === '') $slug = 'category-' . substr(md5(uniqid('', true)), 0, 10);
    if ($id > 0) {
        // ویرایش دسته‌بندی بدون تغییر شناسه محصولات انجام می‌شود.
        $stmt = $pdo->prepare('UPDATE categories SET name=?, image_path=? WHERE id=?');
        $stmt->execute([$name, $imagePath !== '' ? $imagePath : null, $id]);
        admin_log((int)$admin['id'], 'ویرایش دسته‌بندی', 'id=' . $id);
        json_response(true, ['id' => $id, 'slug' => $slug]);
    }
    $stmt = $pdo->prepare('INSERT INTO categories (name, slug, image_path) VALUES (?,?,?)');
    $stmt->execute([$name, $slug, $imagePath !== '' ? $imagePath : null]);
    admin_log((int)$admin['id'], 'افزودن دسته‌بندی', $name);
    json_response(true, ['id' => $pdo->lastInsertId(), 'slug' => $slug]);
}

if ($method === 'DELETE') {
    $body = get_json_body();
    $id = (int)($body['id'] ?? 0);
    $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
    admin_log((int)$admin['id'], 'حذف دسته‌بندی', 'id=' . $id);
    json_response(true);
}

json_response(false, null, 'روش درخواست پشتیبانی نمی‌شود.', 405);
