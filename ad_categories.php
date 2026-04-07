<?php
/**
 * Fichima Medical Admin — admin/categories.php
 * Full CRUD for categories (in-page modal form).
 */

require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle  = 'Categories';
$activePage = 'categories';
$errors     = [];

/* ─── HANDLE FORM POSTS ──────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = 'Invalid CSRF token.';
        header('Location: categories.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $catId  = (int)($_POST['cat_id'] ?? 0);
    $name   = trim($_POST['name']    ?? '');
    $desc   = trim($_POST['description'] ?? '');
    $sort   = (int)($_POST['sort_order'] ?? 0);
    $active = isset($_POST['is_active']) ? 1 : 0;

    if ($action === 'add' || $action === 'edit') {
        if (strlen($name) < 2) {
            $errors[] = 'Category name must be at least 2 characters.';
        } else {
            $baseSlug = makeSlug($name);
            $slug     = $baseSlug;
            $i = 1;
            // Unique slug (exclude self on edit)
            while (true) {
                $sc = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = :slug AND id != :id AND deleted_at IS NULL");
                $sc->execute([':slug' => $slug, ':id' => $action === 'edit' ? $catId : 0]);
                if ((int)$sc->fetchColumn() === 0) break;
                $slug = $baseSlug . '-' . $i++;
            }

            try {
                if ($action === 'add') {
                    $stmt = $pdo->prepare("
                        INSERT INTO categories (name, slug, description, sort_order, is_active, created_at)
                        VALUES (:name, :slug, :desc, :sort, :active, NOW())
                    ");
                    $stmt->execute([':name'=>$name,':slug'=>$slug,':desc'=>$desc,':sort'=>$sort,':active'=>$active]);
                    $_SESSION['flash_success'] = "Category \"$name\" added.";
                } else {
                    if ($catId < 1) {
                        $errors[] = 'Invalid category.';
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE categories
                            SET name=:name, slug=:slug, description=:desc,
                                sort_order=:sort, is_active=:active
                            WHERE id=:id AND deleted_at IS NULL
                        ");
                        $stmt->execute([':name'=>$name,':slug'=>$slug,':desc'=>$desc,':sort'=>$sort,':active'=>$active,':id'=>$catId]);
                        $_SESSION['flash_success'] = "Category updated.";
                    }
                }
            } catch (PDOException $e) {
                error_log('[Categories] ' . $e->getMessage());
                $errors[] = 'Database error.';
            }
        }

    } elseif ($action === 'delete') {
        if ($catId < 1) {
            $_SESSION['flash_error'] = 'Invalid category.';
        } else {
            try {
                // Check if products use this category
                $cnt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id=:id AND deleted_at IS NULL");
                $cnt->execute([':id' => $catId]);
                if ((int)$cnt->fetchColumn() > 0) {
                    $_SESSION['flash_error'] = 'Cannot delete: this category has active products. Reassign or delete them first.';
                } else {
                    $del = $pdo->prepare("UPDATE categories SET deleted_at=NOW() WHERE id=:id");
                    $del->execute([':id' => $catId]);
                    $_SESSION['flash_success'] = 'Category deleted.';
                }
            } catch (PDOException $e) {
                error_log('[CatDelete] ' . $e->getMessage());
                $_SESSION['flash_error'] = 'Database error.';
            }
        }
        header('Location: categories.php');
        exit;
    }

    if (empty($errors)) {
        header('Location: categories.php');
        exit;
    }
}

/* ─── FETCH CATEGORIES ───────────────────────────────────── */
$categories = [];
try {
    $stmt = $pdo->query("
        SELECT c.*, COUNT(p.id) AS product_count
        FROM categories c
        LEFT JOIN products p ON p.category_id = c.id AND p.deleted_at IS NULL
        WHERE c.deleted_at IS NULL
        GROUP BY c.id
        ORDER BY c.sort_order ASC, c.name ASC
    ");
    $categories = $stmt->fetchAll();
} catch (PDOException $e) {}

include 'header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Categories</h1>
    <p class="page-header__sub"><?= count($categories) ?> categories</p>
  </div>
  <button type="button" class="btn btn--primary" onclick="openCatModal()">
    <i class="fa-solid fa-plus"></i> Add Category
  </button>
</div>

<?php if ($errors): ?>
  <div class="alert alert--error mb-20">
    <i class="fa-solid fa-circle-exclamation"></i>
    <?php foreach ($errors as $e) echo htmlspecialchars($e) . ' '; ?>
  </div>
<?php endif; ?>

<div class="card">
  <div class="table-wrap" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Name</th>
          <th>Slug</th>
          <th>Products</th>
          <th>Sort</th>
          <th>Status</th>
          <th>Created</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($categories)): ?>
          <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-tags"></i><p>No categories yet.</p></div></td></tr>
        <?php else: ?>
        <?php foreach ($categories as $cat): ?>
        <tr>
          <td class="text-muted fs-sm"><?= (int)$cat['id'] ?></td>
          <td><strong><?= htmlspecialchars($cat['name']) ?></strong></td>
          <td><code style="font-size:.75rem;color:#64748b"><?= htmlspecialchars($cat['slug']) ?></code></td>
          <td>
            <a href="products.php?cat=<?= (int)$cat['id'] ?>" class="badge badge--primary">
              <?= (int)$cat['product_count'] ?> products
            </a>
          </td>
          <td><?= (int)$cat['sort_order'] ?></td>
          <td>
            <span class="badge <?= $cat['is_active'] ? 'badge--success' : 'badge--danger' ?>">
              <?= $cat['is_active'] ? 'Active' : 'Inactive' ?>
            </span>
          </td>
          <td class="text-muted fs-sm"><?= date('d M Y', strtotime($cat['created_at'])) ?></td>
          <td>
            <div class="td-actions">
              <button type="button" class="btn btn--sm btn--outline-primary"
                      onclick="editCat(<?= htmlspecialchars(json_encode($cat), ENT_QUOTES) ?>)"
                      title="Edit">
                <i class="fa-solid fa-pen"></i>
              </button>
              <!-- Delete via form POST -->
              <form method="POST" action="categories.php" style="display:inline"
                    onsubmit="return confirm('Delete category \'<?= htmlspecialchars($cat['name'], ENT_QUOTES) ?>\'? Products in this category must be reassigned first.')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete" />
                <input type="hidden" name="cat_id"  value="<?= (int)$cat['id'] ?>" />
                <button type="submit" class="btn btn--sm btn--outline-danger" title="Delete">
                  <i class="fa-solid fa-trash-can"></i>
                </button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── ADD / EDIT MODAL ───────────────────────────────────── -->
<div class="modal-overlay" id="cat-modal" hidden>
  <div class="modal modal--sm">
    <div class="modal__header">
      <h3 class="modal__title" id="cat-modal-title"><i class="fa-solid fa-tags"></i> Add Category</h3>
      <button type="button" class="modal__close" onclick="closeCatModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST" action="categories.php">
      <?= csrfField() ?>
      <input type="hidden" name="action"  id="cat-action"  value="add" />
      <input type="hidden" name="cat_id"  id="cat-id"      value="" />
      <div class="modal__body" style="display:flex;flex-direction:column;gap:14px">
        <div class="form-group">
          <label class="form-label" for="cat-name">Name <span class="req">*</span></label>
          <input type="text" id="cat-name" name="name" class="form-control"
                 placeholder="e.g. Diagnostic Equipment" maxlength="120" required />
        </div>
        <div class="form-group">
          <label class="form-label" for="cat-desc">Description</label>
          <textarea id="cat-desc" name="description" class="form-textarea" rows="3"
                    placeholder="Short description…"></textarea>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <div class="form-group">
            <label class="form-label" for="cat-sort">Sort Order</label>
            <input type="number" id="cat-sort" name="sort_order" class="form-control" value="0" min="0" />
          </div>
          <div class="form-group" style="justify-content:flex-end;padding-top:24px">
            <label style="display:flex;align-items:center;gap:8px;font-size:.875rem;font-weight:500;cursor:pointer">
              <input type="checkbox" name="is_active" id="cat-active" value="1" checked />
              Active
            </label>
          </div>
        </div>
      </div>
      <div class="modal__footer">
        <button type="button" class="btn btn--ghost" onclick="closeCatModal()">Cancel</button>
        <button type="submit" class="btn btn--primary" id="cat-submit-btn">
          <i class="fa-solid fa-plus"></i> Add Category
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function openCatModal() {
  document.getElementById('cat-modal-title').innerHTML = '<i class="fa-solid fa-tags"></i> Add Category';
  document.getElementById('cat-action').value  = 'add';
  document.getElementById('cat-id').value      = '';
  document.getElementById('cat-name').value    = '';
  document.getElementById('cat-desc').value    = '';
  document.getElementById('cat-sort').value    = '0';
  document.getElementById('cat-active').checked = true;
  document.getElementById('cat-submit-btn').innerHTML = '<i class="fa-solid fa-plus"></i> Add Category';
  document.getElementById('cat-modal').removeAttribute('hidden');
}
function closeCatModal() {
  document.getElementById('cat-modal').setAttribute('hidden', '');
}
function editCat(cat) {
  document.getElementById('cat-modal-title').innerHTML = '<i class="fa-solid fa-pen"></i> Edit Category';
  document.getElementById('cat-action').value  = 'edit';
  document.getElementById('cat-id').value      = cat.id;
  document.getElementById('cat-name').value    = cat.name;
  document.getElementById('cat-desc').value    = cat.description || '';
  document.getElementById('cat-sort').value    = cat.sort_order;
  document.getElementById('cat-active').checked = cat.is_active == 1;
  document.getElementById('cat-submit-btn').innerHTML = '<i class="fa-solid fa-save"></i> Save Changes';
  document.getElementById('cat-modal').removeAttribute('hidden');
}
document.getElementById('cat-modal')?.addEventListener('click', e => {
  if (e.target === document.getElementById('cat-modal')) closeCatModal();
});
</script>

<?php include 'footer.php'; ?>
