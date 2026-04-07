<?php

require_once 'db.php';
require_once 'functions.php';
session_start();
requireAjax();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$cartId = (int)($_POST['cart_id'] ?? 0);
$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$token  = $_COOKIE['cart_token'] ?? null;

if ($cartId < 1) jsonResponse(false, 'Invalid cart item.', [], 422);

try {
    if ($userId) {
        $stmt = $pdo->prepare("DELETE FROM cart WHERE id=:cid AND user_id=:uid");
        $stmt->execute([':cid' => $cartId, ':uid' => $userId]);
    } else {
        $stmt = $pdo->prepare("DELETE FROM cart WHERE id=:cid AND cart_token=:tok AND user_id IS NULL");
        $stmt->execute([':cid' => $cartId, ':tok' => $token]);
    }
    $cartCount = getCartCount($pdo, $userId, $token);
    jsonResponse(true, 'Item removed.', ['cart_count' => $cartCount]);
} catch (PDOException $e) {
    error_log('[RemoveCart] ' . $e->getMessage());
    jsonResponse(false, 'Could not remove item.', [], 500);
}