<?php

require_once 'db.php';
require_once 'functions.php';
session_start();
requireAjax();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$token  = $_COOKIE['cart_token'] ?? null;

try {
    if ($userId) {
        $pdo->prepare("DELETE FROM cart WHERE user_id=:uid")->execute([':uid' => $userId]);
    } elseif ($token) {
        $pdo->prepare("DELETE FROM cart WHERE cart_token=:tok AND user_id IS NULL")->execute([':tok' => $token]);
    }
    jsonResponse(true, 'Cart cleared.', ['cart_count' => 0]);
} catch (PDOException $e) {
    error_log('[ClearCart] ' . $e->getMessage());
    jsonResponse(false, 'Could not clear cart.', [], 500);
}