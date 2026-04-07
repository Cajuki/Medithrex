<?php
require_once 'auth.php';
require_once 'db.php';
requireAdmin();

$pageTitle = 'Edit Product';
$activePage = 'products';
$errors = [];
$success = '';

// Get product ID
$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($productId < 1) {
    header('Location: products.php');
    exit;
}

// Fetch product data
try {
    $stmt = $pdo->prepare("
        SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON c.id = p.category_id 
        WHERE p.id = ? AND p.deleted_at IS NULL
    ");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    
    if (!$product) {
        $_SESSION['flash_error'] = 'Product not found.';
        header('Location: products.php');
        exit;
    }
    
    // Fetch product images
    $imgStmt = $pdo->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC");
    $imgStmt->execute([$productId]);
    $productImages = $imgStmt->fetchAll();
    
} catch (PDOException $e) {
    error_log('Edit Product Error: ' . $e->getMessage());
    $_SESSION['flash_error'] = 'Could not load product.';
    header('Location: products.php');
    exit;
}

// Get categories
$categories = [];
try {
    $cats = $pdo->query("SELECT id, name FROM categories WHERE is_active=1 AND deleted_at IS NULL ORDER BY name ASC");
    $categories = $cats->fetchAll();
} catch (PDOException $e) {}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        
        // Sanitize inputs
        $name = trim($_POST['name'] ?? '');
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $price = trim($_POST['price'] ?? '');
        $origPrice = trim($_POST['original_price'] ?? '');
        $stockQty = (int)($_POST['stock_qty'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $badge = $_POST['badge'] ?? '';
        $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        
        // Validate
        if (strlen($name) < 2) {
            $errors[] = 'Product name must be at least 2 characters.';
        }
        if ($categoryId < 1) {
            $errors[] = 'Please select a category.';
        }
        if (!is_numeric($price) || (float)$price < 0) {
            $errors[] = 'Enter a valid selling price.';
        }
        
        // Badge whitelist
        $allowedBadges = ['', 'New', 'Best Seller', 'Sale'];
        if (!in_array($badge, $allowedBadges, true)) $badge = '';
        
        // Handle image uploads
        $uploadedImages = [];
        $uploadDir = __DIR__ . '/uploads/products/';
        
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Upload new images
        if (!empty($_FILES['product_images']['name'][0])) {
            $allowedMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
            $maxBytes = 2 * 1024 * 1024;
            $maxFiles = 10;
            
            $fileCount = count($_FILES['product_images']['name']);
            if ($fileCount > $maxFiles) {
                $errors[] = "Maximum $maxFiles images allowed per product.";
            }
            
            for ($i = 0; $i < $fileCount; $i++) {
                if ($_FILES['product_images']['error'][$i] !== UPLOAD_ERR_OK) {
                    continue;
                }
                
                $fType = $_FILES['product_images']['type'][$i];
                $fSize = $_FILES['product_images']['size'][$i];
                $fTmp = $_FILES['product_images']['tmp_name'][$i];
                $fName = $_FILES['product_images']['name'][$i];
                
                if (!in_array($fType, $allowedMimes, true)) {
                    $errors[] = "Invalid image type for $fName";
                    continue;
                }
                if ($fSize > $maxBytes) {
                    $errors[] = "$fName exceeds 2 MB limit.";
                    continue;
                }
                
                $ext = strtolower(pathinfo($fName, PATHINFO_EXTENSION));
                $filename = 'product_' . time() . '_' . bin2hex(random_bytes(4)) . '_' . $i . '.' . $ext;
                $dest = $uploadDir . $filename;
                
                if (move_uploaded_file($fTmp, $dest)) {
                    $uploadedImages[] = [
                        'url' => 'uploads/products/' . $filename,
                        'is_primary' => false // Will set primary if no primary exists
                    ];
                } else {
                    $errors[] = "Could not save $fName";
                }
            }
        }
        
        // Handle image deletion
        $imagesToDelete = $_POST['delete_images'] ?? [];
        if (!empty($imagesToDelete)) {
            foreach ($imagesToDelete as $imgId) {
                $imgStmt = $pdo->prepare("SELECT image_url FROM product_images WHERE id = ? AND product_id = ?");
                $imgStmt->execute([$imgId, $productId]);
                $img = $imgStmt->fetch();
                if ($img) {
                    // Delete file
                    $filePath = __DIR__ . '/' . $img['image_url'];
                    if (is_file($filePath)) {
                        @unlink($filePath);
                    }
                    // Delete record
                    $delStmt = $pdo->prepare("DELETE FROM product_images WHERE id = ?");
                    $delStmt->execute([$imgId]);
                }
            }
        }
        
        // Handle primary image selection
        $primaryImageId = $_POST['primary_image'] ?? 0;
        if ($primaryImageId) {
            $pdo->prepare("UPDATE product_images SET is_primary = 0 WHERE product_id = ?")->execute([$productId]);
            $pdo->prepare("UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?")->execute([$primaryImageId, $productId]);
        }
        
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                
                // Update product
                $updateSql = "
                    UPDATE products SET
                        category_id = :cat,
                        name = :name,
                        description = :desc,
                        price = :price,
                        original_price = :orig,
                        stock_qty = :stock,
                        badge = :badge,
                        is_featured = :feat,
                        is_active = :active,
                        sort_order = :sort,
                        updated_at = NOW()
                    WHERE id = :id
                ";
                
                $updateStmt = $pdo->prepare($updateSql);
                $updateStmt->execute([
                    ':id' => $productId,
                    ':cat' => $categoryId,
                    ':name' => substr($name, 0, 255),
                    ':desc' => $description,
                    ':price' => round((float)$price, 2),
                    ':orig' => $origPrice !== '' ? round((float)$origPrice, 2) : null,
                    ':stock' => max(0, $stockQty),
                    ':badge' => $badge,
                    ':feat' => $isFeatured,
                    ':active' => $isActive,
                    ':sort' => $sortOrder
                ]);
                
                // Insert new images
                if (!empty($uploadedImages)) {
                    // Check if there are any existing images
                    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM product_images WHERE product_id = ?");
                    $checkStmt->execute([$productId]);
                    $hasImages = $checkStmt->fetchColumn() > 0;
                    
                    $imgStmt = $pdo->prepare("
                        INSERT INTO product_images (product_id, image_url, sort_order, is_primary)
                        VALUES (:product_id, :image_url, :sort_order, :is_primary)
                    ");
                    
                    foreach ($uploadedImages as $idx => $img) {
                        $isPrimary = (!$hasImages && $idx === 0) || (isset($img['is_primary']) && $img['is_primary']);
                        $imgStmt->execute([
                            ':product_id' => $productId,
                            ':image_url' => $img['url'],
                            ':sort_order' => $idx,
                            ':is_primary' => $isPrimary ? 1 : 0
                        ]);
                    }
                }
                
                // If no images left, update primary image URL in products table
                $checkStmt = $pdo->prepare("SELECT image_url FROM product_images WHERE product_id = ? AND is_primary = 1 LIMIT 1");
                $checkStmt->execute([$productId]);
                $primaryImg = $checkStmt->fetch();
                
                $updateImgSql = "UPDATE products SET image_url = ? WHERE id = ?";
                $pdo->prepare($updateImgSql)->execute([$primaryImg['image_url'] ?? null, $productId]);
                
                $pdo->commit();
                
                $_SESSION['flash_success'] = 'Product "' . htmlspecialchars($name) . '" has been updated successfully!';
                header('Location: products.php');
                exit;
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log('Edit Product Error: ' . $e->getMessage());
                $errors[] = 'Database error: Could not update product.';
            }
        }
    }
}

include 'header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-header__title">Edit Product</h1>
        <p class="page-header__sub">Update product information and images.</p>
    </div>
    <a href="products.php" class="btn btn--ghost">
        <i class="fa-solid fa-arrow-left"></i> Back to Products
    </a>
</div>

<?php if ($errors): ?>
    <div class="alert alert--error mb-20">
        <i class="fa-solid fa-circle-exclamation"></i>
        <div>
            <?php foreach ($errors as $err): ?>
                <div><?= htmlspecialchars($err) ?></div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<form method="POST" action="" enctype="multipart/form-data" novalidate>
    <?= csrfField() ?>
    
    <div style="display:grid;grid-template-columns:1fr 320px;gap:20px;align-items:start">
        
        <!-- LEFT COLUMN -->
        <div style="display:flex;flex-direction:column;gap:20px">
            
            <!-- Basic Information -->
            <div class="card">
                <div class="card__header">
                    <span class="card__title">
                        <i class="fa-solid fa-circle-info"></i> Basic Information
                    </span>
                </div>
                <div class="card__body">
                    <div class="form-grid form-grid--2">
                        <div class="form-group col-span-2">
                            <label class="form-label" for="name">Product Name <span class="req">*</span></label>
                            <input type="text" id="name" name="name" class="form-control"
                                   value="<?= htmlspecialchars($product['name'] ?? '') ?>"
                                   maxlength="255" required />
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="category_id">Category <span class="req">*</span></label>
                            <select id="category_id" name="category_id" class="form-select" required>
                                <option value="">— Select Category —</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>" 
                                        <?= ($product['category_id'] ?? 0) == $cat['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="badge">Product Badge</label>
                            <select id="badge" name="badge" class="form-select">
                                <option value="">— No Badge —</option>
                                <?php foreach (['New', 'Best Seller', 'Sale'] as $b): ?>
                                    <option value="<?= $b ?>" <?= ($product['badge'] ?? '') === $b ? 'selected' : '' ?>>
                                        <?= $b ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group col-span-2">
                            <label class="form-label" for="description">Description</label>
                            <textarea id="description" name="description" class="form-textarea" rows="6"><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Pricing & Stock -->
            <div class="card">
                <div class="card__header">
                    <span class="card__title">
                        <i class="fa-solid fa-circle-dollar-to-slot"></i> Pricing &amp; Stock
                    </span>
                </div>
                <div class="card__body">
                    <div class="form-grid form-grid--3">
                        <div class="form-group">
                            <label class="form-label" for="price">Selling Price (KSh) <span class="req">*</span></label>
                            <input type="number" id="price" name="price" class="form-control"
                                   value="<?= htmlspecialchars($product['price'] ?? '') ?>"
                                   min="0" step="0.01" required />
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="original_price">Original / RRP (KSh)</label>
                            <input type="number" id="original_price" name="original_price" class="form-control"
                                   value="<?= htmlspecialchars($product['original_price'] ?? '') ?>"
                                   min="0" step="0.01" />
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="stock_qty">Stock Quantity</label>
                            <input type="number" id="stock_qty" name="stock_qty" class="form-control"
                                   value="<?= (int)($product['stock_qty'] ?? 0) ?>" min="0" />
                        </div>
                    </div>
                </div>
            </div>
            
        </div>
        
        <!-- RIGHT COLUMN -->
        <div style="display:flex;flex-direction:column;gap:20px">
            
            <!-- Existing Images -->
            <?php if (!empty($productImages)): ?>
            <div class="card">
                <div class="card__header">
                    <span class="card__title">
                        <i class="fa-solid fa-images"></i> Existing Images
                    </span>
                </div>
                <div class="card__body">
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:10px;">
                        <?php foreach ($productImages as $img): ?>
                            <div style="position:relative;border:2px solid <?= $img['is_primary'] ? '#10b981' : '#e2e8f0' ?>;border-radius:8px;padding:5px;">
                                <img src="../<?= htmlspecialchars($img['image_url']) ?>" 
                                     style="width:100%;height:100px;object-fit:cover;border-radius:4px;">
                                <div style="margin-top:5px;font-size:11px;text-align:center;">
                                    <label style="display:flex;align-items:center;justify-content:center;gap:5px;">
                                        <input type="radio" name="primary_image" value="<?= $img['id'] ?>" 
                                               <?= $img['is_primary'] ? 'checked' : '' ?>>
                                        Primary
                                    </label>
                                    <label style="display:flex;align-items:center;justify-content:center;gap:5px;margin-top:3px;">
                                        <input type="checkbox" name="delete_images[]" value="<?= $img['id'] ?>">
                                        Delete
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Upload New Images -->
            <div class="card">
                <div class="card__header">
                    <span class="card__title">
                        <i class="fa-solid fa-upload"></i> Add More Images
                    </span>
                </div>
                <div class="card__body">
                    <div id="multi-img-preview" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(80px,1fr));gap:10px;margin-bottom:15px"></div>
                    
                    <div class="form-group">
                        <label class="form-label" for="product_images">Upload Images (up to 10)</label>
                        <input type="file" id="product_images" name="product_images[]" 
                               class="form-control" accept="image/jpeg,image/png,image/webp" 
                               multiple onchange="previewMultipleImages()" />
                        <span class="form-hint">JPG, PNG, WebP. Max 2 MB each.</span>
                    </div>
                </div>
            </div>
            
            <!-- Options -->
            <div class="card">
                <div class="card__header">
                    <span class="card__title">
                        <i class="fa-solid fa-toggle-on"></i> Options
                    </span>
                </div>
                <div class="card__body">
                    <label style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
                        <input type="checkbox" name="is_active" value="1" <?= ($product['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <span>Active (visible on storefront)</span>
                    </label>
                    
                    <label style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
                        <input type="checkbox" name="is_featured" value="1" <?= ($product['is_featured'] ?? 0) ? 'checked' : '' ?>>
                        <span>Featured (shown on homepage)</span>
                    </label>
                    
                    <div class="form-group">
                        <label class="form-label" for="sort_order">Sort Order</label>
                        <input type="number" id="sort_order" name="sort_order" class="form-control"
                               value="<?= (int)($product['sort_order'] ?? 0) ?>" min="0" />
                    </div>
                </div>
            </div>
            
            <button type="submit" class="btn btn--primary btn--lg" style="width:100%">
                <i class="fa-solid fa-save"></i> Update Product
            </button>
            <a href="ad-product.php" class="btn btn--ghost" style="width:100%;text-align:center;">
                Cancel
            </a>
        </div>
    </div>
</form>

<script>
function previewMultipleImages() {
    const input = document.getElementById('product_images');
    const preview = document.getElementById('multi-img-preview');
    
    if (!input.files.length) {
        preview.style.display = 'none';
        preview.innerHTML = '';
        return;
    }
    
    preview.style.display = 'grid';
    preview.innerHTML = '';
    
    Array.from(input.files).forEach((file, index) => {
        const reader = new FileReader();
        const wrapper = document.createElement('div');
        wrapper.style.position = 'relative';
        wrapper.style.border = '1px solid #e2e8f0';
        wrapper.style.borderRadius = '8px';
        wrapper.style.padding = '4px';
        
        const img = document.createElement('img');
        img.style.width = '100%';
        img.style.height = '80px';
        img.style.objectFit = 'cover';
        img.style.borderRadius = '6px';
        
        reader.onload = function(e) {
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
        
        wrapper.appendChild(img);
        preview.appendChild(wrapper);
    });
}
</script>

<?php include 'footer.php'; ?>