/**
 * Fichima Medical — admin/assets/js/admin.js
 *
 * ROOT CAUSE FIX — WHY SCROLL NEVER WORKED
 * ─────────────────────────────────────────────────────────────
 * The CSS had:  .admin-body { overflow: hidden; }
 * That made window.scrollY stay at 0 forever. Every scroll
 * listener on `window` was dead.
 *
 * THE TWO-PART FIX:
 *   CSS:  .admin-body  → overflow-x:hidden only
 *         .admin-main  → height:100vh + overflow-y:auto
 *                        (becomes the REAL scroll container)
 *
 *   JS:   ALL scroll listeners target  #admin-main  (this file)
 *         using element.scrollTop instead of window.scrollY
 * ─────────────────────────────────────────────────────────────
 */

'use strict';

document.addEventListener('DOMContentLoaded', () => {

  /* ══════════════════════════════════════════════════════════
     SCROLL CONTAINER
     #admin-main has overflow-y:auto and height:100vh in the CSS.
     It is the element that actually scrolls — not window.
  ══════════════════════════════════════════════════════════ */
  const SCROLL_EL      = document.getElementById('admin-main') || document.documentElement;
  const getScrollTop   = () => SCROLL_EL.scrollTop;
  const getScrollMax   = () => SCROLL_EL.scrollHeight - SCROLL_EL.clientHeight;
  const getDistFromBtm = () => getScrollMax() - getScrollTop();
  const scrollToY      = (y) => SCROLL_EL.scrollTo({ top: y, behavior: 'smooth' });

  window.adminScrollToTop    = () => scrollToY(0);
  window.adminScrollToBottom = () => scrollToY(SCROLL_EL.scrollHeight);

  /* Run all modules */
  initSidebar();
  initTopbarScroll();
  initScrollToTop();
  initScrollToBottom();
  initScrollProgressBar();
  initFlashDismiss();
  initConfirmModal();
  initDeleteRows();
  initStatusSelects();
  initImagePreviews();
  initTableSearch();
  initSelectAll();
  initBulkToolbar();
  initPasswordToggles();
  initFormDraft();
  initTableSort();
  initAnimateOnScroll();
  initTopbarDropdown();
  initCategoryModal();
  initKeyboardShortcuts();
  injectScrollCSS();

  console.log('[admin.js] ✓ scroll-el:', SCROLL_EL.id || 'documentElement');

  /* ════════════════════════════════════════════════════════
     UTILITIES
  ════════════════════════════════════════════════════════ */
  function debounce(fn, ms = 200) {
    let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
  }
  function raf(fn) {
    let id = null;
    return (...a) => { if (id) return; id = requestAnimationFrame(() => { fn(...a); id = null; }); };
  }
  function esc(str) {
    return typeof str !== 'string' ? '' :
      str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
         .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }
  function isTyping() {
    const t = document.activeElement?.tagName?.toLowerCase();
    return ['input','textarea','select'].includes(t) || document.activeElement?.isContentEditable;
  }
  function setVisible(el, v) {
    el.style.opacity = v ? '1' : '0';
    el.style.pointerEvents = v ? 'auto' : 'none';
  }

  /* ════════════════════════════════════════════════════════
     01  SIDEBAR
  ════════════════════════════════════════════════════════ */
  function initSidebar() {
    const sidebar = document.getElementById('admin-sidebar');
    const toggle  = document.getElementById('sidebar-toggle');
    const main    = document.getElementById('admin-main');
    if (!sidebar || !toggle) return;

    const KEY = 'fm_admin_sidebar_collapsed';
    if (localStorage.getItem(KEY) === '1' && window.innerWidth > 768) {
      sidebar.classList.add('collapsed');
      main?.classList.add('sidebar-collapsed');
    }

    function addBackdrop() {
      removeBackdrop();
      const bd = document.createElement('div');
      bd.id = 'sidebar-backdrop';
      bd.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:199;backdrop-filter:blur(2px);animation:fadeIn .2s ease';
      bd.addEventListener('click', closeMobile);
      document.body.appendChild(bd);
    }
    function removeBackdrop() { document.getElementById('sidebar-backdrop')?.remove(); }

    function closeMobile() {
      sidebar.classList.remove('open');
      toggle.setAttribute('aria-expanded', 'false');
      document.body.style.overflow = '';
      removeBackdrop();
    }

    toggle.addEventListener('click', () => {
      if (window.innerWidth <= 768) {
        const opening = !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', opening);
        toggle.setAttribute('aria-expanded', String(opening));
        document.body.style.overflow = opening ? 'hidden' : '';
        opening ? addBackdrop() : removeBackdrop();
      } else {
        const collapsing = !sidebar.classList.contains('collapsed');
        sidebar.classList.toggle('collapsed', collapsing);
        main?.classList.toggle('sidebar-collapsed', collapsing);
        toggle.setAttribute('aria-expanded', String(!collapsing));
        localStorage.setItem(KEY, collapsing ? '1' : '0');
      }
    });

    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && window.innerWidth <= 768 && sidebar.classList.contains('open')) closeMobile();
    });

    let tx = 0;
    sidebar.addEventListener('touchstart', e => { tx = e.touches[0].clientX; }, { passive: true });
    sidebar.addEventListener('touchend',   e => {
      if (e.changedTouches[0].clientX - tx < -60 && window.innerWidth <= 768) closeMobile();
    }, { passive: true });

    window.closeSidebarMobile = closeMobile;
  }

  /* ════════════════════════════════════════════════════════
     02  TOPBAR SHADOW + HIDE ON SCROLL DOWN
     Listens on SCROLL_EL — the actual scrolling element.
  ════════════════════════════════════════════════════════ */
  function initTopbarScroll() {
    const topbar = document.getElementById('admin-topbar');
    if (!topbar) return;

    let lastY = getScrollTop();

    const onScroll = raf(() => {
      const y     = getScrollTop();
      const delta = y - lastY;

      /* Shadow when not at the very top */
      topbar.classList.toggle('topbar--scrolled', y > 4);

      /* Hide on scroll down, reveal on scroll up */
      if (Math.abs(delta) >= 6) {
        if (delta > 0 && y > 80) topbar.classList.add('topbar--hidden');
        else                     topbar.classList.remove('topbar--hidden');
        lastY = y;
      }
    });

    SCROLL_EL.addEventListener('scroll', onScroll, { passive: true });
  }

  /* ════════════════════════════════════════════════════════
     03  SCROLL-TO-TOP BUTTON
     Appears after user scrolls 300 px down inside #admin-main.
  ════════════════════════════════════════════════════════ */
  function initScrollToTop() {
    const SHOW_AT = 300;
    const btn = makeScrollBtn('scroll-to-top', 'fa-arrow-up', '24px', 'var(--primary)', 'Scroll to top');
    document.body.appendChild(btn);

    const update = raf(() => setVisible(btn, getScrollTop() > SHOW_AT));
    SCROLL_EL.addEventListener('scroll', update, { passive: true });
    update();

    btn.addEventListener('click', () => scrollToY(0));
    btn.addEventListener('mouseenter', () => { btn.style.transform = 'translateY(-3px)'; });
    btn.addEventListener('mouseleave', () => { btn.style.transform = ''; });

    /* Home key */
    document.addEventListener('keydown', e => {
      if (e.key === 'Home' && !isTyping()) { e.preventDefault(); scrollToY(0); }
    });
  }

  /* ════════════════════════════════════════════════════════
     04  SCROLL-TO-BOTTOM BUTTON
     Appears when more than 300 px from the bottom.
  ════════════════════════════════════════════════════════ */
  function initScrollToBottom() {
    const SHOW_AFTER  = 100;
    const HIDE_NEAR   = 300;
    const btn = makeScrollBtn('scroll-to-bottom', 'fa-arrow-down', '74px', 'var(--grey-600)', 'Scroll to bottom');
    document.body.appendChild(btn);

    const update = raf(() => {
      const v = getScrollTop() > SHOW_AFTER && getDistFromBtm() > HIDE_NEAR;
      setVisible(btn, v);
    });

    SCROLL_EL.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize',   update, { passive: true });
    update();

    btn.addEventListener('click', () => scrollToY(SCROLL_EL.scrollHeight));
    btn.addEventListener('mouseenter', () => { btn.style.transform = 'translateY(-3px)'; });
    btn.addEventListener('mouseleave', () => { btn.style.transform = ''; });

    /* End key */
    document.addEventListener('keydown', e => {
      if (e.key === 'End' && !isTyping()) { e.preventDefault(); scrollToY(SCROLL_EL.scrollHeight); }
    });
  }

  /* Create a fixed-position round scroll button */
  function makeScrollBtn(id, icon, right, bg, label) {
    const btn = document.createElement('button');
    btn.id        = id;
    btn.type      = 'button';
    btn.title     = label;
    btn.setAttribute('aria-label', label);
    btn.innerHTML = `<i class="fa-solid ${icon}" aria-hidden="true"></i>`;
    btn.style.cssText = [
      'position:fixed', 'bottom:24px', `right:${right}`,
      'width:42px', 'height:42px', 'border-radius:50%',
      `background:${bg}`, 'color:#fff', 'border:none', 'cursor:pointer',
      'display:flex', 'align-items:center', 'justify-content:center',
      'font-size:.95rem',
      'box-shadow:0 4px 16px rgba(0,0,0,.22)',
      'opacity:0', 'pointer-events:none', 'z-index:800',
      'transition:opacity .25s ease, transform .25s ease, background .15s',
    ].join(';');
    return btn;
  }

  /* ════════════════════════════════════════════════════════
     05  SCROLL PROGRESS BAR
     Sticky bar inside #admin-main that fills as user scrolls.
  ════════════════════════════════════════════════════════ */
  function initScrollProgressBar() {
    if (SCROLL_EL.scrollHeight <= SCROLL_EL.clientHeight + 60) return;

    const bar = document.createElement('div');
    bar.id = 'scroll-progress-bar';
    bar.setAttribute('aria-hidden', 'true');
    bar.style.cssText = [
      'position:sticky', 'top:0', 'left:0',
      'height:3px', 'width:0%',
      'background:linear-gradient(90deg, var(--primary) 0%, #5a9af5 100%)',
      'z-index:99',
      'border-radius:0 2px 2px 0',
      'transition:width .08s linear',
      'pointer-events:none',
      'flex-shrink:0',
    ].join(';');

    /* Insert BEFORE all other children so it sits at the very top */
    SCROLL_EL.insertBefore(bar, SCROLL_EL.firstChild);

    const update = raf(() => {
      const max = getScrollMax();
      bar.style.width = (max > 0 ? Math.min(100, (getScrollTop() / max) * 100) : 0) + '%';
    });

    SCROLL_EL.addEventListener('scroll', update, { passive: true });
    update();
  }
// admin/js/admin.js
document.addEventListener('DOMContentLoaded', function() {
    
    // Handle delete buttons with data-delete-url
    const deleteButtons = document.querySelectorAll('[data-delete-url]');
    
    deleteButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            
            const deleteUrl = this.getAttribute('data-delete-url');
            const productName = this.getAttribute('data-delete-label') || 'this product';
            const targetRow = this.getAttribute('data-delete-row');
            
            // Show confirmation dialog
            if (confirm(`Are you sure you want to delete "${productName}"? This action cannot be undone.`)) {
                
                // Show loading state
                const originalHtml = this.innerHTML;
                this.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
                this.disabled = true;
                
                // Make AJAX request
                fetch(deleteUrl, {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Show success message
                        showFlashMessage(data.message, 'success');
                        
                        // Remove the row if specified
                        if (targetRow === 'tr') {
                            const row = this.closest('tr');
                            if (row) {
                                row.style.transition = 'opacity 0.3s';
                                row.style.opacity = '0';
                                setTimeout(() => {
                                    row.remove();
                                    
                                    // Check if table is empty and show empty state
                                    const tbody = document.querySelector('.data-table tbody');
                                    if (tbody && tbody.children.length === 0) {
                                        location.reload(); // Reload to show empty state properly
                                    }
                                }, 300);
                            } else {
                                location.reload();
                            }
                        } else {
                            location.reload();
                        }
                    } else {
                        showFlashMessage(data.message || 'Error deleting product', 'error');
                        // Reset button state
                        this.innerHTML = originalHtml;
                        this.disabled = false;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showFlashMessage('Network error. Please try again.', 'error');
                    // Reset button state
                    this.innerHTML = originalHtml;
                    this.disabled = false;
                });
            }
        });
    });
    
    // Function to show flash messages
    function showFlashMessage(message, type) {
        // Check if flash container exists, if not create it
        let flashContainer = document.querySelector('.flash-messages');
        if (!flashContainer) {
            flashContainer = document.createElement('div');
            flashContainer.className = 'flash-messages';
            flashContainer.style.position = 'fixed';
            flashContainer.style.top = '20px';
            flashContainer.style.right = '20px';
            flashContainer.style.zIndex = '9999';
            document.body.appendChild(flashContainer);
        }
        
        // Create flash message
        const flash = document.createElement('div');
        flash.className = `alert alert--${type}`;
        flash.style.marginBottom = '10px';
        flash.style.padding = '12px 20px';
        flash.style.borderRadius = '8px';
        flash.style.boxShadow = '0 4px 12px rgba(0,0,0,0.15)';
        flash.style.animation = 'slideIn 0.3s ease';
        flash.innerHTML = `
            <i class="fa-solid fa-${type === 'success' ? 'circle-check' : 'circle-exclamation'}"></i>
            <span>${escapeHtml(message)}</span>
        `;
        
        flashContainer.appendChild(flash);
        
        // Auto remove after 4 seconds
        setTimeout(() => {
            flash.style.transition = 'opacity 0.3s';
            flash.style.opacity = '0';
            setTimeout(() => flash.remove(), 300);
        }, 4000);
    }
    
    // Helper function to escape HTML
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    // Add animation styles if not present
    if (!document.querySelector('#flash-animation-styles')) {
        const style = document.createElement('style');
        style.id = 'flash-animation-styles';
        style.textContent = `
            @keyframes slideIn {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
        `;
        document.head.appendChild(style);
    }
});
  /* ════════════════════════════════════════════════════════
     06  FLASH DISMISS
  ════════════════════════════════════════════════════════ */
  function initFlashDismiss() {
    document.querySelectorAll('#page-flash, .alert[data-auto-dismiss]').forEach(el => {
      const ms = parseInt(el.dataset.autoDismiss || '5000', 10);
      setTimeout(() => {
        el.style.transition = 'opacity .4s, max-height .4s, margin .4s, padding .4s';
        el.style.opacity    = '0';
        el.style.maxHeight  = '0';
        el.style.margin     = '0';
        el.style.padding    = '0';
        el.style.overflow   = 'hidden';
        setTimeout(() => el.remove(), 440);
      }, ms);
    });

    document.addEventListener('click', e => {
      e.target.closest('.alert__close')?.closest('.alert')?.remove();
    });
  }

  /* ════════════════════════════════════════════════════════
     07  CONFIRM MODAL
  ════════════════════════════════════════════════════════ */
  let _cb = null;

  function initConfirmModal() {
    const modal  = document.getElementById('confirm-modal');
    const ok     = document.getElementById('confirm-ok');
    const cancel = document.getElementById('confirm-cancel');
    if (!modal) return;

    const close = () => {
      modal.setAttribute('hidden', '');
      document.body.style.overflow = '';
      _cb = null;
    };

    ok?.addEventListener('click', () => {
      modal.setAttribute('hidden', '');
      document.body.style.overflow = '';
      if (typeof _cb === 'function') _cb();
      _cb = null;
    });

    cancel?.addEventListener('click', close);
    modal.addEventListener('click', e => { if (e.target === modal) close(); });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && modal && !modal.hidden) close();
    });
  }

  function showConfirm({ title = 'Confirm', message = 'Are you sure?', okText = 'Confirm', okClass = 'btn--danger', callback } = {}) {
    const modal = document.getElementById('confirm-modal');
    if (!modal) { if (window.confirm(message) && typeof callback === 'function') callback(); return; }

    const titleEl = document.getElementById('confirm-title');
    const msgEl   = document.getElementById('confirm-message');
    const okBtn   = document.getElementById('confirm-ok');
    if (titleEl) titleEl.textContent = title;
    if (msgEl)   msgEl.textContent   = message;
    if (okBtn)   { okBtn.textContent = okText; okBtn.className = `btn ${okClass}`; }

    _cb = callback;
    modal.removeAttribute('hidden');
    document.body.style.overflow = 'hidden';
    setTimeout(() => okBtn?.focus(), 40);
  }
  window.showConfirm = showConfirm;

  /* ════════════════════════════════════════════════════════
     08  AJAX HELPER
  ════════════════════════════════════════════════════════ */
  async function adminFetch(url, data = {}, method = 'POST') {
    const isFD = data instanceof FormData;
    const res  = await fetch(url, {
      method,
      headers: { 'X-Requested-With': 'XMLHttpRequest', ...(isFD ? {} : { 'Content-Type': 'application/json' }) },
      body: method.toUpperCase() !== 'GET' ? (isFD ? data : JSON.stringify(data)) : undefined,
    });
    if (!res.ok) {
      const txt = await res.text().catch(() => '');
      let msg = txt.slice(0, 200);
      try { msg = JSON.parse(txt).message || msg; } catch (_) {}
      throw new Error(msg || `HTTP ${res.status}`);
    }
    return res.json();
  }
  window.adminFetch = adminFetch;

  /* ════════════════════════════════════════════════════════
     09  INLINE ROW DELETE (data-delete-url)
  ════════════════════════════════════════════════════════ */
  function initDeleteRows() {
    document.addEventListener('click', e => {
      const btn = e.target.closest('[data-delete-url]');
      if (!btn) return;
      e.preventDefault();
      const url   = btn.dataset.deleteUrl;
      const label = btn.dataset.deleteLabel || 'this item';
      const row   = btn.closest(btn.dataset.deleteRow || 'tr');

      showConfirm({
        title:   `Delete ${esc(label)}`,
        message: `Permanently delete "${esc(label)}"? This cannot be undone.`,
        okText: 'Yes, Delete', okClass: 'btn--danger',
        callback: async () => {
          const orig = btn.innerHTML;
          btn.disabled = true;
          btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
          try {
            const d = await adminFetch(url);
            if (d.success) {
              if (row) {
                row.style.transition = 'opacity .3s, transform .3s';
                row.style.opacity    = '0';
                row.style.transform  = 'translateX(10px)';
                setTimeout(() => row.remove(), 310);
              }
              adminToast(d.message || `"${label}" deleted.`, 'success');
            } else throw new Error(d.message || 'Delete failed.');
          } catch (err) {
            adminToast(err.message, 'error');
            btn.disabled = false; btn.innerHTML = orig;
          }
        },
      });
    });
  }

  /* ════════════════════════════════════════════════════════
     10  INLINE STATUS SELECT (data-update-url)
  ════════════════════════════════════════════════════════ */
  function initStatusSelects() {
    document.addEventListener('change', async e => {
      const sel = e.target.closest('.status-select[data-update-url]');
      if (!sel) return;
      const url  = sel.dataset.updateUrl;
      const field= sel.dataset.field || 'status';
      const val  = sel.value;
      const orig = sel.dataset.original || val;
      const origBorder = sel.style.borderColor;

      sel.disabled = true;
      sel.style.borderColor = 'var(--primary)';
      try {
        const fd = new FormData();
        fd.append(field, val);
        const csrf = document.querySelector('meta[name="csrf"]')?.content
                  || document.querySelector('input[name="csrf_token"]')?.value || '';
        if (csrf) fd.append('csrf_token', csrf);

        const d = await adminFetch(url, fd);
        if (d.success) {
          sel.dataset.original = val;
          sel.style.borderColor = 'var(--success)';
          setTimeout(() => { sel.style.borderColor = origBorder; }, 1800);
          adminToast(d.message || 'Status updated.', 'success');

          const badge = sel.closest('tr')?.querySelector('[data-status-badge]');
          if (badge) {
            const map = { pending:'badge--warning', processing:'badge--info', completed:'badge--success',
              cancelled:'badge--danger', reviewed:'badge--info', quoted:'badge--primary',
              accepted:'badge--success', rejected:'badge--danger', closed:'badge--grey' };
            badge.className  = `badge ${map[val] || 'badge--grey'}`;
            badge.textContent = val.charAt(0).toUpperCase() + val.slice(1);
          }
        } else throw new Error(d.message || 'Update failed.');
      } catch (err) {
        adminToast(err.message, 'error');
        sel.value = orig;
        sel.style.borderColor = 'var(--danger)';
        setTimeout(() => { sel.style.borderColor = origBorder; }, 1800);
      } finally { sel.disabled = false; }
    });
  }

  /* ════════════════════════════════════════════════════════
     11  IMAGE PREVIEW
  ════════════════════════════════════════════════════════ */
  function initImagePreviews() {
    document.addEventListener('change', e => {
      const input = e.target.closest('.img-upload-input');
      if (!input) return;
      const file = input.files?.[0];
      if (!file) return;
      if (!['image/jpeg','image/jpg','image/png','image/webp','image/gif'].includes(file.type)) {
        adminToast('Invalid file type. Use JPG, PNG or WebP.', 'error'); input.value = ''; return;
      }
      if (file.size > 2 * 1024 * 1024) {
        adminToast('Image must be under 2 MB.', 'error'); input.value = ''; return;
      }
      const preview = input.dataset.preview ? document.getElementById(input.dataset.preview) : null;
      const reader  = new FileReader();
      reader.onload = ev => {
        if (preview) {
          preview.src = ev.target.result; preview.style.display = 'block';
          preview.style.opacity = '0'; preview.style.transition = 'opacity .3s';
          setTimeout(() => { preview.style.opacity = '1'; }, 20);
        }
      };
      reader.readAsDataURL(file);
    });
  }

  /* ════════════════════════════════════════════════════════
     12  TABLE SEARCH
  ════════════════════════════════════════════════════════ */
  function initTableSearch() {
    const input = document.getElementById('table-search');
    if (!input) return;
    const cols = document.querySelectorAll('.data-table thead th').length || 5;

    const filter = debounce(() => {
      const q     = input.value.trim().toLowerCase();
      const rows  = document.querySelectorAll('.data-table tbody tr:not(#table-no-results)');
      let shown   = 0;
      rows.forEach(r => { const m = r.textContent.toLowerCase().includes(q); r.style.display = m ? '' : 'none'; if (m) shown++; });

      let noRes = document.getElementById('table-no-results');
      if (shown === 0 && q) {
        if (!noRes) {
          noRes = document.createElement('tr');
          noRes.id = 'table-no-results';
          noRes.innerHTML = `<td colspan="${cols}" style="text-align:center;padding:36px;color:var(--text-muted)"><i class="fa-solid fa-magnifying-glass" style="display:block;font-size:1.5rem;margin-bottom:8px;opacity:.4"></i>No results for <strong>${esc(q)}</strong></td>`;
          document.querySelector('.data-table tbody')?.appendChild(noRes);
        }
      } else { noRes?.remove(); }
    }, 220);

    input.addEventListener('input', filter);
    input.addEventListener('keydown', e => { if (e.key === 'Escape') { input.value = ''; filter(); input.blur(); } });
  }

  /* ════════════════════════════════════════════════════════
     13  SELECT-ALL + BULK TOOLBAR
  ════════════════════════════════════════════════════════ */
  function initSelectAll() {
    const sa = document.getElementById('select-all');
    if (!sa) return;
    sa.addEventListener('change', () => {
      document.querySelectorAll('.row-checkbox').forEach(cb => { cb.checked = sa.checked; });
      updateBulkToolbar();
    });
    document.addEventListener('change', e => {
      if (!e.target.classList.contains('row-checkbox')) return;
      const all = document.querySelectorAll('.row-checkbox');
      const chk = document.querySelectorAll('.row-checkbox:checked');
      sa.indeterminate = chk.length > 0 && chk.length < all.length;
      sa.checked       = chk.length > 0 && chk.length === all.length;
      updateBulkToolbar();
    });
  }
  function initBulkToolbar() { updateBulkToolbar(); }
  function updateBulkToolbar() {
    const count = document.querySelectorAll('.row-checkbox:checked').length;
    const btn   = document.getElementById('bulk-delete-btn');
    if (btn) {
      btn.disabled  = count === 0;
      btn.innerHTML = `<i class="fa-solid fa-trash-can"></i> ${count > 0 ? `Delete (${count})` : 'Delete Selected'}`;
    }
    const c = document.getElementById('bulk-selected-count');
    if (c) c.textContent = count;
  }
  window.updateBulkToolbar = updateBulkToolbar;

  /* ════════════════════════════════════════════════════════
     14  PASSWORD TOGGLE
  ════════════════════════════════════════════════════════ */
  function initPasswordToggles() {
    document.addEventListener('click', e => {
      const btn = e.target.closest('[data-toggle-pw]');
      if (!btn) return;
      const inp = document.getElementById(btn.dataset.togglePw)
               || btn.previousElementSibling
               || btn.parentElement?.querySelector('input');
      if (!inp) return;
      const h = inp.type === 'password';
      inp.type = h ? 'text' : 'password';
      const icon = btn.querySelector('i');
      if (icon) icon.className = `fa-regular ${h ? 'fa-eye-slash' : 'fa-eye'}`;
    });

    const pwBtn = document.getElementById('toggle-pw');
    const pwInp = document.getElementById('password');
    const pwIco = document.getElementById('pw-icon');
    if (pwBtn && pwInp) {
      pwBtn.addEventListener('click', () => {
        const h = pwInp.type === 'password';
        pwInp.type = h ? 'text' : 'password';
        if (pwIco) pwIco.className = `fa-regular ${h ? 'fa-eye-slash' : 'fa-eye'}`;
      });
    }
  }

  /* ════════════════════════════════════════════════════════
     15  FORM DRAFT (sessionStorage)
  ════════════════════════════════════════════════════════ */
  function initFormDraft() {
    document.querySelectorAll('form[data-draft]').forEach(form => {
      const key    = 'fm_draft_' + form.dataset.draft;
      const fields = form.querySelectorAll('input:not([type=hidden]):not([type=file]):not([type=submit]):not([type=checkbox]):not([type=radio]),select,textarea');
      try {
        const saved = JSON.parse(sessionStorage.getItem(key) || 'null');
        if (saved) fields.forEach(f => { if (f.name && saved[f.name] !== undefined) f.value = saved[f.name]; });
      } catch (_) {}
      const save = debounce(() => {
        const d = {}; fields.forEach(f => { if (f.name) d[f.name] = f.value; });
        try { sessionStorage.setItem(key, JSON.stringify(d)); } catch (_) {}
      }, 600);
      form.addEventListener('input',  save);
      form.addEventListener('change', save);
      form.addEventListener('submit', () => { try { sessionStorage.removeItem(key); } catch (_) {} });
    });
  }

  /* ════════════════════════════════════════════════════════
     16  TABLE SORT
  ════════════════════════════════════════════════════════ */
  function initTableSort() {
    document.querySelectorAll('.data-table thead th[data-sort-col]').forEach(th => {
      th.style.cursor = 'pointer'; th.style.userSelect = 'none';
      const arrow = Object.assign(document.createElement('span'), {
        className: 'sort-arrow', innerHTML: ' <i class="fa-solid fa-sort"></i>',
      });
      arrow.style.cssText = 'margin-left:4px;opacity:.35;font-size:.65rem;';
      th.appendChild(arrow);
      let asc = true;
      th.addEventListener('click', () => {
        const col   = parseInt(th.dataset.sortCol, 10);
        const tbody = th.closest('table')?.querySelector('tbody');
        if (!tbody) return;
        const rows = Array.from(tbody.querySelectorAll('tr'));
        rows.sort((a, b) => {
          const at = a.cells[col]?.textContent.trim() || '';
          const bt = b.cells[col]?.textContent.trim() || '';
          const an = parseFloat(at.replace(/[^0-9.-]/g,''));
          const bn = parseFloat(bt.replace(/[^0-9.-]/g,''));
          if (!isNaN(an) && !isNaN(bn)) return asc ? an - bn : bn - an;
          return asc ? at.localeCompare(bt,undefined,{sensitivity:'base'})
                     : bt.localeCompare(at,undefined,{sensitivity:'base'});
        });
        rows.forEach(r => tbody.appendChild(r));
        th.closest('thead')?.querySelectorAll('.sort-arrow').forEach(a => {
          a.innerHTML = ' <i class="fa-solid fa-sort"></i>'; a.style.opacity = '.35';
        });
        arrow.innerHTML = asc ? ' <i class="fa-solid fa-sort-up"></i>' : ' <i class="fa-solid fa-sort-down"></i>';
        arrow.style.opacity = '1';
        asc = !asc;
      });
    });
  }

  /* ════════════════════════════════════════════════════════
     17  ANIMATE ON SCROLL
     IntersectionObserver root = #admin-main so it fires
     correctly even though window never scrolls.
  ════════════════════════════════════════════════════════ */
  function initAnimateOnScroll() {
    if (!('IntersectionObserver' in window)) return;
    const targets = document.querySelectorAll('.stat-card, .card, .data-table tbody tr:not(.no-animate)');
    if (!targets.length) return;
    targets.forEach((el, i) => {
      el.style.opacity   = '0';
      el.style.transform = 'translateY(14px)';
      el.style.transition = `opacity .38s ease ${Math.min(i % 6, 5) * 55}ms, transform .38s ease ${Math.min(i % 6, 5) * 55}ms`;
    });
    const obs = new IntersectionObserver(entries => {
      entries.forEach(e => {
        if (e.isIntersecting) {
          e.target.style.opacity = '1'; e.target.style.transform = 'translateY(0)'; obs.unobserve(e.target);
        }
      });
    }, { threshold: 0.05, rootMargin: '0px 0px -20px 0px', root: SCROLL_EL });
    targets.forEach(el => obs.observe(el));
  }

  /* ════════════════════════════════════════════════════════
     18  TOPBAR DROPDOWN
  ════════════════════════════════════════════════════════ */
  function initTopbarDropdown() {
    const wrap = document.querySelector('.topbar-admin');
    const dd   = document.querySelector('.topbar-admin__dropdown');
    if (!wrap || !dd) return;
    let open = false;
    wrap.addEventListener('click', e => {
      e.stopPropagation(); open = !open;
      dd.style.opacity = open ? '1' : ''; dd.style.visibility = open ? 'visible' : '';
      dd.style.transform = open ? 'translateY(0)' : '';
      wrap.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('click', () => {
      if (!open) return; open = false;
      dd.style.opacity = ''; dd.style.visibility = ''; wrap.setAttribute('aria-expanded','false');
    });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && open) { open = false; dd.style.opacity = ''; dd.style.visibility = ''; wrap.focus(); }
    });
  }

  /* ════════════════════════════════════════════════════════
     19  CATEGORY MODAL
  ════════════════════════════════════════════════════════ */
  function initCategoryModal() {
    const modal = document.getElementById('cat-modal');
    if (!modal) return;
    const g = id => document.getElementById(id);

    window.openCatModal = () => {
      const t = g('cat-modal-title'); if (t) t.innerHTML = '<i class="fa-solid fa-tags"></i> Add Category';
      const a = g('cat-action');      if (a) a.value = 'add';
      ['cat-id','cat-name','cat-desc'].forEach(id => { const el = g(id); if (el) el.value = ''; });
      const s = g('cat-sort');        if (s) s.value = '0';
      const c = g('cat-active');      if (c) c.checked = true;
      const b = g('cat-submit-btn');  if (b) b.innerHTML = '<i class="fa-solid fa-plus"></i> Add Category';
      modal.removeAttribute('hidden'); document.body.style.overflow = 'hidden'; g('cat-name')?.focus();
    };

    window.closeCatModal = () => { modal.setAttribute('hidden',''); document.body.style.overflow = ''; };

    window.editCat = cat => {
      const t = g('cat-modal-title'); if (t) t.innerHTML = '<i class="fa-solid fa-pen"></i> Edit Category';
      const a = g('cat-action');      if (a) a.value = 'edit';
      const i = g('cat-id');          if (i) i.value = cat.id;
      const n = g('cat-name');        if (n) n.value = cat.name || '';
      const d = g('cat-desc');        if (d) d.value = cat.description || '';
      const s = g('cat-sort');        if (s) s.value = cat.sort_order || 0;
      const c = g('cat-active');      if (c) c.checked = cat.is_active == 1;
      const b = g('cat-submit-btn');  if (b) b.innerHTML = '<i class="fa-solid fa-save"></i> Save Changes';
      modal.removeAttribute('hidden'); document.body.style.overflow = 'hidden'; g('cat-name')?.focus();
    };

    modal.addEventListener('click', e => { if (e.target === modal) window.closeCatModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !modal.hidden) window.closeCatModal(); });
  }

  /* ════════════════════════════════════════════════════════
     20  KEYBOARD SHORTCUTS
  ════════════════════════════════════════════════════════ */
  function initKeyboardShortcuts() {
    const PAGES = { d:'index.php', p:'products.php', o:'orders.php', q:'quotes.php', u:'users.php', n:'newsletter.php', c:'categories.php', s:'settings.php' };
    let gMode = false, gTimer = null;

    document.addEventListener('keydown', e => {
      if (isTyping()) return;
      if (e.key === '/')  { e.preventDefault(); (document.getElementById('table-search') || document.querySelector('[name="q"]'))?.focus(); return; }
      if (e.key === '?')  { e.preventDefault(); toggleShortcuts(); return; }
      if (e.key.toLowerCase() === 'g') { gMode = true; clearTimeout(gTimer); gTimer = setTimeout(() => { gMode = false; }, 1000); return; }
      if (gMode && PAGES[e.key.toLowerCase()]) { e.preventDefault(); gMode = false; clearTimeout(gTimer); window.location.href = PAGES[e.key.toLowerCase()]; }
    });

    function toggleShortcuts() {
      const ex = document.getElementById('shortcuts-modal'); if (ex) { ex.remove(); return; }
      const rows = [['/', 'Focus search'], ['?','Shortcuts panel'], ['Home','Scroll to top'], ['End','Scroll to bottom'], ['g+d','Dashboard'], ['g+p','Products'], ['g+o','Orders'], ['g+q','Quotes'], ['g+u','Users'], ['g+n','Newsletter'], ['g+c','Categories'], ['g+s','Settings'], ['Esc','Close modal']];
      const overlay = document.createElement('div');
      overlay.id = 'shortcuts-modal'; overlay.className = 'modal-overlay'; overlay.style.animation = 'fadeIn .15s ease';
      overlay.innerHTML = `<div class="modal modal--sm"><div class="modal__header"><h3 class="modal__title"><i class="fa-solid fa-keyboard"></i> Shortcuts</h3><button class="modal__close" onclick="document.getElementById('shortcuts-modal').remove()"><i class="fa-solid fa-xmark"></i></button></div><div class="modal__body"><table style="width:100%;border-collapse:collapse">${rows.map(([k,d])=>`<tr style="border-bottom:1px solid var(--border)"><td style="padding:7px 6px;width:38%"><kbd style="background:var(--grey-100);border:1px solid var(--border);border-radius:4px;padding:2px 7px;font-family:monospace;font-size:.78rem;font-weight:700">${esc(k)}</kbd></td><td style="padding:7px 6px;font-size:.875rem">${esc(d)}</td></tr>`).join('')}</table></div></div>`;
      document.body.appendChild(overlay);
      overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
    }
  }

  /* ════════════════════════════════════════════════════════
     21  INJECTED CSS
     CSS classes that admin.js needs, injected at runtime so
     no separate CSS file changes are required.
  ════════════════════════════════════════════════════════ */
  function injectScrollCSS() {
    const style = document.createElement('style');
    style.textContent = `
      /* Topbar shadow + hide-on-scroll */
      .admin-topbar { transition: box-shadow .25s ease, transform .3s ease; will-change: transform; }
      .admin-topbar.topbar--scrolled { box-shadow: 0 2px 18px rgba(0,0,0,.10); }
      .admin-topbar.topbar--hidden   { transform: translateY(-100%); }

      /* Desktop sidebar collapse */
      .admin-sidebar.collapsed { width: 68px; }
      .admin-sidebar.collapsed .sidebar-brand__name,
      .admin-sidebar.collapsed .sidebar-brand__sub,
      .admin-sidebar.collapsed .sidebar-nav__group-label,
      .admin-sidebar.collapsed .sidebar-nav__link > span,
      .admin-sidebar.collapsed .sidebar-nav__badge { display: none; }
      .admin-sidebar.collapsed .sidebar-nav__link { justify-content: center; padding: 9px; }
      .admin-sidebar.collapsed .sidebar-nav__link i { width: auto; font-size: 1.05rem; }
      .admin-main.sidebar-collapsed { margin-left: 68px !important; }

      /* Mobile sidebar */
      @media (max-width: 768px) {
        .admin-sidebar { transform: translateX(-100%); transition: transform .25s ease; }
        .admin-sidebar.open { transform: translateX(0); box-shadow: 0 8px 32px rgba(0,0,0,.28); }
        .admin-main { margin-left: 0 !important; }
      }

      /* Scroll buttons */
      #scroll-to-top, #scroll-to-bottom {
        transition: opacity .25s ease, transform .25s ease, background .15s;
        will-change: opacity, transform;
      }
      #scroll-to-top:focus-visible,
      #scroll-to-bottom:focus-visible { outline: 3px solid rgba(90,154,245,.6); outline-offset: 3px; }

      /* Fade-in for backdrop + shortcut panel */
      @keyframes fadeIn { from { opacity:0 } to { opacity:1 } }

      /* Table sort hover */
      .data-table thead th[data-sort-col]:hover { background: var(--primary-light); color: var(--primary); }
    `;
    document.head.appendChild(style);
  }

  /* ════════════════════════════════════════════════════════
     TOAST — defined at module level, used by multiple sections
  ════════════════════════════════════════════════════════ */
  function adminToast(message, type = 'info', duration = 3800) {
    const container = document.getElementById('admin-toast-container');
    if (!container) return;
    const ICONS = { success:'fa-circle-check', error:'fa-circle-xmark', warning:'fa-triangle-exclamation', info:'fa-circle-info' };
    const toast = document.createElement('div');
    toast.className = `toast toast--${type}`;
    toast.setAttribute('role','alert');
    toast.innerHTML = `<i class="fa-solid ${ICONS[type]||ICONS.info} toast__icon"></i><span class="toast__msg">${esc(message)}</span><button class="toast__dismiss" aria-label="Dismiss" style="margin-left:auto;background:none;border:none;color:rgba(255,255,255,.55);cursor:pointer;font-size:.85rem;padding:0 0 0 10px;flex-shrink:0"><i class="fa-solid fa-xmark"></i></button>`;
    container.appendChild(toast);
    const dismiss = () => { toast.classList.add('toast--out'); toast.addEventListener('animationend', () => toast.remove(), { once:true }); };
    toast.querySelector('.toast__dismiss')?.addEventListener('click', dismiss);
    let timer = setTimeout(dismiss, duration);
    toast.addEventListener('mouseenter', () => clearTimeout(timer));
    toast.addEventListener('mouseleave', () => { timer = setTimeout(dismiss, 1200); });
  }
  window.adminToast = adminToast;

}); /* end DOMContentLoaded */