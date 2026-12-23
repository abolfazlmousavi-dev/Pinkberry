<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_require();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET' && !isset($_GET['id'])) {
    $filter = $_GET['status'] ?? 'all';

    $sql = 'SELECT t.*, u.first_name, u.last_name, u.mobile
            FROM tickets t
            JOIN users u ON u.id = t.user_id';

    $params = [];

    if (in_array($filter, ['open', 'pending', 'answered', 'closed'], true)) {
        $sql .= ' WHERE t.status = ?';
        $params[] = $filter;
    }

    $sql .= ' ORDER BY t.updated_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    json_response(true, $stmt->fetchAll());
}

if ($method === 'GET' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];

    $stmt = $pdo->prepare(
        'SELECT t.*, u.first_name, u.last_name, u.mobile
         FROM tickets t
         JOIN users u ON u.id = t.user_id
         WHERE t.id = ?'
    );
    $stmt->execute([$id]);

    $ticket = $stmt->fetch();

    if (!$ticket) {
        json_response(false, null, 'تیکت یافت نشد.', 404);
    }
    $replies = $pdo->prepare(
        'SELECT sender_type, message, created_at
         FROM ticket_replies
         WHERE ticket_id = ?
         ORDER BY created_at ASC'
    );
    $replies->execute([$id]);

    $ticket['replies'] = $replies->fetchAll();

    json_response(true, $ticket);
}

if ($method === 'POST') {
    $body = get_json_body();

    $id = (int)($body['id'] ?? 0);
    $action = $body['action'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = ?');
    $stmt->execute([$id]);

    $ticket = $stmt->fetch();

    if (!$ticket) {
        json_response(false, null, 'تیکت یافت نشد.', 404);
    }
    if ($ticket['status'] === 'closed') {
        json_response(false, null, 'تیکت بسته شده است و هیچ تغییری روی آن مجاز نیست.', 422);
    }

    if ($action === 'reply') {
        $message = trim($body['message'] ?? '');

        if ($message === '') {
            json_response(false, null, 'متن پاسخ نمی‌تواند خالی باشد.', 422);
        }
        $pdo->prepare(
            'INSERT INTO ticket_replies
             (ticket_id, sender_type, admin_id, message)
             VALUES (?, \'admin\', ?, ?)'
        )->execute([
            $id,
            $admin['id'],
            $message
        ]);

        $pdo->prepare(
            'UPDATE tickets SET status = \'answered\' WHERE id = ?'
        )->execute([$id]);

        $pdo->prepare(
            'INSERT INTO notifications
             (user_id, type, title, message, related_ticket_id)
             VALUES (?, \'ticket\', \'پاسخ جدید به تیکت شما\', ?, ?)'
        )->execute([
            $ticket['user_id'],
            $message,
            $id
        ]);

        admin_log(
            (int)$admin['id'],
            'پاسخ به تیکت',
            "ticket_id=$id"
        );

        json_response(true, null, 'پاسخ ارسال شد.');
    }

    if ($action === 'update_status') {
        $newStatus = $body['status'] ?? '';

        if (!in_array($newStatus, ['open', 'pending', 'answered', 'closed'], true)) {
            json_response(false, null, 'وضعیت نامعتبر است.', 422);
        }
        $pdo->prepare(
            'UPDATE tickets SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([
            $newStatus,
            $id
        ]);

        admin_log(
            (int)$admin['id'],
            'تغییر وضعیت تیکت',
            "ticket_id=$id,status=$newStatus"
        );

        json_response(true, null, 'وضعیت تیکت به‌روزرسانی شد.');
    }

    json_response(false, null, 'عملیات نامعتبر است.', 422);
}

json_response(false, null, 'روش درخواست پشتیبانی نمی‌شود.', 405);
