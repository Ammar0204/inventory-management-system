<?php
/**
 * Stock Management — Stock Overview & Quick Controls
 */

declare(strict_types=1);

$pageTitle = 'Stock Overview';
$activePage = 'stock';
require_once dirname(__DIR__) . '/includes/header.php';

$search = trim((string) ($_GET['search'] ?? ''));
$filter = (string) ($_GET['filter'] ?? '');

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
if ($filter === 'low') {
    $where[] = 'p.quantity > 0 AND p.quantity <= p.min_stock_level';
} elseif ($filter === 'out') {
    $where[] = 'p.quantity <= 0';
} elseif ($filter === 'healthy') {
    $where[] = 'p.quantity > p.min_stock_level';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT p.id, p.sku, p.name, p.quantity, p.min_stock_level, p.purchase_price, p.selling_price, p.updated_at,
           c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    {$whereSql}
    ORDER BY p.quantity ASC, p.name ASC
");
$stmt->execute($params);
$items = $stmt->fetchAll();

$totals = $pdo->query("
    SELECT
        COALESCE(SUM(quantity), 0) AS total_qty,
        SUM(CASE WHEN quantity > min_stock_level THEN 1 ELSE 0 END) AS healthy_cnt,
        SUM(CASE WHEN quantity > 0 AND quantity <= min_stock_level THEN 1 ELSE 0 END) AS low_cnt,
        SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END) AS out_cnt
    FROM products
")->fetch();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Stock Control Center</h2>
        <p class="text-muted small mb-0">Every stock update is transactionally locked and logged in Stock History.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('stock/stock-in.php')) ?>" class="btn btn-success btn-sm">
            <i class="fa-solid fa-arrow-down-short-wide me-1"></i> Stock In
        </a>
        <a href="<?= e(url('stock/stock-out.php')) ?>" class="btn btn-danger btn-sm">
            <i class="fa-solid fa-arrow-up-wide-short me-1"></i> Stock Out
        </a>
        <a href="<?= e(url('stock/adjustment.php')) ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-sliders me-1"></i> Stock Adjustment
        </a>
        <a href="<?= e(url('stock/history.php')) ?>" class="btn btn-light border btn-sm">
            <i class="fa-solid fa-clock-rotate-left me-1"></i> History Log
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total Units</div>
                <div class="stat-value"><?= number_format((int) $totals['total_qty']) ?></div>
            </div>
            <div class="stat-icon green"><i class="fa-solid fa-cubes"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">In Stock</div>
                <div class="stat-value text-success"><?= number_format((int) $totals['healthy_cnt']) ?></div>
            </div>
            <div class="stat-icon emerald"><i class="fa-solid fa-check"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Low Stock</div>
                <div class="stat-value text-warning"><?= number_format((int) $totals['low_cnt']) ?></div>
            </div>
            <div class="stat-icon amber"><i class="fa-solid fa-triangle-exclamation"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Out of Stock</div>
                <div class="stat-value text-danger"><?= number_format((int) $totals['out_cnt']) ?></div>
            </div>
            <div class="stat-icon red"><i class="fa-solid fa-ban"></i></div>
        </div>
    </div>
</div>

<div class="ims-card mb-3">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('stock/index.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" class="form-control" name="search" value="<?= e($search) ?>" placeholder="Search by product name, SKU, or barcode...">
                </div>
            </div>
            <div class="col-md-3">
                <select class="form-select form-select-sm" name="filter">
                    <option value="">All Stock Levels</option>
                    <option value="healthy" <?= $filter === 'healthy' ? 'selected' : '' ?>>In Stock</option>
                    <option value="low" <?= $filter === 'low' ? 'selected' : '' ?>>Low Stock</option>
                    <option value="out" <?= $filter === 'out' ? 'selected' : '' ?>>Out of Stock</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                <a href="<?= e(url('stock/index.php')) ?>" class="btn btn-light border btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product Name</th>
                    <th>Category</th>
                    <th class="text-end">Available</th>
                    <th class="text-end">Min Level</th>
                    <th class="text-end">Stock Value</th>
                    <th>Status</th>
                    <th class="text-end">Quick Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-5">No products match this filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <?php $st = stock_status((int) $item['quantity'], (int) $item['min_stock_level']); ?>
                        <tr>
                            <td><code><?= e($item['sku']) ?></code></td>
                            <td>
                                <a href="<?= e(url('products/view.php?id=' . (int) $item['id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                                    <?= e($item['name']) ?>
                                </a>
                            </td>
                            <td class="small text-muted"><?= e($item['category_name']) ?></td>
                            <td class="text-end fw-bold"><?= number_format((int) $item['quantity']) ?></td>
                            <td class="text-end text-muted"><?= (int) $item['min_stock_level'] ?></td>
                            <td class="text-end fw-semibold"><?= e(format_currency((int) $item['quantity'] * (float) $item['purchase_price'])) ?></td>
                            <td><span class="badge badge-soft-<?= e($st['badge']) ?>"><?= e($st['label']) ?></span></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('stock/stock-in.php?product_id=' . (int) $item['id'])) ?>" class="btn btn-sm btn-outline-success" title="Stock In">
                                    <i class="fa-solid fa-plus"></i>
                                </a>
                                <a href="<?= e(url('stock/stock-out.php?product_id=' . (int) $item['id'])) ?>" class="btn btn-sm btn-outline-danger" title="Stock Out">
                                    <i class="fa-solid fa-minus"></i>
                                </a>
                                <a href="<?= e(url('stock/adjustment.php?product_id=' . (int) $item['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Adjust Stock">
                                    <i class="fa-solid fa-sliders"></i>
                                </a>
                                <a href="<?= e(url('stock/history.php?product_id=' . (int) $item['id'])) ?>" class="btn btn-sm btn-light border" title="History">
                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

