<?php
require_once 'db.php';

$email = 'admin@fichimamedical.com';
$password = password_hash('Admin@1234', PASSWORD_BCRYPT);

$stmt = $pdo->prepare("
    UPDATE users 
    SET password = :password, role = 'admin', is_active = 1
    WHERE email = :email
");

$stmt->execute([
    ':email' => $email,
    ':password' => $password
]);

echo "Admin updated successfully!";