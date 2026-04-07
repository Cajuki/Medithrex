

'use strict';

/* ─── DOM REFERENCES ──────────────────────────────────────── */
const navbar        = document.getElementById('navbar');
const hamburger     = document.getElementById('hamburger');
const navMenu       = document.getElementById('nav-menu');
const cartCountEl   = document.getElementById('cart-count');
const scrollTopBtn  = document.getElementById('scroll-top');
const toastContainer = document.getElementById('toast-container');

/* ─── NAVBAR SCROLL EFFECT ────────────────────────────────── */
window.addEventListener('scroll', () => {
  navbar?.classList.toggle('scrolled', window.scrollY > 10);
  scrollTopBtn?.classList.toggle('visible', window.scrollY > 400);
}, { passive: true });

/* ─── HAMBURGER MENU ──────────────────────────────────────── */
hamburger?.addEventListener('click', () => {
  navMenu?.classList.toggle('open');
  const isOpen = navMenu?.classList.contains('open');
  hamburger.setAttribute('aria-expanded', isOpen);

  // Animate hamburger spans
  const spans = hamburger.querySelectorAll('span');
  if (isOpen) {
    spans[0].style.transform = 'rotate(45deg) translate(5px, 5px)';
    spans[1].style.opacity   = '0';
    spans[2].style.transform = 'rotate(-45deg) translate(5px, -5px)';
  } else {
    spans.forEach(s => { s.style.transform = ''; s.style.opacity = ''; });
  }
});

// Close menu on link click
navMenu?.querySelectorAll('.navbar__link').forEach(link => {
  link.addEventListener('click', () => {
    navMenu.classList.remove('open');
    hamburger.querySelectorAll('span').forEach(s => { s.style.transform = ''; s.style.opacity = ''; });
  });
});

/* ─── SCROLL TO TOP ───────────────────────────────────────── */
scrollTopBtn?.addEventListener('click', () => {
  window.scrollTo({ top: 0, behavior: 'smooth' });
});

/* ─── TOAST NOTIFICATION ──────────────────────────────────── */
/**
 * Show a toast notification.
 * @param {string} message
 * @param {'success'|'error'|'info'} type
 * @param {number} duration milliseconds
 */
function showToast(message, type = 'info', duration = 3500) {
  const icons = { success: 'fa-circle-check', error: 'fa-circle-xmark', info: 'fa-circle-info' };
  const toast = document.createElement('div');
  toast.className = `toast toast--${type}`;
  toast.innerHTML = `
    <i class="fa-solid ${icons[type] || icons.info} toast__icon"></i>
    <span>${message}</span>
  `;
  toastContainer.appendChild(toast);

  setTimeout(() => {
    toast.classList.add('toast--out');
    toast.addEventListener('animationend', () => toast.remove());
  }, duration);
}

/* ─── ADD TO CART ─────────────────────────────────────────── */
/**
 * Sends AJAX request to add_to_cart.php.
 * Expects JSON: { success: bool, cart_count: int, message: string }
 */
async function addToCart(productId, productName, btn) {
  if (!productId) return;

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

    if (!res.ok) throw new Error(`HTTP error ${res.status}`);

    const data = await res.json();

    if (data.success) {
      // Update cart count
      if (cartCountEl && typeof data.cart_count !== 'undefined') {
        cartCountEl.textContent = data.cart_count;
        // Animate badge
        cartCountEl.classList.add('cart-bump');
        setTimeout(() => cartCountEl.classList.remove('cart-bump'), 400);
      }
      showToast(data.message || `"${productName}" added to cart`, 'success');
      btn.innerHTML = '<i class="fa-solid fa-check"></i> Added';
      setTimeout(() => {
        btn.innerHTML = originalHTML;
        btn.disabled = false;
      }, 2000);
    } else {
      throw new Error(data.message || 'Could not add item to cart.');
    }
  } catch (err) {
    console.error('[AddToCart]', err);
    showToast(err.message || 'Failed to add item. Please try again.', 'error');
    btn.innerHTML = originalHTML;
    btn.disabled = false;
  }
}

// Delegate click events on all add-to-cart buttons
document.addEventListener('click', e => {
  const btn = e.target.closest('.add-to-cart-btn');
  if (!btn) return;
  e.preventDefault();
  const { productId, productName } = btn.dataset;
  addToCart(productId, productName, btn);
});

/* ─── NEWSLETTER SUBSCRIPTION ─────────────────────────────── */
const newsletterForm    = document.getElementById('newsletter-form');
const newsletterBtn     = document.getElementById('newsletter-btn');
const newsletterEmail   = document.getElementById('newsletter-email');
const newsletterFeedback = document.getElementById('newsletter-feedback');

function setNewsletterFeedback(message, type) {
  if (!newsletterFeedback) return;
  newsletterFeedback.textContent = message;
  newsletterFeedback.className = `newsletter__feedback ${type}`;
}

newsletterForm?.addEventListener('submit', async e => {
  e.preventDefault();

  const email = newsletterEmail?.value.trim();
  if (!email) {
    setNewsletterFeedback('Please enter a valid email address.', 'error');
    newsletterEmail?.focus();
    return;
  }

  // Basic email format check
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  if (!emailRegex.test(email)) {
    setNewsletterFeedback('Please enter a valid email address.', 'error');
    return;
  }

  // Show loading state
  const btnText    = newsletterBtn.querySelector('.btn-text');
  const btnSpinner = newsletterBtn.querySelector('.btn-spinner');
  newsletterBtn.disabled = true;
  if (btnText)    btnText.style.display = 'none';
  if (btnSpinner) btnSpinner.style.display = 'inline';
  setNewsletterFeedback('', '');

  try {
    const formData = new FormData();
    formData.append('email', email);

    const res = await fetch('ajax/subscribe.php', {
      method: 'POST',
      body: formData,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    });

    if (!res.ok) throw new Error(`HTTP error ${res.status}`);

    const data = await res.json();

    if (data.success) {
      setNewsletterFeedback(data.message || 'You\'ve been subscribed successfully!', 'success');
      newsletterEmail.value = '';
      showToast('Subscribed! Thank you for joining.', 'success');
    } else {
      throw new Error(data.message || 'Subscription failed. Please try again.');
    }
  } catch (err) {
    console.error('[Newsletter]', err);
    setNewsletterFeedback(err.message || 'Something went wrong. Please try again.', 'error');
  } finally {
    newsletterBtn.disabled = false;
    if (btnText)    btnText.style.display = '';
    if (btnSpinner) btnSpinner.style.display = 'none';
  }
});

/* ─── FLASH MESSAGE AUTO-DISMISS ─────────────────────────── */
const flashMsg = document.getElementById('flash-message');
if (flashMsg) {
  setTimeout(() => {
    flashMsg.style.opacity = '0';
    flashMsg.style.transition = 'opacity 0.4s ease';
    setTimeout(() => flashMsg.remove(), 400);
  }, 5000);
}

/* ─── INTERSECTION OBSERVER (FADE IN ON SCROLL) ──────────── */
const animateElements = document.querySelectorAll(
  '.category-card, .product-card, .why-card, .testimonial-card'
);

if ('IntersectionObserver' in window && animateElements.length) {
  // Set initial state
  animateElements.forEach((el, i) => {
    el.style.opacity = '0';
    el.style.transform = 'translateY(16px)';
    el.style.transition = `opacity 0.4s ease ${(i % 4) * 60}ms, transform 0.4s ease ${(i % 4) * 60}ms`;
  });

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.style.opacity = '1';
        entry.target.style.transform = 'translateY(0)';
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.08 });

  animateElements.forEach(el => observer.observe(el));
}

/* ─── SMOOTH ANCHOR SCROLL ────────────────────────────────── */
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
  anchor.addEventListener('click', e => {
    const target = document.querySelector(anchor.getAttribute('href'));
    if (!target) return;
    e.preventDefault();
    const offsetTop = target.getBoundingClientRect().top + window.scrollY - (parseInt(getComputedStyle(document.documentElement).getPropertyValue('--navbar-height')) || 68) - 8;
    window.scrollTo({ top: offsetTop, behavior: 'smooth' });
  });
});
