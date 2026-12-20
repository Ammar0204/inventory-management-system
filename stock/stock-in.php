<?php
/**
 * Stock Management — Stock In
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$errors = [];

$selectedProductId = (int) ($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
$defaultRef = generate_reference($pdo, 'stock_transactions', 'reference_number', 'IN');

$form = [
    'product_id'       => $selectedProductId > 0 ? (string) $selectedProductId : '',
    'quantity'         => '',
    'purchase_price'   => '',
    'supplier_id'      => '',
    'reference_number' => $defaultRef,
    'transaction_date' => date('Y-m-d'),
    'notes'            => '',
    'update_cost'      => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('stock/stock-in.php');

    foreach ($form as $k => $v) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    $productId  = (int) $form['product_id'];
    $quantity   = filter_var($form['quantity'], FILTER_VALIDATE_INT);
    $unitPrice  = $form['purchase_price'] !== '' ? (is_numeric($form['purchase_price']) ? (float) $form['purchase_price'] : -1) : null;
    $supplierId = $form['supplier_id'] !== '' ? (int) $form['supplier_id'] : null;
    $refNum     = $form['reference_number'];
    $txDate     = $form['transaction_date'];
    $notes      = $form['notes'];
    $updateCost = !empty($_POST['update_cost']);

    if ($productId <= 0) {
        $errors[] = 'Please select a product.';
    }
    if ($quantity === false || $quantity <= 0) {
        $errors[] = 'Quantity must be a positive whole number greater than zero.';
    }
    if ($unitPrice !== null && $unitPrice < 0) {
        $errors[] = 'Purchase price cannot be negative.';
    }
    if (!is_valid_date($txDate)) {
        $errors[] = 'Please enter a valid transaction date.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $res = record_stock_movement($pdo, $productId, 'stock_in', (int) $quantity, [
                'unit_price'       => $unitPrice,
                'supplier_id'      => $supplierId,
                'reason'           => 'Manual Stock In',
                'reference_number' => $refNum !== '' ? $refNum : $defaultRef,
                'notes'            => $notes,
                'transaction_date' => $txDate,
            ]);

            if ($updateCost && $unitPrice !== null && $unitPrice >= 0) {
                $pdo->prepare('UPDATE products SET purchase_price = ? WHERE id = ?')->execute([$unitPrice, $productId]);
            }

            log_activity(
                $pdo,
                'stock_in',
                'stock',
                sprintf('Stock In +%d units for %s (%s). Stock: %d -> %d. Ref: %s', $quantity, $res['product']['name'], $res['product']['sku'], $res['previous_stock'], $res['new_stock'], $refNum)
            );

            $pdo->commit();

            set_flash('success', sprintf('Added %d unit(s) to "%s". New stock: %d.', $quantity, $res['product']['name'], $res['new_stock']));
            redirect('stock/history.php?product_id=' . $productId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

$products  = $pdo->query('SELECT id, sku, name, quantity, purchase_price, supplier_id FROM products ORDER BY name ASC')->fetchAll();
$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name ASC')->fetchAll();

$pageTitle = 'Stock In';
$activePage = 'stock-in';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Record Stock In</h2>
        <p class="text-muted small mb-0">Add incoming inventory units with supplier reference and audit logging.</p>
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
                <h3 class="ims-card-title"><i class="fa-solid fa-arrow-down-short-wide text-success"></i> Incoming Stock Details</h3>
            </div>
            <div class="ims-card-body">
                <form method="POST" action="<?= e(url('stock/stock-in.php')) ?>">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="product_id" class="form-label fw-semibold">Select Product <span class="text-danger">*</span></label>
                            <select class="form-select" id="product_id" name="product_id" required>
                                <option value="">-- Choose a Product --</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"
                                            data-stock="<?= (int) $p['quantity'] ?>"
                                            data-cost="<?= e($p['purchase_price']) ?>"
                                            data-supplier="<?= (int) ($p['supplier_id'] ?? 0) ?>"
                                            <?= (string) $form['product_id'] === (string) $p['id'] ? 'selected' : '' ?>>
                                        <?= e($p['name']) ?> (<?= e($p['sku']) ?>) — Current: <?= (int) $p['quantity'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="quantity" class="form-label fw-semibold">Quantity to Add <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="quantity" name="quantity" min="1" step="1" value="<?= e($form['quantity']) ?>" required placeholder="e.g. 25">
                        </div>

                        <div class="col-md-4">
                            <label for="purchase_price" class="form-label fw-semibold">Unit Purchase Price</label>
                            <div class="input-group">
                                <span class="input-group-text"><?= e(CURRENCY_SYMBOL) ?></span>
                                <input type="number" step="0.01" min="0" class="form-control" id="purchase_price" name="purchase_price" value="<?= e($form['purchase_price']) ?>">
                            </div>
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" value="1" id="update_cost" name="update_cost">
                                <label class="form-check-label small text-muted" for="update_cost">Update product's default cost</label>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label for="supplier_id" class="form-label fw-semibold">Supplier</label>
                            <select class="form-select" id="supplier_id" name="supplier_id">
                                <option value="">-- Optional Supplier --</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?= (int) $s['id'] ?>" <?= (string) $form['supplier_id'] === (string) $s['id'] ? 'selected' : '' ?>>
                                        <?= e($s['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label for="transaction_date" class="form-label fw-semibold">Transaction Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="transaction_date" name="transaction_date" value="<?= e($form['transaction_date']) ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label for="reference_number" class="form-label fw-semibold">Reference Number</label>
                            <input type="text" class="form-control" id="reference_number" name="reference_number" value="<?= e($form['reference_number']) ?>" placeholder="e.g. IN-2026-0001">
                        </div>

                        <div class="col-12">
                            <label for="notes" class="form-label fw-semibold">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Delivery note, batch number, warehouse bay..."><?= e($form['notes']) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-success px-4 fw-semibold">
                            <i class="fa-solid fa-check me-1"></i> Confirm Stock In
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
                <h3 class="ims-card-title"><i class="fa-solid fa-calculator text-emerald"></i> Stock Preview</h3>
            </div>
            <div class="ims-card-body">
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Current Stock</span>
                    <strong id="previewCurrent">—</strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Incoming Quantity</span>
                    <strong class="text-success" id="previewAdd">+0</strong>
                </div>
                <div class="d-flex justify-content-between py-2">
                    <span class="fw-semibold">Projected New Stock</span>
                    <strong class="text-primary-green fs-5" id="previewNew">—</strong>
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
    const costInput = document.getElementById('purchase_price');
    const supSel = document.getElementById('supplier_id');

    function syncPreview(fillDefaults) {
        const opt = prodSel.options[prodSel.selectedIndex];
        if (!opt || !opt.value) {
            document.getElementById('previewCurrent').textContent = '—';
            document.getElementById('previewAdd').textContent = '+0';
            document.getElementById('previewNew').textContent = '—';
            return;
        }
        const curr = parseInt(opt.dataset.stock || '0', 10);
        const add = Math.max(0, parseInt(qtyInput.value || '0', 10) || 0);
        document.getElementById('previewCurrent').textContent = curr + ' units';
        document.getElementById('previewAdd').textContent = '+' + add + ' units';
        document.getElementById('previewNew').textContent = (curr + add) + ' units';

        if (fillDefaults) {
            if (opt.dataset.cost) costInput.value = opt.dataset.cost;
            if (opt.dataset.supplier && opt.dataset.supplier !== '0') supSel.value = opt.dataset.supplier;
        }
    }

    prodSel.addEventListener('change', () => syncPreview(true));
    qtyInput.addEventListener('input', () => syncPreview(false));
    syncPreview(!costInput.value);
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>

