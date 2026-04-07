<?php
/**
 * Fichima Medical — ajax/add_to_cart.php
 * AJAX endpoint: add a product to the cart.
 *
 * Expected POST params:
 *   product_id  (int, required)
 *   quantity    (int, optional, default 1)
 *
 * Returns JSON: { success, message, cart_count }
 */

require_once 'db.php';
require_once 'functions.php';

session_start();

// Guard: AJAX only
requireAjax();

// Guard: POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

/* ─── INPUT VALIDATION ──────────────────────────────────── */
$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
$quantity  = filter_input(INPUT_POST, 'quantity',   FILTER_VALIDATE_INT) ?: 1;

if (!$productId || $productId < 1) {
    jsonResponse(false, 'Invalid product.', [], 422);
}

$quantity = max(1, min($quantity, 100)); // clamp 1–100

/* ─── VERIFY PRODUCT EXISTS & IS IN STOCK ──────────────── */
try {
    $stmt = $pdo->prepare("
        SELECT id, name, price, stock_qty
        FROM products
        WHERE id = :id AND is_active = 1 AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([':id' => $productId]);
    $product = $stmt->fetch();
} catch (PDOException $e) {
    error_log('[AddToCart] DB lookup: ' . $e->getMessage());
    jsonResponse(false, 'Something went wrong. Please try again.', [], 500);
}

if (!$product) {
    jsonResponse(false, 'Product not found.', [], 404);
}

if ($product['stock_qty'] < 1) {
    jsonResponse(false, 'This product is currently out of stock.', [], 409);
}

/* ─── IDENTIFY CART OWNER ───────────────────────────────── */
$userId    = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
$cartToken = $userId ? null : getOrCreateCartToken();

/* ─── UPSERT CART ROW ───────────────────────────────────── */
try {
    if ($userId) {
        // Check if item already in cart
        $check = $pdo->prepare("
            SELECT id, quantity FROM cart
            WHERE user_id = :user_id AND product_id = :product_id
            LIMIT 1
        ");
        $check->execute([':user_id' => $userId, ':product_id' => $productId]);
    } else {
        $check = $pdo->prepare("
            SELECT id, quantity FROM cart
            WHERE cart_token = :token AND product_id = :product_id AND user_id IS NULL
            LIMIT 1
        ");
        $check->execute([':token' => $cartToken, ':product_id' => $productId]);
    }

    $existing = $check->fetch();

    if ($existing) {
        // Update quantity
        $newQty = min($existing['quantity'] + $quantity, $product['stock_qty']);
        $upd = $pdo->prepare("UPDATE cart SET quantity = :qty, updated_at = NOW() WHERE id = :id");
        $upd->execute([':qty' => $newQty, ':id' => $existing['id']]);
    } else {
        // Insert new row
        $ins = $pdo->prepare("
            INSERT INTO cart (user_id, cart_token, product_id, quantity, created_at, updated_at)
            VALUES (:user_id, :token, :product_id, :qty, NOW(), NOW())
        ");
        $ins->execute([
            ':user_id'    => $userId,
            ':token'      => $cartToken,
            ':product_id' => $productId,
            ':qty'        => $quantity,
        ]);
    }
} catch (PDOException $e) {
    error_log('[AddToCart] Upsert: ' . $e->getMessage());
    jsonResponse(false, 'Could not update cart. Please try again.', [], 500);
}

/* ─── RETURN UPDATED CART COUNT ─────────────────────────── */
$cartCount = getCartCount($pdo, $userId, $cartToken);

jsonResponse(true, '"' . htmlspecialchars($product['name']) . '" added to your cart.', [
    'cart_count' => $cartCount,
    'product_id' => $productId,
]);
