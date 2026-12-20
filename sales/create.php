<?php
/**
 * Sales Management — Create Multi-Product Sale (Row-Locked Stock Validation & Auto Deduction)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$errors = [];

$defaultInvoice = generate_reference($pdo, 'sales', 'invoice_number', 'INV');
$preCustomerId  = (int) ($_GET['customer_id'] ?? 0);

$form = [
    'invoice_number' => $defaultInvoice,
    'customer_id'    => $preCustomerId > 0 ? (string) $preCustomerId : '',
    'customer_name'  => '',
    'sale_date'      => date('Y-m-d'),
    'discount'       => '0.00',
    'payment_method' => 'cash',
    'notes'          => '',
];

if ($preCustomerId > 0) {
    $cStmt = $pdo->prepare('SELECT name FROM customers WHERE id = ?');
    $cStmt->execute([$preCustomerId]);
    $form['customer_name'] = (string) ($cStmt->fetchColumn() ?: '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('sales/create.php');

    $form['invoice_number'] = trim((string) ($_POST['invoice_number'] ?? ''));
    $form['customer_id']    = trim((string) ($_POST['customer_id'] ?? ''));
    $form['customer_name']  = trim((string) ($_POST['customer_name'] ?? ''));
    $form['sale_date']      = trim((string) ($_POST['sale_date'] ?? ''));
    $form['discount']       = trim((string) ($_POST['discount'] ?? '0'));
    $form['payment_method'] = trim((string) ($_POST['payment_method'] ?? 'cash'));
    $form['notes']          = trim((string) ($_POST['notes'] ?? ''));

    $customerId = $form['customer_id'] !== '' ? (int) $form['customer_id'] : null;
    if ($customerId !== null && $form['customer_name'] === '') {
        $cs = $pdo->prepare('SELECT name FROM customers WHERE id = ?');
        $cs->execute([$customerId]);
        $form['customer_name'] = (string) ($cs->fetchColumn() ?: '');
    }

    $discount = is_numeric($form['discount']) ? (float) $form['discount'] : -1;

    if ($form['invoice_number'] === '') {
        $errors[] = 'Invoice number is required.';
    }
    if ($form['customer_name'] === '') {
        $errors[] = 'Please select a customer or enter a customer name.';
    }
    if (!is_valid_date($form['sale_date'])) {
        $errors[] = 'Please enter a valid sale date.';
    }
    if ($discount < 0) {
        $errors[] = 'Discount cannot be negative.';
    }
    if (!in_array($form['payment_method'], ['cash', 'card', 'bank_transfer', 'mobile_payment', 'other'], true)) {
        $errors[] = 'Invalid payment method.';
    }

    $productIds = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $prices     = $_POST['selling_price'] ?? [];

    $items = [];
    $subtotal = 0.0;

    if (!is_array($productIds) || count($productIds) === 0) {
        $errors[] = 'Please add at least one product to the sale.';
    } else {
        for ($i = 0; $i < count($productIds); $i++) {
            $pid   = (int) ($productIds[$i] ?? 0);
            $qty   = filter_var($quantities[$i] ?? '', FILTER_VALIDATE_INT);
            $price = isset($prices[$i]) && is_numeric($prices[$i]) ? (float) $prices[$i] : -1;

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
            if ($price < 0) {
                $errors[] = 'Row #' . ($i + 1) . ': Selling price cannot be negative.';
                continue;
            }

            $lineTotal = round($qty * $price, 2);
            $subtotal += $lineTotal;
            $items[] = [
                'product_id'    => $pid,
                'quantity'      => (int) $qty,
                'selling_price' => round($price, 2),
                'line_total'    => $lineTotal,
            ];
        }
    }

    if (empty($items) && empty($errors)) {
        $errors[] = 'Please add at least one valid product row.';
    }
    if ($discount > $subtotal && empty($errors)) {
        $errors[] = 'Discount cannot exceed the subtotal (' . format_currency($subtotal) . ').';
    }

    if (empty($errors)) {
        $chkInv = $pdo->prepare('SELECT id FROM sales WHERE invoice_number = ? LIMIT 1');
        $chkInv->execute([$form['invoice_number']]);
        if ($chkInv->fetch()) {
            $errors[] = 'Invoice number "' . $form['invoice_number'] . '" already exists.';
        }
    }

    if (empty($errors)) {
        $grandTotal = round($subtotal - $discount, 2);
        try {
            $pdo->beginTransaction();

            $userId = (int) current_user()['id'];
            $insSale = $pdo->prepare(
                'INSERT INTO sales (invoice_number, customer_id, customer_name, sale_date, subtotal, discount, grand_total, payment_method, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insSale->execute([
                $form['invoice_number'],
                $customerId,
                $form['customer_name'],
                $form['sale_date'],
                round($subtotal, 2),
                round($discount, 2),
                $grandTotal,
                $form['payment_method'],
                $form['notes'] !== '' ? $form['notes'] : null,
                $userId,
            ]);

            $saleId = (int) $pdo->lastInsertId();
            $insItem = $pdo->prepare(
                'INSERT INTO sale_items (sale_id, product_id, quantity, selling_price, line_total) VALUES (?, ?, ?, ?, ?)'
            );

            // Lock products in ascending ID order to avoid deadlocks and verify cumulative stock if duplicate product rows exist
            $sortedItems = $items;
            usort($sortedItems, static fn(array $a, array $b): int => $a['product_id'] <=> $b['product_id']);

            foreach ($sortedItems as $it) {
                $insItem->execute([
                    $saleId,
                    $it['product_id'],
                    $it['quantity'],
                    $it['selling_price'],
                    $it['line_total'],
                ]);

                // Atomic row-locked deduction — throws RuntimeException and rolls back entire sale if insufficient stock
                record_stock_movement($pdo, $it['product_id'], 'sale', $it['quantity'], [
                    'unit_price'       => $it['selling_price'],
                    'reason'           => 'Customer sale',
                    'reference_number' => $form['invoice_number'],
                    'notes'            => 'Sold to ' . $form['customer_name'],
                    'transaction_date' => $form['sale_date'],
                    'user_id'          => $userId,
                ]);
            }

            create_notification(
                $pdo,
                'new_sale',
                'New Sale Recorded: ' . $form['invoice_number'],
                sprintf('Invoice %s for %s recorded for %s.', $form['invoice_number'], format_currency($grandTotal), $form['customer_name']),
                'sales/invoice.php?id=' . $saleId
            );

            log_activity(
                $pdo,
                'create_sale',
                'sales',
                sprintf('Recorded sale %s for %s totaling %s (%d item row(s)).', $form['invoice_number'], $form['customer_name'], format_currency($grandTotal), count($items))
            );

            $pdo->commit();

            set_flash('success', "Sale {$form['invoice_number']} confirmed and inventory stock deducted.");
            redirect('sales/invoice.php?id=' . $saleId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

$customers = $pdo->query('SELECT id, name, phone FROM customers ORDER BY name ASC')->fetchAll();
$products  = $pdo->query('SELECT id, sku, name, selling_price, quantity FROM products ORDER BY name ASC')->fetchAll();

$pageTitle = 'Create Sale';
$activePage = 'sales';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Create New Sale</h2>
        <p class="text-muted small mb-0">Build a customer invoice. Stock is validated and deducted atomically upon confirmation.</p>
    </div>
    <a href="<?= e(url('sales/index.php')) ?>" class="btn btn-light border btn-sm">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Sales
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

<form method="POST" action="<?= e(url('sales/create.php')) ?>" id="saleForm">
    <?= csrf_field() ?>
    <div class="ims-card mb-4">
        <div class="ims-card-header">
            <h3 class="ims-card-title"><i class="fa-solid fa-receipt text-emerald"></i> Invoice &amp; Customer Details</h3>
        </div>
        <div class="ims-card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label for="invoice_number" class="form-label fw-semibold">Invoice Number <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="invoice_number" name="invoice_number" value="<?= e($form['invoice_number']) ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="customer_id" class="form-label fw-semibold">Saved Customer</label>
                    <select class="form-select" id="customer_id" name="customer_id">
                        <option value="">-- Walk-In / Custom --</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" data-name="<?= e($c['name']) ?>" <?= (string) $form['customer_id'] === (string) $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?> (<?= e($c['phone']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="customer_name" class="form-label fw-semibold">Customer Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="customer_name" name="customer_name" value="<?= e($form['customer_name']) ?>" placeholder="Walk-in or selected customer" required>
                </div>
                <div class="col-md-3">
                    <label for="sale_date" class="form-label fw-semibold">Sale Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" id="sale_date" name="sale_date" value="<?= e($form['sale_date']) ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="payment_method" class="form-label fw-semibold">Payment Method <span class="text-danger">*</span></label>
                    <select class="form-select" id="payment_method" name="payment_method" required>
                        <option value="cash" <?= $form['payment_method'] === 'cash' ? 'selected' : '' ?>>Cash</option>
                        <option value="card" <?= $form['payment_method'] === 'card' ? 'selected' : '' ?>>Card</option>
                        <option value="bank_transfer" <?= $form['payment_method'] === 'bank_transfer' ? 'selected' : '' ?>>Bank Transfer</option>
                        <option value="mobile_payment" <?= $form['payment_method'] === 'mobile_payment' ? 'selected' : '' ?>>Mobile Payment</option>
                        <option value="other" <?= $form['payment_method'] === 'other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                <div class="col-md-9">
                    <label for="notes" class="form-label fw-semibold">Notes</label>
                    <input type="text" class="form-control" id="notes" name="notes" value="<?= e($form['notes']) ?>" placeholder="Optional delivery or payment notes...">
                </div>
            </div>
        </div>
    </div>

    <div class="ims-card mb-4">
        <div class="ims-card-header">
            <h3 class="ims-card-title"><i class="fa-solid fa-cart-shopping text-emerald"></i> Sale Line Items</h3>
            <button type="button" class="btn btn-sm btn-outline-primary" id="addSaleRowBtn">
                <i class="fa-solid fa-plus me-1"></i> Add Product
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-ims" id="saleItemsTable">
                <thead>
                    <tr>
                        <th style="min-width: 260px;">Product</th>
                        <th class="text-center" style="width: 110px;">Available</th>
                        <th style="width: 120px;">Quantity</th>
                        <th style="width: 150px;">Selling Price (<?= e(CURRENCY_SYMBOL) ?>)</th>
                        <th class="text-end" style="width: 150px;">Line Total</th>
                        <th style="width: 55px;"></th>
                    </tr>
                </thead>
                <tbody id="saleItemsBody"></tbody>
            </table>
        </div>
        <div class="p-3 border-top bg-light">
            <div class="row justify-content-end">
                <div class="col-md-5 col-lg-4">
                    <div class="d-flex justify-content-between py-1">
                        <span class="text-muted">Subtotal</span>
                        <strong id="saleSubtotal"><?= e(CURRENCY_SYMBOL) ?>0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-1">
                        <label for="discount" class="text-muted mb-0">Discount (<?= e(CURRENCY_SYMBOL) ?>)</label>
                        <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end" style="width: 130px;" id="discount" name="discount" value="<?= e($form['discount']) ?>">
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between py-1">
                        <span class="fw-bold fs-6">Grand Total</span>
                        <strong class="fs-5 text-primary-green" id="saleGrandTotal"><?= e(CURRENCY_SYMBOL) ?>0.00</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-danger d-none" id="saleStockWarning">
        <i class="fa-solid fa-triangle-exclamation me-1"></i>
        One or more selected products exceed available stock. Please adjust quantities before confirming.
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= e(url('sales/index.php')) ?>" class="btn btn-light border">Cancel</a>
        <button type="submit" class="btn btn-primary px-4 fw-semibold" id="confirmSaleBtn">
            <i class="fa-solid fa-check-circle me-1"></i> Confirm Sale &amp; Generate Invoice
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
    const tbody = document.getElementById('saleItemsBody');
    const subtotalEl = document.getElementById('saleSubtotal');
    const discountInput = document.getElementById('discount');
    const grandTotalEl = document.getElementById('saleGrandTotal');
    const warningEl = document.getElementById('saleStockWarning');
    const submitBtn = document.getElementById('confirmSaleBtn');
    const custSelect = document.getElementById('customer_id');
    const custNameInput = document.getElementById('customer_name');

    custSelect.addEventListener('change', function () {
        const opt = custSelect.options[custSelect.selectedIndex];
        if (opt && opt.dataset.name) {
            custNameInput.value = opt.dataset.name;
        }
    });

    function buildOptions() {
        let html = '<option value="">-- Select Product --</option>';
        products.forEach(function (p) {
            const disabled = parseInt(p.quantity, 10) <= 0 ? ' disabled' : '';
            const stockTag = parseInt(p.quantity, 10) <= 0 ? ' [OUT OF STOCK]' : ' — Avail: ' + p.quantity;
            html += '<option value="' + p.id + '" data-price="' + p.selling_price + '" data-stock="' + p.quantity + '"' + disabled + '>'
                + p.name.replace(/</g, '&lt;') + ' (' + p.sku.replace(/</g, '&lt;') + ')' + stockTag + '</option>';
        });
        return html;
    }
    const productOptionsHtml = buildOptions();

    function recalc() {
        let subtotal = 0;
        let hasStockError = false;
        const requestedByProduct = {};

        tbody.querySelectorAll('tr').forEach(function (tr) {
            const sel = tr.querySelector('.row-product');
            const qtyInput = tr.querySelector('.row-qty');
            const priceInput = tr.querySelector('.row-price');
            const opt = sel.options[sel.selectedIndex];

            const pid = sel.value;
            const avail = opt && opt.dataset.stock ? parseInt(opt.dataset.stock, 10) : 0;
            const qty = Math.max(0, parseInt(qtyInput.value, 10) || 0);
            const price = Math.max(0, parseFloat(priceInput.value) || 0);

            if (pid) {
                requestedByProduct[pid] = (requestedByProduct[pid] || 0) + qty;
                if (requestedByProduct[pid] > avail) {
                    hasStockError = true;
                    qtyInput.classList.add('is-invalid');
                } else {
                    qtyInput.classList.remove('is-invalid');
                }
            } else {
                qtyInput.classList.remove('is-invalid');
            }

            const line = qty * price;
            tr.querySelector('.row-total').textContent = currency + line.toFixed(2);
            subtotal += line;
        });

        const disc = Math.max(0, parseFloat(discountInput.value) || 0);
        const grand = Math.max(0, subtotal - disc);

        subtotalEl.textContent = currency + subtotal.toFixed(2);
        grandTotalEl.textContent = currency + grand.toFixed(2);

        if (hasStockError) {
            warningEl.classList.remove('d-none');
            submitBtn.disabled = true;
        } else {
            warningEl.classList.add('d-none');
            submitBtn.disabled = false;
        }
    }

    function addRow() {
        const tr = document.createElement('tr');
        tr.innerHTML =
            '<td><select class="form-select form-select-sm row-product" name="product_id[]" required>' + productOptionsHtml + '</select></td>' +
            '<td class="text-center"><span class="badge bg-soft-emerald row-avail">—</span></td>' +
            '<td><input type="number" class="form-control form-control-sm row-qty" name="quantity[]" min="1" step="1" value="1" required></td>' +
            '<td><input type="number" class="form-control form-control-sm row-price" name="selling_price[]" min="0" step="0.01" value="0.00" required></td>' +
            '<td class="text-end fw-semibold row-total">' + currency + '0.00</td>' +
            '<td class="text-end"><button type="button" class="btn btn-sm btn-light border text-danger btn-remove-row"><i class="fa-solid fa-xmark"></i></button></td>';

        const sel = tr.querySelector('.row-product');
        const availBadge = tr.querySelector('.row-avail');
        const qtyInput = tr.querySelector('.row-qty');
        const priceInput = tr.querySelector('.row-price');

        sel.addEventListener('change', function () {
            const opt = sel.options[sel.selectedIndex];
            if (opt && opt.value) {
                availBadge.textContent = opt.dataset.stock;
                qtyInput.max = opt.dataset.stock;
                priceInput.value = parseFloat(opt.dataset.price || '0').toFixed(2);
            } else {
                availBadge.textContent = '—';
                qtyInput.removeAttribute('max');
            }
            recalc();
        });

        qtyInput.addEventListener('input', recalc);
        priceInput.addEventListener('input', recalc);
        tr.querySelector('.btn-remove-row').addEventListener('click', function () {
            if (tbody.querySelectorAll('tr').length > 1) {
                tr.remove();
                recalc();
            }
        });

        tbody.appendChild(tr);
        recalc();
    }

    discountInput.addEventListener('input', recalc);
    document.getElementById('addSaleRowBtn').addEventListener('click', addRow);
    addRow();
})();
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>

