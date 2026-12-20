<?php
/**
 * Stock Management — Stock Adjustment (Physical Count Reconciliation)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$errors = [];

$selectedProductId = (int) ($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
$defaultRef = generate_reference($pdo, 'stock_transactions', 'reference_number', 'ADJ');

$form = [
    'product_id'       => $selectedProductId > 0 ? (string) $selectedProductId : '',
    'actual_quantity'  => '',
    'reason'           => '',
    'reference_number' => $defaultRef,
    'transaction_date' => date('Y-m-d'),
    'notes'            => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('stock/adjustment.php');

    foreach ($form as $k => $v) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    $productId = (int) $form['product_id'];
    $actualQty = filter_var($form['actual_quantity'], FILTER_VALIDATE_INT);
    $reason    = $form['reason'];
    $refNum    = $form['reference_number'];
    $txDate    = $form['transaction_date'];
    $notes     = $form['notes'];

    if ($productId <= 0) {
        $errors[] = 'Please select a product.';
    }
    if ($actualQty === false || $actualQty < 0) {
        $errors[] = 'Actual quantity must be a whole number (0 or greater).';
    }
    if ($reason === '') {
        $errors[] = 'Please enter an adjustment reason.';
    }
    if (!is_valid_date($txDate)) {
        $errors[] = 'Please enter a valid date.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $res = record_stock_movement($pdo, $productId, 'adjustment', (int) $actualQty, [
                'reason'           => $reason,
                'reference_number' => $refNum !== '' ? $refNum : $defaultRef,
                'notes'            => $notes,
                'transaction_date' => $txDate,
            ]);

            $deltaStr = ($res['delta'] >= 0 ? '+' : '') . $res['delta'];
            log_activity(
                $pdo,
                'stock_adjustment',
                'stock',
                sprintf('Adjusted stock for %s (%s): %d -> %d (%s). Reason: %s', $res['product']['name'], $res['product']['sku'], $res['previous_stock'], $res['new_stock'], $deltaStr, $reason)
            );

            $pdo->commit();

            set_flash(
                'success',
                sprintf('Stock adjusted for "%s": %d → %d (%s).', $res['product']['name'], $res['previous_stock'], $res['new_stock'], $deltaStr)
            );
            redirect('stock/history.php?product_id=' . $productId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

$products = $pdo->query('SELECT id, sku, name, quantity FROM products ORDER BY name ASC')->fetchAll();

$pageTitle = 'Stock Adjustment';
$activePage = 'adjustment';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Stock Adjustment</h2>
        <p class="text-muted small mb-0">Reconcile physical cycle counts against recorded system inventory with a permanent audit trail.</p>
    </div>
    <a href="<?= e(url('stock/index.php')) ?>" class="btn btn-light border btn-sm">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Stock Overview
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger border-0 shadow-sm">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="ims-card">
            <div class="ims-card-header">
                <h3 class="ims-card-title"><i class="fa-solid fa-sliders text-emerald"></i> Discrepancy Reconciliation</h3>
            </div>
            <div class="ims-card-body">
                <form method="POST" action="<?= e(url('stock/adjustment.php')) ?>">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="product_id" class="form-label fw-semibold">Select Product <span class="text-danger">*</span></label>
                            <select class="form-select" id="product_id" name="product_id" required>
                                <option value="">-- Choose a Product --</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"
                                            data-stock="<?= (int) $p['quantity'] ?>"
                                            <?= (string) $form['product_id'] === (string) $p['id'] ? 'selected' : '' ?>>
                                        <?= e($p['name']) ?> (<?= e($p['sku']) ?>) — System Stock: <?= (int) $p['quantity'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="actual_quantity" class="form-label fw-semibold">Actual Counted Qty <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="actual_quantity" name="actual_quantity" min="0" step="1" value="<?= e($form['actual_quantity']) ?>" required placeholder="e.g. 12">
                        </div>

                        <div class="col-md-6">
                            <label for="reason" class="form-label fw-semibold">Adjustment Reason <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="reason" name="reason" list="adjReasons" value="<?= e($form['reason']) ?>" required placeholder="e.g. Physical audit variance">
                            <datalist id="adjReasons">
                                <option value="Physical Inventory Cycle Count">
                                <option value="Damaged Units Discovered">
                                <option value="Misplaced Stock Recovered">
                                <option value="Shrinkage / Loss Correction">
                                <option value="Data Entry Discrepancy Correction">
                            </datalist>
                        </div>

                        <div class="col-md-3">
                            <label for="reference_number" class="form-label fw-semibold">Reference Number</label>
                            <input type="text" class="form-control" id="reference_number" name="reference_number" value="<?= e($form['reference_number']) ?>">
                        </div>

                        <div class="col-md-3">
                            <label for="transaction_date" class="form-label fw-semibold">Adjustment Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="transaction_date" name="transaction_date" value="<?= e($form['transaction_date']) ?>" required>
                        </div>

                        <div class="col-12">
                            <label for="notes" class="form-label fw-semibold">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Provide audit details or supervisor sign-off notes..."><?= e($form['notes']) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="fa-solid fa-check-double me-1"></i> Save Adjustment
                        </button>
                        <a href="<?= e(url('stock/index.php')) ?>" class="btn btn-light border">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="ims-card">
            <div class="ims-card-header">
                <h3 class="ims-card-title"><i class="fa-solid fa-scale-balanced text-emerald"></i> Variance Summary</h3>
            </div>
            <div class="ims-card-body">
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">System Stock</span>
                    <strong id="adjSystem">—</strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Actual Count</span>
                    <strong id="adjActual">—</strong>
                </div>
                <div class="d-flex justify-content-between py-2">
                    <span class="fw-semibold">Variance (Delta)</span>
                    <strong class="fs-5" id="adjDelta">—</strong>
                </div>
                <div class="alert alert-light border small mt-3 mb-0">
                    <i class="fa-solid fa-bell text-emerald me-1"></i>
                    All stock adjustments automatically create an audit log entry and system notification.
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const prodSel = document.getElementById('product_id');
    const actualInput = document.getElementById('actual_quantity');

    function syncVariance() {
        const opt = prodSel.options[prodSel.selectedIndex];
        if (!opt || !opt.value) {
            document.getElementById('adjSystem').textContent = '—';
            document.getElementById('adjActual').textContent = '—';
            document.getElementById('adjDelta').textContent = '—';
            return;
        }
        const sys = parseInt(opt.dataset.stock || '0', 10);
        document.getElementById('adjSystem').textContent = sys + ' units';

        if (actualInput.value === '') {
            document.getElementById('adjActual').textContent = '—';
            document.getElementById('adjDelta').textContent = '—';
            return;
        }
        const act = Math.max(0, parseInt(actualInput.value, 10) || 0);
        const diff = act - sys;
        document.getElementById('adjActual').textContent = act + ' units';
        const deltaEl = document.getElementById('adjDelta');
        deltaEl.textContent = (diff > 0 ? '+' : '') + diff + ' units';
        deltaEl.className = 'fs-5 ' + (diff > 0 ? 'text-success' : (diff < 0 ? 'text-danger' : 'text-muted'));
    }

    prodSel.addEventListener('change', syncVariance);
    actualInput.addEventListener('input', syncVariance);
    syncVariance();
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>

