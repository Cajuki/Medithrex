<?php

require_once 'db.php';
require_once 'functions.php';
session_start();
requireAjax();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$cartId  = (int)($_POST['cart_id']  ?? 0);
$qty     = max(1, min(999, (int)($_POST['quantity'] ?? 1)));
$userId  = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$token   = $_COOKIE['cart_token'] ?? null;

if ($cartId < 1) jsonResponse(false, 'Invalid cart item.', [], 422);

try {
    /* Verify ownership before updating */
    if ($userId) {
        $check = $pdo->prepare("SELECT c.id, p.stock_qty FROM cart c JOIN products p ON p.id=c.product_id WHERE c.id=:cid AND c.user_id=:uid LIMIT 1");
        $check->execute([':cid' => $cartId, ':uid' => $userId]);
    } else {
        $check = $pdo->prepare("SELECT c.id, p.stock_qty FROM cart c JOIN products p ON p.id=c.product_id WHERE c.id=:cid AND c.cart_token=:tok AND c.user_id IS NULL LIMIT 1");
        $check->execute([':cid' => $cartId, ':tok' => $token]);
    }
    $row = $check->fetch();
    if (!$row) jsonResponse(false, 'Cart item not found.', [], 404);

    $safeQty = min($qty, (int)$row['stock_qty']);
    $pdo->prepare("UPDATE cart SET quantity=:q, updated_at=NOW() WHERE id=:id")
        ->execute([':q' => $safeQty, ':id' => $cartId]);

    $cartCount = getCartCount($pdo, $userId, $token);
    jsonResponse(true, 'Cart updated.', ['cart_count' => $cartCount, 'quantity' => $safeQty]);
} catch (PDOException $e) {
    error_log('[UpdateCart] ' . $e->getMessage());
    jsonResponse(false, 'Could not update cart.', [], 500);
}