<?php
/**
 * includes/layout_footer.php
 * Shared app shell closing tags, reusable modal container, toast container, and JS core.
 */

declare(strict_types=1);
?>
      </main>
    </div>
  </div>

  <!-- Reusable Accessible Modal Dialog -->
  <div id="swModalBackdrop" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="swModalTitle" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-header">
        <h2 id="swModalTitle" class="card-title">Dialog</h2>
        <button type="button" id="swModalCloseBtn" class="icon-btn" aria-label="Close modal">
          <?= sw_icon('x', 16) ?>
        </button>
      </div>
      <div id="swModalBody" class="modal-body"></div>
      <div id="swModalFooter" class="modal-footer"></div>
    </div>
  </div>

  <!-- Toast Notification Container -->
  <div id="swToastContainer" class="toast-container" aria-live="polite" aria-atomic="true"></div>

  <script src="<?= e(appUrl('/assets/js/api.js')) ?>"></script>
  <script src="<?= e(appUrl('/assets/js/ui.js')) ?>"></script>
  <?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
    <?php foreach ($extraScripts as $scriptPath): ?>
      <script src="<?= e(appUrl($scriptPath)) ?>"></script>
    <?php endforeach; ?>
  <?php endif; ?>
</body>
</html>
