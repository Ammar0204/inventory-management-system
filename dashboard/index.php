<?php
/**
 * Admin Dashboard — Real-Time Database Statistics & Charts
 */

declare(strict_types=1);

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
$loadChartJs = true;
require_once dirname(__DIR__) . '/includes/header.php';

// 1. Live KPI Statistics from MySQL
$statsProducts = $pdo->query("
    SELECT
        COUNT(*) AS total_products,
        COALESCE(SUM(quantity), 0) AS total_stock_qty,
        COALESCE(SUM(CASE WHEN quantity > 0 AND quantity <= min_stock_level THEN 1 ELSE 0 END), 0) AS low_stock_count,
        COALESCE(SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END), 0) AS out_of_stock_count,
        COALESCE(SUM(quantity * purchase_price), 0) AS total_purchase_value,
        COALESCE(SUM(quantity * selling_price), 0) AS total_selling_value
    FROM products
")->fetch();

$totalCategories = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$totalSuppliers  = (int) $pdo->query('SELECT COUNT(*) FROM suppliers')->fetchColumn();

// 2. Inventory Category Chart Data (Product Count & Total Stock per Category)
$categoryChartRows = $pdo->query("
    SELECT c.name, COUNT(p.id) AS product_count, COALESCE(SUM(p.quantity), 0) AS stock_qty
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    GROUP BY c.id, c.name
    ORDER BY stock_qty DESC, c.name ASC
")->fetchAll();

// 3. Stock Movement Chart Data (Last 14 Days: Incoming vs Outgoing units)
$movementRows = $pdo->query("
    SELECT
        DATE(transaction_date) AS tx_day,
        SUM(CASE WHEN transaction_type IN ('stock_in', 'purchase') THEN quantity
                 WHEN transaction_type = 'adjustment' AND quantity > 0 THEN quantity
                 ELSE 0 END) AS units_in,
        SUM(CASE WHEN transaction_type IN ('stock_out', 'sale') THEN quantity
                 WHEN transaction_type = 'adjustment' AND quantity < 0 THEN ABS(quantity)
                 ELSE 0 END) AS units_out
    FROM stock_transactions
    WHERE transaction_date >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
    GROUP BY DATE(transaction_date)
    ORDER BY tx_day ASC
")->fetchAll();

$movementMap = [];
foreach ($movementRows as $r) {
    $movementMap[$r['tx_day']] = [
        'in'  => (int) $r['units_in'],
        'out' => (int) $r['units_out'],
    ];
}
$movementLabels = [];
$movementIn = [];
$movementOut = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $movementLabels[] = date('M d', strtotime($d));
    $movementIn[]  = $movementMap[$d]['in'] ?? 0;
    $movementOut[] = $movementMap[$d]['out'] ?? 0;
}

// 4. Recent Stock Transactions
$recentTransactions = $pdo->query("
    SELECT st.id, st.transaction_type, st.quantity, st.previous_stock, st.new_stock,
           st.reference_number, st.transaction_date,
           p.id AS product_id, p.name AS product_name, p.sku,
           u.full_name AS user_name
    FROM stock_transactions st
    JOIN products p ON p.id = st.product_id
    LEFT JOIN users u ON u.id = st.user_id
    ORDER BY st.transaction_date DESC, st.id DESC
    LIMIT 8
")->fetchAll();

// 5. Recently Added Products
$recentProducts = $pdo->query("
    SELECT p.id, p.sku, p.name, p.quantity, p.min_stock_level, p.selling_price, p.image, p.created_at,
           c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    ORDER BY p.created_at DESC, p.id DESC
    LIMIT 6
")->fetchAll();

// 6. Low Stock & Out of Stock Alerts
$lowStockProducts = $pdo->query("
    SELECT p.id, p.sku, p.name, p.quantity, p.min_stock_level, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.quantity <= p.min_stock_level
    ORDER BY p.quantity ASC, (p.min_stock_level - p.quantity) DESC
    LIMIT 8
")->fetchAll();

// 7. Top Stock Products
$topStockProducts = $pdo->query("
    SELECT p.id, p.sku, p.name, p.quantity, p.purchase_price, p.selling_price, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    ORDER BY p.quantity DESC, p.name ASC
    LIMIT 6
")->fetchAll();

$catLabels = array_column($categoryChartRows, 'name');
$catStock  = array_map('intval', array_column($categoryChartRows, 'stock_qty'));
?>

<!-- Welcome Banner & Quick Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-1">Welcome back, <?= e($currentUser['full_name']) ?></h2>
        <p class="text-muted small mb-0">Real-time overview of inventory stock levels, valuations, and warehouse activity.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('products/create.php')) ?>" class="btn btn-sm btn-primary">
            <i class="fa-solid fa-plus me-1"></i> Add Product
        </a>
        <a href="<?= e(url('purchases/create.php')) ?>" class="btn btn-sm btn-outline-primary">
            <i class="fa-solid fa-cart-flatbed me-1"></i> New Purchase
        </a>
        <a href="<?= e(url('sales/create.php')) ?>" class="btn btn-sm btn-outline-primary">
            <i class="fa-solid fa-cash-register me-1"></i> Record Sale
        </a>
        <a href="<?= e(url('reports/index.php')) ?>" class="btn btn-sm btn-light border">
            <i class="fa-solid fa-file-export me-1"></i> Reports
        </a>
    </div>
</div>

<!-- 8 Real-Time KPI Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(url('products/index.php')) ?>" class="text-decoration-none">
            <div class="stat-card">
                <div>
                    <div class="stat-label">Total Products</div>
                    <div class="stat-value"><?= number_format((int) $statsProducts['total_products']) ?></div>
                    <div class="stat-sub">Active catalog SKUs</div>
                </div>
                <div class="stat-icon green"><i class="fa-solid fa-box-open"></i></div>
            </div>
        </a>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(url('categories/index.php')) ?>" class="text-decoration-none">
            <div class="stat-card">
                <div>
                    <div class="stat-label">Total Categories</div>
                    <div class="stat-value"><?= number_format($totalCategories) ?></div>
                    <div class="stat-sub">Product classifications</div>
                </div>
                <div class="stat-icon teal"><i class="fa-solid fa-tags"></i></div>
            </div>
        </a>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(url('suppliers/index.php')) ?>" class="text-decoration-none">
            <div class="stat-card">
                <div>
                    <div class="stat-label">Total Suppliers</div>
                    <div class="stat-value"><?= number_format($totalSuppliers) ?></div>
                    <div class="stat-sub">Verified vendors</div>
                </div>
                <div class="stat-icon blue"><i class="fa-solid fa-truck-field"></i></div>
            </div>
        </a>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(url('stock/index.php')) ?>" class="text-decoration-none">
            <div class="stat-card">
                <div>
                    <div class="stat-label">Total Stock Quantity</div>
                    <div class="stat-value"><?= number_format((int) $statsProducts['total_stock_qty']) ?></div>
                    <div class="stat-sub">Units currently on hand</div>
                </div>
                <div class="stat-icon emerald"><i class="fa-solid fa-cubes-stacked"></i></div>
            </div>
        </a>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(url('products/index.php?status=low')) ?>" class="text-decoration-none">
            <div class="stat-card">
                <div>
                    <div class="stat-label">Low Stock Products</div>
                    <div class="stat-value text-warning"><?= number_format((int) $statsProducts['low_stock_count']) ?></div>
                    <div class="stat-sub">At or below minimum level</div>
                </div>
                <div class="stat-icon amber"><i class="fa-solid fa-triangle-exclamation"></i></div>
            </div>
        </a>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(url('products/index.php?status=out')) ?>" class="text-decoration-none">
            <div class="stat-card">
                <div>
                    <div class="stat-label">Out of Stock Products</div>
                    <div class="stat-value text-danger"><?= number_format((int) $statsProducts['out_of_stock_count']) ?></div>
                    <div class="stat-sub">Requires urgent restock</div>
                </div>
                <div class="stat-icon red"><i class="fa-solid fa-circle-xmark"></i></div>
            </div>
        </a>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(url('reports/index.php?report=valuation')) ?>" class="text-decoration-none">
            <div class="stat-card">
                <div>
                    <div class="stat-label">Inventory Purchase Value</div>
                    <div class="stat-value text-primary-green"><?= e(format_currency($statsProducts['total_purchase_value'])) ?></div>
                    <div class="stat-sub">Total cost basis on hand</div>
                </div>
                <div class="stat-icon slate"><i class="fa-solid fa-wallet"></i></div>
            </div>
        </a>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <a href="<?= e(url('reports/index.php?report=valuation')) ?>" class="text-decoration-none">
            <div class="stat-card">
                <div>
                    <div class="stat-label">Inventory Selling Value</div>
                    <div class="stat-value text-emerald"><?= e(format_currency($statsProducts['total_selling_value'])) ?></div>
                    <div class="stat-sub">Est. retail value on hand</div>
                </div>
                <div class="stat-icon purple"><i class="fa-solid fa-sack-dollar"></i></div>
            </div>
        </a>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="ims-card h-100">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-solid fa-chart-area text-emerald"></i> Stock Movement (Last 14 Days)</h2>
                <a href="<?= e(url('stock/history.php')) ?>" class="btn btn-sm btn-light border">Full History</a>
            </div>
            <div class="ims-card-body">
                <div style="height: 290px;">
                    <canvas id="stockMovementChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="ims-card h-100">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-solid fa-chart-pie text-emerald"></i> Stock by Category</h2>
                <a href="<?= e(url('categories/index.php')) ?>" class="btn btn-sm btn-light border">Categories</a>
            </div>
            <div class="ims-card-body d-flex align-items-center justify-content-center">
                <div style="height: 290px; width: 100%;">
                    <canvas id="inventoryCategoryChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Alerts & Top Stock Row -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="ims-card h-100">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-solid fa-bell text-warning"></i> Low &amp; Out of Stock Alerts</h2>
                <a href="<?= e(url('stock/stock-in.php')) ?>" class="btn btn-sm btn-outline-primary">Restock Now</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ims">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th class="text-end">Available</th>
                            <th class="text-end">Min Level</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($lowStockProducts)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">
                                    <i class="fa-solid fa-circle-check text-success me-1"></i> All products are adequately stocked!
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($lowStockProducts as $lp): ?>
                                <?php $st = stock_status((int) $lp['quantity'], (int) $lp['min_stock_level']); ?>
                                <tr>
                                    <td>
                                        <a href="<?= e(url('products/view.php?id=' . (int) $lp['id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                                            <?= e($lp['name']) ?>
                                        </a>
                                        <div class="small text-muted"><?= e($lp['sku']) ?></div>
                                    </td>
                                    <td class="small"><?= e($lp['category_name']) ?></td>
                                    <td class="text-end fw-bold"><?= (int) $lp['quantity'] ?></td>
                                    <td class="text-end text-muted"><?= (int) $lp['min_stock_level'] ?></td>
                                    <td><span class="badge badge-soft-<?= e($st['badge']) ?>"><?= e($st['label']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="ims-card h-100">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-solid fa-ranking-star text-emerald"></i> Top Stock Products</h2>
                <a href="<?= e(url('products/index.php')) ?>" class="btn btn-sm btn-light border">All Products</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ims">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th class="text-end">On Hand</th>
                            <th class="text-end">Stock Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($topStockProducts)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">No products found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topStockProducts as $tp): ?>
                                <?php $val = (int) $tp['quantity'] * (float) $tp['purchase_price']; ?>
                                <tr>
                                    <td>
                                        <a href="<?= e(url('products/view.php?id=' . (int) $tp['id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                                            <?= e($tp['name']) ?>
                                        </a>
                                        <div class="small text-muted"><?= e($tp['sku']) ?></div>
                                    </td>
                                    <td class="small"><?= e($tp['category_name']) ?></td>
                                    <td class="text-end fw-bold text-primary-green"><?= number_format((int) $tp['quantity']) ?></td>
                                    <td class="text-end fw-semibold"><?= e(format_currency($val)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Recent Stock Transactions & Recently Added Products -->
<div class="row g-4">
    <div class="col-lg-7">
        <div class="ims-card h-100">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-solid fa-arrows-rotate text-emerald"></i> Recent Stock Transactions</h2>
                <a href="<?= e(url('stock/history.php')) ?>" class="btn btn-sm btn-light border">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ims">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Type</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Stock</th>
                            <th>Reference</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentTransactions)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No stock transactions recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentTransactions as $tx): ?>
                                <?php
                                $typeBadge = match ($tx['transaction_type']) {
                                    'stock_in', 'purchase' => ['badge-soft-success', ucwords(str_replace('_', ' ', $tx['transaction_type']))],
                                    'stock_out', 'sale'    => ['badge-soft-danger', ucwords(str_replace('_', ' ', $tx['transaction_type']))],
                                    default                => ['badge-soft-info', 'Adjustment'],
                                };
                                $qtyDisplay = match ($tx['transaction_type']) {
                                    'stock_in', 'purchase' => '+' . (int) $tx['quantity'],
                                    'stock_out', 'sale'    => '-' . (int) $tx['quantity'],
                                    default                => ((int) $tx['quantity'] >= 0 ? '+' : '') . (int) $tx['quantity'],
                                };
                                ?>
                                <tr>
                                    <td>
                                        <a href="<?= e(url('products/view.php?id=' . (int) $tx['product_id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                                            <?= e($tx['product_name']) ?>
                                        </a>
                                    </td>
                                    <td><span class="badge <?= $typeBadge[0] ?>"><?= e($typeBadge[1]) ?></span></td>
                                    <td class="text-end fw-bold"><?= e($qtyDisplay) ?></td>
                                    <td class="text-end small text-muted"><?= (int) $tx['previous_stock'] ?> &rarr; <strong><?= (int) $tx['new_stock'] ?></strong></td>
                                    <td class="small"><code><?= e($tx['reference_number'] ?: '—') ?></code></td>
                                    <td class="small text-muted text-nowrap"><?= e(format_date($tx['transaction_date'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="ims-card h-100">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-solid fa-sparkles fa-clock text-emerald"></i> Recently Added Products</h2>
                <a href="<?= e(url('products/create.php')) ?>" class="btn btn-sm btn-light border">Add New</a>
            </div>
            <div class="table-responsive">
                <table class="table table-ims">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="text-end">Price</th>
                            <th class="text-end">Stock</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentProducts)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-4">No products added yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentProducts as $rp): ?>
                                <?php $st = stock_status((int) $rp['quantity'], (int) $rp['min_stock_level']); ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <img src="<?= e(product_image_url($rp['image'])) ?>" alt="<?= e($rp['name']) ?>" class="product-thumb">
                                            <div>
                                                <a href="<?= e(url('products/view.php?id=' . (int) $rp['id'])) ?>" class="fw-semibold text-decoration-none text-dark d-block">
                                                    <?= e($rp['name']) ?>
                                                </a>
                                                <span class="small text-muted"><?= e($rp['category_name']) ?> &bull; <?= e($rp['sku']) ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-end fw-semibold"><?= e(format_currency($rp['selling_price'])) ?></td>
                                    <td class="text-end">
                                        <span class="badge badge-soft-<?= e($st['badge']) ?>"><?= (int) $rp['quantity'] ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$catLabelsJson = json_encode($catLabels, JSON_UNESCAPED_UNICODE);
$catStockJson  = json_encode($catStock);
$movLabelsJson = json_encode($movementLabels);
$movInJson     = json_encode($movementIn);
$movOutJson    = json_encode($movementOut);

$extraScripts = <<<HTML
<script>
(function () {
    const movCtx = document.getElementById('stockMovementChart');
    if (movCtx && typeof Chart !== 'undefined') {
        new Chart(movCtx, {
            type: 'bar',
            data: {
                labels: {$movLabelsJson},
                datasets: [
                    {
                        label: 'Stock In / Purchases',
                        data: {$movInJson},
                        backgroundColor: 'rgba(33, 122, 87, 0.85)',
                        borderRadius: 6,
                        maxBarThickness: 22
                    },
                    {
                        label: 'Stock Out / Sales',
                        data: {$movOutJson},
                        backgroundColor: 'rgba(18, 61, 43, 0.35)',
                        borderColor: '#123D2B',
                        borderWidth: 1,
                        borderRadius: 6,
                        maxBarThickness: 22
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top' }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 },
                        grid: { color: '#EEF2EF' }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });
    }

    const catCtx = document.getElementById('inventoryCategoryChart');
    if (catCtx && typeof Chart !== 'undefined') {
        new Chart(catCtx, {
            type: 'doughnut',
            data: {
                labels: {$catLabelsJson},
                datasets: [{
                    data: {$catStockJson},
                    backgroundColor: ['#123D2B', '#217A57', '#34A877', '#68C69C', '#9EDBC0', '#1E40AF', '#D97706'],
                    borderWidth: 2,
                    borderColor: '#FFFFFF'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 12 }
                    }
                }
            }
        });
    }
})();
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>

