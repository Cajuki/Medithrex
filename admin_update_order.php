<?php
/**
 * Update order status or payment status via AJAX
 * Location: admin/admin_update_order.php
 */

// Set JSON header first
header('Content-Type: application/json');

try {
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/db.php';
    requireAdmin();
    
    // Check if it's an AJAX request
    $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    
    $orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($orderId < 1) {
        echo json_encode(['success' => false, 'message' => 'Invalid order ID.']);
        exit;
    }
    
    // Get POST data (for FormData)
    $status = $_POST['status'] ?? null;
    $paymentStatus = $_POST['payment_status'] ?? null;
    
    if (!$status && !$paymentStatus) {
        echo json_encode(['success' => false, 'message' => 'No update data provided.']);
        exit;
    }
    
    // Validate status values
    $validStatuses = ['pending', 'processing', 'completed', 'cancelled'];
    $validPayments = ['unpaid', 'paid', 'refunded'];
    
    // Check if order exists
    $checkStmt = $pdo->prepare("SELECT id, reference, status, payment_status FROM orders WHERE id = ?");
    $checkStmt->execute([$orderId]);
    $order = $checkStmt->fetch();
    
    if (!$order) {
        echo json_encode(['success' => false, 'message' => 'Order not found.']);
        exit;
    }
    
    $updates = [];
    $params = [];
    
    if ($status && in_array($status, $validStatuses)) {
        $updates[] = "status = :status";
        $params[':status'] = $status;
    }
    
    if ($paymentStatus && in_array($paymentStatus, $validPayments)) {
        $updates[] = "payment_status = :payment_status";
        $params[':payment_status'] = $paymentStatus;
    }
    
    if (empty($updates)) {
        echo json_encode(['success' => false, 'message' => 'Invalid status value.']);
        exit;
    }
    
    $updates[] = "updated_at = NOW()";
    $params[':id'] = $orderId;
    
    $sql = "UPDATE orders SET " . implode(', ', $updates) . " WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute($params);
    
    if ($result) {
        echo json_encode([
            'success' => true,
            'message' => 'Order updated successfully.'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update order.']);
    }
    
} catch (PDOException $e) {
    error_log('Update Order Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    error_log('Update Order Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}