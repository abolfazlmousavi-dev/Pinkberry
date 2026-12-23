<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

admin_require();
$pdo = db();
$displayTimezone = new DateTimeZone(getenv('APP_TIMEZONE') ?: 'Asia/Tehran');
$nowLocal = new DateTimeImmutable('now', $displayTimezone);
$utc = new DateTimeZone('UTC');

function count_query(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

$todayStartLocal = $nowLocal->setTime(0, 0, 0);
$tomorrowStartLocal = $todayStartLocal->modify('+1 day');
// هفته در تقویم فارسی از شنبه شروع می‌شود.
$daysSinceSaturday = ((int)$todayStartLocal->format('w') + 1) % 7;
$weekStartLocal = $todayStartLocal->modify('-' . $daysSinceSaturday . ' days');
$monthStartLocal = $nowLocal->modify('first day of this month')->setTime(0, 0, 0);

$toUtc = static fn(DateTimeImmutable $d): string => $d->setTimezone($utc)->format('Y-m-d H:i:s');
$todayStartUtc = $toUtc($todayStartLocal);
$tomorrowStartUtc = $toUtc($tomorrowStartLocal);
$weekStartUtc = $toUtc($weekStartLocal);
$monthStartUtc = $toUtc($monthStartLocal);
$onlineCutoffUtc = (new DateTimeImmutable('now', $utc))->modify('-90 seconds')->format('Y-m-d H:i:s');

$paidStatuses = "('paid','preparing','shipped','delivered')";

$stats = [
    // هر بازدیدکننده یکتا یک بار شمرده می‌شود؛ بازدید چند صفحه توسط یک نفر
    // دیگر چند بازدید مصنوعی ایجاد نمی‌کند.
    'visits_today' => count_query($pdo, 'SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE visited_at >= ? AND visited_at < ?', [$todayStartUtc, $tomorrowStartUtc]),
    'visits_week' => count_query($pdo, 'SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE visited_at >= ?', [$weekStartUtc]),
    'visits_month' => count_query($pdo, 'SELECT COUNT(DISTINCT visitor_hash) FROM site_visits WHERE visited_at >= ?', [$monthStartUtc]),
    'visits_total' => count_query($pdo, 'SELECT COUNT(DISTINCT visitor_hash) FROM site_visits'),
    'visitors_online' => count_query($pdo, 'SELECT COUNT(*) FROM visitor_presence WHERE last_seen_at >= ?', [$onlineCutoffUtc]),
    'users_total' => count_query($pdo, 'SELECT COUNT(*) FROM users WHERE is_active = 1'),
    'orders_total' => count_query($pdo, "SELECT COUNT(*) FROM orders WHERE status IN $paidStatuses"),
    'orders_today' => count_query($pdo, "SELECT COUNT(*) FROM orders WHERE status IN $paidStatuses AND created_at >= ? AND created_at < ?", [$todayStartUtc, $tomorrowStartUtc]),
    'orders_week' => count_query($pdo, "SELECT COUNT(*) FROM orders WHERE status IN $paidStatuses AND created_at >= ?", [$weekStartUtc]),
    'orders_month' => count_query($pdo, "SELECT COUNT(*) FROM orders WHERE status IN $paidStatuses AND created_at >= ?", [$monthStartUtc]),
    'total_revenue' => (int)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE status IN $paidStatuses")->fetchColumn(),
];

$stats['timezone'] = $displayTimezone->getName();
$stats['online_cutoff_seconds'] = 90;
json_response(true, $stats);
