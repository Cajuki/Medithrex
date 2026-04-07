<?php

require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/db.php';
requireAdmin();

// Set JSON response header
header('Content-Type: application/json');

// Check if it's an AJAX request
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id < 1) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid product ID.']);
    exit;
}

try {
    // Verify the product exists and isn't already deleted
    $stmt = $pdo->prepare(
        "SELECT id, name, image_url FROM products WHERE id = :id AND deleted_at IS NULL LIMIT 1"
    );
    $stmt->execute([':id' => $id]);
    $product = $stmt->fetch();

    if (!$product) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Product not found or already deleted.']);
        exit;
    }

    // Start transaction for deleting product and related images
    $pdo->beginTransaction();
    
    // First, get all product images to delete files
    $imgStmt = $pdo->prepare("SELECT image_url FROM product_images WHERE product_id = :product_id");
    $imgStmt->execute([':product_id' => $id]);
    $images = $imgStmt->fetchAll();
    
    // Delete image files from disk
    $uploadDir = dirname(dirname(__DIR__)) . '/uploads/products/';
    foreach ($images as $image) {
        if ($image['image_url']) {
            $imagePath = dirname(dirname(__DIR__)) . '/' . $image['image_url'];
            if (is_file($imagePath)) {
                @unlink($imagePath);
            }
        }
    }
    
    // Also delete the primary product image if it exists
    if ($product['image_url']) {
        $primaryImagePath = dirname(dirname(__DIR__)) . '/' . $product['image_url'];
        if (is_file($primaryImagePath)) {
            @unlink($primaryImagePath);
        }
    }
    
    // Soft-delete: set deleted_at timestamp
    $del = $pdo->prepare("UPDATE products SET deleted_at = NOW(), updated_at = NOW() WHERE id = :id");
    $del->execute([':id' => $id]);
    
    // Commit transaction
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => '"' . htmlspecialchars($product['name']) . '" has been deleted successfully.'
    ]);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[AdminDeleteProduct] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: Could not delete product.']);
    exit;
}