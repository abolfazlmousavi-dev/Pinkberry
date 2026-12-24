<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

$user = customer_require();
$pdo = db();
$ticketId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = ? AND user_id = ?');
$stmt->execute([$ticketId, $user['id']]);
$ticket = $stmt->fetch();

if (!$ticket) {
    json_response(false, null, 'تیکت مورد نظر یافت نشد.', 404);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($ticket['status'] === 'closed') {
        json_response(false, null, 'این تیکت بسته شده است و هیچ تغییری روی آن مجاز نیست. برای ادامه یک تیکت جدید بسازید.', 422);
    }
    $body = get_json_body();
    $action = trim((string)($body['action'] ?? 'reply'));

    if ($action === 'close' || $action === 'resolved') {
        $pdo->prepare("UPDATE tickets SET status='closed', updated_at=CURRENT_TIMESTAMP WHERE id=? AND user_id=?")->execute([$ticketId,$user['id']]);
        json_response(true, null, 'تیکت بسته شد.');
    }

    $message = trim($body['message'] ?? '');

    if ($message === '') {
        json_response(false, null, 'متن پیام نمی‌تواند خالی باشد.', 422);
    }

    $pdo->prepare(
        "INSERT INTO ticket_replies (ticket_id, sender_type, message) VALUES (?, 'customer', ?)"
    )->execute([$ticketId, $message]);

    $pdo->prepare(
        "UPDATE tickets SET status = 'pending', updated_at = CURRENT_TIMESTAMP WHERE id = ?"
    )->execute([$ticketId]);

    json_response(true, null, 'پاسخ شما ثبت شد.');
}

$repliesStmt = $pdo->prepare(
    'SELECT sender_type, message, created_at
     FROM ticket_replies
     WHERE ticket_id = ?
     ORDER BY created_at ASC'
);
$repliesStmt->execute([$ticketId]);

json_response(true, [
    'ticket' => $ticket,
    'replies' => $repliesStmt->fetchAll(),
]);
