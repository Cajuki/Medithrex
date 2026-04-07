<?php

require_once 'db.php';
require_once 'functions.php';
require_once 'product_carousel.php';

session_start();

$currentUser = getCurrentUser($pdo, $_SESSION['user_id'] ?? null);
$cartCount   = getCartCount($pdo, $_SESSION['user_id'] ?? null, $_COOKIE['cart_token'] ?? null);

/* ─── FILTERS ────────────────────────────────────────────── */
$search     = trim(strip_tags($_GET['q']          ?? ''));
$categoryId = filter_input(INPUT_GET, 'category',  FILTER_VALIDATE_INT) ?: 0;
$priceMin   = filter_input(INPUT_GET, 'price_min', FILTER_VALIDATE_FLOAT) ?: 0;
$priceMax   = filter_input(INPUT_GET, 'price_max', FILTER_VALIDATE_FLOAT) ?: 0;
$sortBy     = $_GET['sort'] ?? 'latest';
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 12;

$allowedSorts = [
    'latest'     => 'p.created_at DESC',
    'price_asc'  => 'p.price ASC',
    'price_desc' => 'p.price DESC',
    'name_asc'   => 'p.name ASC',
];
$orderClause = $allowedSorts[$sortBy] ?? $allowedSorts['latest'];

/* ─── WHERE ─────────────────────────────────────────────── */
$where  = ['p.is_active = 1', 'p.deleted_at IS NULL'];
$params = [];

if ($search !== '') {
    $where[]                = '(p.name LIKE :search OR p.description LIKE :search_desc)';
    $params[':search']      = '%' . $search . '%';
    $params[':search_desc'] = '%' . $search . '%';
}
if ($categoryId > 0) {
    $where[]               = 'p.category_id = :category_id';
    $params[':category_id'] = $categoryId;
}
if ($priceMin > 0) {
    $where[]              = 'p.price >= :price_min';
    $params[':price_min'] = $priceMin;
}
if ($priceMax > 0 && $priceMax >= $priceMin) {
    $where[]              = 'p.price <= :price_max';
    $params[':price_max'] = $priceMax;
}
$whereSQL = 'WHERE ' . implode(' AND ', $where);

/* ─── COUNT ─────────────────────────────────────────────── */
try {
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id = p.category_id $whereSQL");
    $cStmt->execute($params);
    $totalProducts = (int)$cStmt->fetchColumn();
} catch (PDOException $e) {
    error_log('[products count] ' . $e->getMessage());
    $totalProducts = 0;
}

$totalPages = $totalProducts > 0 ? (int)ceil($totalProducts / $perPage) : 1;
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

/* ─── FETCH PRODUCTS ─────────────────────────────────────── */
$products = [];
try {
    $stmt = $pdo->prepare("
        SELECT p.id, p.name, p.slug, p.image_url, p.price,
               p.original_price, p.badge, p.stock_qty, p.created_at,
               c.name AS category_name, c.id AS category_id
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        $whereSQL
        ORDER BY $orderClause
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
    $stmt->execute();
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('[products fetch] ' . $e->getMessage());
}

/* ─── ATTACH GALLERY IMAGES (one extra query, no N+1) ────── */
if (!empty($products)) {
    $pids   = array_column($products, 'id');
    $imgMap = getProductImages($pdo, $pids);
    foreach ($products as &$prod) {
        $prod['gallery'] = $imgMap[$prod['id']] ?? [];
    }
    unset($prod);
}

/* ─── CATEGORIES & PRICE RANGE ──────────────────────────── */
$categories = getCategories($pdo);
try {
    $rangeStmt  = $pdo->query("SELECT MIN(price) AS min_p, MAX(price) AS max_p FROM products WHERE is_active = 1 AND deleted_at IS NULL");
    $priceRange = $rangeStmt->fetch();
} catch (PDOException $e) {
    $priceRange = ['min_p' => 0, 'max_p' => 999999];
}

/* ─── URL HELPER ─────────────────────────────────────────── */
function buildPageUrl(int $p, array $overrides = []): string {
    $base = array_merge([
        'q'         => $_GET['q']         ?? '',
        'category'  => $_GET['category']  ?? '',
        'price_min' => $_GET['price_min'] ?? '',
        'price_max' => $_GET['price_max'] ?? '',
        'sort'      => $_GET['sort']      ?? 'latest',
        'page'      => $p,
    ], $overrides);
    $base = array_filter($base, fn($v) => $v !== '' && $v !== '0' && $v !== 0);
    return 'products.php?' . http_build_query($base);
}

$activeCat = $categoryId > 0
    ? (array_values(array_filter($categories, fn($c) => (int)$c['id'] === $categoryId))[0] ?? null)
    : null;

$activeFilters = [];
if ($search !== '')   $activeFilters[] = ['label' => 'Search: "' . htmlspecialchars($search) . '"', 'remove' => buildPageUrl(1, ['q' => ''])];
if ($activeCat)       $activeFilters[] = ['label' => $activeCat['name'],                             'remove' => buildPageUrl(1, ['category' => ''])];
if ($priceMin > 0)    $activeFilters[] = ['label' => 'Min: KSh ' . number_format($priceMin),         'remove' => buildPageUrl(1, ['price_min' => ''])];
if ($priceMax > 0)    $activeFilters[] = ['label' => 'Max: KSh ' . number_format($priceMax),         'remove' => buildPageUrl(1, ['price_max' => ''])];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Browse Fichima Medical's full catalogue of certified medical equipment." />
  <title>All Products | Medithrex</title>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,300;9..144,500;9..144,600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <link rel="stylesheet" href="styles.css" />
  <link rel="stylesheet" href="products.css" />

  <style>
  /* ── Qty controls (in __body above footer) ─────────────── */
  .product-card__qty-row {
    display: flex; align-items: center; gap: 7px; margin: 7px 0 4px;
  }
  .product-card__qty-label { font-size:.71rem;font-weight:600;color:var(--grey-500);flex-shrink:0; }
  .qty-ctrl {
    display:flex;border:1.5px solid var(--grey-200);border-radius:7px;overflow:hidden;
  }
  .qty-ctrl__btn {
    width:26px;height:26px;border:none;background:var(--grey-100);
    font-size:.88rem;font-weight:700;color:var(--grey-700);cursor:pointer;
    display:flex;align-items:center;justify-content:center;
    transition:background var(--transition-fast);flex-shrink:0;font-family:inherit;
  }
  .qty-ctrl__btn:hover:not(:disabled){background:var(--grey-200);}
  .qty-ctrl__btn:disabled{opacity:.35;cursor:not-allowed;}
  .qty-ctrl__input {
    width:36px;height:26px;border:none;
    border-left:1.5px solid var(--grey-200);border-right:1.5px solid var(--grey-200);
    text-align:center;font-size:.79rem;font-weight:700;color:var(--grey-900);
    background:var(--white);-moz-appearance:textfield;font-family:inherit;
  }
  .qty-ctrl__input::-webkit-inner-spin-button,
  .qty-ctrl__input::-webkit-outer-spin-button{-webkit-appearance:none;}

  /* ── Footer: price left, btn-column right ───────────────── */
  .product-card__footer {
    align-items: flex-end !important;
    flex-wrap: nowrap !important;
    gap: var(--space-3) !important;
  }
  .product-card__btns {
    display: flex; flex-direction: column; gap: 5px; flex-shrink: 0;
  }
  .btn--buy-now {
    display:inline-flex;align-items:center;justify-content:center;gap:5px;
    padding:6px 10px;background:var(--blue-600);color:var(--white);
    border:none;border-radius:var(--radius-sm);font-size:.75rem;font-weight:700;
    cursor:pointer;white-space:nowrap;font-family:inherit;width:100%;
    transition:background var(--transition-fast),box-shadow var(--transition-fast);
  }
  .btn--buy-now:hover:not(:disabled){background:var(--blue-700);box-shadow:0 2px 8px rgba(26,92,200,.25);}
  .btn--buy-now:disabled{opacity:.45;cursor:not-allowed;}
  .product-card__btns .add-to-cart-btn{width:100%;justify-content:center;}

  /* ── Buy-Now / checkout modal ──────────────────────────── */
  .bn-backdrop{position:fixed;inset:0;background:rgba(10,37,64,.55);z-index:1300;
    display:flex;align-items:center;justify-content:center;padding:16px;
    backdrop-filter:blur(4px);animation:bnIn .18s ease;}
  @keyframes bnIn{from{opacity:0}to{opacity:1}}
  .bn-modal{background:var(--white);border-radius:var(--radius-xl);
    width:100%;max-width:520px;max-height:90vh;overflow-y:auto;
    box-shadow:0 24px 64px rgba(0,0,0,.18);animation:bnUp .22s ease;}
  @keyframes bnUp{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}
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
  .co-form input,.co-form select,.co-form textarea{width:100%;padding:9px 12px;
    border:1.5px solid var(--grey-200);border-radius:8px;font-size:.875rem;
    color:var(--grey-900);background:var(--white);font-family:inherit;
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
  .order-ok__ref{display:inline-block;background:var(--grey-50);
    border:1.5px solid var(--grey-200);border-radius:8px;padding:6px 16px;
    font-size:.875rem;font-weight:700;color:var(--blue-600);
    margin:8px 0 18px;letter-spacing:.03em;}
  @media(max-width:500px){
    .co-form .form-row{grid-template-columns:1fr;}
    .pm-grid{grid-template-columns:1fr;}
  }
  </style>
</head>
<body>

<!-- NAVBAR -->
<header class="navbar" id="navbar">
  <div class="container navbar__inner">
    <a href="index.php" class="navbar__logo">
      
      <span class="navbar__logo-text">Medithrex</span>
    </a>
    <nav class="navbar__nav" id="nav-menu">
      <a href="products.php" class="navbar__link navbar__link--active">Products</a>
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


<!-- PAGE HEADER -->
<section class="page-header">
  <div class="container page-header__inner">
    <div>
      <h1 class="page-header__title">All Medical Products</h1>
      <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="index.php" class="breadcrumb__link"><i class="fa-solid fa-house"></i> Home</a>
        <span class="breadcrumb__sep"><i class="fa-solid fa-chevron-right"></i></span>
        <span class="breadcrumb__current">Products</span>
        <?php if ($activeCat): ?>
          <span class="breadcrumb__sep"><i class="fa-solid fa-chevron-right"></i></span>
          <span class="breadcrumb__current"><?= htmlspecialchars($activeCat['name']) ?></span>
        <?php endif; ?>
      </nav>
    </div>
    <div class="page-header__meta">
      <span class="page-header__count">
        <strong><?= number_format($totalProducts) ?></strong>
        <?= $totalProducts === 1 ? 'product' : 'products' ?> found
      </span>
    </div>
  </div>
</section>


<!-- LAYOUT -->
<main class="products-layout container">

  <!-- SIDEBAR -->
  <aside class="filters-sidebar" id="filters-sidebar">
    <div class="filters-sidebar__header">
      <h2 class="filters-sidebar__title"><i class="fa-solid fa-sliders"></i> Filters</h2>
      <button class="filters-sidebar__close" id="close-filters" aria-label="Close filters">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <form method="GET" action="products.php" id="filter-form" class="filters-form">
      <input type="hidden" name="sort" value="<?= htmlspecialchars($sortBy) ?>" id="hidden-sort" />

      <div class="filter-group">
        <label class="filter-group__label" for="search-input">
          <i class="fa-solid fa-magnifying-glass"></i> Search Products
        </label>
        <div class="search-wrap">
          <input type="search" id="search-input" name="q" class="filter-input"
                 placeholder="Search by name…"
                 value="<?= htmlspecialchars($search) ?>" autocomplete="off" />
          <?php if ($search !== ''): ?>
            <a href="<?= buildPageUrl(1, ['q'=>'']) ?>"
               class="search-wrap__clear" title="Clear search">
              <i class="fa-solid fa-circle-xmark"></i>
            </a>
          <?php endif; ?>
        </div>
      </div>

      <div class="filter-group">
        <label class="filter-group__label" for="category-select">
          <i class="fa-solid fa-tag"></i> Category
        </label>
        <select name="category" id="category-select" class="filter-select">
          <option value="">All Categories</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>"
              <?= (int)$cat['id'] === $categoryId ? 'selected' : '' ?>>
              <?= htmlspecialchars($cat['name']) ?> (<?= number_format((int)$cat['product_count']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="filter-group">
        <label class="filter-group__label">
          <i class="fa-solid fa-circle-dollar-to-slot"></i> Price Range (KSh)
        </label>
        <div class="price-range">
          <div class="price-range__inputs">
            <div class="price-range__field">
              <span class="price-range__prefix">Min</span>
              <input type="number" name="price_min" id="price-min"
                     class="filter-input filter-input--price" placeholder="0" min="0"
                     value="<?= $priceMin > 0 ? (int)$priceMin : '' ?>" />
            </div>
            <span class="price-range__dash">–</span>
            <div class="price-range__field">
              <span class="price-range__prefix">Max</span>
              <input type="number" name="price_max" id="price-max"
                     class="filter-input filter-input--price" placeholder="Any" min="0"
                     value="<?= $priceMax > 0 ? (int)$priceMax : '' ?>" />
            </div>
          </div>
          <div class="price-presets">
            <button type="button" class="price-preset" data-min="0"      data-max="50000">Under 50K</button>
            <button type="button" class="price-preset" data-min="50000"  data-max="200000">50K–200K</button>
            <button type="button" class="price-preset" data-min="200000" data-max="500000">200K–500K</button>
            <button type="button" class="price-preset" data-min="500000" data-max="">500K+</button>
          </div>
        </div>
      </div>

      <div class="filter-actions">
        <button type="submit" class="btn btn--primary btn--full">
          <i class="fa-solid fa-filter"></i> Apply Filters
        </button>
        <a href="products.php" class="btn btn--ghost btn--full">
          <i class="fa-solid fa-rotate-left"></i> Reset All
        </a>
      </div>
    </form>

    <?php if ($activeFilters): ?>
    <div class="active-filters">
      <p class="active-filters__label">Active Filters:</p>
      <div class="active-filters__tags">
        <?php foreach ($activeFilters as $af): ?>
          <a href="<?= $af['remove'] ?>" class="active-filter-tag">
            <?= $af['label'] ?> <i class="fa-solid fa-xmark"></i>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </aside>


  <!-- CONTENT COLUMN -->
  <div class="products-content">

    <!-- Toolbar -->
    <div class="products-toolbar">
      <button class="btn btn--ghost btn--sm toolbar-filter-btn" id="open-filters">
        <i class="fa-solid fa-sliders"></i> Filters
        <?php if (count($activeFilters) > 0): ?>
          <span class="toolbar-filter-badge"><?= count($activeFilters) ?></span>
        <?php endif; ?>
      </button>
      <div class="toolbar-sort">
        <label for="sort-select" class="toolbar-sort__label">Sort by:</label>
        <select id="sort-select" class="filter-select filter-select--sm"
                onchange="applySort(this.value)">
          <option value="latest"     <?= $sortBy==='latest'    ?'selected':'' ?>>Latest</option>
          <option value="price_asc"  <?= $sortBy==='price_asc' ?'selected':'' ?>>Price: Low → High</option>
          <option value="price_desc" <?= $sortBy==='price_desc'?'selected':'' ?>>Price: High → Low</option>
          <option value="name_asc"   <?= $sortBy==='name_asc'  ?'selected':'' ?>>Name: A → Z</option>
        </select>
      </div>
      <div class="toolbar-view">
        <button class="view-btn view-btn--active" id="view-grid" aria-label="Grid view">
          <i class="fa-solid fa-grip"></i>
        </button>
        <button class="view-btn" id="view-list" aria-label="List view">
          <i class="fa-solid fa-list"></i>
        </button>
      </div>
    </div>

    <!-- PRODUCTS GRID -->
    <div id="products-grid" class="products-grid">

      <div id="loading-overlay" class="loading-overlay" aria-hidden="true">
        <div class="loading-spinner">
          <i class="fa-solid fa-spinner fa-spin-pulse"></i>
          <span>Loading products…</span>
        </div>
      </div>

      <?php if (empty($products)): ?>
      <div class="empty-state" id="empty-state">
        <div class="empty-state__icon"><i class="fa-solid fa-box-open"></i></div>
        <h2 class="empty-state__title">No products found</h2>
        <p class="empty-state__text">
          <?= ($search||$categoryId||$priceMin||$priceMax)
            ? 'We couldn\'t find products matching your filters. Try adjusting them.'
            : 'Our product catalogue is currently empty. Please check back soon.' ?>
        </p>
        <?php if ($search||$categoryId||$priceMin||$priceMax): ?>
          <a href="products.php" class="btn btn--primary">
            <i class="fa-solid fa-rotate-left"></i> Clear All Filters
          </a>
        <?php endif; ?>
      </div>

      <?php else: ?>
      <?php foreach ($products as $product):
        $stock      = (int)$product['stock_qty'];
        $outOfStock = ($stock === 0);
        $lowStock   = !$outOfStock && $stock <= 5;
      ?>
      <article class="product-card"
               data-product-id="<?= (int)$product['id'] ?>"
               data-price="<?= (float)$product['price'] ?>"
               data-stock="<?= $stock ?>">

        <!-- Badge -->
        <?php if (!empty($product['badge'])): ?>
          <div class="product-card__badge product-card__badge--<?= htmlspecialchars(strtolower(str_replace(' ','-',$product['badge']))) ?>">
            <?= htmlspecialchars($product['badge']) ?>
          </div>
        <?php endif; ?>

        <!-- Out-of-stock label -->
        <?php if ($outOfStock): ?>
          <div class="product-card__out-of-stock">Out of Stock</div>
        <?php endif; ?>

        <!--
          CAROUSEL — replaces single static <img>.
          renderProductCarousel() reads $product['gallery'] first,
          falls back to $product['image_url'] if gallery is empty.
        -->
        <a href="product.php?id=<?= (int)$product['id'] ?>" class="product-card__img-link">
          <?php renderProductCarousel($product) ?>
        </a>

        <!-- Body: category, name, stock, qty selector -->
        <div class="product-card__body">
          <a href="products.php?category=<?= (int)$product['category_id'] ?>"
             class="product-card__category">
            <?= htmlspecialchars($product['category_name'] ?? 'Uncategorised') ?>
          </a>

          <h2 class="product-card__name">
            <a href="product.php?id=<?= (int)$product['id'] ?>">
              <?= htmlspecialchars($product['name']) ?>
            </a>
          </h2>

          <div class="product-card__stock <?= $outOfStock ? 'product-card__stock--out' : 'product-card__stock--in' ?>">
            <span class="product-card__stock-dot"></span>
            <?php if ($outOfStock): ?>
              Out of Stock
            <?php elseif ($lowStock): ?>
              Only <?= $stock ?> left
            <?php else: ?>
              In Stock
            <?php endif; ?>
          </div>

          <?php if (!$outOfStock): ?>
          <div class="product-card__qty-row">
            <span class="product-card__qty-label">Qty:</span>
            <div class="qty-ctrl">
              <button type="button" class="qty-ctrl__btn qty-dec"
                      aria-label="Decrease quantity" disabled>−</button>
              <input type="number" class="qty-ctrl__input"
                     value="1" min="1" max="<?= $stock ?>"
                     aria-label="Quantity" />
              <button type="button" class="qty-ctrl__btn qty-inc"
                      aria-label="Increase quantity"
                      <?= $stock <= 1 ? 'disabled' : '' ?>>+</button>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <!-- Footer: price (left) + button column (right) -->
        <div class="product-card__footer">

          <div class="product-card__price">
            <?php if (!empty($product['original_price']) && (float)$product['original_price'] > (float)$product['price']): ?>
              <span class="product-card__price-original">
                KSh <?= number_format((float)$product['original_price'], 0) ?>
              </span>
              <span class="product-card__discount-pct">
                <?= round((1 - $product['price'] / $product['original_price']) * 100) ?>% off
              </span>
            <?php endif; ?>
            <span class="product-card__price-current">
              KSh <?= number_format((float)$product['price'], 0) ?>
            </span>
          </div>

          <div class="product-card__btns">
            <?php if ($outOfStock): ?>
              <a href="product.php?id=<?= (int)$product['id'] ?>"
                 class="btn btn--ghost btn--sm" title="View details">
                <i class="fa-regular fa-eye"></i>
              </a>
              <a href="quote.php?ref=<?= (int)$product['id'] ?>"
                 class="btn btn--ghost btn--sm"
                 style="font-size:.73rem;justify-content:center" title="Request quote">
                <i class="fa-regular fa-file-lines"></i> Quote
              </a>
            <?php else: ?>
              <a href="product.php?id=<?= (int)$product['id'] ?>"
                 class="btn btn--ghost btn--sm" title="View details">
                <i class="fa-regular fa-eye"></i>
              </a>
              <button class="btn btn--ghost btn--sm add-to-cart-btn"
                      data-product-id="<?= (int)$product['id'] ?>"
                      data-product-name="<?= htmlspecialchars($product['name'], ENT_QUOTES) ?>"
                      title="Add to cart">
                <i class="fa-solid fa-cart-plus"></i>
                <span class="btn-label">Cart</span>
              </button>
              <button class="btn--buy-now buy-now-btn"
                      data-id="<?= (int)$product['id'] ?>"
                      data-name="<?= htmlspecialchars($product['name'], ENT_QUOTES) ?>"
                      data-price="<?= (float)$product['price'] ?>"
                      data-stock="<?= $stock ?>"
                      title="Buy now">
                <i class="fa-solid fa-bolt"></i> Buy Now
              </button>
            <?php endif; ?>
          </div>

        </div>
      </article>
      <?php endforeach; ?>
      <?php endif; ?>

    </div><!-- /products-grid -->

    <!-- PAGINATION -->
    <?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Product pages">
      <div class="pagination__info">
        Showing
        <strong><?= number_format($offset + 1) ?>–<?= number_format(min($offset + $perPage, $totalProducts)) ?></strong>
        of <strong><?= number_format($totalProducts) ?></strong> products
      </div>
      <div class="pagination__controls">
        <?php if ($page > 1): ?>
          <a href="<?= buildPageUrl($page - 1) ?>" class="pagination__btn" aria-label="Previous">
            <i class="fa-solid fa-chevron-left"></i>
          </a>
        <?php else: ?>
          <span class="pagination__btn pagination__btn--disabled">
            <i class="fa-solid fa-chevron-left"></i>
          </span>
        <?php endif; ?>

        <?php
        $range = 2; $start = max(1,$page-$range); $end = min($totalPages,$page+$range);
        if ($start > 1): ?>
          <a href="<?= buildPageUrl(1) ?>" class="pagination__btn">1</a>
          <?php if ($start > 2): ?><span class="pagination__ellipsis">…</span><?php endif; ?>
        <?php endif; ?>
        <?php for ($pg = $start; $pg <= $end; $pg++): ?>
          <?php if ($pg === $page): ?>
            <span class="pagination__btn pagination__btn--active" aria-current="page"><?= $pg ?></span>
          <?php else: ?>
            <a href="<?= buildPageUrl($pg) ?>" class="pagination__btn"><?= $pg ?></a>
          <?php endif; ?>
        <?php endfor; ?>
        <?php if ($end < $totalPages): ?>
          <?php if ($end < $totalPages - 1): ?><span class="pagination__ellipsis">…</span><?php endif; ?>
          <a href="<?= buildPageUrl($totalPages) ?>" class="pagination__btn"><?= $totalPages ?></a>
        <?php endif; ?>

        <?php if ($page < $totalPages): ?>
          <a href="<?= buildPageUrl($page + 1) ?>" class="pagination__btn" aria-label="Next">
            <i class="fa-solid fa-chevron-right"></i>
          </a>
        <?php else: ?>
          <span class="pagination__btn pagination__btn--disabled">
            <i class="fa-solid fa-chevron-right"></i>
          </span>
        <?php endif; ?>
      </div>
    </nav>
    <?php endif; ?>

  </div><!-- /products-content -->
</main>

<div class="filters-backdrop" id="filters-backdrop"></div>
<div class="toast-container" id="toast-container" aria-live="polite"></div>


<!-- FOOTER -->
<footer class="footer">
  <div class="container footer__inner">
    <div class="footer__col footer__col--brand">
      <a href="index.php" class="footer__logo">
        <span>Medithrex</span>
      </a>
      <p class="footer__desc">Supplying Africa's healthcare facilities with high-quality medical equipment since 2010.</p>
      <div class="footer__socials">
        <a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
        <a href="#" aria-label="Twitter"><i class="fa-brands fa-x-twitter"></i></a>
        <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
        <a href="#" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
      </div>
    </div>
    <div class="footer__col">
      <h4 class="footer__heading">Categories</h4>
      <ul class="footer__links">
        <?php foreach (array_slice($categories, 0, 6) as $cat): ?>
          <li><a href="products.php?category=<?= (int)$cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="footer__col">
      <h4 class="footer__heading">Company</h4>
      <ul class="footer__links">
        <li><a href="about.html">About Us</a></li>
        <li><a href="contact.php">Contact</a></li>
        <li><a href="quote.php">Request Quote</a></li>
        <li><a href="blog.php">Blog</a></li>
      </ul>
    </div>
    <div class="footer__col">
      <h4 class="footer__heading">Contact</h4>
      <ul class="footer__contact">
        <li><i class="fa-solid fa-location-dot"></i> Westlands, Nairobi, Kenya</li>
        <li><i class="fa-solid fa-phone"></i> <a href="tel:+254700000000">+254 700 000 000</a></li>
        <li><i class="fa-regular fa-envelope"></i> <a href="mailto:info@fichimamedical.com">info@fichimamedical.com</a></li>
      </ul>
    </div>
  </div>
  <div class="footer__bottom">
    <div class="container footer__bottom-inner">
      <p>&copy; <?= date('Y') ?> Fichima Medical Ltd. All rights reserved.</p>
      <div class="footer__legal">
        <a href="privacy.php">Privacy Policy</a>
        <a href="terms.php">Terms of Use</a>
      </div>
    </div>
  </div>
</footer>

<button class="scroll-top" id="scroll-top" aria-label="Scroll to top">
  <i class="fa-solid fa-arrow-up"></i>
</button>

<!-- User prefill for Buy Now modal -->
<script>
const PREFILL = {
  firstName: <?= json_encode($currentUser ? ($currentUser['first_name'] ?? '') : '') ?>,
  lastName:  <?= json_encode($currentUser ? ($currentUser['last_name']  ?? '') : '') ?>,
  email:     <?= json_encode($currentUser ? ($currentUser['email']      ?? '') : '') ?>,
};
</script>

<script src="main.js"></script>
<script src="products.js"></script>
<script src="carousel.js"></script>

<script>
'use strict';

/* ── Utilities ───────────────────────────────────────────── */
function esc(s) {
  if (typeof s !== 'string') return '';
  return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
          .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}
function fmtKsh(n) {
  return 'KSh ' + Number(n).toLocaleString('en-KE',{minimumFractionDigits:0,maximumFractionDigits:0});
}
function updateCartBadge(n) {
  const b = document.getElementById('cart-count');
  if (!b) return;
  b.textContent = n;
  b.classList.add('cart-bump');
  setTimeout(() => b.classList.remove('cart-bump'), 400);
}

/* ════════════════════════════════════════════════════════
   1. QTY CONTROLS
════════════════════════════════════════════════════════ */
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
document.addEventListener('change', e => {
  const inp = e.target.closest('.qty-ctrl__input');
  if (!inp) return;
  const max = parseInt(inp.max) || 9999;
  inp.value = Math.max(1, Math.min(max, parseInt(inp.value) || 1));
  inp.closest('.qty-ctrl')?.querySelector('.qty-dec')?.toggleAttribute('disabled', parseInt(inp.value) <= 1);
  inp.closest('.qty-ctrl')?.querySelector('.qty-inc')?.toggleAttribute('disabled', parseInt(inp.value) >= max);
});

/* ════════════════════════════════════════════════════════
   2. ADD TO CART — capture phase overrides products.js,
      reads actual qty from the card's qty input
════════════════════════════════════════════════════════ */
document.addEventListener('click', async e => {
  const btn = e.target.closest('.add-to-cart-btn');
  if (!btn) return;
  e.preventDefault();
  const card  = btn.closest('.product-card');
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
      if (typeof showToast === 'function') showToast(data.message || `"${pname}" added to cart`, 'success');
      btn.innerHTML = '<i class="fa-solid fa-check"></i> Added';
      setTimeout(() => { btn.innerHTML = orig; btn.disabled = false; }, 2000);
    } else { throw new Error(data.message || 'Could not add to cart.'); }
  } catch (err) {
    if (typeof showToast === 'function') showToast(err.message, 'error');
    btn.innerHTML = orig; btn.disabled = false;
  }
}, true); /* capture=true fires before products.js bubble handler */

/* ════════════════════════════════════════════════════════
   3. BUY NOW — inline checkout modal
════════════════════════════════════════════════════════ */
function closeBN() {
  document.getElementById('bn-backdrop')?.remove();
  document.body.style.overflow = '';
}
window.closeBN = closeBN;

document.addEventListener('click', e => {
  const btn = e.target.closest('.buy-now-btn');
  if (!btn) return;

  const id    = parseInt(btn.dataset.id);
  const name  = btn.dataset.name  || '';
  const price = parseFloat(btn.dataset.price) || 0;
  const stock = parseInt(btn.dataset.stock)   || 1;
  const card  = btn.closest('.product-card');
  const qty   = Math.max(1, Math.min(stock,
    parseInt(card?.querySelector('.qty-ctrl__input')?.value) || 1));
  const total = price * qty;

  document.getElementById('bn-backdrop')?.remove();

  const bd = document.createElement('div');
  bd.id = 'bn-backdrop';
  bd.className = 'bn-backdrop';
  bd.innerHTML = `
    <div class="bn-modal" role="dialog" aria-modal="true">
      <div class="bn-modal__header">
        <span class="bn-modal__title">
          <i class="fa-solid fa-bag-shopping" style="color:var(--blue-600)"></i>
          Place Your Order
        </span>
        <button class="bn-modal__close" id="bn-close" aria-label="Close">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <div class="bn-modal__body">
        <div class="bn-summary">
          <div class="bn-summary__row">
            <span>${esc(name)}</span><span>${qty} × ${fmtKsh(price)}</span>
          </div>
          <div class="bn-summary__total"><span>Total</span><span>${fmtKsh(total)}</span></div>
        </div>
        <div class="modal-err" id="bn-err">
          <i class="fa-solid fa-circle-exclamation"></i>
          <span id="bn-err-msg"></span>
        </div>
        <form id="bn-form" class="co-form" novalidate>
          <input type="hidden" name="mode"         value="single" />
          <input type="hidden" name="product_id"   value="${id}" />
          <input type="hidden" name="quantity"      value="${qty}" />
          <input type="hidden" name="unit_price"    value="${price}" />
          <p style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.09em;
                    color:var(--grey-500);display:flex;align-items:center;gap:6px;margin-bottom:12px">
            <i class="fa-solid fa-user" style="color:var(--blue-600)"></i> Your Details
          </p>
          <div class="form-row">
            <div class="fg">
              <label>First Name <span class="req">*</span></label>
              <input type="text" name="first_name" id="bn-first"
                     value="${esc(PREFILL.firstName)}" placeholder="Jane"
                     required maxlength="60" autocomplete="given-name" />
            </div>
            <div class="fg">
              <label>Last Name <span class="req">*</span></label>
              <input type="text" name="last_name" id="bn-last"
                     value="${esc(PREFILL.lastName)}" placeholder="Wanjiku"
                     required maxlength="60" autocomplete="family-name" />
            </div>
          </div>
          <div class="fg">
            <label>Email <span class="req">*</span></label>
            <input type="email" name="email" id="bn-email"
                   value="${esc(PREFILL.email)}"
                   placeholder="jane@hospital.co.ke" required maxlength="180" autocomplete="email" />
          </div>
          <div class="fg">
            <label>Phone <span class="req">*</span></label>
            <input type="tel" name="phone" id="bn-phone"
                   placeholder="+254 700 000 000" required maxlength="30" autocomplete="tel" />
          </div>
          <p style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.09em;
                    color:var(--grey-500);display:flex;align-items:center;gap:6px;margin:14px 0 10px">
            <i class="fa-solid fa-truck-fast" style="color:var(--blue-600)"></i> Delivery
          </p>
          <div class="fg">
            <label>Address <span class="req">*</span></label>
            <textarea name="delivery_address" id="bn-addr"
                      placeholder="Street, building, floor…" required></textarea>
          </div>
          <div class="form-row">
            <div class="fg">
              <label>City <span class="req">*</span></label>
              <input type="text" name="city" id="bn-city"
                     placeholder="Nairobi" required maxlength="80" />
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
          <p style="font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.09em;
                    color:var(--grey-500);display:flex;align-items:center;gap:6px;margin:14px 0 8px">
            <i class="fa-solid fa-credit-card" style="color:var(--blue-600)"></i>
            Payment Method <span class="req">*</span>
          </p>
          <div class="pm-grid">
            <label class="pm-tile selected">
              <input type="radio" name="payment_method" value="mpesa" checked />
              <i class="fa-solid fa-mobile-screen-button" style="color:#00a651"></i> M-Pesa / Mobile
            </label>
            <label class="pm-tile">
              <input type="radio" name="payment_method" value="bank_transfer" />
              <i class="fa-solid fa-building-columns" style="color:var(--blue-600)"></i> Bank Transfer
            </label>
            <label class="pm-tile">
              <input type="radio" name="payment_method" value="lpo" />
              <i class="fa-solid fa-file-invoice" style="color:#d97706"></i> LPO / Purchase Order
            </label>
            <label class="pm-tile">
              <input type="radio" name="payment_method" value="cash_on_delivery" />
              <i class="fa-solid fa-money-bill-wave" style="color:var(--green-500)"></i> Cash on Delivery
            </label>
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
          <span class="btn-text">
            <i class="fa-solid fa-paper-plane"></i> Place Order — ${fmtKsh(total)}
          </span>
          <span class="bn-spinner" style="display:none">
            <i class="fa-solid fa-spinner fa-spin"></i> Placing…
          </span>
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

document.addEventListener('keydown', e => { if (e.key === 'Escape') closeBN(); });

async function submitBN() {
  const form=document.getElementById('bn-form');
  const errEl=document.getElementById('bn-err');
  const errMsg=document.getElementById('bn-err-msg');
  const btn=document.getElementById('bn-submit');
  if (!form) return;
  errEl.style.display='none';

  const fields=[
    {id:'bn-first',label:'First name'},{id:'bn-last',label:'Last name'},
    {id:'bn-email',label:'Email'},{id:'bn-phone',label:'Phone'},
    {id:'bn-addr',label:'Delivery address'},{id:'bn-city',label:'City'},
  ];
  for(const {id,label} of fields){
    const el=document.getElementById(id);
    el?.classList.remove('is-invalid');
    if(!el?.value.trim()){
      el?.classList.add('is-invalid');
      errMsg.textContent=`${label} is required.`;
      errEl.style.display='flex';
      el?.scrollIntoView({behavior:'smooth',block:'center'});
      el?.focus(); return;
    }
  }
  const ev=document.getElementById('bn-email')?.value.trim()||'';
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(ev)){
    document.getElementById('bn-email')?.classList.add('is-invalid');
    errMsg.textContent='Please enter a valid email address.';
    errEl.style.display='flex'; return;
  }

  const bt=btn.querySelector('.btn-text'), bs=btn.querySelector('.bn-spinner');
  btn.disabled=true;
  if(bt) bt.style.display='none';
  if(bs) bs.style.display='inline-flex';

  try {
    const fd=new FormData(form);
    const res=await fetch('ajax/place_order.php',{
      method:'POST',body:fd,headers:{'X-Requested-With':'XMLHttpRequest'},
    });
    const data=await res.json();
    if(data.success){
      const modal=document.querySelector('.bn-modal');
      if(modal){
        modal.innerHTML=`
          <div class="order-ok">
            <div class="order-ok__icon"><i class="fa-solid fa-circle-check"></i></div>
            <h2 style="font-size:1.15rem;font-weight:800;color:var(--grey-900);margin-bottom:6px">Order Placed!</h2>
            <p style="font-size:.875rem;color:var(--grey-500);margin-bottom:8px">
              Thank you! We'll contact you within <strong>2 business hours</strong> to confirm and arrange delivery.
            </p>
            <div class="order-ok__ref">${esc(data.reference)}</div>
            <p style="font-size:.75rem;color:var(--grey-400);margin-bottom:22px">
              Confirmation sent to <strong>${esc(data.email||'')}</strong>
            </p>
            <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
              <a href="orders.php" class="btn btn--primary btn--sm">
                <i class="fa-solid fa-box"></i> My Orders
              </a>
              <button onclick="closeBN()" class="btn btn--ghost btn--sm">Continue Shopping</button>
            </div>
          </div>`;
      }
      if(typeof showToast==='function') showToast('Order placed! Ref: '+data.reference,'success',6000);
    } else { throw new Error(data.message||'Order failed. Please try again.'); }
  } catch(err){
    errMsg.textContent=err.message||'Something went wrong.';
    errEl.style.display='flex';
    btn.disabled=false;
    if(bt) bt.style.display='';
    if(bs) bs.style.display='none';
  }
}
</script>
</body>
</html>