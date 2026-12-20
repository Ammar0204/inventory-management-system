<?php
/**
 * Stock Management — Complete Stock Transaction History
 */

declare(strict_types=1);

$pageTitle = 'Stock History';
$activePage = 'stock-history';
require_once dirname(__DIR__) . '/includes/header.php';

$search    = trim((string) ($_GET['search'] ?? ''));
$productId = (int) ($_GET['product_id'] ?? 0);
$type      = (string) ($_GET['type'] ?? '');
$dateFrom  = (string) ($_GET['date_from'] ?? '');
$dateTo    = (string) ($_GET['date_to'] ?? '');
$page      = max(1, (int) ($_GET['page'] ?? 1));
$perPage   = 20;

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR st.reference_number LIKE ? OR st.reason LIKE ? OR st.notes LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($productId > 0) {
    $where[] = 'st.product_id = ?';
    $params[] = $productId;
}
if (in_array($type, ['stock_in', 'stock_out', 'adjustment', 'purchase', 'sale'], true)) {
    $where[] = 'st.transaction_type = ?';
    $params[] = $type;
}
if ($dateFrom !== '' && is_valid_date($dateFrom)) {
    $where[] = 'DATE(st.transaction_date) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '' && is_valid_date($dateTo)) {
    $where[] = 'DATE(st.transaction_date) <= ?';
    $params[] = $dateTo;
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM stock_transactions st
    JOIN products p ON p.id = st.product_id
    {$whereSql}
");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT st.*, p.name AS product_name, p.sku, u.full_name AS user_name, s.name AS supplier_name
    FROM stock_transactions st
    JOIN products p ON p.id = st.product_id
    LEFT JOIN users u ON u.id = st.user_id
    LEFT JOIN suppliers s ON s.id = st.supplier_id
    {$whereSql}
    ORDER BY st.transaction_date DESC, st.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$products = $pdo->query('SELECT id, sku, name FROM products ORDER BY name ASC')->fetchAll();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Stock Transaction History</h2>
        <p class="text-muted small mb-0">Complete immutable ledger of <?= number_format($totalRows) ?> stock movement(s).</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('stock/stock-in.php')) ?>" class="btn btn-success btn-sm"><i class="fa-solid fa-plus me-1"></i> Stock In</a>
        <a href="<?= e(url('stock/stock-out.php')) ?>" class="btn btn-danger btn-sm"><i class="fa-solid fa-minus me-1"></i> Stock Out</a>
        <a href="<?= e(url('stock/adjustment.php')) ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-sliders me-1"></i> Adjust</a>
    </div>
</div>

<!-- Filter Bar -->
<div class="ims-card mb-4">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('stock/history.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?= e($search) ?>" placeholder="Product, SKU, Reference, Reason...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Product</label>
                <select class="form-select form-select-sm" name="product_id">
                    <option value="0">All Products</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= $productId === (int) $p['id'] ? 'selected' : '' ?>>
                            <?= e($p['name']) ?> (<?= e($p['sku']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Type</label>
                <select class="form-select form-select-sm" name="type">
                    <option value="">All Types</option>
                    <option value="stock_in" <?= $type === 'stock_in' ? 'selected' : '' ?>>Stock In</option>
                    <option value="stock_out" <?= $type === 'stock_out' ? 'selected' : '' ?>>Stock Out</option>
                    <option value="adjustment" <?= $type === 'adjustment' ? 'selected' : '' ?>>Adjustment</option>
                    <option value="purchase" <?= $type === 'purchase' ? 'selected' : '' ?>>Purchase</option>
                    <option value="sale" <?= $type === 'sale' ? 'selected' : '' ?>>Sale</option>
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
            <div class="col-12 d-flex gap-2 justify-content-end">
                <a href="<?= e(url('stock/history.php')) ?>" class="btn btn-light border btn-sm">Reset</a>
                <button type="submit" class="btn btn-primary btn-sm">Filter History</button>
            </div>
        </form>
    </div>
</div>

<!-- Transactions Table -->
<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>Tx ID</th>
                    <th>Product</th>
                    <th>Type</th>
                    <th class="text-end">Quantity</th>
                    <th class="text-end">Previous</th>
                    <th class="text-end">New Stock</th>
                    <th>Reference</th>
                    <th>Reason / Notes</th>
                    <th>User</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                    <tr><td colspan="10" class="text-center text-muted py-5">No stock transactions found.</td></tr>
                <?php else: ?>
                    <?php foreach ($transactions as $tx): ?>
                        <?php
                        $badgeClass = match ($tx['transaction_type']) {
                            'stock_in', 'purchase' => 'badge-soft-success',
                            'stock_out', 'sale'    => 'badge-soft-danger',
                            default                => 'badge-soft-info',
                        };
                        $qtyDisplay = match ($tx['transaction_type']) {
                            'stock_in', 'purchase' => '+' . (int) $tx['quantity'],
                            'stock_out', 'sale'    => '-' . (int) $tx['quantity'],
                            default                => ((int) $tx['quantity'] >= 0 ? '+' : '') . (int) $tx['quantity'],
                        };
                        ?>
                        <tr>
                            <td class="text-muted small">#<?= (int) $tx['id'] ?></td>
                            <td>
                                <a href="<?= e(url('products/view.php?id=' . (int) $tx['product_id'])) ?>" class="fw-semibold text-decoration-none text-dark d-block">
                                    <?= e($tx['product_name']) ?>
                                </a>
                                <span class="small text-muted"><code><?= e($tx['sku']) ?></code></span>
                            </td>
                            <td><span class="badge <?= $badgeClass ?>"><?= e(ucwords(str_replace('_', ' ', $tx['transaction_type']))) ?></span></td>
                            <td class="text-end fw-bold"><?= e($qtyDisplay) ?></td>
                            <td class="text-end text-muted"><?= number_format((int) $tx['previous_stock']) ?></td>
                            <td class="text-end fw-bold text-primary-green"><?= number_format((int) $tx['new_stock']) ?></td>
                            <td class="small"><code><?= e($tx['reference_number'] ?: '—') ?></code></td>
                            <td class="small">
                                <div><?= e($tx['reason'] ?: '—') ?></div>
                                <?php if (!empty($tx['notes'])): ?>
                                    <div class="text-muted" style="font-size: 0.76rem;"><?= e($tx['notes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= e($tx['user_name'] ?: 'System') ?></td>
                            <td class="small text-nowrap text-muted"><?= e(format_datetime($tx['transaction_date'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="p-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalRows) ?> records)</span>
            <?= render_pagination($page, $totalPages, $_GET) ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

