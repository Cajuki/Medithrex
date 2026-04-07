'use strict';


document.addEventListener('DOMContentLoaded', () => {

  
  let PRODUCTS = [];
  try {
    const el = document.getElementById('products-data');
    PRODUCTS  = el ? JSON.parse(el.textContent || '[]') : [];
    console.log(`[quote.js] ${PRODUCTS.length} products loaded`);
  } catch (e) {
    console.error('[quote.js] products-data parse error:', e);
  }

  
  let currentStep  = 1;
  const TOTAL_STEPS = 3;
  let quoteItems   = [];
  
  let attachedFiles = [];

  const form           = document.getElementById('quote-form');
  const successPanel   = document.getElementById('quote-success');
  const submitBtn      = document.getElementById('submit-btn');
  const submitError    = document.getElementById('submit-error');
  const submitErrMsg   = document.getElementById('submit-error-msg');
  const productsJson   = document.getElementById('products-json');

  const productSearch  = document.getElementById('product-search');
  const dropdown       = document.getElementById('product-dropdown');
  const quoteItemsEl   = document.getElementById('quote-items');
  const itemsEmptyEl   = document.getElementById('items-empty');
  const itemsSummaryEl = document.getElementById('items-summary');
  const itemsCountEl   = document.getElementById('items-count');
  const itemsTotalEl   = document.getElementById('items-total');

  const notesTextarea  = document.getElementById('notes');
  const notesCharsEl   = document.getElementById('notes-chars');

  const customModal    = document.getElementById('custom-item-modal');
  const addCustomBtn   = document.getElementById('add-custom-btn');
  const modalCloseBtn  = document.getElementById('modal-close');
  const modalCancelBtn = document.getElementById('modal-cancel');
  const modalAddBtn    = document.getElementById('modal-add-btn');
  const customName     = document.getElementById('custom-name');
  const customQty      = document.getElementById('custom-qty');
  const customUnit     = document.getElementById('custom-unit');
  const customSpec     = document.getElementById('custom-spec');

  const manualItemName = document.getElementById('manual-item-name');
  const manualItemQty  = document.getElementById('manual-item-qty');
  const manualItemUnit = document.getElementById('manual-item-unit');
  const manualItemSpec = document.getElementById('manual-item-spec');
  const addManualBtn   = document.getElementById('add-manual-item-btn');

  /* File upload refs */
  const fileInput      = document.getElementById('file-input');
  const dropZone       = document.getElementById('file-drop-zone');
  const attachedList   = document.getElementById('attached-files');
  const errAttachEl    = document.getElementById('err-attachments');

  /* File constraints */
  const MAX_FILE_SIZE  = 10 * 1024 * 1024; // 10 MB
  const MAX_FILE_COUNT = 5;
  const ALLOWED_TYPES  = new Set([
    'application/pdf',
    'application/msword',                                                         // .doc
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',   // .docx
    'application/vnd.ms-excel',                                                   // .xls
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',         // .xlsx
  ]);
  const ALLOWED_EXTS   = /\.(pdf|doc|docx|xls|xlsx)$/i;

  /* File type → icon mapping */
  const FILE_ICONS = {
    'application/pdf':       'fa-file-pdf',
    'application/msword':    'fa-file-word',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'fa-file-word',
    'application/vnd.ms-excel': 'fa-file-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'fa-file-excel',
  };

  function goToStep(n) {
    currentStep = n;

    for (let i = 1; i <= TOTAL_STEPS; i++) {
      const fs = document.getElementById(`step-${i}`);
      if (!fs) continue;
      if (i === n) {
        fs.removeAttribute('hidden');
        fs.style.display = '';
        fs.classList.add('form-step--active');
      } else {
        fs.setAttribute('hidden', '');
        fs.style.display = 'none';
        fs.classList.remove('form-step--active');
      }
    }

    /* Stepper circles */
    document.querySelectorAll('.step[data-step]').forEach(el => {
      const s = parseInt(el.dataset.step, 10);
      el.classList.remove('step--active', 'step--completed');
      if (s === n) el.classList.add('step--active');
      if (s < n)   el.classList.add('step--completed');
    });

    
    document.querySelectorAll('.step__connector').forEach((c, i) => {
      c.classList.toggle('step__connector--done', i < n - 1);
    });

    const target = document.querySelector('.stepper-bar') || form;
    target?.scrollIntoView({ behavior: 'smooth', block: 'start' });

    if (n === 3) populateReview();
  }

  window.goToStep = goToStep;

  document.getElementById('step1-next')?.addEventListener('click', () => {
    if (validateStep1()) goToStep(2);
  });
  document.getElementById('step2-back')?.addEventListener('click', () => goToStep(1));
  document.getElementById('step2-next')?.addEventListener('click', () => {
    if (validateStep2()) goToStep(3);
  });
  document.getElementById('step3-back')?.addEventListener('click', () => goToStep(2));

  function clearErrors() {
    document.querySelectorAll('.form-error').forEach(el => (el.textContent = ''));
    document.querySelectorAll('.form-input.error, .form-select.error, .form-textarea.error')
      .forEach(el => el.classList.remove('error'));
  }

  function setError(fieldId, message) {
    const errEl = document.getElementById(`err-${fieldId}`);
    const input = document.getElementById(fieldId)
                || document.querySelector(`[name="${fieldId}"]`);
    if (errEl) errEl.textContent = message;
    if (input) input.classList.add('error');
  }

  function validateStep1() {
    clearErrors();
    let valid = true;

    [
      { id: 'first_name',   label: 'First name',       minLen: 2 },
      { id: 'last_name',    label: 'Last name',         minLen: 2 },
      { id: 'phone',        label: 'Phone number',      minLen: 7 },
      { id: 'organisation', label: 'Organisation name', minLen: 2 },
    ].forEach(f => {
      const val = (document.getElementById(f.id)?.value ?? '').trim();
      if (!val) {
        setError(f.id, `${f.label} is required.`);
        valid = false;
      } else if (val.length < f.minLen) {
        setError(f.id, `${f.label} must be at least ${f.minLen} characters.`);
        valid = false;
      }
    });

    const email = (document.getElementById('email')?.value ?? '').trim();
    if (!email) {
      setError('email', 'Email address is required.'); valid = false;
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      setError('email', 'Please enter a valid email address.'); valid = false;
    }

    ['org_type', 'country'].forEach(id => {
      if (!(document.getElementById(id)?.value ?? '')) {
        setError(id, 'Please select an option.'); valid = false;
      }
    });

    if (!valid) {
      document.querySelector('#step-1 .form-input.error, #step-1 .form-select.error')
        ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    return valid;
  }

  function validateStep2() {
    if (quoteItems.length === 0) {
      toast('Please add at least one product or item to your quote.', 'error');
      productSearch?.focus();
      return false;
    }
    return true;
  }

  function validateStep3() {
    clearErrors();
    const terms = document.getElementById('accept_terms');
    if (!terms?.checked) {
      
      setError('accept_terms', 'You must accept the Privacy Policy to proceed.');
      document.getElementById('accept_terms')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return false;
    }
    return true;
  }

  
  /** Validate a single File object. Returns '' if OK, error string if not. */
  function validateFile(file) {
    const typeOk = ALLOWED_TYPES.has(file.type) || ALLOWED_EXTS.test(file.name);
    if (!typeOk) return `"${file.name}" is not allowed. Use PDF, DOCX, DOC, XLSX or XLS.`;
    if (file.size > MAX_FILE_SIZE) return `"${file.name}" exceeds the 10 MB limit.`;
    return '';
  }

  /** Format bytes → "1.2 MB" or "340 KB" */
  function fmtBytes(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
    return Math.round(bytes / 1024) + ' KB';
  }

  /**
   * Add an array of File objects to attachedFiles[].
   * Deduplicates by name+size, validates type/size, enforces max count.
   * Then re-renders the list and syncs the real <input>.
   */
  function addFiles(fileArray) {
    if (!errAttachEl) return;
    errAttachEl.textContent = '';
    const errors = [];

    for (const file of fileArray) {
      if (attachedFiles.length >= MAX_FILE_COUNT) {
        errors.push(`Maximum ${MAX_FILE_COUNT} files allowed.`);
        break;
      }
      // Deduplicate
      const duplicate = attachedFiles.some(f => f.name === file.name && f.size === file.size);
      if (duplicate) continue;

      const err = validateFile(file);
      if (err) { errors.push(err); continue; }

      attachedFiles.push(file);
    }

    if (errors.length) errAttachEl.textContent = errors[0]; // show first error
    renderAttachedFiles();
    syncFileInput();
  }

  /** Remove file by index from attachedFiles[] */
  function removeFile(index) {
    attachedFiles.splice(index, 1);
    renderAttachedFiles();
    syncFileInput();
    updateReviewAttachments();
  }

  /** Write the current attachedFiles[] into the real file input via DataTransfer */
  function syncFileInput() {
    if (!fileInput) return;
    try {
      const dt = new DataTransfer();
      attachedFiles.forEach(f => dt.items.add(f));
      fileInput.files = dt.files;
    } catch (e) {
      /* DataTransfer not supported in very old browsers — graceful degradation */
      console.warn('[quote.js] DataTransfer not supported:', e);
    }
  }

  /** Render the list of attached files with remove buttons */
  function renderAttachedFiles() {
    if (!attachedList) return;
    attachedList.innerHTML = '';

    attachedFiles.forEach((file, i) => {
      const icon = FILE_ICONS[file.type] || 'fa-file';
      const li   = document.createElement('li');
      li.style.cssText = [
        'display:flex', 'align-items:center', 'gap:10px',
        'padding:8px 12px',
        'background:#f8fafc', 'border:1px solid #e2e8f0',
        'border-radius:8px', 'font-size:.82rem',
      ].join(';');
      li.innerHTML = `
        <i class="fa-solid ${escHtml(icon)}"
           style="color:#1a5cc8;font-size:1rem;flex-shrink:0"></i>
        <span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#334155">
          ${escHtml(file.name)}
        </span>
        <span style="flex-shrink:0;color:#94a3b8">${fmtBytes(file.size)}</span>
        <button type="button"
                style="background:none;border:none;color:#dc2626;cursor:pointer;
                       font-size:.85rem;padding:2px 4px;flex-shrink:0"
                aria-label="Remove ${escHtml(file.name)}"
                title="Remove">
          <i class="fa-solid fa-xmark"></i>
        </button>`;
      li.querySelector('button').addEventListener('click', () => removeFile(i));
      attachedList.appendChild(li);
    });

    /* Show/hide the drop zone hint about remaining capacity */
    const hint = dropZone?.querySelector('.file-drop-zone__hint');
    if (hint) {
      const remaining = MAX_FILE_COUNT - attachedFiles.length;
      hint.textContent = remaining > 0
        ? `PDF · DOCX · DOC · XLSX · XLS  ·  Max 10 MB each  ·  ${remaining} file${remaining !== 1 ? 's' : ''} remaining`
        : `Maximum ${MAX_FILE_COUNT} files reached. Remove a file to add another.`;
    }

    updateReviewAttachments();
  }

  /** Update the Step 3 review attachment section */
  function updateReviewAttachments() {
    const section = document.getElementById('review-attach-section');
    const list    = document.getElementById('review-attach-list');
    if (!section || !list) return;

    if (attachedFiles.length === 0) {
      section.style.display = 'none';
      return;
    }

    section.style.display = '';
    list.innerHTML = '';
    attachedFiles.forEach(file => {
      const icon = FILE_ICONS[file.type] || 'fa-file';
      const li   = document.createElement('li');
      li.style.cssText = 'display:inline-flex;align-items:center;gap:6px;padding:4px 10px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:20px;font-size:.78rem;color:#1a5cc8;font-weight:500';
      li.innerHTML = `<i class="fa-solid ${escHtml(icon)}"></i> ${escHtml(file.name)} <span style="color:#94a3b8">(${fmtBytes(file.size)})</span>`;
      list.appendChild(li);
    });
  }

  /* Wire the file input (click-to-browse) */
  fileInput?.addEventListener('change', () => {
    if (fileInput.files?.length) addFiles(Array.from(fileInput.files));
    /* Reset input so selecting the same file again still triggers change */
    fileInput.value = '';
  });

  /* Expose drop handler for the ondrop inline attribute in quote.php */
  window.handleDrop = function (event) {
    const files = Array.from(event.dataTransfer?.files ?? []);
    if (files.length) addFiles(files);
  };

  /* Keyboard activation of the drop zone label */
  dropZone?.addEventListener('keydown', e => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      fileInput?.click();
    }
  });

 
  form?.addEventListener('submit', async e => {
    e.preventDefault();

    if (!validateStep3()) return;

    /* Always sync before sending */
    syncHiddenInput();
    syncFileInput();

    /* ── Build FormData from the entire form ── */
    const fd = new FormData(form);

    /*
     * The items array is complex (nested objects) so we can't rely on
     * the hidden input's value alone — we add a clean JSON string.
     * submit_quote.php reads $_POST['items_json'] and json_decodes it.
     */
    fd.set('items_json', JSON.stringify(quoteItems.map(i => ({
      id:       i.id,
      name:     i.name,
      qty:      i.qty,
      price:    i.price,
      unit:     i.unit,
      spec:     i.spec,
      isCustom: i.isCustom,
    }))));

    /* Loading state */
    const btnText    = submitBtn?.querySelector('.btn-text');
    const btnSpinner = submitBtn?.querySelector('.btn-spinner');
    if (submitBtn)   submitBtn.disabled        = true;
    if (btnText)     btnText.style.display     = 'none';
    if (btnSpinner)  btnSpinner.style.display  = 'inline-flex';
    if (submitError) submitError.setAttribute('hidden', '');

    try {
      const res = await fetch('submit_quote.php', {
        method:  'POST',
        /*
         * DO NOT set Content-Type here.
         * The browser sets "multipart/form-data; boundary=..." automatically
         * when the body is a FormData object. Setting it manually would break
         * the boundary, and PHP would never see $_FILES.
         */
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body:    fd,
      });

      let data;
      try {
        data = await res.json();
      } catch {
        const text = await res.text().catch(() => '');
        throw new Error(`Server error (${res.status}): ${text.slice(0, 300)}`);
      }

      if (!res.ok || !data.success) {
        throw new Error(data?.message || `Request failed (HTTP ${res.status})`);
      }

      /* ── SUCCESS ── */
      console.log('[quote.js] Submitted! Reference:', data.reference);
      form.setAttribute('hidden', '');
      if (successPanel) {
        successPanel.removeAttribute('hidden');

        const emailEl  = document.getElementById('success-email');
        const refEl    = document.getElementById('success-ref');
        const attachEl = document.getElementById('success-attachments');
        const attachTx = document.getElementById('success-attach-text');

        if (emailEl) emailEl.textContent = document.getElementById('email')?.value ?? '';
        if (refEl)   refEl.textContent   = data.reference ?? '—';

        if (attachedFiles.length > 0 && attachEl && attachTx) {
          attachEl.style.display = '';
          attachTx.textContent   = `${attachedFiles.length} document${attachedFiles.length > 1 ? 's' : ''} attached and uploaded successfully.`;
        }

        successPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      toast('Quote submitted successfully!', 'success');

    } catch (err) {
      console.error('[quote.js] Submit error:', err);
      if (submitError) {
        submitError.removeAttribute('hidden');
        if (submitErrMsg) submitErrMsg.textContent = err.message || 'Something went wrong. Please try again.';
      }
      toast(err.message || 'Submission failed. Please try again.', 'error');
    } finally {
      if (submitBtn)   submitBtn.disabled       = false;
      if (btnText)     btnText.style.display    = '';
      if (btnSpinner)  btnSpinner.style.display = 'none';
    }
  });

  /* ════════════════════════════════════════════════════════════
     MANUAL ITEM ADDITION
  ════════════════════════════════════════════════════════════ */
  function addManualItem() {
    const name = manualItemName?.value.trim() ?? '';
    if (!name) {
      toast('Please enter an item name.', 'error');
      manualItemName?.focus();
      return;
    }
    quoteItems.push({
      id:       `manual_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
      name,
      category: 'Manual Item',
      price:    null,
      qty:      Math.max(1, parseInt(manualItemQty?.value ?? '1') || 1),
      isCustom: true,
      spec:     manualItemSpec?.value.trim() ?? '',
      unit:     manualItemUnit?.value ?? 'piece',
    });
    renderItems();
    syncHiddenInput();
    toast(`"${name}" added to your quote.`, 'success');
    if (manualItemName) manualItemName.value = '';
    if (manualItemSpec) manualItemSpec.value = '';
    if (manualItemQty)  manualItemQty.value  = '1';
  }

  addManualBtn?.addEventListener('click', addManualItem);
  manualItemName?.addEventListener('keypress', e => {
    if (e.key === 'Enter') { e.preventDefault(); addManualItem(); }
  });

  /* ════════════════════════════════════════════════════════════
     PRODUCT SEARCH & DROPDOWN
  ════════════════════════════════════════════════════════════ */
  let searchTimer = null;

  function closeDropdown() { dropdown?.classList.remove('open'); }

  function renderDropdown(results, query) {
    if (!dropdown) return;
    dropdown.innerHTML = '';

    if (!results.length) {
      dropdown.innerHTML = `
        <div class="dropdown-empty">
          No results for "<strong>${escHtml(query)}</strong>". Try the manual input below.
        </div>`;
      dropdown.classList.add('open');
      return;
    }

    results.forEach(product => {
      const alreadyIn = quoteItems.some(i => !i.isCustom && i.id === product.id);
      const el = document.createElement('div');
      el.className = 'dropdown-item' + (alreadyIn ? ' dropdown-item--added' : '');
      el.innerHTML = `
        <div style="flex:1;min-width:0">
          <div class="dropdown-item__name">${hlMatch(escHtml(product.name), query)}</div>
          <div class="dropdown-item__cat">${escHtml(product.category_name)}</div>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-shrink:0">
          <span class="dropdown-item__price">KSh ${fmt(product.price)}</span>
          ${alreadyIn
            ? '<span class="dropdown-item__added-tag">✓ Added</span>'
            : '<span class="dropdown-item--add-icon"><i class="fa-solid fa-plus"></i></span>'}
        </div>`;
      if (!alreadyIn) {
        el.addEventListener('click', e => {
          e.stopPropagation();
          addProduct(product);
          productSearch.value = '';
          closeDropdown();
          productSearch.focus();
        });
      }
      dropdown.appendChild(el);
    });
    dropdown.classList.add('open');
  }

  if (productSearch) {
    productSearch.addEventListener('input', () => {
      clearTimeout(searchTimer);
      const q = productSearch.value.trim().toLowerCase();
      if (q.length < 2) { closeDropdown(); return; }
      searchTimer = setTimeout(() => {
        const hits = PRODUCTS.filter(p =>
          p.name.toLowerCase().includes(q) ||
          p.category_name.toLowerCase().includes(q)
        ).slice(0, 10);
        renderDropdown(hits, q);
      }, 200);
    });
    productSearch.addEventListener('keydown', e => {
      if (e.key === 'Escape') closeDropdown();
    });
  }

  document.addEventListener('click', e => {
    if (!dropdown) return;
    if (!dropdown.contains(e.target) && e.target !== productSearch) closeDropdown();
  });

  function addProduct(product) {
    quoteItems.push({
      id:       product.id,
      name:     product.name,
      category: product.category_name,
      price:    parseFloat(product.price) || 0,
      qty:      1,
      isCustom: false,
      spec:     '',
      unit:     'piece',
    });
    renderItems();
    syncHiddenInput();
    toast(`"${product.name}" added.`, 'success');
  }

  function addCustom(name, qty, unit, spec) {
    quoteItems.push({
      id:       `custom_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
      name, category: 'Custom Item', price: null,
      qty:      Math.max(1, parseInt(qty) || 1),
      isCustom: true, spec, unit,
    });
    renderItems();
    syncHiddenInput();
    toast(`Custom item "${name}" added.`, 'success');
  }

  function removeItem(id) {
    quoteItems = quoteItems.filter(i => String(i.id) !== String(id));
    renderItems();
    syncHiddenInput();
  }

  function setQty(id, rawVal) {
    const item = quoteItems.find(i => String(i.id) === String(id));
    if (!item) return;
    item.qty = Math.max(1, Math.min(9999, parseInt(rawVal) || 1));
    refreshSubtotals();
    refreshSummary();
    syncHiddenInput();
  }

  function renderItems() {
    if (!quoteItemsEl) return;
    quoteItemsEl.querySelectorAll('.quote-item').forEach(el => el.remove());

    if (quoteItems.length === 0) {
      itemsEmptyEl?.removeAttribute('hidden');
      itemsSummaryEl?.setAttribute('hidden', '');
      return;
    }
    itemsEmptyEl?.setAttribute('hidden', '');
    itemsSummaryEl?.removeAttribute('hidden');

    quoteItems.forEach(item => {
      const row = document.createElement('div');
      row.className = 'quote-item';
      row.dataset.itemId = item.id;

      const subHtml = item.price !== null
        ? `KSh ${fmt(item.price * item.qty)}`
        : `<span class="quote-item__subtotal--custom">Price on quote</span>`;

      row.innerHTML = `
        <div class="quote-item__info">
          <div class="quote-item__name">
            ${escHtml(item.name)}
            ${item.isCustom ? '<span class="quote-item__custom-badge">Custom</span>' : ''}
          </div>
          <div class="quote-item__cat">${escHtml(item.category)}</div>
          ${item.spec ? `<div class="quote-item__spec">${escHtml(item.spec)}</div>` : ''}
        </div>
        <div class="qty-control" role="group" aria-label="Quantity">
          <button type="button" class="qty-control__btn qty-dec" aria-label="Decrease">−</button>
          <input type="number" class="qty-control__input"
                 value="${item.qty}" min="1" max="9999"
                 data-item-id="${escHtml(String(item.id))}" />
          <button type="button" class="qty-control__btn qty-inc" aria-label="Increase">+</button>
        </div>
        <div class="quote-item__subtotal" data-subtotal="${escHtml(String(item.id))}">${subHtml}</div>
        <button type="button" class="quote-item__remove"
                data-item-id="${escHtml(String(item.id))}" title="Remove">
          <i class="fa-solid fa-trash-can"></i>
        </button>`;

      const inp = row.querySelector('.qty-control__input');
      row.querySelector('.qty-dec')?.addEventListener('click', () => {
        inp.value = Math.max(1, (parseInt(inp.value) || 1) - 1);
        setQty(item.id, inp.value);
      });
      row.querySelector('.qty-inc')?.addEventListener('click', () => {
        inp.value = Math.min(9999, (parseInt(inp.value) || 1) + 1);
        setQty(item.id, inp.value);
      });
      inp?.addEventListener('change', () => {
        let v = parseInt(inp.value);
        if (isNaN(v) || v < 1) v = 1;
        if (v > 9999) v = 9999;
        inp.value = v;
        setQty(item.id, v);
      });
      row.querySelector('.quote-item__remove')?.addEventListener('click', () => {
        row.style.transition = 'opacity .2s, transform .2s';
        row.style.opacity    = '0';
        row.style.transform  = 'translateX(8px)';
        setTimeout(() => removeItem(item.id), 210);
      });

      quoteItemsEl.appendChild(row);
    });
    refreshSummary();
  }

  function refreshSubtotals() {
    quoteItems.forEach(item => {
      const el = document.querySelector(`[data-subtotal="${item.id}"]`);
      if (!el) return;
      el.innerHTML = item.price !== null
        ? `KSh ${fmt(item.price * item.qty)}`
        : `<span class="quote-item__subtotal--custom">Price on quote</span>`;
    });
  }

  function refreshSummary() {
    if (!itemsCountEl || !itemsTotalEl) return;
    const total    = quoteItems.reduce((s, i) => s + (i.price != null ? i.price * i.qty : 0), 0);
    const hasCustom = quoteItems.some(i => i.isCustom);
    itemsCountEl.textContent = quoteItems.length;
    itemsTotalEl.innerHTML   = `KSh ${fmt(total)}${hasCustom ? ' + custom' : ''}`;
  }

  function syncHiddenInput() {
    if (productsJson) {
      productsJson.value = JSON.stringify(quoteItems.map(i => ({
        id: i.id, name: i.name, qty: i.qty,
        price: i.price, unit: i.unit, spec: i.spec, isCustom: i.isCustom,
      })));
    }
  }

  /* ════════════════════════════════════════════════════════════
     CUSTOM ITEM MODAL
  ════════════════════════════════════════════════════════════ */
  function openModal() {
    if (!customModal) return;
    customModal.removeAttribute('hidden');
    document.body.style.overflow = 'hidden';
    customName?.focus();
  }
  function closeModal() {
    if (!customModal) return;
    customModal.setAttribute('hidden', '');
    document.body.style.overflow = '';
    if (customName) customName.value = '';
    if (customQty)  customQty.value  = '1';
    if (customSpec) customSpec.value = '';
    const err = document.getElementById('err-custom-name');
    if (err) err.textContent = '';
  }
  window.openCustomModal  = openModal;
  window.closeCustomModal = closeModal;

  addCustomBtn?.addEventListener('click',   openModal);
  modalCloseBtn?.addEventListener('click',  closeModal);
  modalCancelBtn?.addEventListener('click', closeModal);
  customModal?.addEventListener('click', e => { if (e.target === customModal) closeModal(); });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && customModal && !customModal.hidden) closeModal();
  });

  modalAddBtn?.addEventListener('click', () => {
    const name  = customName?.value.trim() ?? '';
    const errEl = document.getElementById('err-custom-name');
    if (!name) {
      if (errEl) errEl.textContent = 'Item description is required.';
      customName?.focus();
      return;
    }
    if (errEl) errEl.textContent = '';
    addCustom(name, customQty?.value ?? 1, customUnit?.value ?? 'piece', customSpec?.value.trim() ?? '');
    closeModal();
  });

  /* ════════════════════════════════════════════════════════════
     STEP 3 REVIEW POPULATION
  ════════════════════════════════════════════════════════════ */
  function populateReview() {
    /* Contact grid */
    const contactEl = document.getElementById('review-contact');
    if (contactEl) {
      contactEl.innerHTML = '';
      [
        { id: 'first_name',   label: 'First Name' },
        { id: 'last_name',    label: 'Last Name' },
        { id: 'email',        label: 'Email' },
        { id: 'phone',        label: 'Phone' },
        { id: 'organisation', label: 'Organisation' },
        { id: 'org_type',     label: 'Org. Type',  select: true },
        { id: 'country',      label: 'Country',    select: true },
      ].forEach(f => {
        const el  = document.getElementById(f.id);
        if (!el) return;
        const val = f.select
          ? (el.options[el.selectedIndex]?.text || '')
          : el.value.trim();
        if (!val) return;
        contactEl.insertAdjacentHTML('beforeend', `
          <div class="review-field">
            <span class="review-field__label">${escHtml(f.label)}</span>
            <span class="review-field__value">${escHtml(val)}</span>
          </div>`);
      });
    }

    /* Items table */
    const tbody   = document.getElementById('review-items-body');
    const totalEl = document.getElementById('review-total');
    if (!tbody) return;
    tbody.innerHTML = '';
    let grand = 0, hasCustom = false;

    quoteItems.forEach(item => {
      const sub = item.price !== null ? item.price * item.qty : null;
      if (sub !== null) grand += sub;
      if (item.isCustom) hasCustom = true;

      tbody.insertAdjacentHTML('beforeend', `
        <tr>
          <td>
            <strong>${escHtml(item.name)}</strong>
            ${item.isCustom ? '<span class="quote-item__custom-badge" style="margin-left:6px">Custom</span>' : ''}
            ${item.spec ? `<div style="font-size:.75rem;color:#94a3b8">${escHtml(item.spec)}</div>` : ''}
            <div style="font-size:.75rem;color:#94a3b8">${escHtml(item.category)}</div>
          </td>
          <td class="ta-center"><strong>${item.qty}</strong> ${item.isCustom ? escHtml(item.unit) : 'pc.'}</td>
          <td class="ta-right">${item.price !== null ? `KSh ${fmt(item.price)}` : '—'}</td>
          <td class="ta-right" style="font-weight:700">
            ${sub !== null ? `KSh ${fmt(sub)}` : '<em style="color:#94a3b8;font-style:italic;font-weight:400">TBD</em>'}
          </td>
        </tr>`);
    });

    if (totalEl) {
      totalEl.innerHTML = `KSh ${fmt(grand)}${hasCustom ? ' <span style="font-size:.75rem;font-weight:500;color:#94a3b8">+ custom</span>' : ''}`;
    }

    updateReviewAttachments();
  }

  /* ════════════════════════════════════════════════════════════
     NOTES CHARACTER COUNT
  ════════════════════════════════════════════════════════════ */
  if (notesTextarea && notesCharsEl) {
    notesTextarea.addEventListener('input', () => {
      notesCharsEl.textContent = notesTextarea.value.length;
    });
  }

  /* ════════════════════════════════════════════════════════════
     RESET
  ════════════════════════════════════════════════════════════ */
  function resetQuoteForm() {
    quoteItems    = [];
    attachedFiles = [];
    form?.reset();
    form?.removeAttribute('hidden');
    successPanel?.setAttribute('hidden', '');
    renderItems();
    renderAttachedFiles();
    syncHiddenInput();
    syncFileInput();
    goToStep(1);
  }
  window.resetQuoteForm = resetQuoteForm;

  /* ════════════════════════════════════════════════════════════
     UTILITIES
  ════════════════════════════════════════════════════════════ */
  function escHtml(str) {
    if (typeof str !== 'string') return '';
    return str
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }
  function hlMatch(text, query) {
    if (!query) return text;
    const re = new RegExp(`(${query.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')})`, 'gi');
    return text.replace(re, '<mark class="search-mark">$1</mark>');
  }
  function fmt(n) {
    if (n == null || isNaN(n)) return '0';
    return Number(n).toLocaleString('en-KE', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
  }
  function toast(msg, type = 'info') {
    if (typeof showToast === 'function') { showToast(msg, type); return; }
    console.log(`[toast:${type}] ${msg}`);
  }

  /* ── BOOT ───────────────────────────────────────────────── */
  renderItems();
  goToStep(1);
  console.log('[quote.js] v4 initialised ✓');

});