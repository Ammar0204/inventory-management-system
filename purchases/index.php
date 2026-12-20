<?php
/**
 * Purchase Management — Purchase List, Filtering & Status Overview
 */

declare(strict_types=1);

$pageTitle = 'Purchases';
$activePage = 'purchases';
require_once dirname(__DIR__) . '/includes/header.php';

$search     = trim((string) ($_GET['search'] ?? ''));
$supplierId = (int) ($_GET['supplier_id'] ?? 0);
$status     = (string) ($_GET['status'] ?? '');
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perPage    = 15;

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(pu.reference_number LIKE ? OR s.name LIKE ? OR pu.notes LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
if ($supplierId > 0) {
    $where[] = 'pu.supplier_id = ?';
    $params[] = $supplierId;
}
if (in_array($status, ['pending', 'received', 'cancelled'], true)) {
    $where[] = 'pu.status = ?';
    $params[] = $status;
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM purchases pu JOIN suppliers s ON s.id = pu.supplier_id {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT pu.*, s.name AS supplier_name, u.full_name AS created_by_name,
           (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = pu.id) AS item_count,
           (SELECT COALESCE(SUM(pi.quantity), 0) FROM purchase_items pi WHERE pi.purchase_id = pu.id) AS total_qty
    FROM purchases pu
    JOIN suppliers s ON s.id = pu.supplier_id
    LEFT JOIN users u ON u.id = pu.created_by
    {$whereSql}
    ORDER BY pu.purchase_date DESC, pu.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$purchases = $stmt->fetchAll();

$summary = $pdo->query("
    SELECT
        COUNT(*) AS total_orders,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_orders,
        SUM(CASE WHEN status = 'received' THEN 1 ELSE 0 END) AS received_orders,
        COALESCE(SUM(CASE WHEN status = 'received' THEN total_amount ELSE 0 END), 0) AS received_value
    FROM purchases
")->fetch();

$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name ASC')->fetchAll();
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Purchase Management</h2>
        <p class="text-muted small mb-0">Create purchase orders and receive deliveries directly into inventory stock.</p>
    </div>
    <a href="<?= e(url('purchases/create.php')) ?>" class="btn btn-primary btn-sm">
        <i class="fa-solid fa-plus me-1"></i> Create Purchase
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Total Purchases</div>
                <div class="stat-value"><?= number_format((int) $summary['total_orders']) ?></div>
            </div>
            <div class="stat-icon green"><i class="fa-solid fa-cart-flatbed"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Pending Receipt</div>
                <div class="stat-value text-warning"><?= number_format((int) $summary['pending_orders']) ?></div>
            </div>
            <div class="stat-icon amber"><i class="fa-solid fa-hourglass-half"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Received Orders</div>
                <div class="stat-value text-success"><?= number_format((int) $summary['received_orders']) ?></div>
            </div>
            <div class="stat-icon emerald"><i class="fa-solid fa-circle-check"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-label">Received Spend</div>
                <div class="stat-value fs-4 text-primary-green"><?= e(format_currency($summary['received_value'])) ?></div>
            </div>
            <div class="stat-icon blue"><i class="fa-solid fa-money-bill-wave"></i></div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="ims-card mb-4">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('purchases/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" class="form-control form-control-sm" name="search" value="<?= e($search) ?>" placeholder="Reference #, Supplier, Notes...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Supplier</label>
                <select class="form-select form-select-sm" name="supplier_id">
                    <option value="0">All Suppliers</option>
                    <?php foreach ($suppliers as $sup): ?>
                        <option value="<?= (int) $sup['id'] ?>" <?= $supplierId === (int) $sup['id'] ? 'selected' : '' ?>>
                            <?= e($sup['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Status</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="">All Statuses</option>
                    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="received" <?= $status === 'received' ? 'selected' : '' ?>>Received</option>
                    <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                <a href="<?= e(url('purchases/index.php')) ?>" class="btn btn-light border btn-sm" title="Reset"><i class="fa-solid fa-rotate-left"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Purchases Table -->
<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>Reference #</th>
                    <th>Supplier</th>
                    <th>Purchase Date</th>
                    <th class="text-end">Items / Units</th>
                    <th class="text-end">Total Amount</th>
                    <th>Status</th>
                    <th>Created By</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($purchases)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-5">No purchases found.</td></tr>
                <?php else: ?>
                    <?php foreach ($purchases as $pu): ?>
                        <?php
                        $badge = match ($pu['status']) {
                            'received'  => 'badge-soft-success',
                            'pending'   => 'badge-soft-warning',
                            default     => 'badge-soft-danger',
                        };
                        ?>
                        <tr>
                            <td class="fw-bold">
                                <a href="<?= e(url('purchases/view.php?id=' . (int) $pu['id'])) ?>" class="text-decoration-none text-primary-green">
                                    <?= e($pu['reference_number']) ?>
                                </a>
                            </td>
                            <td><?= e($pu['supplier_name']) ?></td>
                            <td class="small text-nowrap"><?= e(format_date($pu['purchase_date'])) ?></td>
                            <td class="text-end small">
                                <?= (int) $pu['item_count'] ?> item(s) / <strong><?= number_format((int) $pu['total_qty']) ?></strong> units
                            </td>
                            <td class="text-end fw-bold"><?= e(format_currency($pu['total_amount'])) ?></td>
                            <td><span class="badge <?= $badge ?> text-uppercase"><?= e($pu['status']) ?></span></td>
                            <td class="small text-muted"><?= e($pu['created_by_name'] ?: 'System') ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('purchases/view.php?id=' . (int) $pu['id'])) ?>" class="btn btn-sm btn-light border" title="View Details">
                                    <i class="fa-regular fa-eye"></i> View
                                </a>
                                <?php if ($pu['status'] === 'pending'): ?>
                                    <form method="POST" action="<?= e(url('purchases/view.php?id=' . (int) $pu['id'])) ?>" class="d-inline" id="rcv-po-<?= (int) $pu['id'] ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="receive">
                                        <button type="button"
                                                class="btn btn-sm btn-success"
                                                data-confirm-form="rcv-po-<?= (int) $pu['id'] ?>"
                                                data-confirm-title="Receive Purchase Order"
                                                data-confirm-message="Mark <?= e($pu['reference_number']) ?> as RECEIVED and add <?= (int) $pu['total_qty'] ?> unit(s) into inventory stock?"
                                                data-confirm-btn-class="btn-success"
                                                data-confirm-btn-text="Mark Received">
                                            <i class="fa-solid fa-check"></i> Receive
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
            <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?></span>
            <?= render_pagination($page, $totalPages, $_GET) ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

