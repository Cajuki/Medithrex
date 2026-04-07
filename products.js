/**
 * Fichima Medical — products.js
 * Handles: sidebar toggle, sort, view toggle, price presets,
 *          add-to-cart (delegates to main.js showToast / cart logic),
 *          search debounce, loading overlay.
 */

'use strict';

/* ─── ELEMENT REFS ───────────────────────────────────────── */
const sidebar        = document.getElementById('filters-sidebar');
const backdrop       = document.getElementById('filters-backdrop');
const openFiltersBtn = document.getElementById('open-filters');
const closeFiltersBtn = document.getElementById('close-filters');
const sortSelect     = document.getElementById('sort-select');
const hiddenSort     = document.getElementById('hidden-sort');
const viewGridBtn    = document.getElementById('view-grid');
const viewListBtn    = document.getElementById('view-list');
const productsGrid   = document.getElementById('products-grid');
const loadingOverlay = document.getElementById('loading-overlay');
const searchInput    = document.getElementById('search-input');
const filterForm     = document.getElementById('filter-form');
const priceMinInput  = document.getElementById('price-min');
const priceMaxInput  = document.getElementById('price-max');
const pricePresets   = document.querySelectorAll('.price-preset');

/* ─── MOBILE SIDEBAR TOGGLE ──────────────────────────────── */
function openSidebar() {
  sidebar?.classList.add('open');
  backdrop?.classList.add('active');
  document.body.style.overflow = 'hidden';
}

function closeSidebar() {
  sidebar?.classList.remove('open');
  backdrop?.classList.remove('active');
  document.body.style.overflow = '';
}

openFiltersBtn?.addEventListener('click', openSidebar);
closeFiltersBtn?.addEventListener('click', closeSidebar);
backdrop?.addEventListener('click', closeSidebar);

// Close on Escape
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && sidebar?.classList.contains('open')) closeSidebar();
});

/* ─── SORT SELECT ────────────────────────────────────────── */
/**
 * Update the hidden sort input and submit the form when sort changes.
 * This preserves all other active filter params.
 */
function applySort(value) {
  if (!hiddenSort || !filterForm) return;
  hiddenSort.value = value;
  showLoading();
  filterForm.submit();
}

// Expose globally (called by onchange in HTML)
window.applySort = applySort;

/* ─── VIEW TOGGLE (grid / list) ─────────────────────────── */
const VIEW_KEY = 'fm_products_view';

function setView(mode) {
  if (!productsGrid) return;
  if (mode === 'list') {
    productsGrid.classList.add('products-grid--list');
    viewGridBtn?.classList.remove('view-btn--active');
    viewListBtn?.classList.add('view-btn--active');
  } else {
    productsGrid.classList.remove('products-grid--list');
    viewGridBtn?.classList.add('view-btn--active');
    viewListBtn?.classList.remove('view-btn--active');
  }
  try { localStorage.setItem(VIEW_KEY, mode); } catch (_) {}
}

viewGridBtn?.addEventListener('click', () => setView('grid'));
viewListBtn?.addEventListener('click', () => setView('list'));

// Restore preferred view on load
try {
  const savedView = localStorage.getItem(VIEW_KEY);
  if (savedView === 'list') setView('list');
} catch (_) {}

/* ─── PRICE PRESETS ──────────────────────────────────────── */
pricePresets.forEach(btn => {
  btn.addEventListener('click', () => {
    const min = btn.dataset.min ?? '';
    const max = btn.dataset.max ?? '';
    if (priceMinInput) priceMinInput.value = min;
    if (priceMaxInput) priceMaxInput.value = max;

    // Highlight active preset
    pricePresets.forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
  });
});

// Highlight matching preset on page load
function highlightActivePreset() {
  const curMin = priceMinInput?.value ?? '';
  const curMax = priceMaxInput?.value ?? '';
  pricePresets.forEach(btn => {
    if (btn.dataset.min === curMin && btn.dataset.max === curMax) {
      btn.classList.add('active');
    }
  });
}
highlightActivePreset();

/* ─── SEARCH DEBOUNCE ────────────────────────────────────── */
let searchTimer = null;
const SEARCH_DELAY = 600; // ms

searchInput?.addEventListener('input', () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    if (searchInput.value.trim().length === 0 || searchInput.value.trim().length >= 2) {
      showLoading();
      filterForm?.submit();
    }
  }, SEARCH_DELAY);
});

/* ─── LOADING OVERLAY ────────────────────────────────────── */
function showLoading() {
  if (!loadingOverlay) return;
  loadingOverlay.classList.add('active');
  loadingOverlay.removeAttribute('aria-hidden');
}
function hideLoading() {
  if (!loadingOverlay) return;
  loadingOverlay.classList.remove('active');
  loadingOverlay.setAttribute('aria-hidden', 'true');
}

// Show loading when filter form submits
filterForm?.addEventListener('submit', () => {
  showLoading();
});

// Hide if page finished loading (e.g., back navigation)
window.addEventListener('pageshow', hideLoading);

/* ─── ADD TO CART ────────────────────────────────────────── */
/**
 * Sends product to ajax/add_to_cart.php
 * Reuses showToast from main.js (loaded first)
 */
async function addToCart(productId, productName, btn) {
  if (!productId || btn.disabled) return;

  const originalHTML = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

  try {
    const formData = new FormData();
    formData.append('product_id', productId);
    formData.append('quantity', 1);

    const res = await fetch('ajax/add_to_cart.php', {
      method: 'POST',
      body: formData,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    });

    if (!res.ok) throw new Error(`Server error: ${res.status}`);

    const data = await res.json();

    if (data.success) {
      // Update cart badge
      const cartBadge = document.getElementById('cart-count');
      if (cartBadge && data.cart_count !== undefined) {
        cartBadge.textContent = data.cart_count;
        // Bump animation
        cartBadge.style.transform = 'scale(1.4)';
        setTimeout(() => { cartBadge.style.transform = ''; }, 250);
      }

      // Success feedback
      if (typeof showToast === 'function') {
        showToast(`"${productName}" added to cart`, 'success');
      }

      btn.innerHTML = '<i class="fa-solid fa-check"></i> <span class="btn-label">Added</span>';
      btn.style.background = 'var(--green-500)';
      btn.style.borderColor = 'var(--green-500)';

      setTimeout(() => {
        btn.innerHTML = originalHTML;
        btn.style.background = '';
        btn.style.borderColor = '';
        btn.disabled = false;
      }, 2200);

    } else {
      throw new Error(data.message || 'Could not add to cart.');
    }

  } catch (err) {
    console.error('[AddToCart]', err);
    if (typeof showToast === 'function') {
      showToast(err.message || 'Failed. Please try again.', 'error');
    }
    btn.innerHTML = originalHTML;
    btn.disabled = false;
  }
}

/* Delegate all add-to-cart button clicks on this page */
document.addEventListener('click', e => {
  const btn = e.target.closest('.add-to-cart-btn');
  if (!btn) return;
  e.preventDefault();
  addToCart(btn.dataset.productId, btn.dataset.productName, btn);
});

/* ─── STICKY SIDEBAR ADJUSTMENT ─────────────────────────── */
/**
 * Recalculate sidebar max-height so it never overflows the viewport.
 */
function adjustSidebarHeight() {
  if (!sidebar || window.innerWidth <= 900) return;
  const navbarH  = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--navbar-height')) || 68;
  const padding  = 16; // space-4
  const maxH     = window.innerHeight - navbarH - padding * 2;
  sidebar.style.maxHeight = maxH + 'px';
  sidebar.style.overflowY = 'auto';
}
adjustSidebarHeight();
window.addEventListener('resize', adjustSidebarHeight, { passive: true });

/* ─── PRODUCT CARD ANIMATION (stagger on load) ───────────── */
(function animateCards() {
  const cards = document.querySelectorAll('.product-card');
  if (!cards.length) return;

  cards.forEach((card, i) => {
    card.style.opacity  = '0';
    card.style.transform = 'translateY(14px)';
    card.style.transition = `opacity 0.35s ease ${i * 40}ms, transform 0.35s ease ${i * 40}ms`;
  });

  // Use rAF so styles are applied before the animation starts
  requestAnimationFrame(() => {
    requestAnimationFrame(() => {
      cards.forEach(card => {
        card.style.opacity  = '1';
        card.style.transform = 'translateY(0)';
      });
    });
  });
})();

/* ─── KEYBOARD: submit on Enter in price inputs ──────────── */
[priceMinInput, priceMaxInput].forEach(input => {
  input?.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      e.preventDefault();
      showLoading();
      filterForm?.submit();
    }
  });
});

/* ─── URL STATE: sync sort select with URL on load ──────── */
(function syncSortFromUrl() {
  const urlParams = new URLSearchParams(window.location.search);
  const sort = urlParams.get('sort') || 'latest';
  if (sortSelect) sortSelect.value = sort;
  if (hiddenSort) hiddenSort.value = sort;
})();
