<?php
// ==================================================
// لایه دیتابیس مستقل و خودکار
// ==================================================
// دیتابیس پروژه SQLite است و در اولین درخواست به‌صورت خودکار ساخته می‌شود.
// در نتیجه پروژه به مشخصات MySQL هاست وابسته نیست.
require_once __DIR__ . '/../config/database.php';

function pb_migrate_admin_security_tables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, mobile TEXT NULL, email TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, success INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_admin_login_attempts_ip ON admin_login_attempts(ip_address, created_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_admin_login_attempts_email ON admin_login_attempts(email, created_at)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_access_blocks (id INTEGER PRIMARY KEY AUTOINCREMENT, ip_address TEXT NULL, email TEXT NULL, mobile TEXT NULL, user_agent_hash TEXT NULL, reason TEXT NULL, blocked_by_admin_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_admin_blocks_ip ON admin_access_blocks(ip_address)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_admin_blocks_email ON admin_access_blocks(email)");
}

function pb_migrate_analytics_tables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS product_views (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, visitor_hash TEXT NOT NULL, viewed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_product_views_product_time ON product_views(product_id, viewed_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_product_views_visitor_time ON product_views(visitor_hash, viewed_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_site_visits_visitor_page_time ON site_visits(visitor_hash, page, visited_at)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS visitor_presence (visitor_hash TEXT PRIMARY KEY, page TEXT NOT NULL, last_seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_visitor_presence_last_seen ON visitor_presence(last_seen_at)");
}

function pb_repair_product_primaries(PDO $pdo): void
{
    $products = $pdo->query('SELECT DISTINCT product_id FROM product_images')->fetchAll(PDO::FETCH_COLUMN);
    $keepStmt = $pdo->prepare('SELECT id FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC LIMIT 1');
    $clearStmt = $pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = ?');
    $setStmt = $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = ?');
    foreach ($products as $productId) {
        $keepStmt->execute([(int)$productId]);
        $keepId = $keepStmt->fetchColumn();
        if ($keepId === false) continue;
        $clearStmt->execute([(int)$productId]);
        $setStmt->execute([(int)$keepId]);
    }
}

function db(): PDO
{
    static $pdo = null;
    static $initialized = false;

    if ($pdo === null) {
        if (!extension_loaded('pdo_sqlite')) {
            json_db_error();
        }

        $storageDir = dirname(SQLITE_PATH);
        if (!is_dir($storageDir) && !@mkdir($storageDir, 0755, true)) {
            json_db_error();
        }

        try {
            $pdo = new PDO('sqlite:' . SQLITE_PATH, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (Throwable $e) {
            error_log('SQLITE CONNECTION ERROR: ' . $e->getMessage());
            json_db_error();
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        // تنظیمات سبک‌تر SQLite برای پاسخ‌گویی بهتر در درخواست‌های هم‌زمان.
        try {
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA synchronous = NORMAL');
        } catch (Throwable $e) {
            // اگر هاست اجازه WAL نداد، عملکرد عادی ادامه پیدا می‌کند.
        }
    }

    if (!$initialized) {
        $initialized = true;
        try {
            $schemaVersion = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
            // ساختار و مهاجرت‌ها فقط یک‌بار برای هر نسخه دیتابیس اجرا می‌شوند؛
            // اجرای آن‌ها در هر درخواست یکی از عوامل اصلی کندی نسخه قبلی بود.
            if ($schemaVersion < 1) {
                $schemaFile = __DIR__ . '/../database/schema.sql';
                if (!is_readable($schemaFile)) {
                    throw new RuntimeException('schema file unavailable');
                }
                $sql = file_get_contents($schemaFile);
                if ($sql === false || trim($sql) === '') {
                    throw new RuntimeException('schema file empty');
                }
                $pdo->exec($sql);
                pb_migrate_postal_code_columns($pdo);
                pb_migrate_admin_security_tables($pdo);
                pb_migrate_analytics_tables($pdo);
                pb_repair_product_primaries($pdo);
                pb_seed_demo_data($pdo);
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_product_images_product_primary_sort ON product_images(product_id, is_primary, sort_order, id)');
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_orders_status_created ON orders(status, created_at)');
                $pdo->exec('PRAGMA user_version = 1');
            }
        } catch (Throwable $e) {
            error_log('SQLITE SCHEMA/SEED ERROR: ' . $e->getMessage());
            json_db_error();
        }
    }

    return $pdo;
}

function pb_migrate_postal_code_columns(PDO $pdo): void
{
    $columns = [
        'addresses' => 'postal_code',
        'orders' => 'ship_postal_code',
    ];

    foreach ($columns as $table => $column) {
        $exists = false;
        foreach ($pdo->query("PRAGMA table_info($table)") as $info) {
            if ((string)$info['name'] === $column) { $exists = true; break; }
        }
        if (!$exists) {
            $type = $table === 'orders' ? 'ship_postal_code' : 'postal_code';
            $pdo->exec("ALTER TABLE $table ADD COLUMN $type VARCHAR(10) NOT NULL DEFAULT ''");
        }
    }
}

function json_db_error(): void
{
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'در حال حاضر امکان دریافت اطلاعات وجود ندارد. لطفاً چند لحظه بعد دوباره تلاش کنید.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * اطلاعات اولیه نمایشی فروشگاه را فقط زمانی ایجاد می‌کند که دیتابیس خالی باشد.
 * این محصولات کاملاً قابل ویرایش و حذف از پنل مدیریت هستند.
 */
function pb_seed_demo_data(PDO $pdo): void
{
    // دسته‌بندی‌ها و تنظیمات عمومی حتی در دیتابیس‌های قدیمی نیز تکمیل می‌شوند.
    $categories = [
        ['انگشتر', 'rings'], ['گردنبند', 'necklaces'], ['دستبند', 'bracelets'],
        ['ساعت', 'watches'], ['نیم‌ست', 'sets'], ['پیرسینگ', 'piercing'],
        ['سرویس جواهری', 'jewelry-sets'], ['گوشواره', 'earrings']
    ];
    $catStmt = $pdo->prepare('INSERT OR IGNORE INTO categories (name, slug, image_path) VALUES (?,?,?)');
    foreach ($categories as $c) $catStmt->execute([$c[0], $c[1], null]);

    $catMap = [];
    foreach ($pdo->query('SELECT id, slug FROM categories') as $c) $catMap[$c['slug']] = (int)$c['id'];

    $count = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    if ($count === 0) {
    $products = [
        ['انگشتر مینیمال نگین‌دار', 'rings', 1290000, 12], ['انگشتر طلایی کلاسیک', 'rings', 1890000, 8],
        ['گردنبند زنجیری ظریف', 'necklaces', 2190000, 15], ['گردنبند قلب نگین‌دار', 'necklaces', 2490000, 10],
        ['گردنبند مرواریدی زنانه', 'necklaces', 2790000, 7], ['دستبند زنجیری ظریف', 'bracelets', 1590000, 11],
        ['دستبند مرواریدی کلاسیک', 'bracelets', 1990000, 9], ['دستبند سنگ طبیعی', 'bracelets', 1390000, 13],
        ['ساعت مچی زنانه کلاسیک', 'watches', 3490000, 6], ['ساعت مچی مینیمال رزگلد', 'watches', 4290000, 5],
        ['نیم‌ست ظریف مرواریدی', 'sets', 5290000, 4], ['نیم‌ست قلب نگین‌دار', 'sets', 4790000, 5],
        ['پیرسینگ حلقه‌ای ساده', 'piercing', 490000, 20], ['پیرسینگ نگین‌دار ظریف', 'piercing', 690000, 18],
        ['سرویس جواهری کلاسیک', 'jewelry-sets', 11900000, 3], ['سرویس جواهری نگین‌دار', 'jewelry-sets', 14900000, 2],
        ['گوشواره میخی نگین‌دار', 'earrings', 990000, 16], ['گوشواره حلقه‌ای طلایی', 'earrings', 1290000, 14],
        ['گوشواره مرواریدی آویز', 'earrings', 1890000, 8], ['گوشواره گل ظریف', 'earrings', 1490000, 12],
    ];

    $insert = $pdo->prepare('INSERT INTO products (category_id,name,slug,description,price,discount_percent,stock,is_active) VALUES (?,?,?,?,?,?,?,1)');
    foreach ($products as $i => $p) {
        $description = 'محصول نمونه برای نمایش امکانات فروشگاه؛ این اطلاعات از پنل مدیریت قابل ویرایش است.';
        $insert->execute([$catMap[$p[1]], $p[0], $p[1] . '-' . ($i + 1), $description, $p[2], $i % 5 === 0 ? 10 : 0, $p[3]]);
        $productId = (int)$pdo->lastInsertId();
        $image = 'assets/images/demo-products/' . $p[1] . '-' . ($i + 1) . '.svg';
        $pdo->prepare('INSERT INTO product_images (product_id,image_path,is_primary,sort_order) VALUES (?,?,1,0)')->execute([$productId, $image]);
    }
    }

    $settings = [
        'store_name' => 'پینک‌بری',
        'about_text' => 'پینک‌بری یک فروشگاه آنلاین با تمرکز بر زیورآلات و اکسسوری‌های منتخب است. هدف ما ارائه تجربه‌ای مطمئن، شفاف و لذت‌بخش از انتخاب تا دریافت محصول است. این متن از پنل مدیریت قابل ویرایش است.',
        'phone' => '021-00000000', 'mobile' => '09900000000', 'email' => 'info@example.com',
        'address' => 'تهران، آدرس فروشگاه را از پنل مدیریت وارد کنید.', 'instagram' => '', 'telegram' => '',
        'footer_text' => 'فروشگاه آنلاین پینک‌بری؛ تجربه‌ای ساده، زیبا و مطمئن برای خرید.'
    ];
    $set = $pdo->prepare('INSERT OR IGNORE INTO site_settings (setting_key, setting_value) VALUES (?,?)');
    foreach ($settings as $k => $v) $set->execute([$k, $v]);
}
