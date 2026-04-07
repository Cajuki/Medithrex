<?php
/**
 * Fichima Medical Admin — admin/includes/footer.php
 * Closes all open HTML tags, loads shared JS.
 */
?>
  </div><!-- /admin-content -->
</div><!-- /admin-main -->

<!-- Toast container -->
<div class="toast-container" id="admin-toast-container" aria-live="polite"></div>

<!-- Confirm Modal -->
<div class="modal-overlay" id="confirm-modal" hidden>
  <div class="modal modal--sm">
    <div class="modal__header">
      <h3 class="modal__title" id="confirm-title">Confirm Action</h3>
    </div>
    <div class="modal__body">
      <p id="confirm-message" class="confirm-message">Are you sure you want to proceed?</p>
    </div>
    <div class="modal__footer">
      <button type="button" class="btn btn--ghost" id="confirm-cancel">Cancel</button>
      <button type="button" class="btn btn--danger" id="confirm-ok">Confirm</button>
    </div>
  </div>
</div>

<script src="admin.js"></script>
<?php if (!empty($extraJs)) echo $extraJs; ?>
</body>
</html>
