
<?php
/**
 * Fichima Medical — includes/functions.php
 * Core helper functions.
 * All DB calls use PDO prepared statements.
 */

/* ─── getCategories ─────────────────────────────────────── */
function getCategories(PDO $pdo): array
{
    try {
        $stmt = $pdo->prepare("
            SELECT
                c.id,
                c.name,
                c.slug,
                c.image_url,
                c.icon_url,
                COUNT(p.id) AS product_count
            FROM categories c
            LEFT JOIN products p
                ON p.category_id = c.id
                AND p.is_active = 1
                AND p.deleted_at IS NULL
            WHERE c.is_active = 1
              AND c.deleted_at IS NULL
            GROUP BY c.id, c.name, c.slug, c.image_url, c.icon_url
            ORDER BY c.sort_order ASC, c.name ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[getCategories] ' . $e->getMessage());
        return [];
    }
}

/* ─── getProductImages ──────────────────────────────────── */
/**
 * Fetch all gallery images for one or many products.
 *
 * Pass a single product ID → returns a flat array of image rows.
 * Pass an array of IDs    → returns ['product_id' => [rows]] map.
 *
 * Each row: { id, product_id, image_url, alt_text, sort_order, is_primary }
 */
function getProductImages(PDO $pdo, int|array $productIds): array
{
    if (empty($productIds)) return [];

    $ids    = is_array($productIds) ? array_map('intval', $productIds) : [(int)$productIds];
    $ph     = implode(',', array_fill(0, count($ids), '?'));

    try {
        $stmt = $pdo->prepare("
            SELECT id, product_id, image_url, alt_text, sort_order, is_primary
            FROM product_images
            WHERE product_id IN ($ph)
            ORDER BY product_id ASC, is_primary DESC, sort_order ASC, id ASC
        ");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();

        if (is_array($productIds)) {
            /* Return a keyed map: [product_id => [rows]] */
            $map = [];
            foreach ($rows as $row) {
                $map[$row['product_id']][] = $row;
            }
            return $map;
        }

        return $rows; // flat for single product
    } catch (PDOException $e) {
        error_log('[getProductImages] ' . $e->getMessage());
        return [];
    }
}

/* ─── getFeaturedProducts ────────────────────────────────── */
/**
 * Fetch featured products for the landing page.
 * Each product gets a 'gallery' key: array of product_images rows
 * (empty array if none have been uploaded).
 */
function getFeaturedProducts(PDO $pdo, int $limit = 8): array
{
    try {
        $stmt = $pdo->prepare("
            SELECT
                p.id,
                p.name,
                p.slug,
                p.image_url,
                p.price,
                p.original_price,
                p.badge,
                p.stock_qty,
                c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE p.is_active  = 1
              AND p.is_featured = 1
              AND p.deleted_at  IS NULL
            ORDER BY p.sort_order ASC, p.created_at DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $products = $stmt->fetchAll();

        if (empty($products)) return [];

        /* Attach gallery images in one extra query (not N+1) */
        $ids    = array_column($products, 'id');
        $imgMap = getProductImages($pdo, $ids);

        foreach ($products as &$p) {
            $p['gallery'] = $imgMap[$p['id']] ?? [];
        }
        unset($p);

        return $products;
    } catch (PDOException $e) {
        error_log('[getFeaturedProducts] ' . $e->getMessage());
        return [];
    }
}

/* ─── getCartCount ───────────────────────────────────────── */
function getCartCount(PDO $pdo, ?int $userId, ?string $cartToken): int
{
    try {
        if ($userId) {
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(quantity), 0)
                FROM cart
                WHERE user_id = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
        } elseif ($cartToken) {
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(quantity), 0)
                FROM cart
                WHERE cart_token = :token
                  AND user_id IS NULL
            ");
            $stmt->execute([':token' => $cartToken]);
        } else {
            return 0;
        }
        return (int)$stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('[getCartCount] ' . $e->getMessage());
        return 0;
    }
}

/* ─── getCurrentUser ─────────────────────────────────────── */
function getCurrentUser(PDO $pdo, ?int $userId): ?array
{
    if (!$userId) return null;
    try {
        $stmt = $pdo->prepare("
            SELECT id, first_name, last_name, email
            FROM users
            WHERE id = :id AND is_active = 1
            LIMIT 1
        ");
        $stmt->execute([':id' => $userId]);
        return $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        error_log('[getCurrentUser] ' . $e->getMessage());
        return null;
    }
}

/* ─── getOrCreateCartToken ───────────────────────────────── */
function getOrCreateCartToken(): string
{
    $cookieName = 'cart_token';
    if (!empty($_COOKIE[$cookieName])) {
        return $_COOKIE[$cookieName];
    }
    $token = bin2hex(random_bytes(24));
    setcookie($cookieName, $token, [
        'expires'  => time() + (30 * 24 * 60 * 60),
        'path'     => '/',
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    return $token;
}

/* ─── jsonResponse ───────────────────────────────────────── */
function jsonResponse(bool $success, string $message, array $data = [], int $httpCode = 200): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $data));
    exit;
}

/* ─── requireAjax ────────────────────────────────────────── */
function requireAjax(): void
{
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
        jsonResponse(false, 'Invalid request.', [], 400);
    }
}

/* ─── sanitizeEmail ─────────────────────────────────────── */
function sanitizeEmail(string $email): string|false
{
    $email = filter_var(trim($email), FILTER_SANITIZE_EMAIL);
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : false;
}