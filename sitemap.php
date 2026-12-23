<?php
// Sitemap پویا: دامنه و مسیر نصب را از درخواست واقعی تشخیص می‌دهد.
header('Content-Type: application/xml; charset=utf-8');
$https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
$scheme = $https ? 'https' : 'http';
$host = preg_replace('/[^a-zA-Z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$base = $scheme . '://' . $host . ($scriptDir === '/' ? '' : $scriptDir);
$pages = ['/', '/products.html', '/about.html', '/contact.html', '/terms.html'];
echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach ($pages as $page) {
    echo '<url><loc>' . htmlspecialchars($base . ($page === '/' ? '/' : $page), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
}
try {
    require_once __DIR__ . '/backend/includes/db.php';
    $products = db()->query('SELECT slug FROM products WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    foreach ($products as $product) {
        echo '<url><loc>' . htmlspecialchars($base . '/product.html?slug=' . rawurlencode($product['slug']), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
    }
} catch (Throwable $e) {
    error_log('SITEMAP PRODUCT QUERY ERROR: ' . $e->getMessage());
}
echo '</urlset>';
