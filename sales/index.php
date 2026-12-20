<?php
/**
 * Sales Management — Sales List, Filters & Revenue Summary
 */

declare(strict_types=1);

$pageTitle = 'Sales & Invoices';
$activePage = 'sales';
require_once dirname(__DIR__) . '/includes/header.php';

$search        = trim((string) ($_GET['search'] ?? ''));
$paymentMethod = (string) ($_GET['payment_method'] ?? '');
$dateFrom      = (string) ($_GET['date_from'] ?? '');
$dateTo        = (string) ($_GET['date_to'] ?? '');
$page          = max(1, (int) ($_GET['page'] ?? 1));
$perPage       = 15;

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(s.invoice_number LIKE ? OR s.customer_name LIKE ? OR s.notes LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
if (in_array($paymentMethod, ['cash', 'card', 'bank_transfer', 'mobile_payment', 'other'], true)) {
    $where[] = 's.payment_method = ?';
    $params[] = $paymentMethod;
}
if ($dateFrom !== '' && is_valid_date($dateFrom)) {
    $where[] = 's.sale_date >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '' && is_valid_date($dateTo)) {
    $where[] = 's.sale_date <= ?';
    $params[] = $dateTo;
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM sales s {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT s.*, u.full_name AS created_by_name,
           (SELECT COUNT(*) FROM sale_items si WHERE si.sale_id = s.id) AS item_count,
           (SELECT COALESCE(SUM(si.quantity), 0) FROM sale_items si WHERE si.sale_id = s.id) AS total_units
    FROM sales s
    LEFT JOIN users u ON u.id = s.created_by
    {$whereSql}
    ORDER BY s.sale_date DESC, s.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$sales = $stmt->fetchAll();

$sumStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS invoice_count,
        COALESCE(SUM(subtotal), 0) AS total_subtotal,
        COALESCE(SUM(discount), 0) AS total_discount,
        COALESCE(SUM(grand_total), 0) AS total_revenue
    FROM sales s
    {$whereSql}
");
$sumStmt->execute($params);
$summary = $sumStmt->fetch();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Sales &amp; Invoices</h2>
        <p class="text-muted small mb-0">Confirmed sales automatically deduct inventory stock and generate printable invoices.</p>
    </div>
    <a href="<?= e(url('sales/create.php')) ?>" class="btn btn-primary btn-sm">
        <i class="fa-solid fa-plus me-1"></i> Create Sale
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Invoices</div>
                <div class="stat-value"><?= number_format((int) $summary['invoice_count']) ?></div>
            </div>
            <div class="stat-icon green"><i class="fa-solid fa-file-invoice-dollar"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Gross Subtotal</div>
                <div class="stat-value fs-4"><?= e(format_currency($summary['total_subtotal'])) ?></div>
            </div>
            <div class="stat-icon teal"><i class="fa-solid fa-receipt"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total Discounts</div>
                <div class="stat-value fs-4 text-warning"><?= e(format_currency($summary['total_discount'])) ?></div>
            </div>
            <div class="stat-icon amber"><i class="fa-solid fa-percent"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Net Revenue</div>
                <div class="stat-value fs-4 text-emerald"><?= e(format_currency($summary['total_revenue'])) ?></div>
            </div>
            <div class="stat-icon emerald"><i class="fa-solid fa-sack-dollar"></i></div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="ims-card mb-4">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('sales/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?= e($search) ?>" placeholder="Invoice #, Customer Name, Notes...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Payment Method</label>
                <select class="form-select form-select-sm" name="payment_method">
                    <option value="">All Methods</option>
                    <option value="cash" <?= $paymentMethod === 'cash' ? 'selected' : '' ?>>Cash</option>
                    <option value="card" <?= $paymentMethod === 'card' ? 'selected' : '' ?>>Card</option>
                    <option value="bank_transfer" <?= $paymentMethod === 'bank_transfer' ? 'selected' : '' ?>>Bank Transfer</option>
                    <option value="mobile_payment" <?= $paymentMethod === 'mobile_payment' ? 'selected' : '' ?>>Mobile Payment</option>
                    <option value="other" <?= $paymentMethod === 'other' ? 'selected' : '' ?>>Other</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Date From</label>
                <input type="date" class="form-control form-control-sm" name="date_from" value="<?= e($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Date To</label>
                <input type="date" class="form-control form-control-sm" name="date_to" value="<?= e($dateTo) ?>">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                <a href="<?= e(url('sales/index.php')) ?>" class="btn btn-light border btn-sm" title="Reset"><i class="fa-solid fa-rotate-left"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Sales Table -->
<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>Invoice #</th>
                    <th>Customer</th>
                    <th>Sale Date</th>
                    <th class="text-end">Items / Units</th>
                    <th class="text-end">Subtotal</th>
                    <th class="text-end">Discount</th>
                    <th class="text-end">Grand Total</th>
                    <th>Payment</th>
                    <th class="text-end">Invoice</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-5">No sales recorded for this selection.</td></tr>
                <?php else: ?>
                    <?php foreach ($sales as $s): ?>
                        <tr>
                            <td class="fw-bold">
                                <a href="<?= e(url('sales/invoice.php?id=' . (int) $s['id'])) ?>" class="text-decoration-none text-primary-green">
                                    <?= e($s['invoice_number']) ?>
                                </a>
                            </td>
                            <td>
                                <?php if (!empty($s['customer_id'])): ?>
                                    <a href="<?= e(url('customers/index.php?view=' . (int) $s['customer_id'])) ?>" class="text-decoration-none text-dark fw-semibold">
                                        <?= e($s['customer_name']) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="fw-semibold"><?= e($s['customer_name']) ?></span>
                                    <span class="badge badge-soft-secondary ms-1" style="font-size: 0.68rem;">Walk-in</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-nowrap"><?= e(format_date($s['sale_date'])) ?></td>
                            <td class="text-end small"><?= (int) $s['item_count'] ?> / <strong><?= number_format((int) $s['total_units']) ?></strong></td>
                            <td class="text-end small"><?= e(format_currency($s['subtotal'])) ?></td>
                            <td class="text-end small text-muted"><?= e(format_currency($s['discount'])) ?></td>
                            <td class="text-end fw-bold text-emerald"><?= e(format_currency($s['grand_total'])) ?></td>
                            <td><span class="badge badge-soft-info text-capitalize"><?= e(str_replace('_', ' ', $s['payment_method'])) ?></span></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('sales/invoice.php?id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="fa-solid fa-print me-1"></i> Invoice
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="p-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?></span>
            <?= render_pagination($page, $totalPages, $_GET) ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

