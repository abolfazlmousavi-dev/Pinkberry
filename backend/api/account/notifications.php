<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

$user = customer_require();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = get_json_body();
    $action = trim((string)($body['action'] ?? 'mark_read'));
    if ($action === 'mark_all_read') {
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')
            ->execute([$user['id']]);
        json_response(true, ['unread' => 0]);
    }

    $id = (int)($body['id'] ?? 0);
    if ($id <= 0) json_response(false, null, 'شناسه اعلان نامعتبر است.', 422);
    db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')
        ->execute([$id, $user['id']]);
    json_response(true, ['id' => $id]);
}

$scope = trim((string)($_GET['scope'] ?? 'all'));
$sql = 'SELECT * FROM notifications WHERE user_id = ?';
if ($scope === 'unread') $sql .= ' AND is_read = 0';
$sql .= ' ORDER BY created_at DESC, id DESC';
$stmt = db()->prepare($sql);
$stmt->execute([$user['id']]);
$rows = $stmt->fetchAll();
json_response(true, ['items' => $rows, 'unread' => count(array_filter($rows, static function ($row) {
    return (int)$row['is_read'] === 0;
}))]);
