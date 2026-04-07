<?php

require_once 'db.php';
require_once 'functions.php';
require_once 'product_carousel.php';

session_start();

$categories       = getCategories($pdo);
$featuredProducts = getFeaturedProducts($pdo, 8);   // now includes 'gallery' per product
$cartCount        = getCartCount($pdo, $_SESSION['user_id'] ?? null, $_COOKIE['cart_token'] ?? null);
$currentUser      = getCurrentUser($pdo, $_SESSION['user_id'] ?? null);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

/* ─── Product JSON island (for Quick View + Buy Now JS) ── */
$productsDataJson = json_encode(
    array_map(fn($p) => [
        'id'             => (int)$p['id'],
        'name'           => $p['name'],
        'price'          => (float)$p['price'],
        'original_price' => $p['original_price'] ? (float)$p['original_price'] : null,
        'image_url'      => !empty($p['gallery'])
                                ? $p['gallery'][0]['image_url']       // first gallery image
                                : ($p['image_url'] ?? ''),
        'gallery'        => array_map(fn($g) => $g['image_url'], $p['gallery'] ?? []),
        'category_name'  => $p['category_name'] ?? '',
        'stock_qty'      => (int)($p['stock_qty'] ?? 0),
        'badge'          => $p['badge'] ?? '',
    ], $featuredProducts),
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Fichima Medical – Advanced medical equipment for modern healthcare. ISO-certified products, fast delivery, and expert after-sales support." />
  <title>Medithrex | Advanced Medical Equipment</title>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,300;9..144,500;9..144,600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <link rel="stylesheet" href="styles.css" />

  <style>
  /* ── Product card additions (unchanged from previous build) ── */
  .product-card__stock {
    display: inline-flex; align-items: center; gap: 4px;
    font-size: .68rem; font-weight: 700;
    padding: 2px 8px; border-radius: var(--radius-full);
    margin-bottom: 6px;
  }
  .product-card__stock--in  { background: var(--green-100); color: #15803d; }
  .product-card__stock--low { background: #fef3c7;           color: #b45309; }
  .product-card__stock--out { background: var(--red-100);    color: #b91c1c; }
  .product-card__qty-row {
    display: flex; align-items: center; gap: 8px; margin: 8px 0;
  }
  .product-card__qty-label { font-size:.72rem;color:var(--grey-500);font-weight:600;flex-shrink:0; }
  .qty-ctrl {
    display:flex; border:1.5px solid var(--grey-200); border-radius:7px; overflow:hidden;
  }
  .qty-ctrl__btn {
    width:28px;height:28px;background:var(--grey-100);border:none;
    font-size:.9rem;font-weight:700;color:var(--grey-700);cursor:pointer;
    display:flex;align-items:center;justify-content:center;
    transition:background var(--transition-fast);flex-shrink:0;
  }
  .qty-ctrl__btn:hover:not(:disabled) { background:var(--grey-200); }
  .qty-ctrl__btn:disabled { opacity:.35;cursor:not-allowed; }
  .qty-ctrl__input {
    width:38px;height:28px;border:none;
    border-left:1.5px solid var(--grey-200);border-right:1.5px solid var(--grey-200);
    text-align:center;font-size:.8rem;font-weight:700;color:var(--grey-900);
    background:var(--white);-moz-appearance:textfield;font-family:inherit;
  }
  .qty-ctrl__input::-webkit-inner-spin-button,
  .qty-ctrl__input::-webkit-outer-spin-button { -webkit-appearance:none; }
  .product-card__action-row {
    display:flex;gap:6px;margin-top:auto;
  }
  .product-card__action-row .btn { flex:1;justify-content:center;font-size:.78rem; }

  /* Quick-view overlay on carousel */
  .product-card__qv-overlay {
    position:absolute;inset:0;
    background:rgba(10,37,64,.42);
    display:flex;align-items:center;justify-content:center;
    opacity:0;transition:opacity .2s ease;
    pointer-events:none;
    z-index:4;
  }
  .product-card:hover .product-card__qv-overlay { opacity:1;pointer-events:auto; }
  .product-card__qv-btn {
    background:var(--white);color:var(--blue-600);
    border:none;padding:7px 16px;border-radius:var(--radius-full);
    font-size:.78rem;font-weight:700;cursor:pointer;
    display:flex;align-items:center;gap:6px;
    transition:background var(--transition-fast);
  }
  .product-card__qv-btn:hover { background:var(--blue-50); }

  /* Quick-view modal */
  .qv-backdrop {
    position:fixed;inset:0;background:rgba(10,37,64,.5);z-index:1200;
    display:flex;align-items:center;justify-content:center;
    padding:16px;backdrop-filter:blur(3px);animation:qvFadeIn .18s ease;
  }
  @keyframes qvFadeIn{from{opacity:0}to{opacity:1}}
  .qv-modal {
    background:var(--white);border-radius:var(--radius-xl);
    width:100%;max-width:680px;max-height:90vh;overflow-y:auto;
    box-shadow:0 24px 64px rgba(0,0,0,.18);animation:qvSlideUp .2s ease;
    display:grid;grid-template-columns:1fr 1fr;position:relative;
  }
  @keyframes qvSlideUp{from{transform:translateY(16px);opacity:0}to{transform:translateY(0);opacity:1}}
  .qv-modal__img {
    width:100%;height:100%;min-height:300px;max-height:440px;
    object-fit:contain;padding:12px;
    border-radius:var(--radius-xl) 0 0 var(--radius-xl);
    background:var(--grey-50);
  }
  .qv-modal__body {
    padding:28px 24px;display:flex;flex-direction:column;gap:10px;position:relative;
  }
  .qv-modal__close {
    position:absolute;top:14px;right:14px;
    width:32px;height:32px;border-radius:50%;border:none;
    background:var(--grey-100);cursor:pointer;
    display:flex;align-items:center;justify-content:center;
    color:var(--grey-500);font-size:.875rem;
    transition:background var(--transition-fast);z-index:1;
  }
  .qv-modal__close:hover{background:var(--grey-200);}
  .qv-modal__cat{font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.09em;color:var(--blue-600);}
  .qv-modal__name{font-size:1.1rem;font-weight:800;color:var(--grey-900);line-height:1.3;padding-right:30px;}
  .qv-modal__price{display:flex;align-items:baseline;gap:8px;}
  .qv-modal__price-current{font-size:1.3rem;font-weight:800;color:var(--blue-700);}
  .qv-modal__price-orig{font-size:.875rem;text-decoration:line-through;color:var(--grey-400);}
  .qv-modal__actions{display:flex;gap:8px;margin-top:6px;}
  .qv-modal__actions .btn{flex:1;justify-content:center;}
  .qv-modal__link{font-size:.75rem;color:var(--blue-600);text-align:center;margin-top:4px;display:block;}
  .qv-modal__link:hover{text-decoration:underline;}

  /* Buy-Now modal */
  .bn-backdrop{position:fixed;inset:0;background:rgba(10,37,64,.55);z-index:1300;
    display:flex;align-items:center;justify-content:center;padding:16px;
    backdrop-filter:blur(4px);animation:qvFadeIn .18s ease;}
  .bn-modal{background:var(--white);border-radius:var(--radius-xl);width:100%;max-width:520px;
    max-height:90vh;overflow-y:auto;box-shadow:0 24px 64px rgba(0,0,0,.18);
    animation:qvSlideUp .22s ease;}
  .bn-modal__header{padding:18px 22px 14px;border-bottom:1px solid var(--grey-100);
    display:flex;align-items:center;justify-content:space-between;
    position:sticky;top:0;background:var(--white);z-index:1;}
  .bn-modal__title{font-size:.9375rem;font-weight:800;color:var(--grey-900);
    display:flex;align-items:center;gap:8px;}
  .bn-modal__close{width:32px;height:32px;border-radius:50%;border:none;
    background:var(--grey-100);cursor:pointer;display:flex;align-items:center;
    justify-content:center;color:var(--grey-500);font-size:.875rem;
    transition:background var(--transition-fast);}
  .bn-modal__close:hover{background:var(--grey-200);}
  .bn-modal__body{padding:20px 22px;}
  .bn-modal__footer{padding:14px 22px;border-top:1px solid var(--grey-100);
    display:flex;gap:10px;justify-content:flex-end;
    position:sticky;bottom:0;background:var(--white);}
  .bn-summary{background:var(--grey-50);border-radius:10px;padding:14px 16px;margin-bottom:18px;}
  .bn-summary__row{display:flex;justify-content:space-between;font-size:.875rem;
    padding:5px 0;border-bottom:1px solid var(--grey-100);color:var(--grey-600);}
  .bn-summary__row:last-child{border-bottom:none;}
  .bn-summary__total{display:flex;justify-content:space-between;font-weight:800;
    font-size:1rem;color:var(--blue-700);padding-top:10px;margin-top:4px;
    border-top:2px solid var(--blue-600);}
  .co-form .form-row{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
  .co-form .fg{margin-bottom:12px;}
  .co-form label{display:block;font-size:.78rem;font-weight:600;color:var(--grey-700);margin-bottom:4px;}
  .co-form label .req{color:var(--red-500);}
  .co-form input,.co-form select,.co-form textarea{
    width:100%;padding:9px 12px;border:1.5px solid var(--grey-200);border-radius:8px;
    font-size:.875rem;color:var(--grey-900);background:var(--white);font-family:inherit;
    transition:border-color .15s,box-shadow .15s;}
  .co-form input:focus,.co-form select:focus,.co-form textarea:focus{
    border-color:var(--blue-600);box-shadow:0 0 0 3px rgba(26,92,200,.1);outline:none;}
  .co-form input.is-invalid,.co-form select.is-invalid{border-color:var(--red-500);}
  .co-form textarea{resize:vertical;min-height:66px;}
  .pm-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:4px;}
  .pm-tile{display:flex;align-items:center;gap:8px;padding:9px 12px;
    border:2px solid var(--grey-200);border-radius:8px;cursor:pointer;
    font-size:.8rem;font-weight:600;color:var(--grey-600);user-select:none;
    transition:all .15s;font-family:inherit;}
  .pm-tile input[type="radio"]{display:none;}
  .pm-tile:hover{border-color:var(--blue-400);}
  .pm-tile.selected{border-color:var(--blue-600);background:var(--blue-50);color:var(--blue-700);}
  .pm-tile i{font-size:.95rem;}
  .modal-err{display:none;align-items:flex-start;gap:8px;padding:10px 13px;
    border-radius:8px;background:var(--red-100);color:#b91c1c;
    font-size:.82rem;font-weight:500;margin-bottom:12px;}
  .modal-err i{flex-shrink:0;margin-top:1px;}
  .order-ok{text-align:center;padding:32px 22px;}
  .order-ok__icon{font-size:3rem;color:var(--green-500);margin-bottom:14px;}
  .order-ok__ref{display:inline-block;background:var(--grey-50);border:1.5px solid var(--grey-200);
    border-radius:8px;padding:6px 16px;font-size:.875rem;font-weight:700;
    color:var(--blue-600);margin:8px 0 18px;letter-spacing:.03em;}
  @media(max-width:580px){
    .qv-modal{grid-template-columns:1fr;}
    .qv-modal__img{border-radius:var(--radius-xl) var(--radius-xl) 0 0;min-height:200px;max-height:240px;}
    .co-form .form-row{grid-template-columns:1fr;}
    .pm-grid{grid-template-columns:1fr;}
  }
  </style>
</head>
<body>

<!-- Flash -->
<?php if ($flash): ?>
<div class="flash flash--<?= htmlspecialchars($flash['type']) ?>" id="flash-message">
  <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
  <?= htmlspecialchars($flash['message']) ?>
  <button class="flash__close" onclick="this.parentElement.remove()">
    <i class="fa-solid fa-xmark"></i>
  </button>
</div>
<?php endif; ?>


<!-- ═══════════ NAVBAR ═══════════════════════════════════════ -->
<header class="navbar" id="navbar">
  <div class="container navbar__inner">
    <a href="index.php" class="navbar__logo">
      <span class="navbar__logo-text">Medithrex</span>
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
          <div class="navbar__user-avatar"><?= strtoupper(substr($currentUser['first_name'],0,1)) ?></div>
          <span class="navbar__user-name"><?= htmlspecialchars($currentUser['first_name']) ?></span>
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


<!-- ═══════════ HERO ════════════════════════════════════════ -->
<section class="hero" id="home">
  <div class="container hero__inner">
    <div class="hero__content">
      <div class="hero__badge">
        <i class="fa-solid fa-shield-halved"></i> ISO 13485 Certified
      </div>
      <h1 class="hero__heading">Advanced medical equipment for <em>modern healthcare</em></h1>
      <p class="hero__subtext">Supplying hospitals, clinics, and healthcare facilities across Africa with precision-engineered, certified medical equipment — backed by expert support.</p>
      <div class="hero__cta">
        <a href="#featured" class="btn btn--primary btn--lg">
          <i class="fa-solid fa-magnifying-glass"></i> Browse Products
        </a>
        <a href="quote.php" class="btn btn--outline btn--lg">
          <i class="fa-regular fa-file-lines"></i> Request Quote
        </a>
      </div>
      <div class="hero__stats">
        <div class="hero__stat"><span class="hero__stat-value">2,000+</span><span class="hero__stat-label">Products</span></div>
        <div class="hero__stat-divider"></div>
        <div class="hero__stat"><span class="hero__stat-value">ISO</span><span class="hero__stat-label">Certified</span></div>
        <div class="hero__stat-divider"></div>
        <div class="hero__stat"><span class="hero__stat-value">48hr</span><span class="hero__stat-label">Fast Delivery</span></div>
        <div class="hero__stat-divider"></div>
        <div class="hero__stat"><span class="hero__stat-value">500+</span><span class="hero__stat-label">Clients</span></div>
      </div>
    </div>
    <div class="hero__categories">
      <p class="hero__categories-label">Shop by Category</p>
      <div class="hero__categories-grid">
        <?php foreach (array_slice($categories, 0, 6) as $cat): ?>
        <a href="products.php?category=<?= (int)$cat['id'] ?>" class="hero__cat-card">
          <div class="hero__cat-icon">
            <?php if (!empty($cat['icon_url'])): ?>
              <img src="<?= htmlspecialchars($cat['icon_url']) ?>"
                   alt="<?= htmlspecialchars($cat['name']) ?>" loading="lazy" />
            <?php else: ?>
              <i class="fa-solid fa-tag" style="font-size:1.5rem;color:var(--blue-500)"></i>
            <?php endif; ?>
          </div>
          <span><?= htmlspecialchars($cat['name']) ?></span>
        </a>
        <?php endforeach; ?>
      </div>
      <a href="products.php" class="hero__view-all">
        View all categories <i class="fa-solid fa-arrow-right"></i>
      </a>
    </div>
  </div>
  <div class="hero__blob hero__blob--1"></div>
  <div class="hero__blob hero__blob--2"></div>
</section>


<!-- ═══════════ TRUST BAR ════════════════════════════════════ -->
<section class="trust-bar">
  <div class="container">
    <p class="trust-bar__label">Trusted by leading healthcare institutions</p>
    <div class="trust-bar__logos">
      <div class="trust-bar__logo"><i class="fa-solid fa-hospital"></i> Kenyatta National Hospital</div>
      <div class="trust-bar__logo"><i class="fa-solid fa-hospital"></i> Aga Khan University Hospital</div>
      <div class="trust-bar__logo"><i class="fa-solid fa-hospital"></i> Nairobi Women's Hospital</div>
      <div class="trust-bar__logo"><i class="fa-solid fa-hospital"></i> Mater Hospital</div>
      <div class="trust-bar__logo"><i class="fa-solid fa-hospital"></i> MP Shah Hospital</div>
      <div class="trust-bar__logo"><i class="fa-solid fa-hospital"></i> Karen Hospital</div>
    </div>
  </div>
</section>


<!-- ═══════════ CATEGORIES ═══════════════════════════════════ -->
<section class="section categories" id="categories">
  <div class="container">
    <div class="section__header">
      <div class="section__tag">Product Range</div>
      <h2 class="section__title">Browse by Category</h2>
      <p class="section__subtitle">Explore our comprehensive range of certified medical equipment.</p>
    </div>
    <div class="categories__grid">
      <?php foreach ($categories as $cat): ?>
      <a href="products.php?category=<?= (int)$cat['id'] ?>" class="category-card">
        <div class="category-card__img-wrap">
          <img src="<?= htmlspecialchars($cat['image_url'] ?? 'assets/images/categories/default.jpg') ?>"
               alt="<?= htmlspecialchars($cat['name']) ?>" loading="lazy" />
        </div>
        <div class="category-card__body">
          <h3 class="category-card__name"><?= htmlspecialchars($cat['name']) ?></h3>
          <span class="category-card__count"><?= number_format((int)$cat['product_count']) ?> products</span>
        </div>
        <div class="category-card__arrow"><i class="fa-solid fa-arrow-right"></i></div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>


<!-- ═══════════ FEATURED PRODUCTS — with image carousel ═════ -->
<section class="section featured-products" id="featured">
  <div class="container">
    <div class="section__header">
      <div class="section__tag">Top Picks</div>
      <h2 class="section__title">Featured Products</h2>
      <p class="section__subtitle">Hand-selected products from our most trusted manufacturers.</p>
    </div>

    <div class="products__grid" id="products-grid">
      <?php foreach ($featuredProducts as $product):
        $stock      = (int)($product['stock_qty'] ?? 0);
        $outOfStock = ($stock === 0);
        $lowStock   = !$outOfStock && $stock <= 5;
      ?>
      <div class="product-card"
           data-product-id="<?= (int)$product['id'] ?>"
           data-price="<?= (float)$product['price'] ?>"
           data-stock="<?= $stock ?>">

        <!-- Badge -->
        <?php if (!empty($product['badge'])): ?>
          <div class="product-card__badge product-card__badge--<?= htmlspecialchars(strtolower($product['badge'])) ?>">
            <?= htmlspecialchars($product['badge']) ?>
          </div>
        <?php endif; ?>

        <!--
          CAROUSEL — replaces the single static <img>.
          renderProductCarousel() uses $product['gallery'] (from getFeaturedProducts)
          and falls back to $product['image_url'] if no gallery rows exist.
          The quick-view overlay is positioned absolutely over the carousel.
        -->
        <div style="position:relative">
          <?php renderProductCarousel($product) ?>
          <div class="product-card__qv-overlay">
            <button class="product-card__qv-btn qv-trigger"
                    data-id="<?= (int)$product['id'] ?>"
                    aria-label="Quick view <?= htmlspecialchars($product['name']) ?>">
              <i class="fa-regular fa-eye"></i> Quick View
            </button>
          </div>
        </div>

        <!-- Body -->
        <div class="product-card__body">
          <span class="product-card__category">
            <?= htmlspecialchars($product['category_name'] ?? '') ?>
          </span>
          <h3 class="product-card__name">
            <?= htmlspecialchars($product['name']) ?>
          </h3>

          <!-- Stock -->
          <?php if ($outOfStock): ?>
            <span class="product-card__stock product-card__stock--out">
              <i class="fa-solid fa-ban" style="font-size:.6rem"></i> Out of Stock
            </span>
          <?php elseif ($lowStock): ?>
            <span class="product-card__stock product-card__stock--low">
              <i class="fa-solid fa-circle-exclamation" style="font-size:.6rem"></i>
              Only <?= $stock ?> left
            </span>
          <?php else: ?>
            <span class="product-card__stock product-card__stock--in">
              <i class="fa-solid fa-circle-check" style="font-size:.6rem"></i> In Stock
            </span>
          <?php endif; ?>

          <!-- Price -->
          <div class="product-card__price" style="margin:4px 0 2px">
            <?php if (!empty($product['original_price']) && $product['original_price'] > $product['price']): ?>
              <span class="product-card__price-original">
                KSh <?= number_format((float)$product['original_price'], 0) ?>
              </span>
            <?php endif; ?>
            <span class="product-card__price-current">
              KSh <?= number_format((float)$product['price'], 0) ?>
            </span>
          </div>

          <!-- Qty selector -->
          <?php if (!$outOfStock): ?>
          <div class="product-card__qty-row">
            <span class="product-card__qty-label">Qty:</span>
            <div class="qty-ctrl">
              <button type="button" class="qty-ctrl__btn qty-dec" aria-label="Decrease" disabled>−</button>
              <input type="number" class="qty-ctrl__input" value="1" min="1" max="<?= $stock ?>" aria-label="Quantity" />
              <button type="button" class="qty-ctrl__btn qty-inc" aria-label="Increase">+</button>
            </div>
          </div>
          <?php endif; ?>

          <!-- Actions -->
          <div class="product-card__action-row">
            <?php if ($outOfStock): ?>
              <button class="btn btn--ghost btn--sm" disabled style="flex:1;justify-content:center;opacity:.5">
                <i class="fa-solid fa-ban"></i> Unavailable
              </button>
              <a href="quote.php?ref=<?= (int)$product['id'] ?>"
                 class="btn btn--outline btn--sm"
                 style="flex:1;justify-content:center;font-size:.75rem">
                <i class="fa-regular fa-file-lines"></i> Quote
              </a>
            <?php else: ?>
              <button class="btn btn--ghost btn--sm add-to-cart-btn"
                      data-product-id="<?= (int)$product['id'] ?>"
                      data-product-name="<?= htmlspecialchars($product['name'], ENT_QUOTES) ?>">
                <i class="fa-solid fa-cart-plus"></i> Cart
              </button>
              <button class="btn btn--primary btn--sm buy-now-btn"
                      data-id="<?= (int)$product['id'] ?>">
                <i class="fa-solid fa-bolt"></i> Buy Now
              </button>
            <?php endif; ?>
          </div>

        </div><!-- /product-card__body -->
      </div><!-- /product-card -->
      <?php endforeach; ?>
    </div>

    <div class="section__cta">
      <a href="products.php" class="btn btn--outline btn--lg">
        View All Products <i class="fa-solid fa-arrow-right"></i>
      </a>
    </div>
  </div>
</section>


<!-- ═══════════ WHY CHOOSE US ════════════════════════════════ -->
<section class="section why-us">
  <div class="container">
    <div class="section__header">
      <div class="section__tag">Our Advantage</div>
      <h2 class="section__title">Why Choose Fichima Medical?</h2>
    </div>
    <div class="why-us__grid">
      <div class="why-card">
        <div class="why-card__icon why-card__icon--blue"><i class="fa-solid fa-certificate"></i></div>
        <h3 class="why-card__title">Certified Products</h3>
        <p class="why-card__text">All products meet ISO 13485, CE, and FDA standards from verified manufacturers.</p>
      </div>
      <div class="why-card">
        <div class="why-card__icon why-card__icon--teal"><i class="fa-solid fa-truck-fast"></i></div>
        <h3 class="why-card__title">Fast Delivery</h3>
        <p class="why-card__text">Nationwide delivery within 48 hours for in-stock items. Emergency procurement available.</p>
      </div>
      <div class="why-card">
        <div class="why-card__icon why-card__icon--green"><i class="fa-solid fa-headset"></i></div>
        <h3 class="why-card__title">After-Sales Support</h3>
        <p class="why-card__text">Dedicated technical support for installation, calibration, and maintenance.</p>
      </div>
      <div class="why-card">
        <div class="why-card__icon why-card__icon--indigo"><i class="fa-solid fa-tags"></i></div>
        <h3 class="why-card__title">Competitive Pricing</h3>
        <p class="why-card__text">Direct manufacturer relationships allow the most competitive prices with flexible payment.</p>
      </div>
    </div>
  </div>
</section>


<!-- ═══════════ CTA BANNER ════════════════════════════════════ -->
<section class="cta-banner">
  <div class="container cta-banner__inner">
    <div class="cta-banner__content">
      <div class="cta-banner__icon"><i class="fa-solid fa-boxes-stacked"></i></div>
      <div>
        <h2 class="cta-banner__title">Need bulk medical supplies?</h2>
        <p class="cta-banner__text">We handle bulk procurement with competitive pricing and guaranteed timelines.</p>
      </div>
    </div>
    <div class="cta-banner__actions">
      <a href="quote.php" class="btn btn--white btn--lg">
        <i class="fa-regular fa-file-lines"></i> Request a Quote
      </a>
      <a href="tel:+254700000000" class="btn btn--white-outline btn--lg">
        <i class="fa-solid fa-phone"></i> Call Us
      </a>
    </div>
  </div>
</section>


<!-- ═══════════ TESTIMONIALS ══════════════════════════════════ -->
<section class="section testimonials">
  <div class="container">
    <div class="section__header">
      <div class="section__tag">Client Reviews</div>
      <h2 class="section__title">What Our Clients Say</h2>
    </div>
    <div class="testimonials__grid">
      <div class="testimonial-card">
        <div class="testimonial-card__stars">
          <?php for($i=0;$i<5;$i++): ?><i class="fa-solid fa-star"></i><?php endfor; ?>
        </div>
        <p class="testimonial-card__text">"Fichima Medical has been our go-to supplier for over three years. Their ICU equipment is top-notch, delivery is always on time, and the technical support team is exceptional."</p>
        <div class="testimonial-card__author">
          <div class="testimonial-card__avatar">DM</div>
          <div><strong>Dr. Daniel Mutua</strong><span>ICU Director, Nairobi General Hospital</span></div>
        </div>
      </div>
      <div class="testimonial-card testimonial-card--featured">
        <div class="testimonial-card__stars">
          <?php for($i=0;$i<5;$i++): ?><i class="fa-solid fa-star"></i><?php endfor; ?>
        </div>
        <p class="testimonial-card__text">"We equipped our entire surgical theatre through Fichima. The quote process was seamless, pricing was fair, and every piece arrived with full documentation."</p>
        <div class="testimonial-card__author">
          <div class="testimonial-card__avatar">SW</div>
          <div><strong>Sarah Wanjiku</strong><span>Procurement Officer, Rift Valley Hospital</span></div>
        </div>
      </div>
      <div class="testimonial-card">
        <div class="testimonial-card__stars">
          <?php for($i=0;$i<4;$i++): ?><i class="fa-solid fa-star"></i><?php endfor; ?>
          <i class="fa-regular fa-star"></i>
        </div>
        <p class="testimonial-card__text">"As a private clinic, budget matters. Fichima consistently offers competitive prices without compromising quality."</p>
        <div class="testimonial-card__author">
          <div class="testimonial-card__avatar">AO</div>
          <div><strong>Dr. Amina Odhiambo</strong><span>Clinical Director, Sunrise Family Clinic</span></div>
        </div>
      </div>
    </div>
  </div>
</section>


<!-- ═══════════ NEWSLETTER ════════════════════════════════════ -->
<section class="newsletter">
  <div class="container newsletter__inner">
    <div class="newsletter__content">
      <div class="newsletter__icon"><i class="fa-solid fa-envelope-open-text"></i></div>
      <div>
        <h2 class="newsletter__title">Stay updated with new arrivals &amp; offers</h2>
        <p class="newsletter__text">Subscribe for the latest product releases, industry news, and exclusive discounts.</p>
      </div>
    </div>
    <form class="newsletter__form" id="newsletter-form" novalidate>
      <div class="newsletter__input-wrap">
        <input type="email" id="newsletter-email" name="email"
               placeholder="Enter your email address" required class="newsletter__input" />
        <button type="submit" class="btn btn--primary newsletter__btn" id="newsletter-btn">
          <span class="btn-text">Subscribe</span>
          <span class="btn-spinner" style="display:none"><i class="fa-solid fa-spinner fa-spin"></i></span>
        </button>
      </div>
      <div class="newsletter__feedback" id="newsletter-feedback" aria-live="polite"></div>
      <p class="newsletter__disclaimer">No spam, ever. Unsubscribe at any time.</p>
    </form>
  </div>
</section>


<!-- ═══════════ FOOTER ════════════════════════════════════════ -->
<footer class="footer">
  <div class="container footer__inner">
    <div class="footer__col footer__col--brand">
      <a href="index.php" class="footer__logo">
        <div class="footer__logo-icon"><i class="fa-solid fa-heart-pulse"></i></div>
        <span>Fichima <strong>Medical</strong></span>
      </a>
      <p class="footer__desc">Supplying Africa's healthcare facilities with certified, high-quality medical equipment since 2010.</p>
      <div class="footer__socials">
        <a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
        <a href="#" aria-label="Twitter"><i class="fa-brands fa-x-twitter"></i></a>
        <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
        <a href="#" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
      </div>
    </div>
    <div class="footer__col">
      <h4 class="footer__heading">Products</h4>
      <ul class="footer__links">
        <?php foreach (array_slice($categories, 0, 5) as $cat): ?>
          <li><a href="products.php?category=<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></a></li>
        <?php endforeach; ?>
        <li><a href="products.php">All Products</a></li>
      </ul>
    </div>
    <div class="footer__col">
      <h4 class="footer__heading">Company</h4>
      <ul class="footer__links">
        <li><a href="about.php">About Us</a></li>
        <li><a href="certifications.php">Certifications</a></li>
        <li><a href="careers.php">Careers</a></li>
        <li><a href="blog.php">Blog</a></li>
        <li><a href="contact.php">Contact</a></li>
      </ul>
    </div>
    <div class="footer__col">
      <h4 class="footer__heading">Account</h4>
      <ul class="footer__links">
        <li><a href="login.php">Login</a></li>
        <li><a href="login.php?tab=register">Register</a></li>
        <li><a href="account.php">My Account</a></li>
        <li><a href="orders.php">My Orders</a></li>
        <li><a href="quote.php">Request Quote</a></li>
      </ul>
    </div>
    <div class="footer__col">
      <h4 class="footer__heading">Contact</h4>
      <ul class="footer__contact">
        <li><i class="fa-solid fa-location-dot"></i> Westlands, Nairobi, Kenya</li>
        <li><i class="fa-solid fa-phone"></i> <a href="tel:+254700000000">+254 700 000 000</a></li>
        <li><i class="fa-regular fa-envelope"></i> <a href="mailto:info@fichimamedical.com">info@fichimamedical.com</a></li>
        <li><i class="fa-regular fa-clock"></i> Mon–Fri 8am–6pm EAT</li>
      </ul>
    </div>
  </div>
  <div class="footer__bottom">
    <div class="container footer__bottom-inner">
      <p>&copy; <?= date('Y') ?> Fichima Medical Ltd. All rights reserved.</p>
      <div class="footer__legal">
        <a href="privacy.php">Privacy Policy</a>
        <a href="terms.php">Terms of Use</a>
        <a href="returns.php">Returns Policy</a>
      </div>
    </div>
  </div>
</footer>

<div class="toast-container" id="toast-container" aria-live="polite"></div>
<button class="scroll-top" id="scroll-top" aria-label="Scroll to top">
  <i class="fa-solid fa-arrow-up"></i>
</button>

<!-- Product data + user prefill for JS -->
<script id="products-data" type="application/json"><?= $productsDataJson ?></script>
<script>
const PREFILL = {
  firstName: <?= json_encode($currentUser ? ($currentUser['first_name'] ?? '') : '') ?>,
  lastName:  <?= json_encode($currentUser ? ($currentUser['last_name']  ?? '') : '') ?>,
  email:     <?= json_encode($currentUser ? ($currentUser['email']      ?? '') : '') ?>,
};
</script>

<script src="main.js"></script>
<script src="carousel.js"></script>

<script>
'use strict';

/* ── Product registry ─────────────────────────────────────── */
const PRODUCTS = {};
try {
  JSON.parse(document.getElementById('products-data').textContent || '[]')
      .forEach(p => { PRODUCTS[p.id] = p; });
} catch(e) { console.error('products-data error', e); }

/* ── Utilities ────────────────────────────────────────────── */
function esc(s) {
  if (typeof s !== 'string') return '';
  return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
          .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}
function fmtKsh(n) {
  return 'KSh ' + Number(n).toLocaleString('en-KE',{minimumFractionDigits:0,maximumFractionDigits:0});
}
function toast(msg, type='info', dur=3500) {
  if (typeof showToast === 'function') { showToast(msg, type, dur); return; }
}
function updateCartBadge(n) {
  const b = document.getElementById('cart-count');
  if (!b) return;
  b.textContent = n;
  b.classList.add('cart-bump');
  setTimeout(() => b.classList.remove('cart-bump'), 400);
}

/* ── 1. QTY CONTROLS ──────────────────────────────────────── */
document.addEventListener('click', e => {
  const dec = e.target.closest('.qty-dec');
  const inc = e.target.closest('.qty-inc');
  if (!dec && !inc) return;
  const wrap  = (dec || inc).closest('.qty-ctrl');
  const input = wrap?.querySelector('.qty-ctrl__input');
  if (!input) return;
  const max = parseInt(input.max) || 9999;
  let   val = parseInt(input.value) || 1;
  if (dec) val = Math.max(1,   val - 1);
  if (inc) val = Math.min(max, val + 1);
  input.value = val;
  wrap.querySelector('.qty-dec')?.toggleAttribute('disabled', val <= 1);
  wrap.querySelector('.qty-inc')?.toggleAttribute('disabled', val >= max);
});

/* ── 2. ADD TO CART ───────────────────────────────────────── */
document.addEventListener('click', async e => {
  const btn = e.target.closest('.add-to-cart-btn');
  if (!btn) return;
  e.preventDefault();
  const card  = btn.closest('.product-card') || btn.closest('.qv-modal');
  const pid   = btn.dataset.productId;
  const pname = btn.dataset.productName || '';
  const qty   = parseInt(card?.querySelector('.qty-ctrl__input')?.value) || 1;
  const orig  = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
  try {
    const fd = new FormData();
    fd.append('product_id', pid);
    fd.append('quantity',   qty);
    const res  = await fetch('ajax/add_to_cart.php', {
      method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'},
    });
    const data = await res.json();
    if (data.success) {
      updateCartBadge(data.cart_count);
      toast(data.message || `"${pname}" added to cart`, 'success');
      btn.innerHTML = '<i class="fa-solid fa-check"></i> Added';
      setTimeout(() => { btn.innerHTML = orig; btn.disabled = false; }, 2000);
    } else { throw new Error(data.message || 'Could not add to cart.'); }
  } catch(err) {
    toast(err.message || 'Failed. Please try again.', 'error');
    btn.innerHTML = orig; btn.disabled = false;
  }
});

/* ── 3. QUICK VIEW ────────────────────────────────────────── */
function closeQV() {
  document.getElementById('qv-backdrop')?.remove();
  document.body.style.overflow = '';
}

document.addEventListener('click', e => {
  const btn = e.target.closest('.qv-trigger');
  if (!btn) return;
  const id = parseInt(btn.dataset.id);
  const p  = PRODUCTS[id];
  if (!p) return;
  closeQV(); closeBN();

  const stock = p.stock_qty ?? 0;
  const out   = stock === 0;
  const low   = !out && stock <= 5;

  /* Build gallery slides for Quick View — use gallery array if available */
  const imgs = (p.gallery && p.gallery.length)
    ? p.gallery
    : [p.image_url || 'assets/images/products/default.jpg'];

  /* Render a mini carousel inside the QV modal image col */
  const slideHTML = imgs.map(url => `
    <div class="card-carousel__slide" style="height:100%">
      <img src="${esc(url)}" alt="${esc(p.name)}"
           style="width:100%;height:320px;object-fit:contain;padding:12px;background:#f8fafc"
           onerror="this.src='assets/images/products/default.jpg'" />
    </div>`).join('');

  const dotsHTML = imgs.length > 1
    ? `<div class="card-carousel__dots">
        ${imgs.map((_,i) => `<button class="card-carousel__dot${i===0?' active':''}"
          aria-label="Image ${i+1}" type="button"></button>`).join('')}
       </div>`
    : '';

  const bd = document.createElement('div');
  bd.id = 'qv-backdrop';
  bd.className = 'qv-backdrop';
  bd.innerHTML = `
    <div class="qv-modal" role="dialog" aria-modal="true">
      <!-- Image side with carousel -->
      <div class="card-carousel" data-carousel
           style="border-radius:var(--radius-xl) 0 0 var(--radius-xl);overflow:hidden;min-height:300px;background:#f8fafc">
        <div class="card-carousel__track">${slideHTML}</div>
        ${imgs.length > 1 ? `
        <button class="card-carousel__btn card-carousel__btn--prev" type="button" aria-label="Previous">
          <i class="fa-solid fa-chevron-left"></i></button>
        <button class="card-carousel__btn card-carousel__btn--next" type="button" aria-label="Next">
          <i class="fa-solid fa-chevron-right"></i></button>` : ''}
        ${dotsHTML}
      </div>
      <!-- Detail side -->
      <div class="qv-modal__body">
        <button class="qv-modal__close" id="qv-close" aria-label="Close">
          <i class="fa-solid fa-xmark"></i>
        </button>
        <span class="qv-modal__cat">${esc(p.category_name)}</span>
        <h2 class="qv-modal__name">${esc(p.name)}</h2>
        <div class="qv-modal__price">
          <span class="qv-modal__price-current">${fmtKsh(p.price)}</span>
          ${p.original_price ? `<span class="qv-modal__price-orig">${fmtKsh(p.original_price)}</span>` : ''}
        </div>
        ${out
          ? `<span class="product-card__stock product-card__stock--out">
               <i class="fa-solid fa-ban" style="font-size:.6rem"></i> Out of Stock</span>`
          : low
            ? `<span class="product-card__stock product-card__stock--low">
                 <i class="fa-solid fa-circle-exclamation" style="font-size:.6rem"></i>
                 Only ${stock} left</span>`
            : `<span class="product-card__stock product-card__stock--in">
                 <i class="fa-solid fa-circle-check" style="font-size:.6rem"></i> In Stock</span>`}
        ${!out ? `
        <div class="product-card__qty-row" style="margin:10px 0">
          <span class="product-card__qty-label">Qty:</span>
          <div class="qty-ctrl">
            <button type="button" class="qty-ctrl__btn qty-dec" disabled>−</button>
            <input type="number" class="qty-ctrl__input" value="1" min="1" max="${stock}" />
            <button type="button" class="qty-ctrl__btn qty-inc" ${stock<=1?'disabled':''}>+</button>
          </div>
        </div>
        <div class="qv-modal__actions">
          <button class="btn btn--ghost btn--sm add-to-cart-btn"
                  data-product-id="${p.id}" data-product-name="${esc(p.name)}">
            <i class="fa-solid fa-cart-plus"></i> Add to Cart
          </button>
          <button class="btn btn--primary btn--sm buy-now-btn" data-id="${p.id}">
            <i class="fa-solid fa-bolt"></i> Buy Now
          </button>
        </div>` : `
        <a href="quote.php?ref=${p.id}" class="btn btn--outline btn--sm"
           style="margin-top:10px;justify-content:center">
          <i class="fa-regular fa-file-lines"></i> Request a Quote
        </a>`}
        <a href="product.php?id=${p.id}" class="qv-modal__link">View full details →</a>
      </div>
    </div>`;

  document.body.appendChild(bd);
  document.body.style.overflow = 'hidden';
  document.getElementById('qv-close')?.addEventListener('click', closeQV);
  bd.addEventListener('click', ev => { if (ev.target === bd) closeQV(); });

  /* Init the carousel inside the QV modal */
  if (typeof window.initCarousels === 'function') window.initCarousels(bd);
});

document.addEventListener('keydown', e => {
  if (e.key === 'Escape') { closeQV(); closeBN(); }
});

/* ── 4. BUY NOW ───────────────────────────────────────────── */
function closeBN() {
  document.getElementById('bn-backdrop')?.remove();
  document.body.style.overflow = '';
}
window.closeBN = closeBN;

document.addEventListener('click', e => {
  const btn = e.target.closest('.buy-now-btn');
  if (!btn) return;
  const id  = parseInt(btn.dataset.id);
  const p   = PRODUCTS[id];
  if (!p || p.stock_qty === 0) return;
  const container = btn.closest('.product-card') || btn.closest('.qv-modal__body');
  const qty       = parseInt(container?.querySelector('.qty-ctrl__input')?.value) || 1;
  const safeQty   = Math.max(1, Math.min(p.stock_qty, qty));
  const lineTotal = p.price * safeQty;
  closeQV();

  const bd = document.createElement('div');
  bd.id = 'bn-backdrop';
  bd.className = 'bn-backdrop';
  bd.innerHTML = `
    <div class="bn-modal" role="dialog" aria-modal="true">
      <div class="bn-modal__header">
        <span class="bn-modal__title">
          <i class="fa-solid fa-bag-shopping" style="color:var(--blue-600)"></i> Place Your Order
        </span>
        <button class="bn-modal__close" id="bn-close" aria-label="Close">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <div class="bn-modal__body">
        <div class="bn-summary">
          <div class="bn-summary__row">
            <span>${esc(p.name)}</span><span>${safeQty} × ${fmtKsh(p.price)}</span>
          </div>
          <div class="bn-summary__total"><span>Total</span><span>${fmtKsh(lineTotal)}</span></div>
        </div>
        <div class="modal-err" id="bn-err"><i class="fa-solid fa-circle-exclamation"></i><span id="bn-err-msg"></span></div>
        <form id="bn-form" class="co-form" novalidate>
          <input type="hidden" name="mode"       value="single" />
          <input type="hidden" name="product_id" value="${p.id}" />
          <input type="hidden" name="quantity"    value="${safeQty}" />
          <input type="hidden" name="unit_price"  value="${p.price}" />
          <p style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.09em;color:var(--grey-500);display:flex;align-items:center;gap:6px;margin-bottom:12px">
            <i class="fa-solid fa-user" style="color:var(--blue-600)"></i> Your Details
          </p>
          <div class="form-row">
            <div class="fg">
              <label>First Name <span class="req">*</span></label>
              <input type="text" name="first_name" id="bn-first" value="${esc(PREFILL.firstName)}" placeholder="Jane" required maxlength="60" autocomplete="given-name" />
            </div>
            <div class="fg">
              <label>Last Name <span class="req">*</span></label>
              <input type="text" name="last_name" id="bn-last" value="${esc(PREFILL.lastName)}" placeholder="Wanjiku" required maxlength="60" autocomplete="family-name" />
            </div>
          </div>
          <div class="fg">
            <label>Email <span class="req">*</span></label>
            <input type="email" name="email" id="bn-email" value="${esc(PREFILL.email)}" placeholder="jane@hospital.co.ke" required maxlength="180" autocomplete="email" />
          </div>
          <div class="fg">
            <label>Phone <span class="req">*</span></label>
            <input type="tel" name="phone" id="bn-phone" placeholder="+254 700 000 000" required maxlength="30" autocomplete="tel" />
          </div>
          <p style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.09em;color:var(--grey-500);display:flex;align-items:center;gap:6px;margin:14px 0 10px">
            <i class="fa-solid fa-truck-fast" style="color:var(--blue-600)"></i> Delivery
          </p>
          <div class="fg">
            <label>Address <span class="req">*</span></label>
            <textarea name="delivery_address" id="bn-addr" placeholder="Street, building, floor…" required></textarea>
          </div>
          <div class="form-row">
            <div class="fg">
              <label>City <span class="req">*</span></label>
              <input type="text" name="city" id="bn-city" placeholder="Nairobi" required maxlength="80" />
            </div>
            <div class="fg">
              <label>Country</label>
              <select name="country">
                <option value="Kenya" selected>Kenya</option>
                <option value="Uganda">Uganda</option>
                <option value="Tanzania">Tanzania</option>
                <option value="Rwanda">Rwanda</option>
                <option value="Ethiopia">Ethiopia</option>
                <option value="Other">Other</option>
              </select>
            </div>
          </div>
          <p style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.09em;color:var(--grey-500);display:flex;align-items:center;gap:6px;margin:14px 0 8px">
            <i class="fa-solid fa-credit-card" style="color:var(--blue-600)"></i>
            Payment Method <span class="req">*</span>
          </p>
          <div class="pm-grid">
            <label class="pm-tile selected"><input type="radio" name="payment_method" value="mpesa" checked /><i class="fa-solid fa-mobile-screen-button" style="color:#00a651"></i> M-Pesa / Mobile</label>
            <label class="pm-tile"><input type="radio" name="payment_method" value="bank_transfer" /><i class="fa-solid fa-building-columns" style="color:var(--blue-600)"></i> Bank Transfer</label>
            <label class="pm-tile"><input type="radio" name="payment_method" value="lpo" /><i class="fa-solid fa-file-invoice" style="color:#d97706"></i> LPO / Purchase Order</label>
            <label class="pm-tile"><input type="radio" name="payment_method" value="cash_on_delivery" /><i class="fa-solid fa-money-bill-wave" style="color:var(--green-500)"></i> Cash on Delivery</label>
          </div>
          <div class="fg" style="margin-top:12px">
            <label>Notes (optional)</label>
            <textarea name="notes" placeholder="Special delivery instructions…" maxlength="500"></textarea>
          </div>
        </form>
      </div>
      <div class="bn-modal__footer">
        <button class="btn btn--ghost" id="bn-cancel">Cancel</button>
        <button class="btn btn--primary" id="bn-submit" style="min-width:170px">
          <span class="btn-text"><i class="fa-solid fa-paper-plane"></i> Place Order — ${fmtKsh(lineTotal)}</span>
          <span class="btn-spinner" style="display:none"><i class="fa-solid fa-spinner fa-spin"></i> Placing…</span>
        </button>
      </div>
    </div>`;

  document.body.appendChild(bd);
  document.body.style.overflow = 'hidden';
  document.getElementById('bn-close')?.addEventListener('click',  closeBN);
  document.getElementById('bn-cancel')?.addEventListener('click', closeBN);
  bd.addEventListener('click', ev => { if (ev.target === bd) closeBN(); });
  bd.querySelectorAll('.pm-tile').forEach(t => {
    t.addEventListener('click', () => {
      bd.querySelectorAll('.pm-tile').forEach(x => x.classList.remove('selected'));
      t.classList.add('selected');
    });
  });
  document.getElementById('bn-submit')?.addEventListener('click', submitBN);
  setTimeout(() => {
    (PREFILL.firstName ? document.getElementById('bn-phone') : document.getElementById('bn-first'))?.focus();
  }, 80);
});

async function submitBN() {
  const form=document.getElementById('bn-form'),errEl=document.getElementById('bn-err'),errMsg=document.getElementById('bn-err-msg'),btn=document.getElementById('bn-submit');
  if (!form) return;
  errEl.style.display='none';
  const fields=[{id:'bn-first',label:'First name'},{id:'bn-last',label:'Last name'},{id:'bn-email',label:'Email'},{id:'bn-phone',label:'Phone'},{id:'bn-addr',label:'Delivery address'},{id:'bn-city',label:'City'}];
  for(const {id,label} of fields){
    const el=document.getElementById(id);
    el?.classList.remove('is-invalid');
    if(!el?.value.trim()){el?.classList.add('is-invalid');errMsg.textContent=`${label} is required.`;errEl.style.display='flex';el?.scrollIntoView({behavior:'smooth',block:'center'});el?.focus();return;}
  }
  const ev=document.getElementById('bn-email')?.value.trim()||'';
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(ev)){document.getElementById('bn-email')?.classList.add('is-invalid');errMsg.textContent='Please enter a valid email address.';errEl.style.display='flex';return;}
  const bt=btn.querySelector('.btn-text'),bs=btn.querySelector('.btn-spinner');
  btn.disabled=true;if(bt)bt.style.display='none';if(bs)bs.style.display='inline-flex';
  try{
    const fd=new FormData(form);
    const res=await fetch('ajax/place_order.php',{method:'POST',body:fd,headers:{'X-Requested-With':'XMLHttpRequest'}});
    const data=await res.json();
    if(data.success){
      const modal=document.querySelector('.bn-modal');
      if(modal){modal.innerHTML=`<div class="order-ok"><div class="order-ok__icon"><i class="fa-solid fa-circle-check"></i></div><h2 style="font-size:1.15rem;font-weight:800;color:var(--grey-900);margin-bottom:6px">Order Placed!</h2><p style="font-size:.875rem;color:var(--grey-500);margin-bottom:8px">Thank you! We'll contact you within <strong>2 business hours</strong>.</p><div class="order-ok__ref">${esc(data.reference)}</div><p style="font-size:.75rem;color:var(--grey-400);margin-bottom:22px">Confirmation sent to <strong>${esc(data.email||'')}</strong></p><div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap"><a href="orders.php" class="btn btn--primary btn--sm"><i class="fa-solid fa-box"></i> My Orders</a><button onclick="closeBN()" class="btn btn--ghost btn--sm">Continue Shopping</button></div></div>`;}
      toast('Order placed! Ref: '+data.reference,'success',6000);
    }else{throw new Error(data.message||'Order failed.');}
  }catch(err){
    errMsg.textContent=err.message||'Something went wrong.';errEl.style.display='flex';
    btn.disabled=false;if(bt)bt.style.display='';if(bs)bs.style.display='none';
  }
}
window.closeBN=closeBN;
</script>
</body>
</html>