<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

$body = get_json_body();
$page = pb_normalize_page((string)($body['page'] ?? '/'));

$pdo = db();

if (pb_request_is_bot()) {
    json_response(true, ['counted' => false]);
}

$visitorHash = pb_visitor_hash();
$isNewVisit = false;
// برای آمار بازدید، هر بازدیدکننده در هر روز فقط یک بار شمرده می‌شود؛
// تغییر صفحه یا باز کردن چند صفحه دیگر باعث افزایش مصنوعی عدد نمی‌شود.
$recent = $pdo->prepare(
    "SELECT id FROM site_visits
     WHERE visitor_hash = ? AND visited_at >= datetime('now', 'start of day')
     LIMIT 1"
);
$recent->execute([$visitorHash]);
if (!$recent->fetch()) {
    $pdo->prepare('INSERT INTO site_visits (visitor_hash, page) VALUES (?, ?)')->execute([$visitorHash, $page]);
    $isNewVisit = true;
}

pb_mark_presence($pdo, $visitorHash, $page);

json_response(true, ['counted' => $isNewVisit]);
