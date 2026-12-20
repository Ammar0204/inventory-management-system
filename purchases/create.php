<?php
/**
 * Purchase Management — Create Multi-Product Purchase Order
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$errors = [];

$defaultRef = generate_reference($pdo, 'purchases', 'reference_number', 'PO');
$form = [
    'reference_number' => $defaultRef,
    'supplier_id'      => '',
    'purchase_date'    => date('Y-m-d'),
    'status'           => 'pending',
    'notes'            => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('purchases/create.php');

    $form['reference_number'] = trim((string) ($_POST['reference_number'] ?? ''));
    $form['supplier_id']      = trim((string) ($_POST['supplier_id'] ?? ''));
    $form['purchase_date']    = trim((string) ($_POST['purchase_date'] ?? ''));
    $form['status']           = trim((string) ($_POST['status'] ?? 'pending'));
    $form['notes']            = trim((string) ($_POST['notes'] ?? ''));

    $productIds = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $unitCosts  = $_POST['unit_cost'] ?? [];

    if ($form['reference_number'] === '') {
        $errors[] = 'Purchase reference number is required.';
    }
    if ((int) $form['supplier_id'] <= 0) {
        $errors[] = 'Please select a supplier.';
    }
    if (!is_valid_date($form['purchase_date'])) {
        $errors[] = 'Please provide a valid purchase date.';
    }
    if (!in_array($form['status'], ['pending', 'received'], true)) {
        $errors[] = 'Invalid initial purchase status.';
    }

    $items = [];
    $grandTotal = 0.0;

    if (!is_array($productIds) || count($productIds) === 0) {
        $errors[] = 'Please add at least one product to the purchase.';
    } else {
        for ($i = 0; $i < count($productIds); $i++) {
            $pid = (int) ($productIds[$i] ?? 0);
            $qty = filter_var($quantities[$i] ?? '', FILTER_VALIDATE_INT);
            $cost = isset($unitCosts[$i]) && is_numeric($unitCosts[$i]) ? (float) $unitCosts[$i] : -1;

            if ($pid <= 0 && ($qty === false || $qty === 0)) {
                continue;
            }
            if ($pid <= 0) {
                $errors[] = 'Row #' . ($i + 1) . ': Please select a valid product.';
                continue;
            }
            if ($qty === false || $qty <= 0) {
                $errors[] = 'Row #' . ($i + 1) . ': Quantity must be greater than zero.';
                continue;
            }
            if ($cost < 0) {
                $errors[] = 'Row #' . ($i + 1) . ': Unit cost must be 0 or greater.';
                continue;
            }

            $lineTotal = round($qty * $cost, 2);
            $grandTotal += $lineTotal;
            $items[] = [
                'product_id' => $pid,
                'quantity'   => (int) $qty,
                'unit_cost'  => round($cost, 2),
                'line_total' => $lineTotal,
            ];
        }
    }

    if (empty($items) && empty($errors)) {
        $errors[] = 'Please add at least one valid product row.';
    }

    // Check reference uniqueness
    if (empty($errors)) {
        $chk = $pdo->prepare('SELECT id FROM purchases WHERE reference_number = ? LIMIT 1');
        $chk->execute([$form['reference_number']]);
        if ($chk->fetch()) {
            $errors[] = 'Reference number "' . $form['reference_number'] . '" already exists.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $userId = (int) current_user()['id'];
            $isReceived = $form['status'] === 'received';

            $insPo = $pdo->prepare(
                'INSERT INTO purchases (reference_number, supplier_id, purchase_date, status, total_amount, notes, created_by, received_by, received_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insPo->execute([
                $form['reference_number'],
                (int) $form['supplier_id'],
                $form['purchase_date'],
                $form['status'],
                round($grandTotal, 2),
                $form['notes'] !== '' ? $form['notes'] : null,
                $userId,
                $isReceived ? $userId : null,
                $isReceived ? date('Y-m-d H:i:s') : null,
            ]);

            $purchaseId = (int) $pdo->lastInsertId();
            $insItem = $pdo->prepare(
                'INSERT INTO purchase_items (purchase_id, product_id, quantity, unit_cost, line_total) VALUES (?, ?, ?, ?, ?)'
            );

            foreach ($items as $it) {
                $insItem->execute([
                    $purchaseId,
                    $it['product_id'],
                    $it['quantity'],
                    $it['unit_cost'],
                    $it['line_total'],
                ]);

                // ONLY increase stock when status is 'received'
                if ($isReceived) {
                    record_stock_movement($pdo, $it['product_id'], 'purchase', $it['quantity'], [
                        'unit_price'       => $it['unit_cost'],
                        'supplier_id'      => (int) $form['supplier_id'],
                        'reason'           => 'Purchase received',
                        'reference_number' => $form['reference_number'],
                        'notes'            => $form['notes'],
                        'transaction_date' => $form['purchase_date'],
                        'user_id'          => $userId,
                    ]);
                }
            }

            $supNameStmt = $pdo->prepare('SELECT name FROM suppliers WHERE id = ?');
            $supNameStmt->execute([(int) $form['supplier_id']]);
            $supName = (string) ($supNameStmt->fetchColumn() ?: 'Supplier');
            create_notification(
                $pdo,
                'new_purchase',
                'New Purchase (' . ucfirst($form['status']) . '): ' . $form['reference_number'],
                sprintf('Purchase %s for %s from %s (%s).', $form['reference_number'], format_currency($grandTotal), $supName, ucfirst($form['status'])),
                'purchases/view.php?id=' . $purchaseId
            );

            log_activity(
                $pdo,
                'create_purchase',
                'purchases',
                sprintf('Created purchase %s (%s) totaling %s with %d line(s).', $form['reference_number'], $form['status'], format_currency($grandTotal), count($items))
            );

            $pdo->commit();

            $msg = $isReceived
                ? "Purchase {$form['reference_number']} created and stock received."
                : "Purchase {$form['reference_number']} saved as Pending. Stock will increase once received.";
            set_flash('success', $msg);
            redirect('purchases/view.php?id=' . $purchaseId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[IMS Create Purchase Error] ' . $e->getMessage());
            $errors[] = 'Failed to create purchase: ' . $e->getMessage();
        }
    }
}

$suppliers = $pdo->query('SELECT id, name, company_name FROM suppliers ORDER BY name ASC')->fetchAll();
$products  = $pdo->query('SELECT id, sku, name, purchase_price, quantity FROM products ORDER BY name ASC')->fetchAll();

$pageTitle = 'Create Purchase';
$activePage = 'purchases';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Create Purchase Order</h2>
        <p class="text-muted small mb-0">Add one or more products. Stock increases only when marked as Received.</p>
    </div>
    <a href="<?= e(url('purchases/index.php')) ?>" class="btn btn-light border btn-sm">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Purchases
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

<form method="POST" action="<?= e(url('purchases/create.php')) ?>" id="purchaseForm">
    <?= csrf_field() ?>
    <div class="ims-card mb-4">
        <div class="ims-card-header">
            <h3 class="ims-card-title"><i class="fa-solid fa-file-invoice text-emerald"></i> Order Details</h3>
        </div>
        <div class="ims-card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label for="reference_number" class="form-label fw-semibold">Reference Number <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="reference_number" name="reference_number" value="<?= e($form['reference_number']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label for="supplier_id" class="form-label fw-semibold">Supplier <span class="text-danger">*</span></label>
                    <select class="form-select" id="supplier_id" name="supplier_id" required>
                        <option value="">-- Select Supplier --</option>
                        <?php foreach ($suppliers as $sup): ?>
                            <option value="<?= (int) $sup['id'] ?>" <?= (string) $form['supplier_id'] === (string) $sup['id'] ? 'selected' : '' ?>>
                                <?= e($sup['name']) ?> (<?= e($sup['company_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="purchase_date" class="form-label fw-semibold">Purchase Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" id="purchase_date" name="purchase_date" value="<?= e($form['purchase_date']) ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label fw-semibold">Initial Status <span class="text-danger">*</span></label>
                    <select class="form-select" id="status" name="status" required>
                        <option value="pending" <?= $form['status'] === 'pending' ? 'selected' : '' ?>>Pending (Receive Later)</option>
                        <option value="received" <?= $form['status'] === 'received' ? 'selected' : '' ?>>Received (Update Stock Now)</option>
                    </select>
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label fw-semibold">Notes</label>
                    <input type="text" class="form-control" id="notes" name="notes" value="<?= e($form['notes']) ?>" placeholder="Shipping terms, warehouse receiving notes...">
                </div>
            </div>
        </div>
    </div>

    <div class="ims-card mb-4">
        <div class="ims-card-header">
            <h3 class="ims-card-title"><i class="fa-solid fa-boxes-stacked text-emerald"></i> Purchase Line Items</h3>
            <button type="button" class="btn btn-sm btn-outline-primary" id="addPurchaseRowBtn">
                <i class="fa-solid fa-plus me-1"></i> Add Product Row
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-ims" id="purchaseItemsTable">
                <thead>
                    <tr>
                        <th style="min-width: 260px;">Product</th>
                        <th style="width: 130px;">Quantity</th>
                        <th style="width: 160px;">Unit Cost (<?= e(CURRENCY_SYMBOL) ?>)</th>
                        <th class="text-end" style="width: 160px;">Line Total</th>
                        <th style="width: 60px;"></th>
                    </tr>
                </thead>
                <tbody id="purchaseItemsBody"></tbody>
                <tfoot>
                    <tr class="table-light">
                        <td colspan="3" class="text-end fw-bold fs-6">Grand Total:</td>
                        <td class="text-end fw-bold fs-5 text-primary-green" id="purchaseGrandTotal"><?= e(CURRENCY_SYMBOL) ?>0.00</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= e(url('purchases/index.php')) ?>" class="btn btn-light border">Cancel</a>
        <button type="submit" class="btn btn-primary px-4 fw-semibold">
            <i class="fa-solid fa-floppy-disk me-1"></i> Save Purchase Order
        </button>
    </div>
</form>

<?php
$productsJson = json_encode($products, JSON_UNESCAPED_UNICODE);
$currencyJson = json_encode(CURRENCY_SYMBOL);

$extraScripts = <<<HTML
<script>
(function () {
    const products = {$productsJson};
    const currency = {$currencyJson};
    const tbody = document.getElementById('purchaseItemsBody');
    const grandTotalEl = document.getElementById('purchaseGrandTotal');

    function buildOptions() {
        let html = '<option value="">-- Select Product --</option>';
        products.forEach(function (p) {
            html += '<option value="' + p.id + '" data-cost="' + p.purchase_price + '">'
                + p.name.replace(/</g, '&lt;') + ' (' + p.sku.replace(/</g, '&lt;') + ') — Stock: ' + p.quantity + '</option>';
        });
        return html;
    }
    const productOptionsHtml = buildOptions();

    function recalc() {
        let total = 0;
        tbody.querySelectorAll('tr').forEach(function (tr) {
            const qty = parseFloat(tr.querySelector('.row-qty').value) || 0;
            const cost = parseFloat(tr.querySelector('.row-cost').value) || 0;
            const line = Math.max(0, qty * cost);
            tr.querySelector('.row-total').textContent = currency + line.toFixed(2);
            total += line;
        });
        grandTotalEl.textContent = currency + total.toFixed(2);
    }

    function addRow() {
        const tr = document.createElement('tr');
        tr.innerHTML =
            '<td><select class="form-select form-select-sm row-product" name="product_id[]" required>' + productOptionsHtml + '</select></td>' +
            '<td><input type="number" class="form-control form-control-sm row-qty" name="quantity[]" min="1" step="1" value="1" required></td>' +
            '<td><input type="number" class="form-control form-control-sm row-cost" name="unit_cost[]" min="0" step="0.01" value="0.00" required></td>' +
            '<td class="text-end fw-semibold row-total">' + currency + '0.00</td>' +
            '<td class="text-end"><button type="button" class="btn btn-sm btn-light border text-danger btn-remove-row" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>';

        const sel = tr.querySelector('.row-product');
        const costInput = tr.querySelector('.row-cost');
        sel.addEventListener('change', function () {
            const opt = sel.options[sel.selectedIndex];
            if (opt && opt.dataset.cost) {
                costInput.value = parseFloat(opt.dataset.cost).toFixed(2);
                recalc();
            }
        });
        tr.querySelector('.row-qty').addEventListener('input', recalc);
        costInput.addEventListener('input', recalc);
        tr.querySelector('.btn-remove-row').addEventListener('click', function () {
            if (tbody.querySelectorAll('tr').length > 1) {
                tr.remove();
                recalc();
            }
        });

        tbody.appendChild(tr);
        recalc();
    }

    document.getElementById('addPurchaseRowBtn').addEventListener('click', addRow);
    addRow();
})();
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>
