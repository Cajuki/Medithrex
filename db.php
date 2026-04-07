<?php
/**
 * Fichima Medical — includes/db.php
 * PDO database connection with error handling
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'fichima_med');
define('DB_USER', 'root');           // Change in production
define('DB_PASS', '');               // Change in production
define('DB_CHARSET', 'utf8mb4');

$dsn = sprintf(
    'mysql:host=%s;dbname=%s;charset=%s',
    DB_HOST, DB_NAME, DB_CHARSET
);

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    // Log error securely — never expose details to the user
    error_log('[fichima DB Error] ' . $e->getMessage());
    http_response_code(503);
    die(json_encode(['success' => false, 'message' => 'Service temporarily unavailable. Please try again later.']));
}
