<?php

require_once 'auth.php';
require_once 'db.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    adminJsonResponse(false, 'Invalid request.', [], 405);
}

$id     = (int)($_GET['id'] ?? 0);
$status = trim($_POST['status'] ?? '');

if ($id < 1) {
    adminJsonResponse(false, 'Invalid quote ID.', [], 422);
}

$allowed = ['pending','reviewed','quoted','accepted','rejected','closed'];
if (!in_array($status, $allowed, true)) {
    adminJsonResponse(false, 'Invalid status value "' . htmlspecialchars($status) . '".', [], 422);
}

try {
    $stmt = $pdo->prepare(
        "UPDATE quote_requests SET status=:s, updated_at=NOW() WHERE id=:id"
    );
    $stmt->execute([':s' => $status, ':id' => $id]);

    if ($stmt->rowCount() === 0) {
        adminJsonResponse(false, 'Quote not found.', [], 404);
    }

    adminJsonResponse(
        true,
        'Quote #' . $id . ' status updated to "' . ucfirst($status) . '".',
        ['new_status' => $status]
    );
} catch (PDOException $e) {
    error_log('[admin_update_quote] ' . $e->getMessage());
    adminJsonResponse(false, 'Database error. Could not update quote.', [], 500);
}