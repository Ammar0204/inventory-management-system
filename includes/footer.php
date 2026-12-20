<?php
/**
 * Common Page Footer, Shared Confirmation Modal, and Scripts
 */

declare(strict_types=1);
?>
        </main>

        <footer class="app-footer no-print">
            <div>&copy; <?= date('Y') ?> <strong><?= e(APP_NAME) ?></strong>. All rights reserved.</div>
            <div>Database: <code>inventory_db</code> &bull; Signed in as <strong><?= e($currentUser['username'] ?? '') ?></strong></div>
        </footer>
    </div>
</div>

<!-- Shared Confirmation Modal -->
<div class="modal fade" id="imsConfirmModal" tabindex="-1" aria-labelledby="imsConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold text-primary-green" id="imsConfirmTitle">Confirm Action</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="imsConfirmMessage">
                Are you sure you want to proceed?
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="imsConfirmActionBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/script.js')) ?>"></script>
<?php if (!empty($extraScripts)) { echo $extraScripts; } ?>
</body>
</html>

