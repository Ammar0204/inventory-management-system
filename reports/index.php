<?php
/**
 * Reports Management — 11 Real-Time Database Reports with Date Filters, Search, Print & CSV Export
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();

$reportCatalog = [
    'daily'         => ['title' => 'Daily Inventory Report',     'icon' => 'fa-calendar-day',        'uses_dates' => true],
    'monthly'       => ['title' => 'Monthly Inventory Report',   'icon' => 'fa-calendar-days',       'uses_dates' => true],
    'product_stock' => ['title' => 'Product Stock Report',       'icon' => 'fa-boxes-stacked',       'uses_dates' => false],
    'low_stock'     => ['title' => 'Low Stock Report',           'icon' => 'fa-triangle-exclamation','uses_dates' => false],
    'out_of_stock'  => ['title' => 'Out of Stock Report',        'icon' => 'fa-circle-xmark',        'uses_dates' => false],
    'stock_in'      => ['title' => 'Stock In Report',            'icon' => 'fa-arrow-down',          'uses_dates' => true],
    'stock_out'     => ['title' => 'Stock Out Report',           'icon' => 'fa-arrow-up',            'uses_dates' => true],
    'purchases'     => ['title' => 'Purchase Report',            'icon' => 'fa-cart-flatbed',        'uses_dates' => true],
    'sales'         => ['title' => 'Sales Report',               'icon' => 'fa-cash-register',       'uses_dates' => true],
    'valuation'     => ['title' => 'Inventory Valuation Report', 'icon' => 'fa-sack-dollar',         'uses_dates' => false],
    'suppliers'     => ['title' => 'Supplier Report',            'icon' => 'fa-truck-field',         'uses_dates' => true],
];

$report = (string) ($_GET['report'] ?? 'product_stock');
if (!isset($reportCatalog[$report])) {
    $report = 'product_stock';
}

$dateFrom = (string) ($_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days')));
$dateTo   = (string) ($_GET['date_to'] ?? date('Y-m-d'));
if (!is_valid_date($dateFrom)) $dateFrom = date('Y-m-d', strtotime('-30 days'));
if (!is_valid_date($dateTo))   $dateTo   = date('Y-m-d');
$search   = trim((string) ($_GET['search'] ?? ''));
$export   = (string) ($_GET['export'] ?? '');

$columns = [];
$rows = [];
$summaryCards = [];

$like = '%' . $search . '%';

switch ($report) {
    case 'daily':
        $columns = ['Date', 'Transactions', 'Units In', 'Units Out', 'Adjustments (Net)', 'Sales Revenue', 'Purchases Total'];
        $sql = "
            SELECT
                d.report_date,
                COALESCE(tx.tx_count, 0) AS tx_count,
                COALESCE(tx.units_in, 0) AS units_in,
                COALESCE(tx.units_out, 0) AS units_out,
                COALESCE(tx.adj_net, 0) AS adj_net,
                COALESCE(sl.sales_total, 0) AS sales_total,
                COALESCE(pu.purchases_total, 0) AS purchases_total
            FROM (
                SELECT DATE(transaction_date) AS report_date FROM stock_transactions WHERE DATE(transaction_date) BETWEEN ? AND ?
                UNION
                SELECT sale_date AS report_date FROM sales WHERE sale_date BETWEEN ? AND ?
                UNION
                SELECT purchase_date AS report_date FROM purchases WHERE purchase_date BETWEEN ? AND ?
            ) d
            LEFT JOIN (
                SELECT DATE(transaction_date) AS dt,
                       COUNT(*) AS tx_count,
                       SUM(CASE WHEN transaction_type IN ('stock_in','purchase') THEN quantity ELSE 0 END) AS units_in,
                       SUM(CASE WHEN transaction_type IN ('stock_out','sale') THEN quantity ELSE 0 END) AS units_out,
                       SUM(CASE WHEN transaction_type = 'adjustment' THEN quantity ELSE 0 END) AS adj_net
                FROM stock_transactions
                WHERE DATE(transaction_date) BETWEEN ? AND ?
                GROUP BY DATE(transaction_date)
            ) tx ON tx.dt = d.report_date
            LEFT JOIN (
                SELECT sale_date AS dt, SUM(grand_total) AS sales_total
                FROM sales WHERE sale_date BETWEEN ? AND ?
                GROUP BY sale_date
            ) sl ON sl.dt = d.report_date
            LEFT JOIN (
                SELECT purchase_date AS dt, SUM(total_amount) AS purchases_total
                FROM purchases WHERE status <> 'cancelled' AND purchase_date BETWEEN ? AND ?
                GROUP BY purchase_date
            ) pu ON pu.dt = d.report_date
            ORDER BY d.report_date DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo]);
        $data = $stmt->fetchAll();

        $totIn = 0; $totOut = 0; $totSales = 0.0; $totPurch = 0.0;
        foreach ($data as $r) {
            if ($search !== '' && stripos((string) $r['report_date'], $search) === false) {
                continue;
            }
            $totIn += (int) $r['units_in'];
            $totOut += (int) $r['units_out'];
            $totSales += (float) $r['sales_total'];
            $totPurch += (float) $r['purchases_total'];
            $rows[] = [
                $r['report_date'],
                (int) $r['tx_count'],
                (int) $r['units_in'],
                (int) $r['units_out'],
                ((int) $r['adj_net'] >= 0 ? '+' : '') . (int) $r['adj_net'],
                format_currency($r['sales_total']),
                format_currency($r['purchases_total']),
            ];
        }
        $summaryCards = [
            ['label' => 'Active Days',     'value' => number_format(count($rows))],
            ['label' => 'Total Units In',  'value' => number_format($totIn)],
            ['label' => 'Total Units Out', 'value' => number_format($totOut)],
            ['label' => 'Sales Revenue',   'value' => format_currency($totSales)],
        ];
        break;

    case 'monthly':
        $columns = ['Month', 'Transactions', 'Units In', 'Units Out', 'Sales Invoices', 'Sales Revenue', 'Purchases Total'];
        $sql = "
            SELECT
                m.ym,
                COALESCE(tx.tx_count, 0) AS tx_count,
                COALESCE(tx.units_in, 0) AS units_in,
                COALESCE(tx.units_out, 0) AS units_out,
                COALESCE(sl.sale_cnt, 0) AS sale_cnt,
                COALESCE(sl.sales_total, 0) AS sales_total,
                COALESCE(pu.purchases_total, 0) AS purchases_total
            FROM (
                SELECT DATE_FORMAT(transaction_date, '%Y-%m') AS ym FROM stock_transactions WHERE DATE(transaction_date) BETWEEN ? AND ?
                UNION
                SELECT DATE_FORMAT(sale_date, '%Y-%m') AS ym FROM sales WHERE sale_date BETWEEN ? AND ?
                UNION
                SELECT DATE_FORMAT(purchase_date, '%Y-%m') AS ym FROM purchases WHERE purchase_date BETWEEN ? AND ?
            ) m
            LEFT JOIN (
                SELECT DATE_FORMAT(transaction_date, '%Y-%m') AS ym,
                       COUNT(*) AS tx_count,
                       SUM(CASE WHEN transaction_type IN ('stock_in','purchase') THEN quantity ELSE 0 END) AS units_in,
                       SUM(CASE WHEN transaction_type IN ('stock_out','sale') THEN quantity ELSE 0 END) AS units_out
                FROM stock_transactions WHERE DATE(transaction_date) BETWEEN ? AND ?
                GROUP BY ym
            ) tx ON tx.ym = m.ym
            LEFT JOIN (
                SELECT DATE_FORMAT(sale_date, '%Y-%m') AS ym, COUNT(*) AS sale_cnt, SUM(grand_total) AS sales_total
                FROM sales WHERE sale_date BETWEEN ? AND ?
                GROUP BY ym
            ) sl ON sl.ym = m.ym
            LEFT JOIN (
                SELECT DATE_FORMAT(purchase_date, '%Y-%m') AS ym, SUM(total_amount) AS purchases_total
                FROM purchases WHERE status <> 'cancelled' AND purchase_date BETWEEN ? AND ?
                GROUP BY ym
            ) pu ON pu.ym = m.ym
            ORDER BY m.ym DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo]);
        $data = $stmt->fetchAll();

        $totSales = 0.0; $totPurch = 0.0; $totIn = 0; $totOut = 0;
        foreach ($data as $r) {
            if ($search !== '' && stripos((string) $r['ym'], $search) === false) {
                continue;
            }
            $totIn += (int) $r['units_in'];
            $totOut += (int) $r['units_out'];
            $totSales += (float) $r['sales_total'];
            $totPurch += (float) $r['purchases_total'];
            $rows[] = [
                $r['ym'],
                (int) $r['tx_count'],
                (int) $r['units_in'],
                (int) $r['units_out'],
                (int) $r['sale_cnt'],
                format_currency($r['sales_total']),
                format_currency($r['purchases_total']),
            ];
        }
        $summaryCards = [
            ['label' => 'Months Covered',  'value' => number_format(count($rows))],
            ['label' => 'Total Units In',  'value' => number_format($totIn)],
            ['label' => 'Sales Revenue',   'value' => format_currency($totSales)],
            ['label' => 'Purchases Spend', 'value' => format_currency($totPurch)],
        ];
        break;

    case 'product_stock':
    case 'low_stock':
    case 'out_of_stock':
        $columns = ['SKU', 'Product Name', 'Category', 'Supplier', 'Available Qty', 'Min Stock', 'Status', 'Purchase Price', 'Selling Price'];
        $conds = [];
        $params = [];
        if ($report === 'low_stock') {
            $conds[] = 'p.quantity > 0 AND p.quantity <= p.min_stock_level';
        } elseif ($report === 'out_of_stock') {
            $conds[] = 'p.quantity <= 0';
        }
        if ($search !== '') {
            $conds[] = '(p.name LIKE ? OR p.sku LIKE ? OR c.name LIKE ? OR COALESCE(s.name, "") LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $w = !empty($conds) ? 'WHERE ' . implode(' AND ', $conds) : '';
        $stmt = $pdo->prepare("
            SELECT p.*, c.name AS category_name, s.name AS supplier_name
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN suppliers s ON s.id = p.supplier_id
            {$w}
            ORDER BY p.quantity ASC, p.name ASC
        ");
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $totQty = 0; $totCost = 0.0;
        foreach ($data as $r) {
            $st = stock_status((int) $r['quantity'], (int) $r['min_stock_level']);
            $totQty += (int) $r['quantity'];
            $totCost += (int) $r['quantity'] * (float) $r['purchase_price'];
            $rows[] = [
                $r['sku'],
                $r['name'],
                $r['category_name'],
                $r['supplier_name'] ?: '—',
                (int) $r['quantity'],
                (int) $r['min_stock_level'],
                $st['label'],
                format_currency($r['purchase_price']),
                format_currency($r['selling_price']),
            ];
        }
        $summaryCards = [
            ['label' => 'Products Listed', 'value' => number_format(count($rows))],
            ['label' => 'Total Units',     'value' => number_format($totQty)],
            ['label' => 'Total Cost Value','value' => format_currency($totCost)],
        ];
        break;

    case 'stock_in':
    case 'stock_out':
        $columns = ['Tx ID', 'Date', 'SKU', 'Product', 'Type', 'Qty', 'Prev Stock', 'New Stock', 'Reference', 'Reason', 'User'];
        $types = $report === 'stock_in' ? "('stock_in', 'purchase')" : "('stock_out', 'sale')";
        $conds = ["st.transaction_type IN {$types}", 'DATE(st.transaction_date) BETWEEN ? AND ?'];
        $params = [$dateFrom, $dateTo];
        if ($search !== '') {
            $conds[] = '(p.name LIKE ? OR p.sku LIKE ? OR COALESCE(st.reference_number, "") LIKE ? OR COALESCE(st.reason, "") LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $stmt = $pdo->prepare("
            SELECT st.*, p.sku, p.name AS product_name, u.full_name AS user_name
            FROM stock_transactions st
            JOIN products p ON p.id = st.product_id
            LEFT JOIN users u ON u.id = st.user_id
            WHERE " . implode(' AND ', $conds) . "
            ORDER BY st.transaction_date DESC, st.id DESC
        ");
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $totUnits = 0; $totVal = 0.0;
        foreach ($data as $r) {
            $totUnits += (int) $r['quantity'];
            $totVal += (int) $r['quantity'] * (float) ($r['unit_price'] ?? 0);
            $rows[] = [
                '#' . (int) $r['id'],
                format_datetime($r['transaction_date']),
                $r['sku'],
                $r['product_name'],
                ucwords(str_replace('_', ' ', $r['transaction_type'])),
                (int) $r['quantity'],
                (int) $r['previous_stock'],
                (int) $r['new_stock'],
                $r['reference_number'] ?: '—',
                $r['reason'] ?: '—',
                $r['user_name'] ?: 'System',
            ];
        }
        $summaryCards = [
            ['label' => 'Transactions',   'value' => number_format(count($rows))],
            ['label' => 'Total Units',    'value' => number_format($totUnits)],
            ['label' => 'Recorded Value', 'value' => format_currency($totVal)],
        ];
        break;

    case 'purchases':
        $columns = ['Reference #', 'Purchase Date', 'Supplier', 'Status', 'Items', 'Total Units', 'Total Amount', 'Created By'];
        $conds = ['pu.purchase_date BETWEEN ? AND ?'];
        $params = [$dateFrom, $dateTo];
        if ($search !== '') {
            $conds[] = '(pu.reference_number LIKE ? OR s.name LIKE ? OR pu.status LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $stmt = $pdo->prepare("
            SELECT pu.*, s.name AS supplier_name, u.full_name AS created_by_name,
                   (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = pu.id) AS item_count,
                   (SELECT COALESCE(SUM(pi.quantity), 0) FROM purchase_items pi WHERE pi.purchase_id = pu.id) AS total_units
            FROM purchases pu
            JOIN suppliers s ON s.id = pu.supplier_id
            LEFT JOIN users u ON u.id = pu.created_by
            WHERE " . implode(' AND ', $conds) . "
            ORDER BY pu.purchase_date DESC, pu.id DESC
        ");
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $totAmount = 0.0; $receivedAmount = 0.0; $totUnits = 0;
        foreach ($data as $r) {
            $totAmount += (float) $r['total_amount'];
            if ($r['status'] === 'received') $receivedAmount += (float) $r['total_amount'];
            $totUnits += (int) $r['total_units'];
            $rows[] = [
                $r['reference_number'],
                format_date($r['purchase_date']),
                $r['supplier_name'],
                ucfirst($r['status']),
                (int) $r['item_count'],
                (int) $r['total_units'],
                format_currency($r['total_amount']),
                $r['created_by_name'] ?: 'System',
            ];
        }
        $summaryCards = [
            ['label' => 'Purchase Orders', 'value' => number_format(count($rows))],
            ['label' => 'Total Units',     'value' => number_format($totUnits)],
            ['label' => 'Total PO Value',  'value' => format_currency($totAmount)],
            ['label' => 'Received Spend',  'value' => format_currency($receivedAmount)],
        ];
        break;

    case 'sales':
        $columns = ['Invoice #', 'Sale Date', 'Customer', 'Payment Method', 'Items', 'Subtotal', 'Discount', 'Grand Total', 'Cashier'];
        $conds = ['s.sale_date BETWEEN ? AND ?'];
        $params = [$dateFrom, $dateTo];
        if ($search !== '') {
            $conds[] = '(s.invoice_number LIKE ? OR s.customer_name LIKE ? OR s.payment_method LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $stmt = $pdo->prepare("
            SELECT s.*, u.full_name AS cashier_name,
                   (SELECT COALESCE(SUM(si.quantity), 0) FROM sale_items si WHERE si.sale_id = s.id) AS total_units
            FROM sales s
            LEFT JOIN users u ON u.id = s.created_by
            WHERE " . implode(' AND ', $conds) . "
            ORDER BY s.sale_date DESC, s.id DESC
        ");
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $totSub = 0.0; $totDisc = 0.0; $totGrand = 0.0;
        foreach ($data as $r) {
            $totSub += (float) $r['subtotal'];
            $totDisc += (float) $r['discount'];
            $totGrand += (float) $r['grand_total'];
            $rows[] = [
                $r['invoice_number'],
                format_date($r['sale_date']),
                $r['customer_name'],
                ucwords(str_replace('_', ' ', $r['payment_method'])),
                (int) $r['total_units'],
                format_currency($r['subtotal']),
                format_currency($r['discount']),
                format_currency($r['grand_total']),
                $r['cashier_name'] ?: 'System',
            ];
        }
        $summaryCards = [
            ['label' => 'Invoices',      'value' => number_format(count($rows))],
            ['label' => 'Subtotal',      'value' => format_currency($totSub)],
            ['label' => 'Discounts',     'value' => format_currency($totDisc)],
            ['label' => 'Net Revenue',   'value' => format_currency($totGrand)],
        ];
        break;

    case 'valuation':
        $columns = ['SKU', 'Product Name', 'Category', 'On Hand', 'Unit Cost', 'Unit Sell', 'Total Purchase Value', 'Total Selling Value', 'Potential Profit'];
        $conds = [];
        $params = [];
        if ($search !== '') {
            $conds[] = '(p.name LIKE ? OR p.sku LIKE ? OR c.name LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $w = !empty($conds) ? 'WHERE ' . implode(' AND ', $conds) : '';
        $stmt = $pdo->prepare("
            SELECT p.*, c.name AS category_name
            FROM products p
            JOIN categories c ON c.id = p.category_id
            {$w}
            ORDER BY (p.quantity * p.purchase_price) DESC, p.name ASC
        ");
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $totCost = 0.0; $totSell = 0.0; $totUnits = 0;
        foreach ($data as $r) {
            $costVal = (int) $r['quantity'] * (float) $r['purchase_price'];
            $sellVal = (int) $r['quantity'] * (float) $r['selling_price'];
            $profit  = $sellVal - $costVal;
            $totUnits += (int) $r['quantity'];
            $totCost += $costVal;
            $totSell += $sellVal;
            $rows[] = [
                $r['sku'],
                $r['name'],
                $r['category_name'],
                (int) $r['quantity'],
                format_currency($r['purchase_price']),
                format_currency($r['selling_price']),
                format_currency($costVal),
                format_currency($sellVal),
                format_currency($profit),
            ];
        }
        $summaryCards = [
            ['label' => 'Total Units',      'value' => number_format($totUnits)],
            ['label' => 'Purchase Value',   'value' => format_currency($totCost)],
            ['label' => 'Selling Value',    'value' => format_currency($totSell)],
            ['label' => 'Potential Profit', 'value' => format_currency($totSell - $totCost)],
        ];
        break;

    case 'suppliers':
        $columns = ['Supplier Name', 'Company', 'Contact Person', 'Phone', 'Email', 'City', 'Products Supplied', 'POs in Range', 'Received Spend'];
        $conds = [];
        $params = [$dateFrom, $dateTo, $dateFrom, $dateTo];
        if ($search !== '') {
            $conds[] = '(s.name LIKE ? OR s.company_name LIKE ? OR s.city LIKE ? OR s.contact_person LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $w = !empty($conds) ? 'WHERE ' . implode(' AND ', $conds) : '';
        $stmt = $pdo->prepare("
            SELECT s.*,
                   (SELECT COUNT(*) FROM products p WHERE p.supplier_id = s.id) AS product_count,
                   (SELECT COUNT(*) FROM purchases pu WHERE pu.supplier_id = s.id AND pu.purchase_date BETWEEN ? AND ?) AS po_count,
                   (SELECT COALESCE(SUM(pu.total_amount), 0) FROM purchases pu WHERE pu.supplier_id = s.id AND pu.status = 'received' AND pu.purchase_date BETWEEN ? AND ?) AS received_spend
            FROM suppliers s
            {$w}
            ORDER BY received_spend DESC, s.name ASC
        ");
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $totSpend = 0.0; $totPos = 0;
        foreach ($data as $r) {
            $totSpend += (float) $r['received_spend'];
            $totPos += (int) $r['po_count'];
            $rows[] = [
                $r['name'],
                $r['company_name'],
                $r['contact_person'],
                $r['phone'],
                $r['email'],
                $r['city'] ?: '—',
                (int) $r['product_count'],
                (int) $r['po_count'],
                format_currency($r['received_spend']),
            ];
        }
        $summaryCards = [
            ['label' => 'Suppliers',      'value' => number_format(count($rows))],
            ['label' => 'POs in Period',  'value' => number_format($totPos)],
            ['label' => 'Received Spend', 'value' => format_currency($totSpend)],
        ];
        break;
}

// Handle CSV Export cleanly before outputting HTML
if ($export === 'csv') {
    $filename = 'ims_' . $report . '_report_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Windows Excel compatibility
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map('csv_safe_cell', $columns));
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_safe_cell', $row));
    }
    fclose($out);
    exit;
}

$activeReportMeta = $reportCatalog[$report];
$csvQuery = http_build_query([
    'report'    => $report,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
    'search'    => $search,
    'export'    => 'csv',
]);

$pageTitle = 'Reports';
$activePage = 'reports';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Reports &amp; Analytics</h2>
        <p class="text-muted small mb-0">Live database reports with date filtering, search, print formatting, and CSV export.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('reports/index.php?' . $csvQuery)) ?>" class="btn btn-success btn-sm">
            <i class="fa-solid fa-file-csv me-1"></i> Export CSV
        </a>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="fa-solid fa-print me-1"></i> Print Report
        </button>
    </div>
</div>

<!-- Report Selector Pills -->
<div class="ims-card mb-3 no-print">
    <div class="ims-card-body py-3">
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($reportCatalog as $key => $meta): ?>
                <?php
                $isActive = $key === $report;
                $tabUrl = url('reports/index.php?' . http_build_query([
                    'report'    => $key,
                    'date_from' => $dateFrom,
                    'date_to'   => $dateTo,
                ]));
                ?>
                <a href="<?= e($tabUrl) ?>" class="btn btn-sm <?= $isActive ? 'btn-primary' : 'btn-light border' ?>">
                    <i class="fa-solid <?= e($meta['icon']) ?> me-1"></i><?= e($meta['title']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="ims-card mb-4 no-print">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('reports/index.php')) ?>" class="row g-2 align-items-end">
            <input type="hidden" name="report" value="<?= e($report) ?>">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search Within Report</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?= e($search) ?>" placeholder="Keyword, SKU, invoice, supplier...">
            </div>
            <?php if ($activeReportMeta['uses_dates']): ?>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Date From</label>
                    <input type="date" class="form-control form-control-sm" name="date_from" value="<?= e($dateFrom) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Date To</label>
                    <input type="date" class="form-control form-control-sm" name="date_to" value="<?= e($dateTo) ?>">
                </div>
            <?php endif; ?>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Generate</button>
                <a href="<?= e(url('reports/index.php?report=' . urlencode($report))) ?>" class="btn btn-light border btn-sm" title="Reset"><i class="fa-solid fa-rotate-left"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Printable Report Header -->
<div class="mb-3">
    <h3 class="h5 fw-bold text-primary-green mb-1"><?= e($activeReportMeta['title']) ?></h3>
    <div class="small text-muted">
        Generated: <?= e(date('M d, Y h:i A')) ?>
        <?php if ($activeReportMeta['uses_dates']): ?>
            &bull; Period: <strong><?= e(format_date($dateFrom)) ?></strong> to <strong><?= e(format_date($dateTo)) ?></strong>
        <?php endif; ?>
        <?php if ($search !== ''): ?>
            &bull; Filter: <code><?= e($search) ?></code>
        <?php endif; ?>
    </div>
</div>

<!-- Report Summary KPIs -->
<?php if (!empty($summaryCards)): ?>
    <div class="row g-3 mb-4">
        <?php foreach ($summaryCards as $sc): ?>
            <div class="col-6 col-md-3">
                <div class="stat-card py-3">
                    <div>
                        <div class="stat-label"><?= e($sc['label']) ?></div>
                        <div class="stat-value fs-4 text-primary-green"><?= e($sc['value']) ?></div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Report Data Table -->
<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <?php foreach ($columns as $col): ?>
                        <th><?= e($col) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= count($columns) ?>" class="text-center text-muted py-5">
                            No records found for this report and filter selection.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($row as $cell): ?>
                                <td><?= e($cell) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

