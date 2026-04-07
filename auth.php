<?php
/**
 * Fichima Medical Admin — admin/includes/auth.php
 * Authentication guard: include at the top of every admin page.
 * Redirects to login if session is invalid or role is not 'admin'.
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Require admin authentication.
 * Call this at the top of every protected admin page.
 */
function requireAdmin(): void
{
    if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_role'])) {
        redirectToLogin();
    }

    if ($_SESSION['admin_role'] !== 'admin') {
        // Logged in but not an admin
        session_destroy();
        redirectToLogin('Access denied. Admin privileges required.');
    }

    // Regenerate session ID periodically (every 30 min) to prevent fixation
    if (empty($_SESSION['last_regen']) || (time() - $_SESSION['last_regen']) > 1800) {
        session_regenerate_id(true);
        $_SESSION['last_regen'] = time();
    }
}

function redirectToLogin(string $message = ''): never
{
    $url = '../admin/login.php';
    if ($message) {
        $url .= '?error=' . urlencode($message);
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Check if current admin is logged in (returns bool, no redirect).
 */
function isAdminLoggedIn(): bool
{
    return !empty($_SESSION['admin_id']) && $_SESSION['admin_role'] === 'admin';
}

/**
 * Get the currently logged-in admin's data from session.
 */
function currentAdmin(): array
{
    return [
        'id'         => $_SESSION['admin_id']    ?? 0,
        'name'       => $_SESSION['admin_name']  ?? 'Admin',
        'email'      => $_SESSION['admin_email'] ?? '',
        'role'       => $_SESSION['admin_role']  ?? '',
        'avatar_letter' => strtoupper(substr($_SESSION['admin_name'] ?? 'A', 0, 1)),
    ];
}

/**
 * CSRF token helpers.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(string $token): bool
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

/**
 * Output a JSON response and halt (for AJAX endpoints).
 */
function adminJsonResponse(bool $success, string $message, array $extra = [], int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
    exit;
}

/**
 * Simple input sanitizer.
 */
function clean(mixed $val): string
{
    return htmlspecialchars(trim((string)$val), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate a URL slug from a string.
 */
function makeSlug(string $str): string
{
    $str = strtolower(trim($str));
    $str = preg_replace('/[^a-z0-9\s-]/', '', $str);
    $str = preg_replace('/[\s-]+/', '-', $str);
    return trim($str, '-');
}
