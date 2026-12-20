<?php
/**
 * Sales Management — Printable Sales Invoice
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT s.*, c.phone AS customer_phone, c.email AS customer_email, c.address AS customer_address,
           u.full_name AS cashier_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    LEFT JOIN users u ON u.id = s.created_by
    WHERE s.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$sale = $stmt->fetch();

if (!$sale) {
    set_flash('danger', 'Invoice not found.');
    redirect('sales/index.php');
}

$pageTitle = 'Invoice ' . $sale['invoice_number'];
$activePage = 'sales';
require_once dirname(__DIR__) . '/includes/header.php';

$itemStmt = $pdo->prepare("
    SELECT si.*, p.sku, p.name AS product_name
    FROM sale_items si
    JOIN products p ON p.id = si.product_id
    WHERE si.sale_id = ?
    ORDER BY si.id ASC
");
$itemStmt->execute([$id]);
$items = $itemStmt->fetchAll();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Invoice <?= e($sale['invoice_number']) ?></h2>
        <p class="text-muted small mb-0">Recorded on <?= e(format_datetime($sale['created_at'])) ?></p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="fa-solid fa-print me-1"></i> Print Invoice
        </button>
        <a href="<?= e(url('sales/create.php')) ?>" class="btn btn-outline-primary btn-sm">
            <i class="fa-solid fa-plus me-1"></i> New Sale
        </a>
        <a href="<?= e(url('sales/index.php')) ?>" class="btn btn-light border btn-sm">Back to Sales</a>
    </div>
</div>

<div class="invoice-box mx-auto" style="max-width: 900px;">
    <!-- Header -->
    <div class="row align-items-start pb-4 mb-4 border-bottom">
        <div class="col-sm-6">
            <div class="d-flex align-items-center gap-2 mb-2">
                <div class="sidebar-brand-icon" style="width: 40px; height: 40px;">
                    <i class="fa-solid fa-boxes-stacked"></i>
                </div>
                <div>
                    <h3 class="h5 fw-bold text-primary-green mb-0"><?= e(APP_NAME) ?></h3>
                    <div class="small text-muted">Official Sales Invoice</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 text-sm-end mt-3 mt-sm-0">
            <div class="text-uppercase fw-bold text-emerald small">Sales Invoice</div>
            <div class="h4 fw-bold text-dark mb-1"><?= e($sale['invoice_number']) ?></div>
            <div class="small text-muted">Sale Date: <strong class="text-dark"><?= e(format_date($sale['sale_date'])) ?></strong></div>
            <div class="small text-muted">Payment Method: <strong class="text-dark text-capitalize"><?= e(str_replace('_', ' ', $sale['payment_method'])) ?></strong></div>
        </div>
    </div>

    <!-- Bill To & Meta -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6">
            <div class="text-uppercase small fw-bold text-muted mb-1">Bill To</div>
            <div class="fw-bold fs-6"><?= e($sale['customer_name']) ?></div>
            <?php if (!empty($sale['customer_phone'])): ?>
                <div class="small text-muted">Phone: <?= e($sale['customer_phone']) ?></div>
            <?php endif; ?>
            <?php if (!empty($sale['customer_email'])): ?>
                <div class="small text-muted">Email: <?= e($sale['customer_email']) ?></div>
            <?php endif; ?>
            <?php if (!empty($sale['customer_address'])): ?>
                <div class="small text-muted"><?= e($sale['customer_address']) ?></div>
            <?php endif; ?>
        </div>
        <div class="col-sm-6 text-sm-end">
            <div class="text-uppercase small fw-bold text-muted mb-1">Processed By</div>
            <div class="fw-semibold"><?= e($sale['cashier_name'] ?: 'System') ?></div>
            <div class="small text-muted">Issued: <?= e(format_datetime($sale['created_at'])) ?></div>
            <span class="badge badge-soft-success mt-1">PAID</span>
        </div>
    </div>

    <!-- Items Table -->
    <div class="table-responsive mb-4">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>#</th>
                    <th>SKU</th>
                    <th>Product Description</th>
                    <th class="text-end">Qty</th>
                    <th class="text-end">Unit Price</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php $totalQty = 0; foreach ($items as $idx => $it): $totalQty += (int) $it['quantity']; ?>
                    <tr>
                        <td class="text-muted"><?= $idx + 1 ?></td>
                        <td><code><?= e($it['sku']) ?></code></td>
                        <td class="fw-semibold"><?= e($it['product_name']) ?></td>
                        <td class="text-end"><?= number_format((int) $it['quantity']) ?></td>
                        <td class="text-end"><?= e(format_currency($it['selling_price'])) ?></td>
                        <td class="text-end fw-semibold"><?= e(format_currency($it['line_total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Totals -->
    <div class="row justify-content-between align-items-end">
        <div class="col-md-6 mb-3 mb-md-0">
            <?php if (!empty($sale['notes'])): ?>
                <div class="p-3 bg-light rounded small">
                    <strong>Notes:</strong> <?= nl2br(e($sale['notes'])) ?>
                </div>
            <?php endif; ?>
            <div class="small text-muted mt-3">
                Total Quantity: <strong><?= number_format($totalQty) ?> unit(s)</strong><br>
                Thank you for your business!
            </div>
        </div>
        <div class="col-md-5">
            <div class="p-3 bg-light rounded">
                <div class="d-flex justify-content-between py-1 small">
                    <span class="text-muted">Subtotal</span>
                    <strong><?= e(format_currency($sale['subtotal'])) ?></strong>
                </div>
                <div class="d-flex justify-content-between py-1 small">
                    <span class="text-muted">Discount</span>
                    <strong class="text-danger">-<?= e(format_currency($sale['discount'])) ?></strong>
                </div>
                <hr class="my-2">
                <div class="d-flex justify-content-between py-1">
                    <span class="fw-bold fs-6 text-primary-green">Grand Total</span>
                    <strong class="fs-5 text-primary-green"><?= e(format_currency($sale['grand_total'])) ?></strong>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
