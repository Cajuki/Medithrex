<?php
/**
 * Fichima Medical Admin — admin/add-product.php
 *
 * Multi-image upload:
 *  • Primary image  → stored in products.image_url (first/selected primary)
 *  • Gallery images → each row saved to product_images table
 *  • Up to 6 images per product (configurable via MAX_IMAGES)
 *  • First uploaded image is automatically the primary unless admin ticks another
 *  • Each image: JPG / PNG / WebP, max 2 MB
 */

require_once 'auth.php';
require_once 'db.php';
requireAdmin();

define('MAX_IMAGES', 6);

$pageTitle  = 'Add Product';
$activePage = 'products';
$errors     = [];
$values     = [];

/* ─── CATEGORIES ─────────────────────────────────────────── */
$categories = [];
try {
    $cats = $pdo->query("SELECT id, name FROM categories WHERE is_active=1 AND deleted_at IS NULL ORDER BY name ASC");
    $categories = $cats->fetchAll();
} catch (PDOException $e) {}

/* ─── HANDLE POST ────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {

        /* ── Sanitise text inputs ── */
        $name        = trim($_POST['name']           ?? '');
        $categoryId  = (int)($_POST['category_id']   ?? 0);
        $price       = trim($_POST['price']          ?? '');
        $origPrice   = trim($_POST['original_price'] ?? '');
        $stockQty    = (int)($_POST['stock_qty']     ?? 0);
        $description = trim($_POST['description']    ?? '');
        $badge       = $_POST['badge']               ?? '';
        $isFeatured  = isset($_POST['is_featured'])  ? 1 : 0;
        $isActive    = isset($_POST['is_active'])    ? 1 : 0;
        $sortOrder   = (int)($_POST['sort_order']    ?? 0);

        /* Index of which uploaded image is the primary (0-based) */
        $primaryIdx  = max(0, (int)($_POST['primary_image_index'] ?? 0));

        $values = compact('name','categoryId','price','origPrice','stockQty',
                          'description','badge','isFeatured','isActive','sortOrder');

        /* ── Validate ── */
        if (strlen($name) < 2)
            $errors[] = 'Product name must be at least 2 characters.';
        if ($categoryId < 1)
            $errors[] = 'Please select a category.';
        if (!is_numeric($price) || (float)$price < 0)
            $errors[] = 'Enter a valid selling price (0 or more).';
        if ($origPrice !== '' && (!is_numeric($origPrice) || (float)$origPrice < 0))
            $errors[] = 'Original price must be a valid number or left blank.';

        $allowedBadges = ['', 'New', 'Best Seller', 'Sale'];
        if (!in_array($badge, $allowedBadges, true)) $badge = '';

        /* ── Process uploaded images ──
         * $_FILES['images'] is an array field (name="images[]")
         * Each element: ['name'=>[], 'type'=>[], 'tmp_name'=>[], 'error'=>[], 'size'=>[]]
         */
        $uploadDir    = __DIR__ . '/uploads/products/';
        $allowedMimes = ['image/jpeg','image/jpg','image/png','image/webp'];
        $maxBytes     = 2 * 1024 * 1024; // 2 MB

        /* Normalise the FILES array into a list of single-file arrays */
        $uploadedFiles = [];
        if (!empty($_FILES['images']['name'][0])) {
            $count = min(count($_FILES['images']['name']), MAX_IMAGES);
            for ($i = 0; $i < $count; $i++) {
                if ($_FILES['images']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                $uploadedFiles[] = [
                    'name'     => $_FILES['images']['name'][$i],
                    'type'     => $_FILES['images']['type'][$i],
                    'tmp_name' => $_FILES['images']['tmp_name'][$i],
                    'error'    => $_FILES['images']['error'][$i],
                    'size'     => $_FILES['images']['size'][$i],
                ];
            }
        }

        /* Validate and move each image */
        $savedImages = []; // [{ url, is_primary }]
        if (!is_dir($uploadDir) && !empty($uploadedFiles)) {
            if (!mkdir($uploadDir, 0755, true)) {
                $errors[] = 'Could not create upload directory.';
            }
        }

        foreach ($uploadedFiles as $idx => $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errMap = [
                    UPLOAD_ERR_INI_SIZE  => 'exceeds server size limit',
                    UPLOAD_ERR_FORM_SIZE => 'exceeds form size limit',
                    UPLOAD_ERR_PARTIAL   => 'was partially uploaded',
                ];
                $errors[] = 'Image ' . ($idx + 1) . ': ' . ($errMap[$file['error']] ?? 'upload error ' . $file['error']) . '.';
                continue;
            }
            if (!in_array($file['type'], $allowedMimes, true)) {
                $errors[] = 'Image ' . ($idx + 1) . ': invalid type. Allowed: JPG, PNG, WebP.';
                continue;
            }
            if ($file['size'] > $maxBytes) {
                $errors[] = 'Image ' . ($idx + 1) . ': must be under 2 MB.';
                continue;
            }
            if (!is_uploaded_file($file['tmp_name'])) {
                $errors[] = 'Image ' . ($idx + 1) . ': security check failed.';
                continue;
            }

            $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename = 'product_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $dest     = $uploadDir . $filename;

            if (move_uploaded_file($file['tmp_name'], $dest)) {
                $savedImages[] = [
                    'url'        => 'admin/uploads/products/' . $filename,
                    'is_primary' => ($idx === $primaryIdx) ? 1 : 0,
                    'sort_order' => $idx,
                ];
            } else {
                $errors[] = 'Image ' . ($idx + 1) . ': could not save file.';
            }
        }

        /* ── Save to database ── */
        if (empty($errors)) {

            /* Primary image for products.image_url */
            $primaryUrl = null;
            foreach ($savedImages as $img) {
                if ($img['is_primary']) { $primaryUrl = $img['url']; break; }
            }
            /* Fallback: use first image if primary not hit (e.g. primaryIdx out of range) */
            if ($primaryUrl === null && !empty($savedImages)) {
                $primaryUrl = $savedImages[0]['url'];
                $savedImages[0]['is_primary'] = 1;
            }

            /* Generate slug */
            $baseSlug = makeSlug($name);
            $slug     = $baseSlug;
            $i        = 1;
            while (true) {
                $sc = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = :slug");
                $sc->execute([':slug' => $slug]);
                if ((int)$sc->fetchColumn() === 0) break;
                $slug = $baseSlug . '-' . $i++;
            }

            try {
                $pdo->beginTransaction();

                /* Insert product */
                $ins = $pdo->prepare("
                    INSERT INTO products
                        (category_id, name, slug, description, image_url,
                         price, original_price, stock_qty, badge,
                         is_featured, is_active, sort_order,
                         created_at, updated_at)
                    VALUES
                        (:cat, :name, :slug, :desc, :img,
                         :price, :orig, :stock, :badge,
                         :feat, :active, :sort,
                         NOW(), NOW())
                ");
                $ins->execute([
                    ':cat'    => $categoryId,
                    ':name'   => substr($name, 0, 255),
                    ':slug'   => $slug,
                    ':desc'   => $description,
                    ':img'    => $primaryUrl,
                    ':price'  => round((float)$price, 2),
                    ':orig'   => $origPrice !== '' ? round((float)$origPrice, 2) : null,
                    ':stock'  => max(0, $stockQty),
                    ':badge'  => $badge,
                    ':feat'   => $isFeatured,
                    ':active' => $isActive,
                    ':sort'   => $sortOrder,
                ]);
                $newProductId = (int)$pdo->lastInsertId();

                /* Insert each image into product_images */
                if (!empty($savedImages)) {
                    $imgIns = $pdo->prepare("
                        INSERT INTO product_images
                            (product_id, image_url, alt_text, sort_order, is_primary, created_at)
                        VALUES
                            (:pid, :url, :alt, :sort, :primary, NOW())
                    ");
                    foreach ($savedImages as $img) {
                        $imgIns->execute([
                            ':pid'     => $newProductId,
                            ':url'     => $img['url'],
                            ':alt'     => $name,
                            ':sort'    => $img['sort_order'],
                            ':primary' => $img['is_primary'],
                        ]);
                    }
                }

                $pdo->commit();
                $_SESSION['flash_success'] = '"' . $name . '" added successfully!';
                header('Location: products.php');
                exit;

            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log('[AddProduct] ' . $e->getMessage());
                $errors[] = 'Database error — could not save the product.';
            }
        }
    }
}

include 'header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Add New Product</h1>
    <p class="page-header__sub">Fill in the details below to add a product to the catalogue.</p>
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

<style>
/* ── Multi-image upload panel ───────────────────────────── */
.img-drop-zone {
  border: 2px dashed var(--border);
  border-radius: var(--radius-lg);
  padding: 24px 16px;
  text-align: center;
  cursor: pointer;
  transition: border-color .2s, background .2s;
  background: var(--grey-50);
  display: block;
}
.img-drop-zone:hover,
.img-drop-zone.dragover {
  border-color: var(--primary);
  background: var(--primary-light, #eff6ff);
}
.img-drop-zone__icon { font-size: 2rem; color: var(--primary); margin-bottom: 8px; }
.img-drop-zone__text { font-size: .875rem; font-weight: 600; color: var(--text-body); }
.img-drop-zone__hint { font-size: .75rem; color: var(--text-muted); margin-top: 4px; }

/* Preview grid */
.img-preview-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
  gap: 10px;
  margin-top: 14px;
}
.img-preview-item {
  position: relative;
  border-radius: 8px;
  overflow: hidden;
  border: 2px solid var(--border);
  background: var(--grey-100);
  aspect-ratio: 1;
  cursor: pointer;
  transition: border-color .15s;
}
.img-preview-item.is-primary { border-color: var(--primary); }
.img-preview-item.is-primary::after {
  content: 'Primary';
  position: absolute;
  bottom: 0; left: 0; right: 0;
  background: var(--primary);
  color: #fff;
  font-size: .62rem;
  font-weight: 700;
  text-align: center;
  padding: 2px 0;
  text-transform: uppercase;
  letter-spacing: .06em;
}
.img-preview-item img {
  width: 100%; height: 100%;
  object-fit: cover; display: block;
}
.img-preview-item__remove {
  position: absolute;
  top: 4px; right: 4px;
  width: 22px; height: 22px;
  background: rgba(220,38,38,.85);
  color: #fff; border: none;
  border-radius: 50%;
  font-size: .7rem;
  cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  transition: background .12s;
  z-index: 1;
}
.img-preview-item__remove:hover { background: #b91c1c; }
.img-preview-hint {
  font-size: .72rem;
  color: var(--text-muted);
  margin-top: 6px;
}
</style>

<form method="POST" action="add-product.php" enctype="multipart/form-data" novalidate>
  <?= csrfField() ?>
  <!-- Tracks which preview index is the primary image -->
  <input type="hidden" name="primary_image_index" id="primary-image-index" value="0" />

  <div style="display:grid;grid-template-columns:1fr 320px;gap:20px;align-items:start">

    <!-- ══ LEFT COLUMN ══════════════════════════════════════ -->
    <div style="display:flex;flex-direction:column;gap:20px">

      <!-- Basic Information -->
      <div class="card">
        <div class="card__header">
          <span class="card__title"><i class="fa-solid fa-circle-info"></i> Basic Information</span>
        </div>
        <div class="card__body">
          <div class="form-grid form-grid--2">

            <div class="form-group col-span-2">
              <label class="form-label" for="name">
                Product Name <span class="req">*</span>
              </label>
              <input type="text" id="name" name="name" class="form-control"
                     value="<?= htmlspecialchars($values['name'] ?? '') ?>"
                     placeholder="e.g. 12-Lead ECG Machine"
                     maxlength="255" required autofocus />
            </div>

            <div class="form-group">
              <label class="form-label" for="category_id">
                Category <span class="req">*</span>
              </label>
              <select id="category_id" name="category_id" class="form-select" required>
                <option value="">— Select Category —</option>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= (int)$cat['id'] ?>"
                    <?= (int)($values['categoryId'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label class="form-label" for="badge">Product Badge</label>
              <select id="badge" name="badge" class="form-select">
                <option value="">— No Badge —</option>
                <?php foreach (['New','Best Seller','Sale'] as $b): ?>
                  <option value="<?= $b ?>"
                    <?= ($values['badge'] ?? '') === $b ? 'selected' : '' ?>>
                    <?= $b ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group col-span-2">
              <label class="form-label" for="description">Description</label>
              <textarea id="description" name="description"
                        class="form-textarea" rows="6"
                        placeholder="Detailed product description, specifications, use cases…"><?= htmlspecialchars($values['description'] ?? '') ?></textarea>
            </div>

          </div>
        </div>
      </div>

      <!-- Pricing & Stock -->
      <div class="card">
        <div class="card__header">
          <span class="card__title"><i class="fa-solid fa-circle-dollar-to-slot"></i> Pricing &amp; Stock</span>
        </div>
        <div class="card__body">
          <div class="form-grid form-grid--3">

            <div class="form-group">
              <label class="form-label" for="price">
                Selling Price (KSh) <span class="req">*</span>
              </label>
              <input type="number" id="price" name="price" class="form-control"
                     value="<?= htmlspecialchars($values['price'] ?? '') ?>"
                     placeholder="85000" min="0" step="0.01" required />
            </div>

            <div class="form-group">
              <label class="form-label" for="original_price">Original / RRP (KSh)</label>
              <input type="number" id="original_price" name="original_price" class="form-control"
                     value="<?= htmlspecialchars($values['origPrice'] ?? '') ?>"
                     placeholder="99000" min="0" step="0.01" />
              <span class="form-hint">Leave blank if no discount.</span>
            </div>

            <div class="form-group">
              <label class="form-label" for="stock_qty">Stock Quantity</label>
              <input type="number" id="stock_qty" name="stock_qty" class="form-control"
                     value="<?= (int)($values['stockQty'] ?? 0) ?>" min="0" />
              <span class="form-hint">0 = Out of Stock.</span>
            </div>

          </div>

          <div id="discount-preview" style="display:none;margin-top:10px;padding:10px 14px;
               background:#d1fae5;border-radius:8px;font-size:.82rem;color:#065f46;font-weight:600">
            <i class="fa-solid fa-tag"></i>
            Discount: <span id="discount-pct"></span>% off
            (saving KSh <span id="discount-saving"></span>)
          </div>
        </div>
      </div>

    </div><!-- /left -->


    <!-- ══ RIGHT COLUMN ══════════════════════════════════════ -->
    <div style="display:flex;flex-direction:column;gap:20px">

      <!-- ─── MULTI-IMAGE UPLOAD ─────────────────────────── -->
      <div class="card">
        <div class="card__header">
          <span class="card__title">
            <i class="fa-solid fa-images"></i> Product Images
            <span style="font-size:.72rem;font-weight:400;color:var(--text-muted);margin-left:6px">
              (up to <?= MAX_IMAGES ?>)
            </span>
          </span>
        </div>
        <div class="card__body">

          <!-- Drop zone -->
          <label class="img-drop-zone" id="img-drop-zone" for="images">
            <div class="img-drop-zone__icon">
              <i class="fa-solid fa-cloud-arrow-up"></i>
            </div>
            <div class="img-drop-zone__text">
              Drag &amp; drop images here or <span style="color:var(--primary);text-decoration:underline">click to browse</span>
            </div>
            <div class="img-drop-zone__hint">
              JPG · PNG · WebP · Max 2 MB each · Up to <?= MAX_IMAGES ?> images
            </div>
          </label>

          <!--
            name="images[]" + multiple allows selecting several files at once.
            The hidden file input is triggered by the drop zone label above.
          -->
          <input type="file" id="images" name="images[]"
                 multiple accept="image/jpeg,image/png,image/webp"
                 style="display:none" />

          <!-- Preview grid — populated by JS -->
          <div class="img-preview-grid" id="img-preview-grid"></div>
          <p class="img-preview-hint" id="img-preview-hint" style="display:none">
            <i class="fa-solid fa-circle-info"></i>
            Click any image to set it as the <strong>primary</strong> (used on the product card).
            Drag to reorder — first image is primary by default.
          </p>

        </div>
      </div>

      <!-- Status & Options -->
      <div class="card">
        <div class="card__header">
          <span class="card__title"><i class="fa-solid fa-toggle-on"></i> Options</span>
        </div>
        <div class="card__body" style="display:flex;flex-direction:column;gap:14px">

          <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:.875rem;font-weight:500;user-select:none">
            <input type="checkbox" name="is_active" value="1"
                   <?= !empty($values) ? (($values['isActive'] ?? 1) ? 'checked' : '') : 'checked' ?>
                   style="accent-color:#10b981;width:16px;height:16px" />
            <span>Active <span style="color:#64748b;font-weight:400">(visible on storefront)</span></span>
          </label>

          <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:.875rem;font-weight:500;user-select:none">
            <input type="checkbox" name="is_featured" value="1"
                   <?= ($values['isFeatured'] ?? 0) ? 'checked' : '' ?>
                   style="accent-color:#1a5cc8;width:16px;height:16px" />
            <span>Featured <span style="color:#64748b;font-weight:400">(shown on homepage)</span></span>
          </label>

          <div class="form-group">
            <label class="form-label" for="sort_order">Sort Order</label>
            <input type="number" id="sort_order" name="sort_order" class="form-control"
                   value="<?= (int)($values['sortOrder'] ?? 0) ?>" min="0" />
            <span class="form-hint">Lower numbers appear first.</span>
          </div>

        </div>
      </div>

      <!-- Submit -->
      <button type="submit" class="btn btn--primary btn--lg"
              style="width:100%;justify-content:center">
        <i class="fa-solid fa-plus"></i> Add Product
      </button>
      <a href="products.php" class="btn btn--ghost"
         style="width:100%;justify-content:center">
        <i class="fa-solid fa-xmark"></i> Cancel
      </a>

    </div><!-- /right -->
  </div>
</form>

<script>
/* ══════════════════════════════════════════════════════════
   MULTI-IMAGE UPLOAD UI
   - Keeps a JS array (fileList) in sync with the real file input
   - Each preview item is clickable → sets that item as primary
   - Remove button deletes from the array and re-renders
   - Drag-and-drop on the zone merges files
   - Max = MAX_IMAGES constant echoed from PHP
══════════════════════════════════════════════════════════ */
const MAX_IMG   = <?= MAX_IMAGES ?>;
const zone      = document.getElementById('img-drop-zone');
const fileInput = document.getElementById('images');
const grid      = document.getElementById('img-preview-grid');
const hint      = document.getElementById('img-preview-hint');
const priInput  = document.getElementById('primary-image-index');

let fileList    = []; // Array of File objects (our source of truth)
let primaryIdx  = 0;  // Which index is the primary

/* ── Drag-and-drop on the drop zone ── */
zone?.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('dragover'); });
zone?.addEventListener('dragleave', ()  => zone.classList.remove('dragover'));
zone?.addEventListener('drop', e => {
  e.preventDefault();
  zone.classList.remove('dragover');
  mergeFiles([...e.dataTransfer.files]);
});

/* ── File input change ── */
fileInput?.addEventListener('change', () => {
  mergeFiles([...fileInput.files]);
  fileInput.value = ''; // Reset so the same file can be re-added if removed
});

/* ── Merge new files into fileList (dedup by name+size) ── */
function mergeFiles(incoming) {
  for (const f of incoming) {
    if (fileList.length >= MAX_IMG) break;
    if (!['image/jpeg','image/jpg','image/png','image/webp'].includes(f.type)) continue;
    if (f.size > 2 * 1024 * 1024) {
      alert(`"${f.name}" is over 2 MB and was skipped.`);
      continue;
    }
    /* Dedup: skip if same name+size already in list */
    const dup = fileList.some(x => x.name === f.name && x.size === f.size);
    if (!dup) fileList.push(f);
  }
  renderPreviews();
  syncFileInput();
}

/* ── Render preview grid ── */
function renderPreviews() {
  grid.innerHTML = '';
  if (!fileList.length) {
    hint.style.display = 'none';
    return;
  }
  hint.style.display = 'block';

  fileList.forEach((file, idx) => {
    const url  = URL.createObjectURL(file);
    const item = document.createElement('div');
    item.className = 'img-preview-item' + (idx === primaryIdx ? ' is-primary' : '');
    item.title     = 'Click to set as primary';
    item.innerHTML = `
      <img src="${url}" alt="${file.name}" />
      <button type="button" class="img-preview-item__remove"
              data-idx="${idx}" title="Remove image">
        <i class="fa-solid fa-xmark"></i>
      </button>`;

    /* Click body → set primary */
    item.addEventListener('click', e => {
      if (e.target.closest('.img-preview-item__remove')) return;
      primaryIdx = idx;
      priInput.value = primaryIdx;
      renderPreviews();
      syncFileInput();
    });

    /* Remove button */
    item.querySelector('.img-preview-item__remove').addEventListener('click', e => {
      e.stopPropagation();
      fileList.splice(idx, 1);
      if (primaryIdx >= fileList.length) primaryIdx = Math.max(0, fileList.length - 1);
      priInput.value = primaryIdx;
      renderPreviews();
      syncFileInput();
    });

    grid.appendChild(item);
  });
}

/* ── Sync our fileList back into the real <input type="file"> ──
   We recreate a DataTransfer object so PHP receives all files.     */
function syncFileInput() {
  const dt = new DataTransfer();
  fileList.forEach(f => dt.items.add(f));
  fileInput.files = dt.files;
}

/* ══════════════════════════════════════════════════════════
   LIVE DISCOUNT PREVIEW
══════════════════════════════════════════════════════════ */
const priceInput  = document.getElementById('price');
const origInput   = document.getElementById('original_price');
const discPreview = document.getElementById('discount-preview');
const discPct     = document.getElementById('discount-pct');
const discSaving  = document.getElementById('discount-saving');

function updateDiscount() {
  const price = parseFloat(priceInput?.value) || 0;
  const orig  = parseFloat(origInput?.value)  || 0;
  if (orig > price && price > 0 && discPreview) {
    if (discPct)    discPct.textContent    = Math.round((1 - price / orig) * 100);
    if (discSaving) discSaving.textContent = Math.round(orig - price).toLocaleString();
    discPreview.style.display = 'block';
  } else if (discPreview) {
    discPreview.style.display = 'none';
  }
}
priceInput?.addEventListener('input', updateDiscount);
origInput?.addEventListener('input',  updateDiscount);
updateDiscount();
</script>

<?php include 'footer.php'; ?>