<?php

require_once 'db.php';
require_once 'functions.php';

session_start();
requireAjax();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

/* ─── Common contact fields ─────────────────────────────── */
$mode       = trim($_POST['mode'] ?? 'single');
$firstName  = trim(strip_tags($_POST['first_name']      ?? ''));
$lastName   = trim(strip_tags($_POST['last_name']       ?? ''));
$rawEmail   = trim($_POST['email']                      ?? '');
$phone      = trim(strip_tags($_POST['phone']           ?? ''));
$address    = trim(strip_tags($_POST['delivery_address']?? ''));
$city       = trim(strip_tags($_POST['city']            ?? ''));
$country    = trim(strip_tags($_POST['country']         ?? 'Kenya'));
$payment    = trim(strip_tags($_POST['payment_method']  ?? ''));
$notes      = trim(strip_tags($_POST['notes']           ?? ''));

/* ─── Validate contact ──────────────────────────────────── */
if (strlen($firstName) < 2) {
    jsonResponse(false, 'First name is required.', [], 422);
}
if (strlen($lastName) < 2) {
    jsonResponse(false, 'Last name is required.', [], 422);
}
$email = sanitizeEmail($rawEmail);
if (!$email) {
    jsonResponse(false, 'A valid email address is required.', [], 422);
}
if (strlen($phone) < 7) {
    jsonResponse(false, 'A valid phone number is required.', [], 422);
}
if (strlen($address) < 5) {
    jsonResponse(false, 'Delivery address is required.', [], 422);
}
if (strlen($city) < 2) {
    jsonResponse(false, 'City is required.', [], 422);
}

$allowedPayment = ['mpesa','bank_transfer','lpo','cash_on_delivery','card',''];
if (!in_array($payment, $allowedPayment, true)) {
    $payment = 'mpesa';
}
$country = strlen($country) < 2 ? 'Kenya' : substr($country, 0, 80);

/* ─── Identify cart owner ───────────────────────────────── */
$userId    = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$cartToken = $userId ? ($_COOKIE['cart_token'] ?? null) : ($_COOKIE['cart_token'] ?? null);

/* ─── Build items array ─────────────────────────────────── */
$orderItems = [];  // [['product_id','product_name','quantity','unit_price','line_total']]

if ($mode === 'single') {
    /* ── MODE A: single product ── */
    $productId = (int)($_POST['product_id'] ?? 0);
    $quantity  = max(1, min(999, (int)($_POST['quantity'] ?? 1)));
    $unitPrice = round((float)($_POST['unit_price'] ?? 0), 2);

    if ($productId < 1) {
        jsonResponse(false, 'Invalid product.', [], 422);
    }
    if ($unitPrice <= 0) {
        jsonResponse(false, 'Invalid product price.', [], 422);
    }

    /* Verify product is still active and in stock */
    try {
        $pCheck = $pdo->prepare("
            SELECT id, name, price, stock_qty
            FROM products
            WHERE id = :id AND is_active = 1 AND deleted_at IS NULL
            LIMIT 1
        ");
        $pCheck->execute([':id' => $productId]);
        $prod = $pCheck->fetch();
    } catch (PDOException $e) {
        error_log('[PlaceOrder-single] ' . $e->getMessage());
        jsonResponse(false, 'Could not verify product. Please try again.', [], 500);
    }

    if (!$prod) {
        jsonResponse(false, 'Product not found or no longer available.', [], 404);
    }
    if ((int)$prod['stock_qty'] < $quantity) {
        $avail = (int)$prod['stock_qty'];
        jsonResponse(false, $avail === 0
            ? 'This product is out of stock.'
            : "Only {$avail} unit(s) available.", [], 409);
    }

    /* Use the live DB price (not the POST price) to prevent tampering */
    $safePrice = round((float)$prod['price'], 2);

    $orderItems[] = [
        'product_id'   => $productId,
        'product_name' => $prod['name'],
        'quantity'     => $quantity,
        'unit_price'   => $safePrice,
        'line_total'   => round($safePrice * $quantity, 2),
    ];

} else {
    /* ── MODE B: full cart ── */
    try {
        if ($userId) {
            $stmt = $pdo->prepare("
                SELECT c.product_id, c.quantity,
                       p.name, p.price, p.stock_qty
                FROM cart c
                JOIN products p ON p.id = c.product_id
                WHERE c.user_id = :uid
                  AND p.is_active = 1 AND p.deleted_at IS NULL
            ");
            $stmt->execute([':uid' => $userId]);
        } elseif ($cartToken) {
            $stmt = $pdo->prepare("
                SELECT c.product_id, c.quantity,
                       p.name, p.price, p.stock_qty
                FROM cart c
                JOIN products p ON p.id = c.product_id
                WHERE c.cart_token = :tok AND c.user_id IS NULL
                  AND p.is_active = 1 AND p.deleted_at IS NULL
            ");
            $stmt->execute([':tok' => $cartToken]);
        } else {
            jsonResponse(false, 'Your cart is empty.', [], 422);
        }
        $cartRows = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[PlaceOrder-cart] ' . $e->getMessage());
        jsonResponse(false, 'Could not read cart. Please try again.', [], 500);
    }

    if (empty($cartRows)) {
        jsonResponse(false, 'Your cart is empty.', [], 422);
    }

    foreach ($cartRows as $row) {
        if ((int)$row['stock_qty'] < (int)$row['quantity']) {
            jsonResponse(false,
                '"' . htmlspecialchars($row['name']) . '" has insufficient stock. Please update your cart.',
                ['product_name' => $row['name']], 409);
        }
        $safePrice = round((float)$row['price'], 2);
        $orderItems[] = [
            'product_id'   => (int)$row['product_id'],
            'product_name' => $row['name'],
            'quantity'     => (int)$row['quantity'],
            'unit_price'   => $safePrice,
            'line_total'   => round($safePrice * (int)$row['quantity'], 2),
        ];
    }
}

/* ─── Calculate totals ──────────────────────────────────── */
$subtotal = array_sum(array_column($orderItems, 'line_total'));
$shipping  = 0.00;  // free shipping — adjust to your rules
$tax       = 0.00;  // VAT — set to e.g. round($subtotal * 0.16, 2) for Kenya 16% VAT
$total     = round($subtotal + $shipping + $tax, 2);

/* ─── Generate order reference ──────────────────────────── */
$reference = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

/* ─── Persist order + items (one transaction) ───────────── */
try {
    $pdo->beginTransaction();

    /* 1. Insert order header */
    $oStmt = $pdo->prepare("
        INSERT INTO orders
            (user_id, reference, customer_name, customer_email, customer_phone,
             delivery_address, city, country,
             subtotal, tax_amount, shipping_amount, total_amount,
             status, payment_status, payment_method, notes, created_at, updated_at)
        VALUES
            (:uid, :ref, :name, :email, :phone,
             :addr, :city, :country,
             :sub, :tax, :ship, :total,
             'pending', 'unpaid', :pay, :notes, NOW(), NOW())
    ");
    $oStmt->execute([
        ':uid'     => $userId,
        ':ref'     => $reference,
        ':name'    => substr($firstName . ' ' . $lastName, 0, 120),
        ':email'   => $email,
        ':phone'   => substr($phone, 0, 30),
        ':addr'    => $address,
        ':city'    => substr($city, 0, 80),
        ':country' => $country,
        ':sub'     => $subtotal,
        ':tax'     => $tax,
        ':ship'    => $shipping,
        ':total'   => $total,
        ':pay'     => $payment,
        ':notes'   => substr($notes, 0, 1000),
    ]);
    $orderId = (int)$pdo->lastInsertId();

    /* 2. Insert line items */
    $iStmt = $pdo->prepare("
        INSERT INTO order_items
            (order_id, product_id, product_name, quantity,
             unit_price, line_total, created_at)
        VALUES
            (:oid, :pid, :pname, :qty, :price, :ltotal, NOW())
    ");
    foreach ($orderItems as $item) {
        $iStmt->execute([
            ':oid'    => $orderId,
            ':pid'    => $item['product_id'],
            ':pname'  => substr($item['product_name'], 0, 255),
            ':qty'    => $item['quantity'],
            ':price'  => $item['unit_price'],
            ':ltotal' => $item['line_total'],
        ]);
    }

    /* 3. Decrement stock for each product */
    $sStmt = $pdo->prepare("
        UPDATE products
        SET stock_qty = GREATEST(0, stock_qty - :qty),
            updated_at = NOW()
        WHERE id = :id
    ");
    foreach ($orderItems as $item) {
        $sStmt->execute([':qty' => $item['quantity'], ':id' => $item['product_id']]);
    }

    /* 4. Clear cart (MODE B only) */
    if ($mode === 'cart') {
        if ($userId) {
            $pdo->prepare("DELETE FROM cart WHERE user_id = :uid")
                ->execute([':uid' => $userId]);
        } elseif ($cartToken) {
            $pdo->prepare("DELETE FROM cart WHERE cart_token = :tok AND user_id IS NULL")
                ->execute([':tok' => $cartToken]);
        }
    }

    $pdo->commit();

} catch (PDOException $e) {
    $pdo->rollBack();
    error_log('[PlaceOrder persist] ' . $e->getMessage());
    jsonResponse(false, 'Could not place your order. Please try again.', [], 500);
}

/* ─── Success ───────────────────────────────────────────── */
jsonResponse(true, 'Order placed successfully!', [
    'reference'  => $reference,
    'order_id'   => $orderId,
    'email'      => $email,
    'total'      => $total,
    'item_count' => count($orderItems),
]);