<?php
/**
 * Stock Management — Stock Out (Prevents Negative Stock with Row Locking)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$errors = [];

$selectedProductId = (int) ($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
$defaultRef = generate_reference($pdo, 'stock_transactions', 'reference_number', 'OUT');

$form = [
    'product_id'       => $selectedProductId > 0 ? (string) $selectedProductId : '',
    'quantity'         => '',
    'reason'           => '',
    'reference_number' => $defaultRef,
    'transaction_date' => date('Y-m-d'),
    'notes'            => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('stock/stock-out.php');

    foreach ($form as $k => $v) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    $productId = (int) $form['product_id'];
    $quantity  = filter_var($form['quantity'], FILTER_VALIDATE_INT);
    $reason    = $form['reason'];
    $refNum    = $form['reference_number'];
    $txDate    = $form['transaction_date'];
    $notes     = $form['notes'];

    if ($productId <= 0) {
        $errors[] = 'Please select a product.';
    }
    if ($quantity === false || $quantity <= 0) {
        $errors[] = 'Quantity must be a positive whole number greater than zero.';
    }
    if ($reason === '') {
        $errors[] = 'Please provide a reason for removing stock.';
    }
    if (!is_valid_date($txDate)) {
        $errors[] = 'Please enter a valid transaction date.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $res = record_stock_movement($pdo, $productId, 'stock_out', (int) $quantity, [
                'reason'           => $reason,
                'reference_number' => $refNum !== '' ? $refNum : $defaultRef,
                'notes'            => $notes,
                'transaction_date' => $txDate,
            ]);

            log_activity(
                $pdo,
                'stock_out',
                'stock',
                sprintf('Stock Out -%d units for %s (%s). Reason: %s. Stock: %d -> %d.', $quantity, $res['product']['name'], $res['product']['sku'], $reason, $res['previous_stock'], $res['new_stock'])
            );

            $pdo->commit();

            set_flash('success', sprintf('Removed %d unit(s) from "%s". Remaining stock: %d.', $quantity, $res['product']['name'], $res['new_stock']));
            redirect('stock/history.php?product_id=' . $productId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

$products = $pdo->query('SELECT id, sku, name, quantity, min_stock_level FROM products ORDER BY name ASC')->fetchAll();

$pageTitle = 'Stock Out';
$activePage = 'stock-out';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Record Stock Out</h2>
        <p class="text-muted small mb-0">Deduct stock for internal usage, damaged goods, returns, or transfers. Negative stock is prevented.</p>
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
                <h3 class="ims-card-title"><i class="fa-solid fa-arrow-up-wide-short text-danger"></i> Outgoing Stock Details</h3>
            </div>
            <div class="ims-card-body">
                <form method="POST" action="<?= e(url('stock/stock-out.php')) ?>">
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
                                        <?= e($p['name']) ?> (<?= e($p['sku']) ?>) — Available: <?= (int) $p['quantity'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="quantity" class="form-label fw-semibold">Quantity to Remove <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="quantity" name="quantity" min="1" step="1" value="<?= e($form['quantity']) ?>" required placeholder="e.g. 5">
                        </div>

                        <div class="col-md-6">
                            <label for="reason" class="form-label fw-semibold">Reason <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="reason" name="reason" list="stockOutReasons" value="<?= e($form['reason']) ?>" required placeholder="e.g. Internal Use, Damaged, Return to Vendor">
                            <datalist id="stockOutReasons">
                                <option value="Internal Department Issue">
                                <option value="Damaged / Defective Write-Off">
                                <option value="Returned to Supplier">
                                <option value="Sample / Promotional Issue">
                                <option value="Expired Goods Removal">
                            </datalist>
                        </div>

                        <div class="col-md-3">
                            <label for="reference_number" class="form-label fw-semibold">Reference Number</label>
                            <input type="text" class="form-control" id="reference_number" name="reference_number" value="<?= e($form['reference_number']) ?>">
                        </div>

                        <div class="col-md-3">
                            <label for="transaction_date" class="form-label fw-semibold">Transaction Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="transaction_date" name="transaction_date" value="<?= e($form['transaction_date']) ?>" required>
                        </div>

                        <div class="col-12">
                            <label for="notes" class="form-label fw-semibold">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Additional context or authorization details..."><?= e($form['notes']) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-danger px-4 fw-semibold" id="submitStockOutBtn">
                            <i class="fa-solid fa-minus me-1"></i> Confirm Stock Out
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
                <h3 class="ims-card-title"><i class="fa-solid fa-shield-halved text-emerald"></i> Availability Check</h3>
            </div>
            <div class="ims-card-body">
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Available Stock</span>
                    <strong id="previewCurrent">—</strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Outgoing Quantity</span>
                    <strong class="text-danger" id="previewSub">-0</strong>
                </div>
                <div class="d-flex justify-content-between py-2">
                    <span class="fw-semibold">Remaining Stock</span>
                    <strong class="fs-5" id="previewNew">—</strong>
                </div>
                <div class="alert alert-danger small mt-3 mb-0 d-none" id="insufficientAlert">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    Quantity exceeds available stock. Negative stock is not permitted.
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
    const qtyInput = document.getElementById('quantity');
    const alertBox = document.getElementById('insufficientAlert');
    const submitBtn = document.getElementById('submitStockOutBtn');

    function syncPreview() {
        const opt = prodSel.options[prodSel.selectedIndex];
        if (!opt || !opt.value) {
            document.getElementById('previewCurrent').textContent = '—';
            document.getElementById('previewSub').textContent = '-0';
            document.getElementById('previewNew').textContent = '—';
            alertBox.classList.add('d-none');
            submitBtn.disabled = false;
            return;
        }
        const curr = parseInt(opt.dataset.stock || '0', 10);
        const sub = Math.max(0, parseInt(qtyInput.value || '0', 10) || 0);
        const rem = curr - sub;
        document.getElementById('previewCurrent').textContent = curr + ' units';
        document.getElementById('previewSub').textContent = '-' + sub + ' units';
        document.getElementById('previewNew').textContent = rem + ' units';
        qtyInput.max = curr;

        if (rem < 0) {
            alertBox.classList.remove('d-none');
            document.getElementById('previewNew').className = 'fs-5 text-danger';
            submitBtn.disabled = true;
        } else {
            alertBox.classList.add('d-none');
            document.getElementById('previewNew').className = 'fs-5 text-primary-green';
            submitBtn.disabled = false;
        }
    }

    prodSel.addEventListener('change', syncPreview);
    qtyInput.addEventListener('input', syncPreview);
    syncPreview();
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>

