<?php
/**
 * Product Management — View Product Details & Stock History
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT p.*, c.name AS category_name, s.name AS supplier_name, s.company_name AS supplier_company, s.phone AS supplier_phone
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN suppliers s ON s.id = p.supplier_id
    WHERE p.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    set_flash('danger', 'Product not found.');
    redirect('products/index.php');
}

$pageTitle = 'Product Details';
$activePage = 'products';
require_once dirname(__DIR__) . '/includes/header.php';

$st = stock_status((int) $product['quantity'], (int) $product['min_stock_level']);
$purchaseValue = (int) $product['quantity'] * (float) $product['purchase_price'];
$sellingValue  = (int) $product['quantity'] * (float) $product['selling_price'];
$unitProfit    = (float) $product['selling_price'] - (float) $product['purchase_price'];
$marginPct     = (float) $product['selling_price'] > 0 ? ($unitProfit / (float) $product['selling_price']) * 100 : 0;

$txStmt = $pdo->prepare("
    SELECT st.*, u.full_name AS user_name
    FROM stock_transactions st
    LEFT JOIN users u ON u.id = st.user_id
    WHERE st.product_id = ?
    ORDER BY st.transaction_date DESC, st.id DESC
    LIMIT 20
");
$txStmt->execute([$id]);
$transactions = $txStmt->fetchAll();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0"><?= e($product['name']) ?></h2>
        <p class="text-muted small mb-0">
            SKU: <code><?= e($product['sku']) ?></code>
            <?php if (!empty($product['barcode'])): ?>&bull; Barcode: <code><?= e($product['barcode']) ?></code><?php endif; ?>
            &bull; <span class="badge badge-soft-<?= e($st['badge']) ?>"><?= e($st['label']) ?></span>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('stock/stock-in.php?product_id=' . $id)) ?>" class="btn btn-sm btn-success">
            <i class="fa-solid fa-arrow-down me-1"></i> Stock In
        </a>
        <a href="<?= e(url('stock/stock-out.php?product_id=' . $id)) ?>" class="btn btn-sm btn-outline-danger">
            <i class="fa-solid fa-arrow-up me-1"></i> Stock Out
        </a>
        <a href="<?= e(url('stock/adjustment.php?product_id=' . $id)) ?>" class="btn btn-sm btn-outline-primary">
            <i class="fa-solid fa-sliders me-1"></i> Adjust
        </a>
        <a href="<?= e(url('products/edit.php?id=' . $id)) ?>" class="btn btn-sm btn-primary">
            <i class="fa-regular fa-pen-to-square me-1"></i> Edit
        </a>
        <a href="<?= e(url('products/index.php')) ?>" class="btn btn-sm btn-light border">Back</a>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="ims-card h-100">
            <div class="ims-card-body text-center">
                <img src="<?= e(product_image_url($product['image'])) ?>" alt="<?= e($product['name']) ?>" class="product-detail-img mb-3">
                <div class="row g-2 text-start small mt-2">
                    <div class="col-6 text-muted">Product ID</div>
                    <div class="col-6 fw-semibold text-end">#<?= (int) $product['id'] ?></div>
                    <div class="col-6 text-muted">Category</div>
                    <div class="col-6 fw-semibold text-end"><?= e($product['category_name']) ?></div>
                    <div class="col-6 text-muted">Supplier</div>
                    <div class="col-6 fw-semibold text-end"><?= e($product['supplier_name'] ?: '—') ?></div>
                    <div class="col-6 text-muted">Created Date</div>
                    <div class="col-6 text-end"><?= e(format_datetime($product['created_at'])) ?></div>
                    <div class="col-6 text-muted">Last Updated</div>
                    <div class="col-6 text-end"><?= e(format_datetime($product['updated_at'])) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-md-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Available Qty</div>
                        <div class="stat-value"><?= number_format((int) $product['quantity']) ?></div>
                        <div class="stat-sub">Min: <?= (int) $product['min_stock_level'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-md-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Purchase Price</div>
                        <div class="stat-value fs-5"><?= e(format_currency($product['purchase_price'])) ?></div>
                        <div class="stat-sub">Unit cost</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-md-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Selling Price</div>
                        <div class="stat-value fs-5 text-emerald"><?= e(format_currency($product['selling_price'])) ?></div>
                        <div class="stat-sub">Margin: <?= number_format($marginPct, 1) ?>%</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-md-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Stock Value</div>
                        <div class="stat-value fs-5 text-primary-green"><?= e(format_currency($purchaseValue)) ?></div>
                        <div class="stat-sub">Retail: <?= e(format_currency($sellingValue)) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="ims-card mb-3">
            <div class="ims-card-header">
                <h3 class="ims-card-title"><i class="fa-solid fa-align-left text-emerald"></i> Description</h3>
            </div>
            <div class="ims-card-body">
                <?= $product['description'] ? nl2br(e($product['description'])) : '<span class="text-muted">No description provided.</span>' ?>
            </div>
        </div>

        <div class="ims-card">
            <div class="ims-card-header">
                <h3 class="ims-card-title"><i class="fa-solid fa-clock-rotate-left text-emerald"></i> Stock Transaction History</h3>
                <a href="<?= e(url('stock/history.php?product_id=' . $id)) ?>" class="btn btn-sm btn-light border">Full Log</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ims">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Prev &rarr; New</th>
                            <th>Reference</th>
                            <th>Reason / Notes</th>
                            <th>User</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transactions)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No stock transactions recorded for this product.</td></tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $tx): ?>
                                <?php
                                $badgeClass = match ($tx['transaction_type']) {
                                    'stock_in', 'purchase' => 'badge-soft-success',
                                    'stock_out', 'sale'    => 'badge-soft-danger',
                                    default                => 'badge-soft-info',
                                };
                                $qtyLabel = match ($tx['transaction_type']) {
                                    'stock_in', 'purchase' => '+' . (int) $tx['quantity'],
                                    'stock_out', 'sale'    => '-' . (int) $tx['quantity'],
                                    default                => ((int) $tx['quantity'] >= 0 ? '+' : '') . (int) $tx['quantity'],
                                };
                                ?>
                                <tr>
                                    <td class="small text-nowrap"><?= e(format_datetime($tx['transaction_date'])) ?></td>
                                    <td><span class="badge <?= $badgeClass ?>"><?= e(ucwords(str_replace('_', ' ', $tx['transaction_type']))) ?></span></td>
                                    <td class="text-end fw-bold"><?= e($qtyLabel) ?></td>
                                    <td class="text-end small"><?= (int) $tx['previous_stock'] ?> &rarr; <strong><?= (int) $tx['new_stock'] ?></strong></td>
                                    <td class="small"><code><?= e($tx['reference_number'] ?: '—') ?></code></td>
                                    <td class="small"><?= e($tx['reason'] ?: ($tx['notes'] ?: '—')) ?></td>
                                    <td class="small text-muted"><?= e($tx['user_name'] ?: 'System') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
