<?php
/**
 * Fichima Medical — quote.php  (FIXED v4)
 *
 * BUGS FIXED:
 *  BUG 1  — err-accept_terms <span> was placed OUTSIDE </fieldset> in step-3.
 *            When step-3 is hidden (display:none) the error span was also
 *            invisible. The user saw the submit appear to do nothing — the
 *            validation was failing silently. FIXED: span moved inside fieldset.
 *
 *  BUG 2  — <form> lacked enctype="multipart/form-data". File inputs are
 *            completely ignored by browsers without this attribute. FIXED.
 *
 *  BUG 3  — submit_quote.php read file_get_contents('php://input') expecting
 *            JSON, but multipart/form-data payloads don't appear in php://input.
 *            The JS now uses FormData (not JSON.stringify), and submit_quote.php
 *            reads from $_POST and $_FILES. FIXED in both JS and PHP.
 *
 * NEW FEATURE — File attachments in Step 2:
 *   Users can upload PDF, DOCX, DOC, XLSX, XLS files (max 10 MB each, 5 files).
 *   Supports drag-and-drop + click-to-browse + individual remove.
 *   Files are saved to uploads/quote_attachments/ and recorded in DB.
 */

require_once 'db.php';
require_once 'functions.php';

session_start();

$currentUser = getCurrentUser($pdo, $_SESSION['user_id'] ?? null);
$cartCount   = getCartCount($pdo, $_SESSION['user_id'] ?? null, $_COOKIE['cart_token'] ?? null);
$categories  = getCategories($pdo);

$prefill = [
    'first_name' => $currentUser['first_name'] ?? '',
    'last_name'  => $currentUser['last_name']  ?? '',
    'email'      => $currentUser['email']       ?? '',
];

$allProducts = [];
try {
    $stmt = $pdo->prepare("
        SELECT p.id, p.name, p.price, c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.is_active = 1 AND p.deleted_at IS NULL
        ORDER BY c.sort_order ASC, p.name ASC
    ");
    $stmt->execute();
    $allProducts = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('[quote.php] ' . $e->getMessage());
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Request a Quote | Fichima Medical</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,300;9..144,500;9..144,600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <link rel="stylesheet" href="styles.css" />
  <link rel="stylesheet" href="quote.css" />
</head>
<body>

<?php if ($flash): ?>
<div class="flash flash--<?= htmlspecialchars($flash['type']) ?>" id="flash-message">
  <i class="fa-solid <?= $flash['type']==='success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
  <?= htmlspecialchars($flash['message']) ?>
  <button type="button" class="flash__close" onclick="this.parentElement.remove()">
    <i class="fa-solid fa-xmark"></i>
  </button>
</div>
<?php endif; ?>

<header class="navbar" id="navbar">
  <div class="container navbar__inner">
    <a href="index.php" class="navbar__logo">
      <div class="navbar__logo-icon"><i class="fa-solid fa-heart-pulse"></i></div>
      <span class="navbar__logo-text">Fichima <strong>Medical</strong></span>
    </a>
    <nav class="navbar__nav" id="nav-menu">
      <a href="products.php" class="navbar__link">Products</a>
      <a href="quote.php"    class="navbar__link navbar__link--active">Request Quote</a>
      <a href="about.html"    class="navbar__link">About</a>
      <a href="contact.php"  class="navbar__link">Contact</a>
    </nav>
    <div class="navbar__actions">
      <a href="cart.php" class="navbar__cart" aria-label="Cart">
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
          <a href="login.php"    class="btn btn--ghost btn--sm">Login</a>
          <a href="register.php" class="btn btn--primary btn--sm">Register</a>
        </div>
      <?php endif; ?>
      <button type="button" class="navbar__hamburger" id="hamburger" aria-label="Toggle menu">
        <span></span><span></span><span></span>
      </button>
    </div>
  </div>
</header>

<section class="page-header">
  <div class="container page-header__inner">
    <div class="page-header__text">
      <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="index.php" class="breadcrumb__link"><i class="fa-solid fa-house"></i> Home</a>
        <span class="breadcrumb__sep"><i class="fa-solid fa-chevron-right"></i></span>
        <span class="breadcrumb__current">Request Quote</span>
      </nav>
      <h1 class="page-header__title">Request a Quote</h1>
      <p class="page-header__sub">
        Fill in your details and specify the equipment you need.
        Our team will respond within <strong>24 hours</strong>.
      </p>
    </div>
    <div class="page-header__badges">
      <div class="trust-badge"><i class="fa-solid fa-shield-halved"></i><span>ISO Certified Products</span></div>
      <div class="trust-badge"><i class="fa-solid fa-clock"></i><span>24-hr Response</span></div>
      <div class="trust-badge"><i class="fa-solid fa-handshake"></i><span>No Obligation</span></div>
    </div>
  </div>
</section>

<div class="stepper-bar">
  <div class="container stepper-bar__inner">
    <div class="step step--active" data-step="1">
      <div class="step__circle"><i class="fa-solid fa-user"></i></div>
      <span class="step__label">Your Details</span>
    </div>
    <div class="step__connector" id="connector-1-2"></div>
    <div class="step" data-step="2">
      <div class="step__circle"><i class="fa-solid fa-box-open"></i></div>
      <span class="step__label">Select Items</span>
    </div>
    <div class="step__connector" id="connector-2-3"></div>
    <div class="step" data-step="3">
      <div class="step__circle"><i class="fa-solid fa-clipboard-check"></i></div>
      <span class="step__label">Review &amp; Submit</span>
    </div>
  </div>
</div>

<main class="quote-main container">
  <div class="quote-form-col">

    <!-- SUCCESS PANEL -->
    <div class="quote-success" id="quote-success" hidden>
      <div class="quote-success__icon"><i class="fa-solid fa-circle-check"></i></div>
      <h2 class="quote-success__title">Quote Request Submitted!</h2>
      <p class="quote-success__text">
        Our team will send a detailed quote to
        <strong id="success-email"></strong> within <strong>24 business hours</strong>.
      </p>
      <div class="quote-success__ref">Reference: <strong id="success-ref"></strong></div>
      <div id="success-attachments" style="display:none;margin-top:10px;font-size:.85rem;color:#475569">
        <i class="fa-solid fa-paperclip"></i>
        <span id="success-attach-text"></span>
      </div>
      <div class="quote-success__actions">
        <a href="products.php" class="btn btn--primary btn--lg">
          <i class="fa-solid fa-box"></i> Browse Products
        </a>
        <button type="button" class="btn btn--ghost btn--lg" onclick="resetQuoteForm()">
          <i class="fa-solid fa-plus"></i> New Quote
        </button>
      </div>
    </div>

    <!--
      FIX 2: enctype="multipart/form-data" added.
      Without this, file inputs are silently ignored by the browser.
    -->
    <form id="quote-form" novalidate autocomplete="off"
          enctype="multipart/form-data" method="post">

      <input type="hidden" id="products-json" name="products_json" value="[]" />

      <!-- ══════════ STEP 1 — Contact Details ══════════ -->
      <fieldset class="form-step form-step--active" id="step-1" data-step="1">
        <legend class="visually-hidden">Step 1 of 3: Your Contact Details</legend>

        <div class="form-step__header">
          <div class="form-step__num">Step 1 of 3</div>
          <h2 class="form-step__title">Your Contact Details</h2>
          <p class="form-step__hint">We'll use these details to send your quote and follow up.</p>
        </div>

        <div class="form-grid form-grid--2">
          <div class="form-group">
            <label class="form-label" for="first_name">First Name <span class="form-required">*</span></label>
            <input type="text" id="first_name" name="first_name" class="form-input"
                   placeholder="Jane" value="<?= htmlspecialchars($prefill['first_name']) ?>"
                   maxlength="60" autocomplete="given-name" />
            <span class="form-error" id="err-first_name"></span>
          </div>
          <div class="form-group">
            <label class="form-label" for="last_name">Last Name <span class="form-required">*</span></label>
            <input type="text" id="last_name" name="last_name" class="form-input"
                   placeholder="Wanjiku" value="<?= htmlspecialchars($prefill['last_name']) ?>"
                   maxlength="60" autocomplete="family-name" />
            <span class="form-error" id="err-last_name"></span>
          </div>
          <div class="form-group">
            <label class="form-label" for="email">Email Address <span class="form-required">*</span></label>
            <div class="input-icon-wrap">
              <i class="fa-regular fa-envelope input-icon"></i>
              <input type="email" id="email" name="email" class="form-input form-input--icon"
                     placeholder="jane@hospital.co.ke"
                     value="<?= htmlspecialchars($prefill['email']) ?>"
                     maxlength="180" autocomplete="email" />
            </div>
            <span class="form-error" id="err-email"></span>
          </div>
          <div class="form-group">
            <label class="form-label" for="phone">Phone Number <span class="form-required">*</span></label>
            <div class="input-icon-wrap">
              <i class="fa-solid fa-phone input-icon"></i>
              <input type="tel" id="phone" name="phone" class="form-input form-input--icon"
                     placeholder="+254 700 000 000" maxlength="30" autocomplete="tel" />
            </div>
            <span class="form-error" id="err-phone"></span>
          </div>
          <div class="form-group form-group--full">
            <label class="form-label" for="organisation">Organisation / Hospital <span class="form-required">*</span></label>
            <div class="input-icon-wrap">
              <i class="fa-solid fa-hospital input-icon"></i>
              <input type="text" id="organisation" name="organisation" class="form-input form-input--icon"
                     placeholder="Nairobi General Hospital" maxlength="200" autocomplete="organization" />
            </div>
            <span class="form-error" id="err-organisation"></span>
          </div>
          <div class="form-group">
            <label class="form-label" for="org_type">Organisation Type <span class="form-required">*</span></label>
            <select id="org_type" name="org_type" class="form-select">
              <option value="">— Select type —</option>
              <option value="public_hospital">Public Hospital</option>
              <option value="private_hospital">Private Hospital</option>
              <option value="clinic">Clinic</option>
              <option value="laboratory">Laboratory</option>
              <option value="ngo">NGO / Aid Organisation</option>
              <option value="government">Government / Ministry</option>
              <option value="distributor">Distributor / Reseller</option>
              <option value="other">Other</option>
            </select>
            <span class="form-error" id="err-org_type"></span>
          </div>
          <div class="form-group">
            <label class="form-label" for="country">Country <span class="form-required">*</span></label>
            <select id="country" name="country" class="form-select">
              <option value="">— Select country —</option>
              <option value="Kenya" selected>Kenya</option>
              <option value="Uganda">Uganda</option>
              <option value="Tanzania">Tanzania</option>
              <option value="Rwanda">Rwanda</option>
              <option value="Ethiopia">Ethiopia</option>
              <option value="Nigeria">Nigeria</option>
              <option value="Ghana">Ghana</option>
              <option value="South Africa">South Africa</option>
              <option value="Other">Other</option>
            </select>
            <span class="form-error" id="err-country"></span>
          </div>
        </div>

        <div class="form-step__footer">
          <span></span>
          <button type="button" class="btn btn--primary btn--lg" id="step1-next">
            Next: Select Items <i class="fa-solid fa-arrow-right"></i>
          </button>
        </div>
      </fieldset>

      <!-- ══════════ STEP 2 — Items + File Upload ══════════ -->
      <fieldset class="form-step" id="step-2" data-step="2">
        <legend class="visually-hidden">Step 2 of 3: Select Items</legend>

        <div class="form-step__header">
          <div class="form-step__num">Step 2 of 3</div>
          <h2 class="form-step__title">Select Items for Your Quote</h2>
          <p class="form-step__hint">Search our catalogue, add items manually, or upload your requirements document.</p>
        </div>

        <!-- Search -->
        <div class="item-search-bar">
          <div class="input-icon-wrap" style="flex:1;position:relative">
            <i class="fa-solid fa-magnifying-glass input-icon"></i>
            <input type="text" id="product-search"
                   class="form-input form-input--icon"
                   placeholder="Search products (e.g. ECG Machine, Ventilator)…"
                   autocomplete="off" />
            <div class="item-search-dropdown" id="product-dropdown"></div>
          </div>
        </div>

        <!-- Manual item -->
        <div style="margin:16px 0;padding:16px;background:#f8fafc;border-radius:12px;border:1px dashed #cbd5e1">
          <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px">
            <i class="fa-solid fa-pen-to-square" style="color:#1a5cc8"></i>
            <strong style="font-size:.875rem;color:#0f172a">Or add an item manually:</strong>
          </div>
          <div class="form-grid form-grid--2" style="margin-bottom:10px">
            <div class="form-group">
              <label class="form-label" for="manual-item-name">Item Name</label>
              <input type="text" id="manual-item-name" class="form-input"
                     placeholder="e.g., Surgical Gloves, Thermometer…" />
            </div>
            <div class="form-group">
              <label class="form-label" for="manual-item-qty">Quantity</label>
              <input type="number" id="manual-item-qty" class="form-input" value="1" min="1" max="9999" />
            </div>
            <div class="form-group">
              <label class="form-label" for="manual-item-spec">Specifications</label>
              <input type="text" id="manual-item-spec" class="form-input" placeholder="Size, brand, model…" />
            </div>
            <div class="form-group">
              <label class="form-label" for="manual-item-unit">Unit</label>
              <select id="manual-item-unit" class="form-select">
                <option value="piece">Piece(s)</option>
                <option value="set">Set(s)</option>
                <option value="box">Box(es)</option>
                <option value="pack">Pack(s)</option>
                <option value="pair">Pair(s)</option>
                <option value="carton">Carton(s)</option>
              </select>
            </div>
          </div>
          <button type="button" class="btn btn--secondary btn--sm" id="add-manual-item-btn" style="width:100%">
            <i class="fa-solid fa-plus-circle"></i> Add Item Manually
          </button>
        </div>

        <p class="item-search-hint">
          <i class="fa-solid fa-circle-info"></i>
          Can't find what you need?
          <button type="button" class="link-btn" id="add-custom-btn">Add a detailed custom item</button>
        </p>

        <!-- Items list -->
        <div class="quote-items" id="quote-items">
          <div class="quote-items__empty" id="items-empty">
            <i class="fa-solid fa-box-open"></i>
            <span>No items added yet. Use the search bar or manual input above.</span>
          </div>
        </div>

        <div class="items-summary" id="items-summary" hidden>
          <span class="items-summary__count"><strong id="items-count">0</strong> item(s)</span>
          <span class="items-summary__total">Est. Total: <strong id="items-total">KSh 0</strong></span>
        </div>

        <!-- ═══ FILE UPLOAD ZONE ═══════════════════════════════
             Supports: PDF, DOCX, DOC, XLSX, XLS
             Max: 10 MB per file, 5 files total.
             The JS manages a DataTransfer list so multiple file
             selections merge (not replace) and individual files
             can be removed before submission.
             submit_quote.php receives $_FILES['attachments'].
        ══════════════════════════════════════════════════════ -->
        <div style="margin-top:24px">
          <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
            <i class="fa-solid fa-paperclip" style="color:#1a5cc8;font-size:1rem"></i>
            <strong style="font-size:.9rem;color:#0f172a">Attach requirements document</strong>
            <span style="font-size:.78rem;color:#94a3b8;font-weight:400">(optional)</span>
          </div>
          <p style="font-size:.82rem;color:#64748b;margin-bottom:12px;line-height:1.5">
            Upload a PDF, Word doc, or spreadsheet with your equipment list, tender specs, or LPO draft.
            <br>Accepted: <strong>PDF · DOCX · DOC · XLSX · XLS</strong> &nbsp;|&nbsp; Max 10 MB each &nbsp;|&nbsp; Up to 5 files
          </p>

          <!-- Drop zone -->
          <label class="file-drop-zone" id="file-drop-zone"
                 for="file-input"
                 style="display:block;position:relative;border:2px dashed #cbd5e1;border-radius:12px;
                        padding:28px 20px;text-align:center;cursor:pointer;
                        background:#f8fafc;transition:border-color .15s,background .15s"
                 ondragover="event.preventDefault();this.style.borderColor='#1a5cc8';this.style.background='#eff6ff'"
                 ondragleave="this.style.borderColor='#cbd5e1';this.style.background='#f8fafc'"
                 ondrop="event.preventDefault();this.style.borderColor='#cbd5e1';this.style.background='#f8fafc';handleDrop(event)">
            <i class="fa-solid fa-cloud-arrow-up"
               style="font-size:2rem;color:#1a5cc8;display:block;margin-bottom:10px"></i>
            <p style="font-size:.9rem;font-weight:600;color:#334155;margin:0 0 4px">
              Drag &amp; drop files here
            </p>
            <p style="font-size:.82rem;color:#64748b;margin:0">
              or <span style="color:#1a5cc8;font-weight:600;text-decoration:underline">click to browse</span>
            </p>
            <!--
              name="attachments[]" — PHP receives this as $_FILES['attachments']
              The actual FileList is managed by JS (merging multiple selections).
              id="file-input" links this input to the <label> drop zone.
            -->
            <input type="file" id="file-input" name="attachments[]"
                   multiple
                   accept=".pdf,.doc,.docx,.xls,.xlsx,
                           application/pdf,
                           application/msword,
                           application/vnd.openxmlformats-officedocument.wordprocessingml.document,
                           application/vnd.ms-excel,
                           application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                   style="position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer"
                   aria-label="Upload requirements document" />
          </label>

          <!-- Attached files list — rendered by JS -->
          <ul id="attached-files"
              style="margin-top:12px;list-style:none;padding:0;display:flex;flex-direction:column;gap:6px">
          </ul>
          <!-- Error shown by JS if file is invalid type/size -->
          <span class="form-error" id="err-attachments" style="display:block;margin-top:4px"></span>
        </div>

        <!-- Delivery options -->
        <div class="form-grid form-grid--2" style="margin-top:24px">
          <div class="form-group">
            <label class="form-label" for="urgency">
              <i class="fa-regular fa-clock"></i> Delivery Urgency
            </label>
            <select id="urgency" name="urgency" class="form-select">
              <option value="standard">Standard (2–4 weeks)</option>
              <option value="urgent">Urgent (3–7 days)</option>
              <option value="emerid" id="review-contact"></div>
        </div>

        <!-- Items review -->
        <div class="review-section">
          <div class="review-section__head">
            <h3 class="review-section__title"><i class="fa-solid fa-box-open"></i> Items Requested</h3>
            <button type="button" class="link-btn" onclick="goToStep(2)">Edit</button>
          </div>
          <div class="review-items-table-wrap">
            <table class="review-items-table">
              <thead>
                <tr>
                  <th>Product / Description</th>
                  <th class="ta-center">Qty</th>
                  <th class="ta-right">Unit Price</th>
                  <th class="ta-right">Subtotal</th>
                </tr>
              </thead>
              <tbody id="review-items-body"></tbody>
              <tfoot>
                <tr>
                  <td colspan="3" class="ta-right review-total-label">Estimated Total</td>
                  <td class="ta-right review-total-value" id="review-total"></td>
                </tr>
              </tfoot>
            </table>
          </div>
          <p class="review-disclaimer">
            <i class="fa-solid fa-circle-info"></i>
            Prices are indicative. Final pricing will be in the official quote.
          </p>
        </div>

        <!-- Attachments review -->
        <div class="review-section" id="review-attach-section" style="display:none">
          <div class="review-section__head">
            <h3 class="review-section__title"><i class="fa-solid fa-paperclip"></i> Attached Documents</h3>
            <button type="button" class="link-btn" onclick="goToStep(2)">Edit</button>
          </div>
          <ul id="review-attach-list"
              style="margin-top:8px;list-style:none;padding:0;display:flex;flex-wrap:wrap;gap:8px"></ul>
        </div>

        <!-- Notes -->
        <div class="form-group">
          <label class="form-label" for="notes">Additional Notes / Special Requirements</label>
          <textarea id="notes" name="notes" class="form-textarea" rows="4"
                    placeholder="Delivery address, installation requirements, budget constraints…"
                    maxlength="2000"></textarea>
          <span class="form-char-count"><span id="notes-chars">0</span> / 2000</span>
        </div>

        <!-- Source -->
        <div class="form-group">
          <label class="form-label" for="source">How did you hear about us?</label>
          <select id="source" name="source" class="form-select">
            <option value="">— Select —</option>
            <option value="google">Google Search</option>
            <option value="referral">Referral / Word of mouth</option>
            <option value="social">Social Media</option>
            <option value="conference">Conference / Exhibition</option>
            <option value="existing_client">Existing Client</option>
            <option value="other">Other</option>
          </select>
        </div>

        <!--
          FIX 1: err-accept_terms span is NOW INSIDE the step-3 fieldset.
          Before this fix the span was after </fieldset></form> — it was
          invisible whenever step-3 was hidden, causing silent submit failure.
        -->
        <div class="form-group form-check-group">
          <label class="form-check">
            <input type="checkbox" id="accept_terms" name="accept_terms" value="1" />
            <span class="form-check__box"></span>
            <span class="form-check__label">
              I agree to Fichima Medical's
              <a href="privacy.php" target="_blank" rel="noopener">Privacy Policy</a>
              and consent to being contacted regarding this quote request.
              <span class="form-required">*</span>
            </span>
          </label>
          <span class="form-error" id="err-accept_terms" style="display:block;margin-top:6px"></span>
        </div>

        <div class="form-step__footer">
          <button type="button" class="btn btn--ghost btn--lg" id="step3-back">
            <i class="fa-solid fa-arrow-left"></i> Back
          </button>
          <button type="submit" class="btn btn--primary btn--lg" id="submit-btn">
            <span class="btn-text">
              <i class="fa-solid fa-paper-plane"></i> Submit Quote Request
            </span>
            <span class="btn-spinner" style="display:none">
              <i class="fa-solid fa-spinner fa-spin"></i> Submitting…
            </span>
          </button>
        </div>

        <div class="submit-error" id="submit-error" hidden>
          <i class="fa-solid fa-circle-exclamation"></i>
          <span id="submit-error-msg">Something went wrong. Please try again.</span>
        </div>

      </fieldset>
    </form>

  </div><!-- /quote-form-col -->

  <aside class="quote-sidebar">
    <div class="sidebar-card">
      <h3 class="sidebar-card__title"><i class="fa-solid fa-circle-question"></i> Why Request a Quote?</h3>
      <ul class="sidebar-card__list">
        <li><i class="fa-solid fa-check"></i> Competitive bulk pricing</li>
        <li><i class="fa-solid fa-check"></i> Official LPO-compatible quotes</li>
        <li><i class="fa-solid fa-check"></i> Flexible payment terms</li>
        <li><i class="fa-solid fa-check"></i> Free delivery assessment</li>
        <li><i class="fa-solid fa-check"></i> Installation &amp; training options</li>
        <li><i class="fa-solid fa-check"></i> After-sales warranty packages</li>
      </ul>
    </div>
    <div class="sidebar-card">
      <h3 class="sidebar-card__title"><i class="fa-solid fa-route"></i> What Happens Next?</h3>
      <ol class="process-steps">
        <li class="process-step"><div class="process-step__dot"></div><div><strong>Submit your request</strong><span>Takes about 5 minutes</span></div></li>
        <li class="process-step"><div class="process-step__dot"></div><div><strong>Team review</strong><span>We verify availability &amp; pricing</span></div></li>
        <li class="process-step"><div class="process-step__dot"></div><div><strong>Quote within 24 hrs</strong><span>Detailed PDF via email</span></div></li>
        <li class="process-step"><div class="process-step__dot"></div><div><strong>Approval &amp; LPO</strong><span>We accept LPOs &amp; purchase orders</span></div></li>
        <li class="process-step"><div class="process-step__dot"></div><div><strong>Delivery &amp; installation</strong><span>Nationwide, tracked delivery</span></div></li>
      </ol>
    </div>
    <div class="sidebar-card sidebar-card--blue">
      <h3 class="sidebar-card__title sidebar-card__title--white"><i class="fa-solid fa-headset"></i> Need Help?</h3>
      <p class="sidebar-card__text sidebar-card__text--light">Our specialists are ready to assist.</p>
      <a href="tel:+254700000000" class="btn btn--white btn--sm sidebar-card__btn"><i class="fa-solid fa-phone"></i> +254 700 000 000</a>
      <a href="mailto:quotes@fichimamedical.com" class="btn btn--white-outline btn--sm sidebar-card__btn"><i class="fa-regular fa-envelope"></i> Email Us</a>
      <a href="https://wa.me/254700000000" target="_blank" rel="noopener" class="btn btn--whatsapp btn--sm sidebar-card__btn"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>
    </div>
    <div class="sidebar-card sidebar-card--grey">
      <h3 class="sidebar-card__title"><i class="fa-solid fa-award"></i> Our Certifications</h3>
      <div class="cert-badges">
        <div class="cert-badge"><i class="fa-solid fa-certificate"></i> ISO 13485</div>
        <div class="cert-badge"><i class="fa-solid fa-certificate"></i> CE Mark</div>
        <div class="cert-badge"><i class="fa-solid fa-certificate"></i> FDA Listed</div>
        <div class="cert-badge"><i class="fa-solid fa-certificate"></i> KEBS Approved</div>
      </div>
    </div>
  </aside>
</main>

<!-- CUSTOM ITEM MODAL -->
<div class="modal-overlay" id="custom-item-modal" aria-modal="true" role="dialog" hidden>
  <div class="modal">
    <div class="modal__header">
      <h2 class="modal__title"><i class="fa-solid fa-pen-to-square"></i> Add Custom Item</h2>
      <button type="button" class="modal__close" id="modal-close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="modal__body">
      <div class="form-group">
        <label class="form-label" for="custom-name">Item Description <span class="form-required">*</span></label>
        <input type="text" id="custom-name" class="form-input" placeholder="e.g. Oxygen concentrator 5L" maxlength="255" />
        <span class="form-error" id="err-custom-name"></span>
      </div>
      <div class="form-grid form-grid--2">
        <div class="form-group">
          <label class="form-label" for="custom-qty">Quantity <span class="form-required">*</span></label>
          <input type="number" id="custom-qty" class="form-input" value="1" min="1" max="9999" />
        </div>
        <div class="form-group">
          <label class="form-label" for="custom-unit">Unit</label>
          <select id="custom-unit" class="form-select">
            <option value="piece">Piece(s)</option>
            <option value="set">Set(s)</option>
            <option value="box">Box(es)</option>
            <option value="pack">Pack(s)</option>
            <option value="pair">Pair(s)</option>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label" for="custom-spec">Specifications / Brand (optional)</label>
        <textarea id="custom-spec" class="form-textarea" rows="3" placeholder="Brand, model, specs…"></textarea>
      </div>
    </div>
    <div class="modal__footer">
      <button type="button" class="btn btn--ghost" id="modal-cancel">Cancel</button>
      <button type="button" class="btn btn--primary" id="modal-add-btn"><i class="fa-solid fa-plus"></i> Add to Quote</button>
    </div>
  </div>
</div>

<div class="toast-container" id="toast-container" aria-live="polite"></div>
<button type="button" class="scroll-top" id="scroll-top" aria-label="Scroll to top">
  <i class="fa-solid fa-arrow-up"></i>
</button>

<script id="products-data" type="application/json">
<?= json_encode(
    array_map(fn($p) => [
        'id'            => (int)$p['id'],
        'name'          => $p['name'],
        'price'         => (float)$p['price'],
        'category_name' => $p['category_name'] ?? '',
    ], $allProducts),
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?>
</script>

<script src="main.js"></script>
<script src="quote.js"></script>
</body>
</html>rgency">Emergency (24–48 hrs)</option>
              <option value="flexible">Flexible / TBD</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="delivery_date">
              <i class="fa-regular fa-calendar"></i> Required By (optional)
            </label>
            <input type="date" id="delivery_date" name="delivery_date" class="form-input"
                   min="<?= date('Y-m-d', strtotime('+1 day')) ?>" />
          </div>
        </div>

        <div class="form-step__footer">
          <button type="button" class="btn btn--ghost btn--lg" id="step2-back">
            <i class="fa-solid fa-arrow-left"></i> Back
          </button>
          <button type="button" class="btn btn--primary btn--lg" id="step2-next">
            Review Quote <i class="fa-solid fa-arrow-right"></i>
          </button>
        </div>
      </fieldset>

      <!-- ══════════ STEP 3 — Review & Submit ══════════ -->
      <fieldset class="form-step" id="step-3" data-step="3">
        <legend class="visually-hidden">Step 3 of 3: Review and Submit</legend>

        <div class="form-step__header">
          <div class="form-step__num">Step 3 of 3</div>
          <h2 class="form-step__title">Review &amp; Submit</h2>
          <p class="form-step__hint">Double-check everything before submitting.</p>
        </div>

        <!-- Contact review -->
        <div class="review-section">
          <div class="review-section__head">
            <h3 class="review-section__title"><i class="fa-solid fa-user"></i> Contact Details</h3>
            <button type="button" class="link-btn" onclick="goToStep(1)">Edit</button>
          </div>
          <div class="review-g