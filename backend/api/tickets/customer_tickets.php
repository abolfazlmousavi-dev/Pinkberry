<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

$user = customer_require();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = get_json_body();
    $title = trim($body['title'] ?? '');
    $message = trim($body['message'] ?? '');

    if ($title === '' || $message === '') {
        json_response(false, null, 'لطفاً اطلاعات الزامی را کامل کنید.', 422);
    }

    $stmt = $pdo->prepare(
        "INSERT INTO tickets (user_id, title, message, status) VALUES (?,?,?,'open')"
    );
    $stmt->execute([$user['id'], $title, $message]);

    json_response(
        true,
        ['id' => $pdo->lastInsertId()],
        'تیکت شما با موفقیت ثبت شد.'
    );
}

// GET: لیست تیکت‌های همین مشتری، با فیلتر اختیاری وضعیت
$filter = $_GET['status'] ?? 'all';

$sql = 'SELECT * FROM tickets WHERE user_id = ?';
$params = [$user['id']];

if (in_array($filter, ['open', 'pending', 'answered', 'closed'], true)) {
    $sql .= ' AND status = ?';
    $params[] = $filter;
}

$sql .= ' ORDER BY updated_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

json_response(true, $stmt->fetchAll());