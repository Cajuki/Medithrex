<?php
/**
 * Simple product delete endpoint
 * Location: admin/delete_product.php
 */

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors, log them instead

// Set JSON header FIRST before any output
header('Content-Type: application/json');

try {
    // Include required files with absolute paths
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/db.php';
    requireAdmin();
    
    // Check if it's an AJAX request (optional, but good practice)
    $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    
    // Get product ID
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if ($id < 1) {
        echo json_encode(['success' => false, 'message' => 'Invalid product ID.']);
        exit;
    }
    
    // Check if product exists and is not already deleted
    $stmt = $pdo->prepare("SELECT id, name FROM products WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    
    if (!$product) {
        echo json_encode(['success' => false, 'message' => 'Product not found or already deleted.']);
        exit;
    }
    
    // Soft delete the product
    $deleteStmt = $pdo->prepare("UPDATE products SET deleted_at = NOW(), updated_at = NOW() WHERE id = ?");
    $result = $deleteStmt->execute([$id]);
    
    if ($result) {
        echo json_encode([
            'success' => true,
            'message' => 'Product "' . htmlspecialchars($product['name']) . '" has been deleted successfully.'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete product.']);
    }
    
} catch (PDOException $e) {
    error_log('Delete Product Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    error_log('Delete Product Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}