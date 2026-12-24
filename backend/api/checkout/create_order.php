<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, null, 'روش درخواست نامعتبر است.', 405);
}

$user = customer_require();
$body = get_json_body();

$items = $body['items'] ?? []; // [{product_id, quantity}]
$address = $body['address'] ?? [];
$termsAccepted = (bool)($body['terms_accepted'] ?? false);

if (!$termsAccepted) {
    json_response(false, null, 'برای ادامه باید قوانین و شرایط خرید را بپذیرید.', 422);
}

if (!is_array($items) || count($items) === 0) {
    json_response(false, null, 'سبد خرید شما خالی است.', 422);
}

if (!is_array($address)) {
    json_response(false, null, 'اطلاعات ارسال نامعتبر است.', 422);
}

$firstName = trim((string)($address['first_name'] ?? ''));
$lastName  = trim((string)($address['last_name'] ?? ''));
$mobile    = trim((string)($address['mobile'] ?? ''));
$province  = trim((string)($address['province'] ?? ''));
$city      = trim((string)($address['city'] ?? ''));
$postalCode = preg_replace('/[^0-9]/', '', strtr((string)($address['postal_code'] ?? ''), '۰۱۲۳۴۵۶۷۸۹', '0123456789'));
$detail    = trim((string)($address['address_detail'] ?? ''));

$lat = isset($address['lat']) && $address['lat'] !== ''
    ? (float)$address['lat']
    : null;

$lng = isset($address['lng']) && $address['lng'] !== ''
    ? (float)$address['lng']
    : null;

if (
    $firstName === '' ||
    $lastName === '' ||
    $mobile === '' ||
    $province === '' ||
    $city === '' ||
    !preg_match('/^\d{10}$/', $postalCode) ||
    $detail === ''
) {
    json_response(false, null, 'لطفاً اطلاعات ارسال را به‌طور کامل وارد کنید.', 422);
}

/*
 * اگر یک محصول چند بار از سمت کلاینت ارسال شده باشد،
 * تعدادها را با هم تجمیع می‌کنیم تا موجودی و مبلغ دوبار محاسبه نشود.
 */
$normalizedItems = [];

foreach ($items as $item) {
    if (!is_array($item)) {
        json_response(false, null, 'اطلاعات یکی از محصولات سبد خرید نامعتبر است.', 422);
    }

    $productId = (int)($item['product_id'] ?? 0);
    $qty = (int)($item['quantity'] ?? 0);

    if ($productId <= 0 || $qty <= 0) {
        json_response(false, null, 'اطلاعات یکی از محصولات سبد خرید نامعتبر است.', 422);
    }

    if (!isset($normalizedItems[$productId])) {
        $normalizedItems[$productId] = 0;
    }

    $normalizedItems[$productId] += $qty;

    // جلوگیری از مقادیر غیرعادی و بیش از ظرفیت منطقی سفارش
    if ($normalizedItems[$productId] > 100000) {
        json_response(false, null, 'تعداد محصول در سبد خرید بیش از حد مجاز است.', 422);
    }
}

if (empty($normalizedItems)) {
    json_response(false, null, 'سبد خرید شما خالی است.', 422);
}

$pdo = db();
$pdo->beginTransaction();

try {
    // ------------------------------------------------
    // محاسبه معتبر و امن قیمت‌ها فقط از روی دیتابیس
    // هیچ قیمتی که از سمت کلاینت ارسال شود پذیرفته نمی‌شود.
    // ------------------------------------------------
    $orderItems = [];
    $total = 0;

    foreach ($normalizedItems as $productId => $qty) {
        $stmt = $pdo->prepare(
            'SELECT * FROM products
             WHERE id = ? AND is_active = 1
             '
        );
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if (!$product) {
            throw new RuntimeException('یکی از محصولات سبد خرید دیگر موجود نیست.');
        }

        if ((int)$product['stock'] < $qty) {
            throw new RuntimeException(
                'موجودی محصول «' . $product['name'] . '» کافی نیست.'
            );
        }

        $unitPrice = round(
            $product['price'] *
            (100 - $product['discount_percent']) /
            100
        );

        $total += $unitPrice * $qty;

        $orderItems[] = [
            'product_id' => $product['id'],
            'product_name' => $product['name'],
            'unit_price' => $unitPrice,
            'quantity' => $qty,
        ];
    }

    if ($total <= 0) {
        throw new RuntimeException('مبلغ سفارش نامعتبر است.');
    }

    $orderStmt = $pdo->prepare(
        'INSERT INTO orders (
            user_id,
            status,
            total_amount,
            terms_accepted_at,
            ship_first_name,
            ship_last_name,
            ship_mobile,
            ship_province,
            ship_city,
            ship_address_detail,
            ship_postal_code,
            ship_lat,
            ship_lng
        )
        VALUES (?,?,?,CURRENT_TIMESTAMP,?,?,?,?,?,?,?,?,?)'
    );

    $orderStmt->execute([
        $user['id'],
        'pending_payment',
        $total,
        $firstName,
        $lastName,
        $mobile,
        $province,
        $city,
        $detail,
        $postalCode,
        $lat,
        $lng,
    ]);

    $orderId = (int)$pdo->lastInsertId();

    $itemStmt = $pdo->prepare(
        'INSERT INTO order_items (
            order_id,
            product_id,
            product_name,
            unit_price,
            quantity
        ) VALUES (?,?,?,?,?)'
    );

    $stockStmt = $pdo->prepare(
        'UPDATE products
         SET stock = stock - ?
         WHERE id = ? AND stock >= ?'
    );

    foreach ($orderItems as $oi) {
        $itemStmt->execute([
            $orderId,
            $oi['product_id'],
            $oi['product_name'],
            $oi['unit_price'],
            $oi['quantity'],
        ]);

        // رزرو موجودی برای این سفارش
        $stockStmt->execute([
            $oi['quantity'],
            $oi['product_id'],
            $oi['quantity'],
        ]);

        if ($stockStmt->rowCount() !== 1) {
            throw new RuntimeException(
                'موجودی محصول «' . $oi['product_name'] . '» دیگر کافی نیست.'
            );
        }
    }

    // ذخیره/به‌روزرسانی آدرس پیش‌فرض حساب کاربری
    // بدون تأثیر روی اطلاعات ذخیره‌شده داخل سفارش‌های قبلی
    $existingAddr = $pdo->prepare(
        'SELECT id
         FROM addresses
         WHERE user_id = ? AND is_default = 1
         LIMIT 1'
    );
    $existingAddr->execute([$user['id']]);
    $addrRow = $existingAddr->fetch();

    if ($addrRow) {
        $upd = $pdo->prepare(
            'UPDATE addresses
             SET first_name=?,
                 last_name=?,
                 mobile=?,
                 province=?,
                 city=?,
                 address_detail=?,
                 postal_code=?,
                 lat=?,
                 lng=?
             WHERE id=?'
        );

        $upd->execute([
            $firstName,
            $lastName,
            $mobile,
            $province,
            $city,
            $detail,
            $postalCode,
            $lat,
            $lng,
            $addrRow['id'],
        ]);
    } else {
        $ins = $pdo->prepare(
            'INSERT INTO addresses (
                user_id,
                first_name,
                last_name,
                mobile,
                province,
                city,
                address_detail,
                postal_code,
                lat,
                lng,
                is_default
            )
            VALUES (?,?,?,?,?,?,?,?,?,?,1)'
        );

        $ins->execute([
            $user['id'],
            $firstName,
            $lastName,
            $mobile,
            $province,
            $city,
            $detail,
            $postalCode,
            $lat,
            $lng,
        ]);
    }

    $pdo->commit();

    json_response(true, [
        'order_id' => $orderId,
        'total_amount' => (int)$total,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof RuntimeException) {
        json_response(false, null, $e->getMessage(), 422);
    }

    error_log('CREATE ORDER ERROR: ' . $e->getMessage());

    json_response(
        false,
        null,
        'خطا در ثبت سفارش. لطفاً دوباره تلاش کنید.',
        500
    );
}
