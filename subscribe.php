<?php


require_once 'db.php';
require_once 'functions.php';

// Guard: AJAX only
requireAjax();

// Guard: POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

/* ─── INPUT VALIDATION ──────────────────────────────────── */
$rawEmail = $_POST['email'] ?? '';
$email    = sanitizeEmail($rawEmail);

if (!$email) {
    jsonResponse(false, 'Please provide a valid email address.', [], 422);
}

/* ─── RATE LIMIT (basic IP-based) ───────────────────────── */
// For production, consider a Redis-based rate limiter or a dedicated package.
// Here we do a simple check: max 3 attempts per IP per hour.
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

try {
    $rateCheck = $pdo->prepare("
        SELECT COUNT(*) FROM newsletter_subscribers
        WHERE ip_address = :ip AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
    ");
    $rateCheck->execute([':ip' => $ip]);
    if ((int) $rateCheck->fetchColumn() >= 3) {
        jsonResponse(false, 'Too many attempts. Please try again later.', [], 429);
    }
} catch (PDOException $e) {
    error_log('[Subscribe] Rate check: ' . $e->getMessage());
    // Non-fatal — continue
}

/* ─── CHECK IF ALREADY SUBSCRIBED ───────────────────────── */
try {
    $exists = $pdo->prepare("
        SELECT id, is_active FROM newsletter_subscribers
        WHERE email = :email
        LIMIT 1
    ");
    $exists->execute([':email' => $email]);
    $subscriber = $exists->fetch();
} catch (PDOException $e) {
    error_log('[Subscribe] Lookup: ' . $e->getMessage());
    jsonResponse(false, 'Something went wrong. Please try again.', [], 500);
}

if ($subscriber) {
    if ($subscriber['is_active']) {
        // Already subscribed and active
        jsonResponse(true, 'You are already subscribed to our newsletter!');
    } else {
        // Re-activate
        try {
            $reactivate = $pdo->prepare("
                UPDATE newsletter_subscribers
                SET is_active = 1, resubscribed_at = NOW(), ip_address = :ip
                WHERE id = :id
            ");
            $reactivate->execute([':ip' => $ip, ':id' => $subscriber['id']]);
            jsonResponse(true, 'Welcome back! You have been re-subscribed.');
        } catch (PDOException $e) {
            error_log('[Subscribe] Reactivate: ' . $e->getMessage());
            jsonResponse(false, 'Failed to re-subscribe. Please try again.', [], 500);
        }
    }
}

/* ─── INSERT NEW SUBSCRIBER ─────────────────────────────── */
try {
    $insert = $pdo->prepare("
        INSERT INTO newsletter_subscribers (email, ip_address, is_active, created_at)
        VALUES (:email, :ip, 1, NOW())
    ");
    $insert->execute([':email' => $email, ':ip' => $ip]);
} catch (PDOException $e) {
    error_log('[Subscribe] Insert: ' . $e->getMessage());
    jsonResponse(false, 'Subscription failed. Please try again.', [], 500);
}

// Optional: trigger welcome email here via your mailer (PHPMailer, etc.)
// sendWelcomeEmail($email);

jsonResponse(true, 'Thank you for subscribing! You\'ll receive our latest updates.');
