<?php
/**
 * Fichima Medical Admin — admin/categories.php
 * Full CRUD for categories with image upload.
 */

require_once 'auth.php';
require_once 'db.php';
require_once 'functions.php';
requireAdmin();

$pageTitle  = 'Categories';
$activePage = 'categories';
$errors     = [];

// Define upload directory (relative to document root)
$uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/categories/';

// Create upload directory if it doesn't exist
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

/* ─── HANDLE FORM POSTS ──────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = 'Invalid CSRF token.';
        header('Location: categories.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $catId  = (int)($_POST['cat_id'] ?? 0);
    $name   = trim($_POST['name'] ?? '');
    $desc   = trim($_POST['description'] ?? '');
    $sort   = (int)($_POST['sort_order'] ?? 0);
    $active = isset($_POST['is_active']) ? 1 : 0;
    
    // Handle image upload
    $imageName = null;
    $oldImage = null;
    
    // For edit action, get old image name
    if ($action === 'edit' && $catId > 0) {
        $oldCategory = getCategoryById($pdo, $catId);
        $oldImage = $oldCategory['image'] ?? null;
    }
    
    // Process uploaded image
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['image'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/jpg'];
        $maxSize = 2 * 1024 * 1024; // 2MB
        
        // Validate file type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($mimeType, $allowedTypes)) {
            $errors[] = 'Invalid image type. Allowed: JPEG, PNG, GIF, WEBP';
        }
        
        // Validate file size
        if ($file['size'] > $maxSize) {
            $errors[] = 'Image size must be less than 2MB';
        }
        
        if (empty($errors)) {
            // Generate unique filename
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $imageName = 'category_' . time() . '_' . uniqid() . '.' . $extension;
            $uploadPath = $uploadDir . $imageName;
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                // Delete old image if exists
                if ($oldImage && file_exists($uploadDir . $oldImage)) {
                    unlink($uploadDir . $oldImage);
                }
            } else {
                $errors[] = 'Failed to upload image.';
                $imageName = null;
            }
        }
    } elseif ($action === 'edit' && isset($_POST['remove_image']) && $_POST['remove_image'] == '1') {
        // Remove existing image
        if ($oldImage && file_exists($uploadDir . $oldImage)) {
            unlink($uploadDir . $oldImage);
        }
        $imageName = null;
    } elseif ($action === 'edit') {
        // Keep existing image
        $imageName = $oldImage;
    }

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
                        INSERT INTO categories (name, slug, description, image, sort_order, is_active, created_at)
                        VALUES (:name, :slug, :desc, :image, :sort, :active, NOW())
                    ");
                    $stmt->execute([
                        ':name' => $name,
                        ':slug' => $slug,
                        ':desc' => $desc,
                        ':image' => $imageName,
                        ':sort' => $sort,
                        ':active' => $active
                    ]);
                    $_SESSION['flash_success'] = "Category \"$name\" added successfully.";
                } else {
                    if ($catId < 1) {
                        $errors[] = 'Invalid category.';
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE categories
                            SET name = :name, 
                                slug = :slug, 
                                description = :desc,
                                image = :image,
                                sort_order = :sort, 
                                is_active = :active
                            WHERE id = :id AND deleted_at IS NULL
                        ");
                        $stmt->execute([
                            ':name' => $name,
                            ':slug' => $slug,
                            ':desc' => $desc,
                            ':image' => $imageName,
                            ':sort' => $sort,
                            ':active' => $active,
                            ':id' => $catId
                        ]);
                        $_SESSION['flash_success'] = "Category updated successfully.";
                    }
                }
            } catch (PDOException $e) {
                error_log('[Categories] ' . $e->getMessage());
                $errors[] = 'Database error: ' . ($e->errorInfo[1] === 1062 ? 'Category slug already exists.' : 'Please try again.');
            }
        }

    } elseif ($action === 'delete') {
        if ($catId < 1) {
            $_SESSION['flash_error'] = 'Invalid category.';
        } else {
            try {
                // Get category info before deletion
                $categoryToDelete = getCategoryById($pdo, $catId);
                $imageToDelete = $categoryToDelete['image'] ?? null;
                
                // Check if products use this category
                $cnt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = :id AND deleted_at IS NULL");
                $cnt->execute([':id' => $catId]);
                if ((int)$cnt->fetchColumn() > 0) {
                    $_SESSION['flash_error'] = 'Cannot delete: This category has active products. Reassign or delete them first.';
                } else {
                    $del = $pdo->prepare("UPDATE categories SET deleted_at = NOW() WHERE id = :id");
                    $del->execute([':id' => $catId]);
                    
                    // Delete image file
                    if ($imageToDelete && file_exists($uploadDir . $imageToDelete)) {
                        unlink($uploadDir . $imageToDelete);
                    }
                    
                    $_SESSION['flash_success'] = 'Category deleted successfully.';
                }
            } catch (PDOException $e) {
                error_log('[CatDelete] ' . $e->getMessage());
                $_SESSION['flash_error'] = 'Database error occurred.';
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

// Display flash messages
$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/* ─── FETCH CATEGORIES USING THE NEW FUNCTION ───────────────── */
$categories = getAllCategories($pdo);

include 'header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Categories</h1>
    <p class="page-header__sub"><?= count($categories) ?> categories total</p>
  </div>
  <button type="button" class="btn btn--primary" onclick="openCatModal()">
    <i class="fa-solid fa-plus"></i> Add Category
  </button>
</div>

<?php if ($flash_success): ?>
  <div class="alert alert--success mb-20">
    <i class="fa-solid fa-circle-check"></i>
    <?= htmlspecialchars($flash_success) ?>
  </div>
<?php endif; ?>

<?php if ($flash_error): ?>
  <div class="alert alert--error mb-20">
    <i class="fa-solid fa-circle-exclamation"></i>
    <?= htmlspecialchars($flash_error) ?>
  </div>
<?php endif; ?>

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
          <th>ID</th>
          <th>Name</th>
          <th>Slug</th>
          <th>Image</th>
          <th>Products</th>
          <th>Sort</th>
          <th>Status</th>
          <th>Created</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($categories)): ?>
          <tr>
            <td colspan="9">
              <div class="empty-state">
                <i class="fa-solid fa-tags"></i>
                <p>No categories yet. Click "Add Category" to get started.</p>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($categories as $cat): ?>
          <tr>
            <td class="text-muted fs-sm"><?= (int)$cat['id'] ?></td>
            <td>
              <strong><?= htmlspecialchars($cat['name']) ?></strong>
              <?php if (!empty($cat['description'])): ?>
                <div class="text-muted fs-sm" style="margin-top: 4px;"><?= htmlspecialchars(substr($cat['description'], 0, 60)) ?><?= strlen($cat['description']) > 60 ? '...' : '' ?></div>
              <?php endif; ?>
            </td>
            <td><code style="font-size:.75rem;color:#64748b"><?= htmlspecialchars($cat['slug']) ?></code></td>
            <td>
              <?php if (!empty($cat['image'])): ?>
                <img src="/uploads/categories/<?= htmlspecialchars($cat['image']) ?>" 
                     alt="<?= htmlspecialchars($cat['name']) ?>"
                     style="width: 50px; height: 50px; object-fit: cover; border-radius: 8px; cursor: pointer;"
                     onclick="window.open('/uploads/categories/<?= htmlspecialchars($cat['image']) ?>', '_blank')">
              <?php else: ?>
                <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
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
                        onclick='editCat(<?= json_encode($cat) ?>)'
                        title="Edit">
                  <i class="fa-solid fa-pen"></i>
                </button>
                <form method="POST" action="categories.php" style="display:inline"
                      onsubmit="return confirm('Delete category \'<?= htmlspecialchars($cat['name'], ENT_QUOTES) ?>\'? This action cannot be undone.')">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="delete" />
                  <input type="hidden" name="cat_id" value="<?= (int)$cat['id'] ?>" />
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

<!-- ADD / EDIT MODAL -->
<div class="modal-overlay" id="cat-modal" hidden>
  <div class="modal modal--md">
    <div class="modal__header">
      <h3 class="modal__title" id="cat-modal-title">
        <i class="fa-solid fa-tags"></i> Add Category
      </h3>
      <button type="button" class="modal__close" onclick="closeCatModal()">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>
    <form method="POST" action="categories.php" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="action" id="cat-action" value="add" />
      <input type="hidden" name="cat_id" id="cat-id" value="" />
      <input type="hidden" name="remove_image" id="remove-image" value="0" />
      
      <div class="modal__body">
        <div class="form-group">
          <label class="form-label" for="cat-name">Name <span class="req">*</span></label>
          <input type="text" id="cat-name" name="name" class="form-control"
                 placeholder="e.g., Diagnostic Equipment" maxlength="120" required />
        </div>
        
        <div class="form-group">
          <label class="form-label" for="cat-desc">Description</label>
          <textarea id="cat-desc" name="description" class="form-textarea" rows="3"
                    placeholder="Short description of the category..."></textarea>
        </div>
        
        <div class="form-group">
          <label class="form-label" for="cat-image">Category Image</label>
          <div id="current-image-preview" style="display: none; margin-bottom: 12px;">
            <img id="current-image-img" src="" alt="Current image" style="max-width: 150px; max-height: 150px; border-radius: 8px; margin-bottom: 8px;">
            <div>
              <button type="button" class="btn btn--sm btn--outline-danger" onclick="removeCurrentImage()">
                <i class="fa-solid fa-trash"></i> Remove Image
              </button>
            </div>
          </div>
          <input type="file" id="cat-image" name="image" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp" />
          <small class="form-help">Allowed: JPEG, PNG, GIF, WEBP. Max size: 2MB</small>
        </div>
        
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <div class="form-group">
            <label class="form-label" for="cat-sort">Sort Order</label>
            <input type="number" id="cat-sort" name="sort_order" class="form-control" value="0" min="0" />
            <small class="form-help">Lower numbers appear first</small>
          </div>
          <div class="form-group" style="display:flex;align-items:center;padding-top:24px">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
              <input type="checkbox" name="is_active" id="cat-active" value="1" checked />
              <span style="font-size:0.875rem;font-weight:500">Active</span>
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

<style>
/* Additional styles for modal */
.modal--md {
  max-width: 600px;
}

.form-help {
  display: block;
  margin-top: 0.25rem;
  font-size: 0.75rem;
  color: #64748b;
}

.empty-state {
  text-align: center;
  padding: 3rem;
  color: #94a3b8;
}

.empty-state i {
  font-size: 3rem;
  margin-bottom: 1rem;
}

.td-actions {
  display: flex;
  gap: 0.5rem;
  align-items: center;
}

.text-muted {
  color: #64748b;
}

.fs-sm {
  font-size: 0.75rem;
}
</style>

<script>
let currentImagePath = '';

function openCatModal() {
  document.getElementById('cat-modal-title').innerHTML = '<i class="fa-solid fa-tags"></i> Add Category';
  document.getElementById('cat-action').value = 'add';
  document.getElementById('cat-id').value = '';
  document.getElementById('cat-name').value = '';
  document.getElementById('cat-desc').value = '';
  document.getElementById('cat-image').value = '';
  document.getElementById('cat-sort').value = '0';
  document.getElementById('cat-active').checked = true;
  document.getElementById('cat-submit-btn').innerHTML = '<i class="fa-solid fa-plus"></i> Add Category';
  document.getElementById('current-image-preview').style.display = 'none';
  document.getElementById('remove-image').value = '0';
  currentImagePath = '';
  document.getElementById('cat-modal').removeAttribute('hidden');
}

function closeCatModal() {
  document.getElementById('cat-modal').setAttribute('hidden', '');
}

function removeCurrentImage() {
  if (confirm('Remove current image?')) {
    document.getElementById('remove-image').value = '1';
    document.getElementById('current-image-preview').style.display = 'none';
    document.getElementById('cat-image').value = '';
    currentImagePath = '';
  }
}

function editCat(cat) {
  document.getElementById('cat-modal-title').innerHTML = '<i class="fa-solid fa-pen"></i> Edit Category';
  document.getElementById('cat-action').value = 'edit';
  document.getElementById('cat-id').value = cat.id;
  document.getElementById('cat-name').value = cat.name;
  document.getElementById('cat-desc').value = cat.description || '';
  document.getElementById('cat-sort').value = cat.sort_order;
  document.getElementById('cat-active').checked = cat.is_active == 1;
  document.getElementById('cat-submit-btn').innerHTML = '<i class="fa-solid fa-save"></i> Save Changes';
  document.getElementById('remove-image').value = '0';
  
  // Show current image if exists
  if (cat.image && cat.image !== '') {
    currentImagePath = '/uploads/categories/' + cat.image;
    document.getElementById('current-image-img').src = currentImagePath;
    document.getElementById('current-image-preview').style.display = 'block';
  } else {
    document.getElementById('current-image-preview').style.display = 'none';
  }
  
  document.getElementById('cat-modal').removeAttribute('hidden');
}

// Close modal when clicking outside
document.getElementById('cat-modal')?.addEventListener('click', function(e) {
  if (e.target === this) closeCatModal();
});
</script>

<?php include 'footer.php'; ?>