<?php


require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle  = 'Products';
$activePage = 'products';

/* ─── FILTERS ────────────────────────────────────────────── */
$search    = trim($_GET['q']    ?? '');
$catFilter = (int)($_GET['cat'] ?? 0);
$stockOnly = isset($_GET['low_stock']);  // filter: low stock ≤ 5
$perPage   = 15;
$page      = max(1, (int)($_GET['page'] ?? 1));
$offset    = ($page - 1) * $perPage;

/* ─── BUILD WHERE ────────────────────────────────────────── */
$where  = ['p.deleted_at IS NULL'];
$params = [];

if ($search) {
    $where[] = '(p.name LIKE :search OR p.description LIKE :search)';
    $params[':search'] = '%' . $search . '%';
}
if ($catFilter > 0) {
    $where[] = 'p.category_id = :cat';
    $params[':cat'] = $catFilter;
}
if ($stockOnly) {
    $where[] = 'p.stock_qty <= 5';
}

$whereSQL = 'WHERE ' . implode(' AND ', $where);

/* ─── COUNT ──────────────────────────────────────────────── */
try {
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM products p $whereSQL");
    $cStmt->execute($params);
    $total = (int)$cStmt->fetchColumn();
} catch (PDOException $e) { $total = 0; }
$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

/* ─── FETCH PRODUCTS ─────────────────────────────────────── */
$products = [];
try {
    $stmt = $pdo->prepare("
        SELECT p.id, p.name, p.price, p.original_price, p.stock_qty,
               p.badge, p.is_active, p.is_featured, p.image_url, p.created_at,
               c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        $whereSQL
        ORDER BY p.created_at DESC
        LIMIT :limit OFFSET :offset
    ");
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
    $stmt->execute();
    $products = $stmt->fetchAll();
} catch (PDOException $e) { error_log($e->getMessage()); }

/* ─── CATEGORIES DROPDOWN ────────────────────────────────── */
$categories = [];
try {
    $cats = $pdo->query("SELECT id, name FROM categories WHERE is_active=1 AND deleted_at IS NULL ORDER BY name ASC");
    $categories = $cats->fetchAll();
} catch (PDOException $e) {}

/* ─── FLASH MESSAGE ─────────────────────────────────────── */
$flashSuccess = $_SESSION['flash_success'] ?? null; unset($_SESSION['flash_success']);
$flashError   = $_SESSION['flash_error']   ?? null; unset($_SESSION['flash_error']);

/* ─── PAGINATION URL HELPER ─────────────────────────────── */
function pgUrl(int $p): string {
    global $search, $catFilter, $stockOnly;
    return 'products.php?' . http_build_query(array_filter([
        'q'         => $search,
        'cat'       => $catFilter ?: '',
        'low_stock' => $stockOnly ? '1' : '',
        'page'      => $p,
    ]));
}

include 'header.php';
?>

<!-- ════════════════════════════════════════════════════════
     PAGE HEADER
════════════════════════════════════════════════════════ -->
<div class="page-header">
  <div>
    <h1 class="page-header__title">Products</h1>
    <p class="page-header__sub">
      <?= number_format($total) ?> product<?= $total !== 1 ? 's' : '' ?> in catalogue
    </p>
  </div>
  <div class="page-header__actions">
    <!-- FIX 5: href corrected from ad-product.php → add-product.php -->
    <a href="ad-product.php" class="btn btn--primary">
      <i class="fa-solid fa-plus"></i> Add Product
    </a>
  </div>
</div>

<!-- Flash messages -->
<?php if ($flashSuccess): ?>
  <div class="alert alert--success mb-20" id="flash-banner">
    <i class="fa-solid fa-circle-check"></i>
    <?= htmlspecialchars($flashSuccess) ?>
  </div>
<?php elseif ($flashError): ?>
  <div class="alert alert--error mb-20" id="flash-banner">
    <i class="fa-solid fa-circle-exclamation"></i>
    <?= htmlspecialchars($flashError) ?>
  </div>
<?php endif; ?>


<!-- ════════════════════════════════════════════════════════
     FILTER BAR
════════════════════════════════════════════════════════ -->
<form method="GET" action="products.php" class="filter-bar">
  <div class="search-wrap">
    <i class="fa-solid fa-magnifying-glass search-icon"></i>
    <input type="text" name="q" class="form-control"
           placeholder="Search products by name…"
           value="<?= htmlspecialchars($search) ?>" />
  </div>

  <select name="cat" class="form-select" style="max-width:200px">
    <option value="">All Categories</option>
    <?php foreach ($categories as $cat): ?>
      <option value="<?= (int)$cat['id'] ?>"
        <?= $catFilter === (int)$cat['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($cat['name']) ?>
      </option>
    <?php endforeach; ?>
  </select>

  <label class="flex-center gap-6" style="font-size:.82rem;font-weight:600;color:var(--text-body);cursor:pointer;white-space:nowrap">
    <input type="checkbox" name="low_stock" value="1" <?= $stockOnly ? 'checked' : '' ?>
           style="accent-color:var(--danger)" />
    Low Stock Only
  </label>

  <button type="submit" class="btn btn--ghost">
    <i class="fa-solid fa-filter"></i> Filter
  </button>

  <?php if ($search || $catFilter || $stockOnly): ?>
    <a href="products.php" class="btn btn--ghost">
      <i class="fa-solid fa-rotate-left"></i> Reset
    </a>
  <?php endif; ?>
</form>


<!-- ════════════════════════════════════════════════════════
     PRODUCTS TABLE
════════════════════════════════════════════════════════ -->
<div class="card">
  <div class="table-wrap" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr>
          <th style="width:50px">#</th>
          <th>Product</th>
          <th>Category</th>
          <th>Price</th>
          <th>Stock</th>
          <th>Badge</th>
          <th>Status</th>
          <th>Added</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($products)): ?>
          <tr>
            <td colspan="9">
              <div class="empty-state">
                <i class="fa-solid fa-box-open"></i>
                <h3>No products found</h3>
                <p><?= ($search || $catFilter || $stockOnly)
                    ? 'Try adjusting your filters.'
                    : 'Add your first product using the button above.' ?></p>
              </div>
            </td>
          </tr>
        <?php else: ?>
        <?php foreach ($products as $p):
          $stock    = (int)$p['stock_qty'];
          $lowStock = $stock > 0 && $stock <= 5;
        ?>
        <tr id="product-row-<?= (int)$p['id'] ?>">

          <!-- ID -->
          <td class="text-muted fs-sm"><?= (int)$p['id'] ?></td>

          <!-- Product name + image + featured badge -->
          <td>
            <div class="flex-center gap-8">
              <?php if ($p['image_url']): ?>
                <img src="../<?= htmlspecialchars($p['image_url']) ?>"
                     class="product-thumb"
                     alt="<?= htmlspecialchars($p['name']) ?>"
                     onerror="this.style.display='none'" />
              <?php else: ?>
                <div class="product-thumb product-thumb--placeholder">
                  <i class="fa-solid fa-image"></i>
                </div>
              <?php endif; ?>
              <div>
                <div class="fw-700"><?= htmlspecialchars($p['name']) ?></div>
                <?php if ($p['is_featured']): ?>
                  <span class="badge badge--primary" style="margin-top:3px;font-size:.65rem">
                    <i class="fa-solid fa-star" style="font-size:.55rem"></i> Featured
                  </span>
                <?php endif; ?>
              </div>
            </div>
          </td>

          <!-- Category -->
          <td class="fs-sm">
            <?= htmlspecialchars($p['category_name'] ?? '—') ?>
          </td>

          <!-- Price -->
          <td>
            <strong>KSh <?= number_format((float)$p['price'], 0) ?></strong>
            <?php if ($p['original_price'] && $p['original_price'] > $p['price']): ?>
              <div class="text-muted fs-sm" style="text-decoration:line-through">
                KSh <?= number_format((float)$p['original_price'], 0) ?>
              </div>
              <div style="font-size:.68rem;color:var(--success);font-weight:700">
                <?= round((1 - $p['price'] / $p['original_price']) * 100) ?>% off
              </div>
            <?php endif; ?>
          </td>

          <!-- Stock — coloured badge -->
          <td>
            <?php if ($stock === 0): ?>
              <span class="badge badge--danger">Out of Stock</span>
            <?php elseif ($lowStock): ?>
              <span class="badge badge--warning">
                <i class="fa-solid fa-triangle-exclamation" style="font-size:.65rem"></i>
                <?= $stock ?> left
              </span>
            <?php else: ?>
              <span style="font-weight:600;color:var(--success)"><?= number_format($stock) ?></span>
            <?php endif; ?>
          </td>

          <!-- Badge -->
          <td>
            <?php if ($p['badge']): ?>
              <span class="badge badge--primary"><?= htmlspecialchars($p['badge']) ?></span>
            <?php else: ?>
              <span class="text-muted">—</span>
            <?php endif; ?>
          </td>

          <!-- Active status -->
          <td>
            <span class="badge <?= $p['is_active'] ? 'badge--success' : 'badge--danger' ?>">
              <?= $p['is_active'] ? 'Active' : 'Inactive' ?>
            </span>
          </td>

          <!-- Date added -->
          <td class="text-muted fs-sm">
            <?= date('d M Y', strtotime($p['created_at'])) ?>
          </td>

          <!-- Actions: edit + delete -->
          <td>
            <div class="td-actions">
              <a href="edit-product.php?id=<?= (int)$p['id'] ?>"
                 class="btn btn--sm btn--outline-primary" title="Edit product">
                <i class="fa-solid fa-pen"></i>
              </a>
              <!--
                data-delete-url path is correct relative to admin/*.php:
                ajax/admin_delete_product.php
              -->
              <button type="button" class="btn btn--sm btn--outline-danger"
                      data-delete-url="delete_product.php?id=<?= (int)$p['id'] ?>"
                      data-delete-label="<?= htmlspecialchars($p['name'], ENT_QUOTES) ?>"
                      data-delete-row="tr"
                      title="Delete product">
                <i class="fa-solid fa-trash-can"></i>
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
  <div class="card__footer">
    <div class="pagination">
      <span class="pagination__info">
        Showing <?= number_format($offset + 1) ?>–<?= number_format(min($offset + $perPage, $total)) ?>
        of <?= number_format($total) ?>
      </span>
      <div class="pagination__controls">
        <a href="<?= pgUrl(1) ?>"
           class="pagination__btn <?= $page <= 1 ? 'disabled' : '' ?>">«</a>
        <a href="<?= pgUrl($page - 1) ?>"
           class="pagination__btn <?= $page <= 1 ? 'disabled' : '' ?>">‹</a>
        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
          <a href="<?= pgUrl($i) ?>"
             class="pagination__btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <a href="<?= pgUrl($page + 1) ?>"
           class="pagination__btn <?= $page >= $totalPages ? 'disabled' : '' ?>">›</a>
        <a href="<?= pgUrl($totalPages) ?>"
           class="pagination__btn <?= $page >= $totalPages ? 'disabled' : '' ?>">»</a>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
/* Auto-dismiss flash after 4 seconds */
setTimeout(() => {
  const b = document.getElementById('flash-banner');
  if (b) { b.style.transition='opacity .4s'; b.style.opacity='0'; setTimeout(()=>b.remove(),400); }
}, 4000);
</script>

<?php include 'footer.php'; ?>