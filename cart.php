<?php


require_once 'db.php';
require_once 'functions.php';

session_start();

$currentUser = getCurrentUser($pdo, $_SESSION['user_id'] ?? null);
$categories  = getCategories($pdo);
$userId      = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$cartToken   = $_COOKIE['cart_token'] ?? null;

/* ─── Load cart items ───────────────────────────────────── */
$cartItems = [];
try {
    if ($userId) {
        $stmt = $pdo->prepare("
            SELECT c.id AS cart_id,
                   c.quantity,
                   p.id AS product_id,
                   p.name,
                   p.image_url,
                   p.price,
                   p.original_price,
                   p.stock_qty,
                   p.badge,
                   cat.name AS category_name
            FROM cart c
            JOIN products p ON p.id = c.product_id
            LEFT JOIN categories cat ON cat.id = p.category_id
            WHERE c.user_id = :uid
              AND p.is_active = 1
              AND p.deleted_at IS NULL
            ORDER BY c.created_at ASC
        ");
        $stmt->execute([':uid' => $userId]);
    } elseif ($cartToken) {
        $stmt = $pdo->prepare("
            SELECT c.id AS cart_id,
                   c.quantity,
                   p.id AS product_id,
                   p.name,
                   p.image_url,
                   p.price,
                   p.original_price,
                   p.stock_qty,
                   p.badge,
                   cat.name AS category_name
            FROM cart c
            JOIN products p ON p.id = c.product_id
            LEFT JOIN categories cat ON cat.id = p.category_id
            WHERE c.cart_token = :tok
              AND c.user_id IS NULL
              AND p.is_active = 1
              AND p.deleted_at IS NULL
            ORDER BY c.created_at ASC
        ");
        $stmt->execute([':tok' => $cartToken]);
    }
    $cartItems = $stmt ? $stmt->fetchAll() : [];
} catch (PDOException $e) {
    error_log('[cart.php] ' . $e->getMessage());
}

/* ─── Compute totals ────────────────────────────────────── */
$subtotal   = 0.0;
$totalItems = 0;
foreach ($cartItems as $item) {
    $subtotal   += (float)$item['price'] * (int)$item['quantity'];
    $totalItems += (int)$item['quantity'];
}
$shipping = 0.00;
$tax      = 0.00;
$total    = $subtotal + $shipping + $tax;

$cartCount = getCartCount($pdo, $userId, $cartToken);

/* ─── Prefill for checkout form ─────────────────────────── */
$prefill = [
    'first_name' => $currentUser['first_name'] ?? '',
    'last_name'  => $currentUser['last_name']  ?? '',
    'email'      => $currentUser['email']      ?? '',
    'phone'      => '',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Your Cart | Fichima Medical</title>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <link rel="stylesheet" href="styles.css" />

  <style>
  /* ── Cart page layout ──────────────────────────────────── */
  .cart-page {
    min-height: 100vh;
    background: var(--grey-50);
    padding-top: calc(var(--navbar-height) + 32px);
    padding-bottom: 64px;
  }
  .cart-page .container {
    display: grid;
    grid-template-columns: 1fr 360px;
    gap: 28px;
    align-items: start;
  }

  /* ── Cart header ────────────────────────────────────────── */
  .cart-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 20px;
  }
  .cart-header h1 {
    font-size: 1.5rem;
    font-weight: 800;
    color: var(--grey-900);
    letter-spacing: -.02em;
  }
  .cart-header__count {
    font-size: .875rem;
    color: var(--grey-500);
    font-weight: 500;
  }

  /* ── Cart items list ────────────────────────────────────── */
  .cart-items {
    background: var(--white);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
  }
  .cart-item {
    display: grid;
    grid-template-columns: 90px 1fr auto auto;
    gap: 16px;
    align-items: center;
    padding: 20px 22px;
    border-bottom: 1px solid var(--grey-100);
    transition: background var(--transition-fast);
  }
  .cart-item:last-child  { border-bottom: none; }
  .cart-item:hover { background: var(--grey-50); }
  .cart-item--removing {
    opacity: 0;
    transform: translateX(16px);
    transition: opacity .25s ease, transform .25s ease;
  }

  /* Product image */
  .cart-item__img {
    width: 90px;
    height: 90px;
    border-radius: var(--radius-md);
    object-fit: cover;
    background: var(--grey-100);
    flex-shrink: 0;
  }

  /* Product info */
  .cart-item__info { min-width: 0; }
  .cart-item__cat  {
    font-size: .7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .07em;
    color: var(--blue-600);
    margin-bottom: 3px;
  }
  .cart-item__name {
    font-size: .9375rem;
    font-weight: 700;
    color: var(--grey-900);
    line-height: 1.3;
    margin-bottom: 4px;
  }
  .cart-item__price {
    font-size: .875rem;
    color: var(--grey-500);
  }
  .cart-item__stock-warn {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: .72rem;
    color: #d97706;
    font-weight: 600;
    margin-top: 3px;
  }

  /* Quantity control */
  .cart-item__qty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
  }
  .qty-ctrl {
    display: flex;
    border: 1.5px solid var(--grey-200);
    border-radius: 8px;
    overflow: hidden;
  }
  .qty-ctrl__btn {
    width: 32px;
    height: 34px;
    background: var(--grey-50);
    border: none;
    font-size: .95rem;
    font-weight: 700;
    color: var(--grey-700);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background var(--transition-fast);
    flex-shrink: 0;
  }
  .qty-ctrl__btn:hover:not(:disabled) { background: var(--grey-200); }
  .qty-ctrl__btn:disabled { opacity: .35; cursor: not-allowed; }
  .qty-ctrl__input {
    width: 46px;
    height: 34px;
    border: none;
    border-left: 1.5px solid var(--grey-200);
    border-right: 1.5px solid var(--grey-200);
    text-align: center;
    font-size: .875rem;
    font-weight: 700;
    color: var(--grey-900);
    background: var(--white);
    -moz-appearance: textfield;
  }
  .qty-ctrl__input::-webkit-inner-spin-button,
  .qty-ctrl__input::-webkit-outer-spin-button { -webkit-appearance: none; }
  .qty-ctrl__input:focus { outline: none; border-color: var(--blue-600); }

  /* Line total */
  .cart-item__total {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 8px;
    flex-shrink: 0;
  }
  .cart-item__line-total {
    font-size: .975rem;
    font-weight: 800;
    color: var(--blue-700);
    white-space: nowrap;
  }
  .cart-item__remove {
    background: none;
    border: none;
    color: var(--grey-400);
    cursor: pointer;
    font-size: .875rem;
    padding: 4px;
    border-radius: 6px;
    transition: color var(--transition-fast), background var(--transition-fast);
    line-height: 1;
  }
  .cart-item__remove:hover { color: var(--red-500); background: var(--red-100); }

  /* Empty cart state */
  .cart-empty {
    text-align: center;
    padding: 64px 32px;
    background: var(--white);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
  }
  .cart-empty__icon {
    font-size: 3.5rem;
    color: var(--grey-300);
    margin-bottom: 20px;
  }
  .cart-empty h2 {
    font-size: 1.25rem;
    font-weight: 800;
    color: var(--grey-800);
    margin-bottom: 8px;
  }
  .cart-empty p {
    font-size: .9375rem;
    color: var(--grey-500);
    margin-bottom: 28px;
  }

  /* ── Order summary sidebar ──────────────────────────────── */
  .order-summary {
    background: var(--white);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    padding: 24px;
    position: sticky;
    top: calc(var(--navbar-height) + 20px);
  }
  .order-summary__title {
    font-size: 1rem;
    font-weight: 800;
    color: var(--grey-900);
    margin-bottom: 18px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--grey-100);
  }
  .summary-row {
    display: flex;
    justify-content: space-between;
    font-size: .875rem;
    padding: 7px 0;
    color: var(--grey-600);
  }
  .summary-row + .summary-row { border-top: none; }
  .summary-divider {
    height: 1px;
    background: var(--grey-100);
    margin: 8px 0;
  }
  .summary-total {
    display: flex;
    justify-content: space-between;
    font-weight: 800;
    font-size: 1.05rem;
    color: var(--blue-700);
    padding-top: 12px;
    margin-top: 4px;
    border-top: 2px solid var(--blue-600);
  }
  .summary-shipping-note {
    font-size: .75rem;
    color: var(--grey-400);
    text-align: center;
    margin-top: 6px;
    margin-bottom: 18px;
  }

  /* ── Checkout button ─────────────────────────────────────── */
  .btn--checkout {
    width: 100%;
    justify-content: center;
    padding: 13px;
    font-size: .9375rem;
    font-weight: 700;
    border-radius: var(--radius-md);
    gap: 8px;
    background: var(--blue-600);
    color: var(--white);
    border: none;
    cursor: pointer;
    transition: background var(--transition-fast), box-shadow var(--transition-fast);
    display: flex;
    align-items: center;
  }
  .btn--checkout:hover:not(:disabled) {
    background: var(--blue-700);
    box-shadow: 0 4px 16px rgba(26,92,200,.3);
  }
  .btn--checkout:disabled {
    opacity: .5;
    cursor: not-allowed;
  }

  /* ── Checkout modal ─────────────────────────────────────── */
  .checkout-overlay {
    position: fixed;
    inset: 0;
    background: rgba(10,37,64,.55);
    z-index: 1200;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    backdrop-filter: blur(4px);
    animation: fadeIn .2s ease;
  }
  @keyframes fadeIn { from{opacity:0} to{opacity:1} }

  .checkout-modal {
    background: var(--white);
    border-radius: 18px;
    width: 100%;
    max-width: 560px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 24px 64px rgba(0,0,0,.18);
    animation: slideUp .25s ease;
  }
  @keyframes slideUp {
    from { transform:translateY(20px); opacity:0; }
    to   { transform:translateY(0);    opacity:1; }
  }
  .checkout-modal__header {
    padding: 20px 24px 16px;
    border-bottom: 1px solid var(--grey-100);
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    background: var(--white);
    z-index: 1;
  }
  .checkout-modal__title {
    font-size: 1rem;
    font-weight: 800;
    color: var(--grey-900);
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .checkout-modal__close {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    border: none;
    background: var(--grey-100);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--grey-500);
    font-size: .875rem;
    transition: background var(--transition-fast);
  }
  .checkout-modal__close:hover { background: var(--grey-200); }
  .checkout-modal__body { padding: 22px 24px; }
  .checkout-modal__footer {
    padding: 16px 24px;
    border-top: 1px solid var(--grey-100);
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    position: sticky;
    bottom: 0;
    background: var(--white);
  }

  /* ── Checkout form ──────────────────────────────────────── */
  .checkout-form .form-section-label {
    font-size: .72rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .09em;
    color: var(--grey-500);
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 0 0 12px;
  }
  .checkout-form .form-section-label + .form-row,
  .checkout-form .form-section-label + .form-group { margin-top: 0; }
  .checkout-form .form-group { margin-bottom: 12px; }
  .checkout-form label {
    display: block;
    font-size: .78rem;
    font-weight: 600;
    color: var(--grey-700);
    margin-bottom: 4px;
  }
  .checkout-form label .req { color: var(--red-500); }
  .checkout-form input,
  .checkout-form select,
  .checkout-form textarea {
    width: 100%;
    padding: 9px 12px;
    border: 1.5px solid var(--grey-200);
    border-radius: 8px;
    font-size: .875rem;
    color: var(--grey-900);
    background: var(--white);
    font-family: inherit;
    transition: border-color .15s, box-shadow .15s;
  }
  .checkout-form input:focus,
  .checkout-form select:focus,
  .checkout-form textarea:focus {
    border-color: var(--blue-600);
    box-shadow: 0 0 0 3px rgba(26,92,200,.1);
    outline: none;
  }
  .checkout-form input.is-invalid,
  .checkout-form select.is-invalid { border-color: var(--red-500); }
  .checkout-form .form-error {
    font-size: .72rem;
    color: var(--red-500);
    margin-top: 3px;
    display: block;
  }
  .checkout-form textarea { resize: vertical; min-height: 68px; }
  .checkout-form .form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
  }

  /* ── Payment method selector ────────────────────────────── */
  .payment-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-top: 4px;
  }
  .payment-tile {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 10px 13px;
    border: 2px solid var(--grey-200);
    border-radius: 9px;
    cursor: pointer;
    transition: all .15s;
    font-size: .82rem;
    font-weight: 600;
    color: var(--grey-600);
    user-select: none;
  }
  .payment-tile input[type="radio"] { display: none; }
  .payment-tile:hover { border-color: var(--blue-400); color: var(--grey-900); }
  .payment-tile.selected {
    border-color: var(--blue-600);
    background: var(--blue-50);
    color: var(--blue-700);
  }
  .payment-tile i { font-size: 1rem; }

  /* ── Inline order error ─────────────────────────────────── */
  .checkout-error {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 10px 14px;
    background: var(--red-100);
    color: #b91c1c;
    border-radius: 8px;
    font-size: .82rem;
    font-weight: 500;
    margin-bottom: 12px;
  }
  .checkout-error i { flex-shrink: 0; margin-top: 1px; }

  /* ── Success state inside modal ─────────────────────────── */
  .order-success {
    text-align: center;
    padding: 36px 28px;
  }
  .order-success__icon { font-size: 3.5rem; color: var(--green-500); margin-bottom: 16px; }
  .order-success__ref {
    display: inline-block;
    background: var(--grey-50);
    border: 1.5px solid var(--grey-200);
    border-radius: 8px;
    padding: 7px 18px;
    font-size: .875rem;
    font-weight: 700;
    color: var(--blue-600);
    margin: 10px 0 20px;
    letter-spacing: .03em;
  }

  /* ── Responsive ─────────────────────────────────────────── */
  @media (max-width: 900px) {
    .cart-page .container { grid-template-columns: 1fr; }
    .order-summary { position: static; }
  }
  @media (max-width: 580px) {
    .cart-item {
      grid-template-columns: 72px 1fr;
      grid-template-rows: auto auto;
      gap: 10px 14px;
    }
    .cart-item__img { width:72px; height:72px; grid-row: span 2; }
    .cart-item__qty, .cart-item__total { grid-column: 2; justify-content: flex-start; }
    .cart-item__total { flex-direction: row; align-items: center; gap: 12px; }
    .checkout-form .form-row { grid-template-columns: 1fr; }
    .payment-grid { grid-template-columns: 1fr; }
  }
  </style>
</head>
<body>

<!-- Navbar -->
<header class="navbar" id="navbar">
  <div class="container navbar__inner">
    <a href="index.php" class="navbar__logo">
      <div class="navbar__logo-icon"><i class="fa-solid fa-heart-pulse"></i></div>
      <span class="navbar__logo-text">Fichima <strong>Medical</strong></span>
    </a>
    <nav class="navbar__nav" id="nav-menu">
      <a href="products.php" class="navbar__link">Products</a>
      <a href="quote.php"    class="navbar__link">Request Quote</a>
      <a href="about.php"    class="navbar__link">About</a>
      <a href="contact.php"  class="navbar__link">Contact</a>
    </nav>
    <div class="navbar__actions">
      <a href="cart.php" class="navbar__cart" aria-label="Shopping cart">
        <i class="fa-solid fa-cart-shopping"></i>
        <span class="navbar__cart-count" id="cart-count"><?= (int)$cartCount ?></span>
      </a>
      <?php if ($currentUser): ?>
        <div class="navbar__user">
          <div class="navbar__user-avatar">
            <?= strtoupper(substr($currentUser['first_name'], 0, 1)) ?>
          </div>
          <span class="navbar__user-name">
            <?= htmlspecialchars($currentUser['first_name']) ?>
          </span>
          <div class="navbar__user-dropdown">
            <a href="account.php"><i class="fa-regular fa-user"></i> My Account</a>
            <a href="orders.php"><i class="fa-solid fa-box"></i> Orders</a>
            <a href="logout.php"><i class="fa-solid fa-arrow-right-from-bracket"></i> Logout</a>
          </div>
        </div>
      <?php else: ?>
        <div class="navbar__auth">
          <a href="login.php"              class="btn btn--ghost btn--sm">Login</a>
          <a href="login.php?tab=register" class="btn btn--primary btn--sm">Register</a>
        </div>
      <?php endif; ?>
      <button class="navbar__hamburger" id="hamburger" aria-label="Toggle menu">
        <span></span><span></span><span></span>
      </button>
    </div>
  </div>
</header>


<!-- ═══════════ CART PAGE ════════════════════════════════════ -->
<main class="cart-page">
  <div class="container">

    <!-- ── Left column: items ── -->
    <div>
      <div class="cart-header">
        <div>
          <h1><i class="fa-solid fa-cart-shopping" style="color:var(--blue-600);margin-right:8px"></i>Your Cart</h1>
          <span class="cart-header__count">
            <?= $totalItems ?> item<?= $totalItems !== 1 ? 's' : '' ?>
          </span>
        </div>
        <?php if (!empty($cartItems)): ?>
          <button class="btn btn--ghost btn--sm" id="clear-cart-btn">
            <i class="fa-solid fa-trash-can"></i> Clear All
          </button>
        <?php endif; ?>
      </div>

      <?php if (empty($cartItems)): ?>
        <!-- Empty cart -->
        <div class="cart-empty">
          <div class="cart-empty__icon">
            <i class="fa-solid fa-cart-shopping"></i>
          </div>
          <h2>Your cart is empty</h2>
          <p>Add products from our catalogue to get started.</p>
          <a href="products.php" class="btn btn--primary">
            <i class="fa-solid fa-box-open"></i> Browse Products
          </a>
        </div>

      <?php else: ?>
        <!-- Cart items -->
        <div class="cart-items" id="cart-items-list">
          <?php foreach ($cartItems as $item):
            $stock      = (int)$item['stock_qty'];
            $qty        = (int)$item['quantity'];
            $lineTotal  = (float)$item['price'] * $qty;
            $lowStock   = $stock > 0 && $stock <= 5;
            $overStock  = $qty > $stock;
          ?>
          <div class="cart-item" id="cart-item-<?= (int)$item['cart_id'] ?>"
               data-cart-id="<?= (int)$item['cart_id'] ?>"
               data-product-id="<?= (int)$item['product_id'] ?>"
               data-price="<?= (float)$item['price'] ?>"
               data-stock="<?= $stock ?>">

            <!-- Image -->
            <img class="cart-item__img"
                 src="<?= htmlspecialchars($item['image_url'] ?? 'assets/images/products/default.jpg') ?>"
                 alt="<?= htmlspecialchars($item['name']) ?>"
                 loading="lazy" />

            <!-- Info -->
            <div class="cart-item__info">
              <div class="cart-item__cat">
                <?= htmlspecialchars($item['category_name'] ?? '') ?>
              </div>
              <div class="cart-item__name">
                <?= htmlspecialchars($item['name']) ?>
              </div>
              <div class="cart-item__price">
                KSh <?= number_format((float)$item['price'], 0) ?> each
              </div>
              <?php if ($overStock): ?>
                <div class="cart-item__stock-warn">
                  <i class="fa-solid fa-triangle-exclamation"></i>
                  Only <?= $stock ?> available — quantity adjusted
                </div>
              <?php elseif ($lowStock): ?>
                <div class="cart-item__stock-warn">
                  <i class="fa-solid fa-circle-exclamation"></i>
                  Only <?= $stock ?> left in stock
                </div>
              <?php endif; ?>
            </div>

            <!-- Quantity control -->
            <div class="cart-item__qty">
              <div class="qty-ctrl">
                <button type="button" class="qty-ctrl__btn qty-dec"
                        data-cart-id="<?= (int)$item['cart_id'] ?>"
                        <?= $qty <= 1 ? 'disabled' : '' ?>>−</button>
                <input type="number"
                       class="qty-ctrl__input"
                       value="<?= min($qty, $stock) ?>"
                       min="1"
                       max="<?= $stock ?>"
                       data-cart-id="<?= (int)$item['cart_id'] ?>" />
                <button type="button" class="qty-ctrl__btn qty-inc"
                        data-cart-id="<?= (int)$item['cart_id'] ?>"
                        <?= $qty >= $stock ? 'disabled' : '' ?>>+</button>
              </div>
            </div>

            <!-- Line total + remove -->
            <div class="cart-item__total">
              <span class="cart-item__line-total"
                    id="line-total-<?= (int)$item['cart_id'] ?>">
                KSh <?= number_format($lineTotal, 0) ?>
              </span>
              <button class="cart-item__remove"
                      data-cart-id="<?= (int)$item['cart_id'] ?>"
                      title="Remove from cart"
                      aria-label="Remove <?= htmlspecialchars($item['name']) ?>">
                <i class="fa-solid fa-trash-can"></i>
              </button>
            </div>

          </div><!-- /cart-item -->
          <?php endforeach; ?>
        </div><!-- /cart-items-list -->

        <div style="margin-top:16px;display:flex;gap:12px;align-items:center">
          <a href="products.php" class="btn btn--ghost btn--sm">
            <i class="fa-solid fa-arrow-left"></i> Continue Shopping
          </a>
        </div>
      <?php endif; ?>
    </div><!-- /left col -->


    <!-- ── Right column: summary + checkout ── -->
    <?php if (!empty($cartItems)): ?>
    <div class="order-summary" id="order-summary">
      <h2 class="order-summary__title">
        <i class="fa-solid fa-receipt" style="color:var(--blue-600);margin-right:6px"></i>
        Order Summary
      </h2>

      <div class="summary-row">
        <span>Subtotal (<?= $totalItems ?> item<?= $totalItems !== 1 ? 's' : '' ?>)</span>
        <span id="summary-subtotal">KSh <?= number_format($subtotal, 0) ?></span>
      </div>
      <div class="summary-row">
        <span>Shipping</span>
        <span style="color:var(--green-500);font-weight:600">Free</span>
      </div>
      <?php if ($tax > 0): ?>
      <div class="summary-row">
        <span>VAT (16%)</span>
        <span id="summary-tax">KSh <?= number_format($tax, 0) ?></span>
      </div>
      <?php endif; ?>
      <div class="summary-divider"></div>
      <div class="summary-total">
        <span>Total</span>
        <span id="summary-total">KSh <?= number_format($total, 0) ?></span>
      </div>
      <p class="summary-shipping-note">
        <i class="fa-solid fa-shield-check" style="color:var(--green-500)"></i>
        Free delivery on all orders
      </p>

      <button class="btn btn--checkout" id="checkout-btn">
        <i class="fa-solid fa-lock"></i>
        Proceed to Checkout
      </button>

      <div style="margin-top:14px;display:flex;gap:8px;justify-content:center;flex-wrap:wrap">
        <span style="font-size:.7rem;color:var(--grey-400);display:flex;align-items:center;gap:4px">
          <i class="fa-brands fa-cc-visa" style="font-size:.9rem"></i> Visa
        </span>
        <span style="font-size:.7rem;color:var(--grey-400);display:flex;align-items:center;gap:4px">
          <i class="fa-brands fa-cc-mastercard" style="font-size:.9rem"></i> Mastercard
        </span>
        <span style="font-size:.7rem;color:var(--grey-400);display:flex;align-items:center;gap:4px">
          <i class="fa-solid fa-mobile-screen" style="font-size:.85rem"></i> M-Pesa
        </span>
        <span style="font-size:.7rem;color:var(--grey-400);display:flex;align-items:center;gap:4px">
          <i class="fa-solid fa-file-invoice" style="font-size:.85rem"></i> LPO
        </span>
      </div>
    </div><!-- /order-summary -->
    <?php endif; ?>

  </div><!-- /container -->
</main>


<!-- ═══════════ CHECKOUT MODAL ════════════════════════════════ -->
<div class="checkout-overlay" id="checkout-overlay" style="display:none" aria-modal="true" role="dialog">
  <div class="checkout-modal" id="checkout-modal">

    <div class="checkout-modal__header">
      <span class="checkout-modal__title">
        <i class="fa-solid fa-bag-shopping" style="color:var(--blue-600)"></i>
        Checkout
      </span>
      <button class="checkout-modal__close" id="checkout-close" aria-label="Close">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <div class="checkout-modal__body" id="checkout-body">

      <!-- Error display -->
      <div class="checkout-error" id="checkout-error" style="display:none">
        <i class="fa-solid fa-circle-exclamation"></i>
        <span id="checkout-error-msg"></span>
      </div>

      <form id="checkout-form" class="checkout-form" novalidate>
        <input type="hidden" name="mode" value="cart" />

        <!-- Contact -->
        <p class="form-section-label">
          <i class="fa-solid fa-user" style="color:var(--blue-600)"></i>
          Your Details
        </p>
        <div class="form-row">
          <div class="form-group">
            <label for="co-first">First Name <span class="req">*</span></label>
            <input type="text" id="co-first" name="first_name"
                   value="<?= htmlspecialchars($prefill['first_name']) ?>"
                   placeholder="Jane" required maxlength="60" autocomplete="given-name" />
          </div>
          <div class="form-group">
            <label for="co-last">Last Name <span class="req">*</span></label>
            <input type="text" id="co-last" name="last_name"
                   value="<?= htmlspecialchars($prefill['last_name']) ?>"
                   placeholder="Wanjiku" required maxlength="60" autocomplete="family-name" />
          </div>
        </div>
        <div class="form-group">
          <label for="co-email">Email Address <span class="req">*</span></label>
          <input type="email" id="co-email" name="email"
                 value="<?= htmlspecialchars($prefill['email']) ?>"
                 placeholder="jane@hospital.co.ke" required maxlength="180" autocomplete="email" />
        </div>
        <div class="form-group">
          <label for="co-phone">Phone Number <span class="req">*</span></label>
          <input type="tel" id="co-phone" name="phone"
                 placeholder="+254 700 000 000" required maxlength="30" autocomplete="tel" />
        </div>

        <!-- Delivery -->
        <p class="form-section-label" style="margin-top:16px">
          <i class="fa-solid fa-truck-fast" style="color:var(--blue-600)"></i>
          Delivery Information
        </p>
        <div class="form-group">
          <label for="co-address">Delivery Address <span class="req">*</span></label>
          <textarea id="co-address" name="delivery_address"
                    placeholder="Street, building, floor…" required></textarea>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label for="co-city">City <span class="req">*</span></label>
            <input type="text" id="co-city" name="city"
                   placeholder="Nairobi" required maxlength="80" />
          </div>
          <div class="form-group">
            <label for="co-country">Country</label>
            <select id="co-country" name="country">
              <option value="Kenya"        selected>Kenya</option>
              <option value="Uganda">Uganda</option>
              <option value="Tanzania">Tanzania</option>
              <option value="Rwanda">Rwanda</option>
              <option value="Ethiopia">Ethiopia</option>
              <option value="Other">Other</option>
            </select>
          </div>
        </div>

        <!-- Payment -->
        <p class="form-section-label" style="margin-top:16px">
          <i class="fa-solid fa-credit-card" style="color:var(--blue-600)"></i>
          Payment Method <span class="req">*</span>
        </p>
        <div class="payment-grid">
          <label class="payment-tile selected" id="pm-mpesa">
            <input type="radio" name="payment_method" value="mpesa" checked />
            <i class="fa-solid fa-mobile-screen-button" style="color:#00a651"></i>
            M-Pesa / Mobile
          </label>
          <label class="payment-tile" id="pm-bank">
            <input type="radio" name="payment_method" value="bank_transfer" />
            <i class="fa-solid fa-building-columns" style="color:var(--blue-600)"></i>
            Bank Transfer
          </label>
          <label class="payment-tile" id="pm-lpo">
            <input type="radio" name="payment_method" value="lpo" />
            <i class="fa-solid fa-file-invoice" style="color:#d97706"></i>
            LPO / Purchase Order
          </label>
          <label class="payment-tile" id="pm-cod">
            <input type="radio" name="payment_method" value="cash_on_delivery" />
            <i class="fa-solid fa-money-bill-wave" style="color:var(--green-500)"></i>
            Cash on Delivery
          </label>
        </div>

        <!-- Notes -->
        <div class="form-group" style="margin-top:14px">
          <label for="co-notes">Order Notes (optional)</label>
          <textarea id="co-notes" name="notes"
                    placeholder="Special delivery instructions, preferred time, etc.…"
                    maxlength="500"></textarea>
        </div>
      </form>
    </div>

    <div class="checkout-modal__footer" id="checkout-footer">
      <button class="btn btn--ghost" id="checkout-cancel">Cancel</button>
      <button class="btn btn--primary" id="checkout-submit-btn" style="min-width:160px">
        <span class="btn-text">
          <i class="fa-solid fa-paper-plane"></i>
          Place Order
          — KSh <span id="modal-total"><?= number_format($total, 0) ?></span>
        </span>
        <span class="btn-spinner" style="display:none">
          <i class="fa-solid fa-spinner fa-spin"></i> Placing…
        </span>
      </button>
    </div>

  </div><!-- /checkout-modal -->
</div><!-- /checkout-overlay -->


<!-- Toast container -->
<div class="toast-container" id="toast-container" aria-live="polite"></div>

<!-- Scroll to top -->
<button class="scroll-top" id="scroll-top" aria-label="Scroll to top">
  <i class="fa-solid fa-arrow-up"></i>
</button>

<script src="main.js"></script>
<script>
'use strict';
/* ============================================================
   CART PAGE JAVASCRIPT
   Handles:
     1. Quantity updates → ajax/update_cart.php
     2. Remove item     → ajax/remove_cart.php
     3. Clear all       → ajax/clear_cart.php
     4. Totals recalculation (client-side after each change)
     5. Checkout modal  → ajax/place_order.php (mode=cart)
============================================================ */

/* ── Helpers ──────────────────────────────────────────────── */
function fmt(n) {
  return 'KSh ' + Number(n).toLocaleString('en-KE', { minimumFractionDigits:0, maximumFractionDigits:0 });
}

function showToast(msg, type='info', dur=3500) {
  const icons = { success:'fa-circle-check', error:'fa-circle-xmark', info:'fa-circle-info' };
  const t     = document.createElement('div');
  t.className = `toast toast--${type}`;
  t.innerHTML = `<i class="fa-solid ${icons[type]||icons.info} toast__icon"></i><span>${msg}</span>`;
  document.getElementById('toast-container')?.appendChild(t);
  setTimeout(() => {
    t.classList.add('toast--out');
    t.addEventListener('animationend', () => t.remove(), { once: true });
  }, dur);
}

async function ajaxPost(url, data) {
  const fd = new FormData();
  for (const [k, v] of Object.entries(data)) fd.append(k, v);
  const res  = await fetch(url, {
    method: 'POST', body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
  });
  const json = await res.json();
  if (!json.success) throw new Error(json.message || 'Request failed');
  return json;
}

/* ── Recalculate totals from the DOM ─────────────────────── */
function recalcTotals() {
  let subtotal   = 0;
  let totalItems = 0;
  document.querySelectorAll('.cart-item').forEach(row => {
    const price = parseFloat(row.dataset.price) || 0;
    const qty   = parseInt(row.querySelector('.qty-ctrl__input')?.value) || 0;
    const line  = price * qty;
    subtotal   += line;
    totalItems += qty;

    const lineEl = row.querySelector('.cart-item__line-total');
    if (lineEl) lineEl.textContent = fmt(line);
  });

  const tax      = 0; /* adjust if VAT applies */
  const shipping  = 0;
  const total     = subtotal + tax + shipping;

  const sub = document.getElementById('summary-subtotal');
  const tot = document.getElementById('summary-total');
  const mod = document.getElementById('modal-total');

  if (sub) sub.textContent = fmt(subtotal);
  if (tot) tot.textContent = fmt(total);
  if (mod) mod.textContent = Number(total).toLocaleString('en-KE', { minimumFractionDigits:0, maximumFractionDigits:0 });

  /* Update cart badge in nav */
  const badge = document.getElementById('cart-count');
  if (badge) badge.textContent = totalItems;

  return { subtotal, total, totalItems };
}

/* ── Qty: decrease ───────────────────────────────────────── */
document.addEventListener('click', async e => {
  const btn = e.target.closest('.qty-dec');
  if (!btn) return;

  const cartId = btn.dataset.cartId;
  const row    = document.getElementById(`cart-item-${cartId}`);
  const inp    = row?.querySelector('.qty-ctrl__input');
  const incBtn = row?.querySelector('.qty-inc');
  if (!inp) return;

  const newQty = Math.max(1, parseInt(inp.value) - 1);
  inp.value    = newQty;
  btn.disabled = newQty <= 1;
  if (incBtn) incBtn.disabled = false;
  recalcTotals();

  try {
    await ajaxPost('update_cart.php', { cart_id: cartId, quantity: newQty });
  } catch(err) { showToast(err.message, 'error'); }
});

/* ── Qty: increase ───────────────────────────────────────── */
document.addEventListener('click', async e => {
  const btn = e.target.closest('.qty-inc');
  if (!btn) return;

  const cartId = btn.dataset.cartId;
  const row    = document.getElementById(`cart-item-${cartId}`);
  const inp    = row?.querySelector('.qty-ctrl__input');
  const decBtn = row?.querySelector('.qty-dec');
  const stock  = parseInt(row?.dataset.stock) || 9999;
  if (!inp) return;

  const newQty = Math.min(stock, parseInt(inp.value) + 1);
  inp.value    = newQty;
  btn.disabled = newQty >= stock;
  if (decBtn) decBtn.disabled = newQty <= 1;
  recalcTotals();

  try {
    await ajaxPost('ajax/update_cart.php', { cart_id: cartId, quantity: newQty });
  } catch(err) { showToast(err.message, 'error'); }
});

/* ── Qty: manual input ───────────────────────────────────── */
document.addEventListener('change', async e => {
  const inp = e.target.closest('.qty-ctrl__input');
  if (!inp) return;

  const cartId = inp.dataset.cartId;
  const row    = document.getElementById(`cart-item-${cartId}`);
  const stock  = parseInt(row?.dataset.stock) || 9999;
  let   val    = Math.max(1, Math.min(stock, parseInt(inp.value) || 1));
  inp.value    = val;

  const decBtn = row?.querySelector('.qty-dec');
  const incBtn = row?.querySelector('.qty-inc');
  if (decBtn) decBtn.disabled = val <= 1;
  if (incBtn) incBtn.disabled = val >= stock;

  recalcTotals();

  try {
    await ajaxPost('update_cart.php', { cart_id: cartId, quantity: val });
  } catch(err) { showToast(err.message, 'error'); }
});

/* ── Remove single item ──────────────────────────────────── */
document.addEventListener('click', async e => {
  const btn = e.target.closest('.cart-item__remove');
  if (!btn) return;

  const cartId = btn.dataset.cartId;
  const row    = document.getElementById(`cart-item-${cartId}`);
  if (!row) return;

  /* Animate out */
  row.classList.add('cart-item--removing');

  try {
    await ajaxPost('remove_cart.php', { cart_id: cartId });
    row.addEventListener('transitionend', () => {
      row.remove();
      const remaining = document.querySelectorAll('.cart-item').length;
      recalcTotals();

      if (remaining === 0) {
        /* Show empty state */
        location.reload();
      }
    }, { once: true });
  } catch(err) {
    row.classList.remove('cart-item--removing');
    showToast(err.message, 'error');
  }
});

/* ── Clear all items ─────────────────────────────────────── */
document.getElementById('clear-cart-btn')?.addEventListener('click', async () => {
  if (!confirm('Remove all items from your cart?')) return;
  try {
    await ajaxPost('ajax/clear_cart.php', {});
    location.reload();
  } catch(err) { showToast(err.message, 'error'); }
});


/* ═══════════════════════════════════════════════════════════
   CHECKOUT MODAL
═══════════════════════════════════════════════════════════ */
const overlay  = document.getElementById('checkout-overlay');
const modal    = document.getElementById('checkout-modal');

function openCheckout() {
  recalcTotals();
  overlay.style.display = 'flex';
  document.body.style.overflow = 'hidden';
  document.getElementById('co-first')?.focus();
}
function closeCheckout() {
  overlay.style.display = 'none';
  document.body.style.overflow = '';
}

document.getElementById('checkout-btn')?.addEventListener('click',  openCheckout);
document.getElementById('checkout-close')?.addEventListener('click', closeCheckout);
document.getElementById('checkout-cancel')?.addEventListener('click', closeCheckout);
overlay?.addEventListener('click', e => { if (e.target === overlay) closeCheckout(); });
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && overlay?.style.display === 'flex') closeCheckout();
});

/* Payment tile highlight */
document.querySelectorAll('.payment-tile').forEach(tile => {
  tile.addEventListener('click', () => {
    document.querySelectorAll('.payment-tile').forEach(t => t.classList.remove('selected'));
    tile.classList.add('selected');
  });
});

/* Submit checkout */
document.getElementById('checkout-submit-btn')?.addEventListener('click', async () => {
  const form   = document.getElementById('checkout-form');
  const errEl  = document.getElementById('checkout-error');
  const errMsg = document.getElementById('checkout-error-msg');
  const btn    = document.getElementById('checkout-submit-btn');
  if (!form) return;

  /* Hide previous error */
  errEl.style.display = 'none';

  /* Client-side validation */
  const fields = [
    { id:'co-first',   label:'First name' },
    { id:'co-last',    label:'Last name' },
    { id:'co-email',   label:'Email address' },
    { id:'co-phone',   label:'Phone number' },
    { id:'co-address', label:'Delivery address' },
    { id:'co-city',    label:'City' },
  ];
  for (const { id, label } of fields) {
    const el  = document.getElementById(id);
    const val = el?.value.trim();
    el?.classList.remove('is-invalid');
    if (!val) {
      el?.classList.add('is-invalid');
      el?.scrollIntoView({ behavior:'smooth', block:'center' });
      errMsg.textContent  = `${label} is required.`;
      errEl.style.display = 'flex';
      el?.focus();
      return;
    }
  }
  const emailVal = document.getElementById('co-email').value.trim();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
    document.getElementById('co-email').classList.add('is-invalid');
    errMsg.textContent  = 'Please enter a valid email address.';
    errEl.style.display = 'flex';
    return;
  }

  /* Show loading */
  const btnText    = btn.querySelector('.btn-text');
  const btnSpinner = btn.querySelector('.btn-spinner');
  btn.disabled        = true;
  btnText.style.display    = 'none';
  btnSpinner.style.display = 'inline-flex';

  try {
    const fd = new FormData(form);
    const res  = await fetch('place_order.php', {
      method: 'POST', body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
    });
    const data = await res.json();

    if (data.success) {
      /* Replace modal content with success message */
      document.getElementById('checkout-body').innerHTML = `
        <div class="order-success">
          <div class="order-success__icon"><i class="fa-solid fa-circle-check"></i></div>
          <h2 style="font-size:1.2rem;font-weight:800;color:var(--grey-900);margin-bottom:6px">
            Order Placed!
          </h2>
          <p style="font-size:.875rem;color:var(--grey-500);margin-bottom:8px">
            Thank you! Your order has been received.<br>
            Our team will contact you within <strong>2 business hours</strong>.
          </p>
          <div class="order-success__ref">${escHtml(data.reference)}</div>
          <p style="font-size:.78rem;color:var(--grey-400);margin-bottom:24px">
            Confirmation sent to <strong>${escHtml(data.email || '')}</strong>
          </p>
          <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
            <a href="orders.php" class="btn btn--primary">
              <i class="fa-solid fa-box"></i> View My Orders
            </a>
            <a href="products.php" class="btn btn--ghost">Continue Shopping</a>
          </div>
        </div>`;
      document.getElementById('checkout-footer').style.display = 'none';
      showToast('Order placed! Ref: ' + data.reference, 'success', 6000);
    } else {
      throw new Error(data.message || 'Order failed. Please try again.');
    }
  } catch (err) {
    errMsg.textContent  = err.message || 'Something went wrong. Please try again.';
    errEl.style.display = 'flex';
    btn.disabled        = false;
    btnText.style.display    = '';
    btnSpinner.style.display = 'none';
  }
});

function escHtml(s) {
  if (typeof s !== 'string') return '';
  return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
          .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}

/* Run once on load */
recalcTotals();
</script>
</body>
</html>