<?php
/**
 * Product Management — List, Search & Filter Products
 */

declare(strict_types=1);

$pageTitle = 'Products';
$activePage = 'products';
require_once dirname(__DIR__) . '/includes/header.php';

$search     = trim((string) ($_GET['search'] ?? ''));
$categoryId = (int) ($_GET['category_id'] ?? 0);
$supplierId = (int) ($_GET['supplier_id'] ?? 0);
$status     = (string) ($_GET['status'] ?? '');
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perPage    = 15;

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ? OR p.description LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($categoryId > 0) {
    $where[] = 'p.category_id = ?';
    $params[] = $categoryId;
}
if ($supplierId > 0) {
    $where[] = 'p.supplier_id = ?';
    $params[] = $supplierId;
}
if ($status === 'in') {
    $where[] = 'p.quantity > p.min_stock_level';
} elseif ($status === 'low') {
    $where[] = 'p.quantity > 0 AND p.quantity <= p.min_stock_level';
} elseif ($status === 'out') {
    $where[] = 'p.quantity <= 0';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Count total matching products
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM products p {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Fetch paginated products
$sql = "
    SELECT p.*, c.name AS category_name, s.name AS supplier_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN suppliers s ON s.id = p.supplier_id
    {$whereSql}
    ORDER BY p.created_at DESC, p.id DESC
    LIMIT {$perPage} OFFSET {$offset}
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Summary for filtered results
$sumStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(p.quantity), 0) AS total_units,
        COALESCE(SUM(p.quantity * p.purchase_price), 0) AS total_cost_value,
        COALESCE(SUM(p.quantity * p.selling_price), 0) AS total_sell_value
    FROM products p
    {$whereSql}
");
$sumStmt->execute($params);
$summary = $sumStmt->fetch();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$suppliers  = $pdo->query('SELECT id, name FROM suppliers ORDER BY name ASC')->fetchAll();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Product Catalog</h2>
        <p class="text-muted small mb-0">
            Showing <?= number_format($totalRows) ?> product(s) &bull;
            <?= number_format((int) $summary['total_units']) ?> total units &bull;
            Cost Value: <strong><?= e(format_currency($summary['total_cost_value'])) ?></strong> &bull;
            Retail Value: <strong class="text-emerald"><?= e(format_currency($summary['total_sell_value'])) ?></strong>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('stock/stock-in.php')) ?>" class="btn btn-outline-primary btn-sm">
            <i class="fa-solid fa-arrow-down me-1"></i> Stock In
        </a>
        <a href="<?= e(url('products/create.php')) ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-plus me-1"></i> Add Product
        </a>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="ims-card mb-4">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('products/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="search" class="form-label small fw-semibold mb-1">Search</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" class="form-control" id="search" name="search" value="<?= e($search) ?>" placeholder="Name, SKU, or Barcode...">
                </div>
            </div>
            <div class="col-md-2">
                <label for="category_id" class="form-label small fw-semibold mb-1">Category</label>
                <select class="form-select form-select-sm" id="category_id" name="category_id">
                    <option value="0">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="supplier_id" class="form-label small fw-semibold mb-1">Supplier</label>
                <select class="form-select form-select-sm" id="supplier_id" name="supplier_id">
                    <option value="0">All Suppliers</option>
                    <?php foreach ($suppliers as $sup): ?>
                        <option value="<?= (int) $sup['id'] ?>" <?= $supplierId === (int) $sup['id'] ? 'selected' : '' ?>>
                            <?= e($sup['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="status" class="form-label small fw-semibold mb-1">Stock Status</label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value="">All Statuses</option>
                    <option value="in" <?= $status === 'in' ? 'selected' : '' ?>>In Stock</option>
                    <option value="low" <?= $status === 'low' ? 'selected' : '' ?>>Low Stock</option>
                    <option value="out" <?= $status === 'out' ? 'selected' : '' ?>>Out of Stock</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                <a href="<?= e(url('products/index.php')) ?>" class="btn btn-light border btn-sm" title="Reset filters">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Products Table -->
<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Product</th>
                    <th>Category / Supplier</th>
                    <th class="text-end">Purchase Price</th>
                    <th class="text-end">Selling Price</th>
                    <th class="text-end">Available Qty</th>
                    <th class="text-end">Stock Value</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-5">
                            <i class="fa-solid fa-box-open fa-2x mb-2 d-block opacity-50"></i>
                            No products match your search criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $p): ?>
                        <?php
                        $st = stock_status((int) $p['quantity'], (int) $p['min_stock_level']);
                        $stockValue = (int) $p['quantity'] * (float) $p['purchase_price'];
                        ?>
                        <tr>
                            <td class="text-muted small">#<?= (int) $p['id'] ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= e(product_image_url($p['image'])) ?>" alt="<?= e($p['name']) ?>" class="product-thumb">
                                    <div>
                                        <a href="<?= e(url('products/view.php?id=' . (int) $p['id'])) ?>" class="fw-semibold text-decoration-none text-dark d-block">
                                            <?= e($p['name']) ?>
                                        </a>
                                        <span class="small text-muted">
                                            SKU: <code><?= e($p['sku']) ?></code>
                                            <?php if (!empty($p['barcode'])): ?>
                                                &bull; BC: <?= e($p['barcode']) ?>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= e($p['category_name']) ?></div>
                                <div class="text-muted"><?= e($p['supplier_name'] ?: 'No Supplier') ?></div>
                            </td>
                            <td class="text-end"><?= e(format_currency($p['purchase_price'])) ?></td>
                            <td class="text-end fw-semibold"><?= e(format_currency($p['selling_price'])) ?></td>
                            <td class="text-end">
                                <span class="fw-bold"><?= number_format((int) $p['quantity']) ?></span>
                                <div class="small text-muted" style="font-size: 0.72rem;">Min: <?= (int) $p['min_stock_level'] ?></div>
                            </td>
                            <td class="text-end fw-semibold text-primary-green"><?= e(format_currency($stockValue)) ?></td>
                            <td>
                                <span class="badge badge-soft-<?= e($st['badge']) ?>"><?= e($st['label']) ?></span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('products/view.php?id=' . (int) $p['id'])) ?>" class="btn btn-sm btn-light border" title="View Details">
                                    <i class="fa-regular fa-eye"></i>
                                </a>
                                <a href="<?= e(url('products/edit.php?id=' . (int) $p['id'])) ?>" class="btn btn-sm btn-light border" title="Edit Product">
                                    <i class="fa-regular fa-pen-to-square text-primary"></i>
                                </a>
                                <?php if (is_admin()): ?>
                                    <form method="POST" action="<?= e(url('products/delete.php')) ?>" class="d-inline" id="del-prod-<?= (int) $p['id'] ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button type="button"
                                                class="btn btn-sm btn-light border"
                                                title="Delete Product"
                                                data-confirm-form="del-prod-<?= (int) $p['id'] ?>"
                                                data-confirm-title="Delete Product"
                                                data-confirm-message="Are you sure you want to permanently delete &quot;<?= e($p['name']) ?>&quot; (SKU: <?= e($p['sku']) ?>)?"
                                                data-confirm-btn-text="Delete Product">
                                            <i class="fa-regular fa-trash-can text-danger"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="p-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalRows) ?> products)</span>
            <?= render_pagination($page, $totalPages, $_GET) ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

