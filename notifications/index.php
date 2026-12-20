<?php
/**
 * Notification Center — Low Stock, Out of Stock, Sales, Purchases & Stock Adjustments
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('notifications/index.php');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'mark_read') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ?')->execute([$id]);
        redirect('notifications/index.php');
    }

    if ($action === 'mark_unread') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE notifications SET is_read = 0 WHERE id = ?')->execute([$id]);
        redirect('notifications/index.php');
    }

    if ($action === 'mark_all_read') {
        $pdo->exec('UPDATE notifications SET is_read = 1 WHERE is_read = 0');
        set_flash('success', 'All notifications marked as read.');
        redirect('notifications/index.php');
    }

    if ($action === 'clear_read') {
        require_admin('notifications/index.php');
        $pdo->exec('DELETE FROM notifications WHERE is_read = 1');
        set_flash('success', 'Read notifications cleared.');
        redirect('notifications/index.php');
    }
}

$typeFilter = (string) ($_GET['type'] ?? '');
$readFilter = (string) ($_GET['status'] ?? '');

$where = [];
$params = [];
if (in_array($typeFilter, ['low_stock', 'out_of_stock', 'new_sale', 'new_purchase', 'stock_adjustment', 'system'], true)) {
    $where[] = 'type = ?';
    $params[] = $typeFilter;
}
if ($readFilter === 'unread') {
    $where[] = 'is_read = 0';
} elseif ($readFilter === 'read') {
    $where[] = 'is_read = 1';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = $pdo->prepare("SELECT * FROM notifications {$whereSql} ORDER BY is_read ASC, created_at DESC LIMIT 100");
$stmt->execute($params);
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifications';
$activePage = 'notifications';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Notification Center</h2>
        <p class="text-muted small mb-0">System alerts for low stock, out-of-stock products, purchases, sales, and stock adjustments.</p>
    </div>
    <div class="d-flex gap-2">
        <form method="POST" action="<?= e(url('notifications/index.php')) ?>" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-outline-primary btn-sm">
                <i class="fa-solid fa-check-double me-1"></i> Mark All Read
            </button>
        </form>
        <?php if (is_admin()): ?>
            <form method="POST" action="<?= e(url('notifications/index.php')) ?>" class="d-inline" id="clearReadNotifsForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="clear_read">
                <button type="button"
                        class="btn btn-light border btn-sm text-danger"
                        data-confirm-form="clearReadNotifsForm"
                        data-confirm-title="Clear Read Notifications"
                        data-confirm-message="Permanently delete all notifications already marked as read?"
                        data-confirm-btn-text="Clear Read">
                    <i class="fa-regular fa-trash-can me-1"></i> Clear Read
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- Filters -->
<div class="ims-card mb-4">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('notifications/index.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-4">
                <select class="form-select form-select-sm" name="type">
                    <option value="">All Alert Types</option>
                    <option value="out_of_stock" <?= $typeFilter === 'out_of_stock' ? 'selected' : '' ?>>Out of Stock</option>
                    <option value="low_stock" <?= $typeFilter === 'low_stock' ? 'selected' : '' ?>>Low Stock</option>
                    <option value="new_sale" <?= $typeFilter === 'new_sale' ? 'selected' : '' ?>>New Sales</option>
                    <option value="new_purchase" <?= $typeFilter === 'new_purchase' ? 'selected' : '' ?>>New Purchases</option>
                    <option value="stock_adjustment" <?= $typeFilter === 'stock_adjustment' ? 'selected' : '' ?>>Stock Adjustments</option>
                    <option value="system" <?= $typeFilter === 'system' ? 'selected' : '' ?>>System</option>
                </select>
            </div>
            <div class="col-md-3">
                <select class="form-select form-select-sm" name="status">
                    <option value="">All Statuses</option>
                    <option value="unread" <?= $readFilter === 'unread' ? 'selected' : '' ?>>Unread Only</option>
                    <option value="read" <?= $readFilter === 'read' ? 'selected' : '' ?>>Read Only</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                <a href="<?= e(url('notifications/index.php')) ?>" class="btn btn-light border btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="ims-card">
    <div class="list-group list-group-flush">
        <?php if (empty($notifications)): ?>
            <div class="p-5 text-center text-muted">
                <i class="fa-regular fa-bell-slash fa-2x mb-2 d-block opacity-50"></i>
                No notifications match your filter.
            </div>
        <?php else: ?>
            <?php foreach ($notifications as $n): ?>
                <?php
                $isUnread = (int) $n['is_read'] === 0;
                $meta = match ($n['type']) {
                    'out_of_stock'     => ['fa-circle-xmark text-danger', 'badge-soft-danger', 'Out of Stock'],
                    'low_stock'        => ['fa-triangle-exclamation text-warning', 'badge-soft-warning', 'Low Stock'],
                    'new_sale'         => ['fa-cash-register text-success', 'badge-soft-success', 'New Sale'],
                    'new_purchase'     => ['fa-cart-flatbed text-primary', 'badge-soft-info', 'New Purchase'],
                    'stock_adjustment' => ['fa-sliders text-info', 'badge-soft-info', 'Adjustment'],
                    default            => ['fa-circle-info text-secondary', 'badge-soft-secondary', 'System'],
                };
                ?>
                <div class="list-group-item p-3 <?= $isUnread ? 'bg-light' : '' ?>">
                    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                        <div class="d-flex gap-3 align-items-start flex-grow-1">
                            <div class="mt-1"><i class="fa-solid <?= $meta[0] ?> fa-lg"></i></div>
                            <div>
                                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                    <span class="badge <?= $meta[1] ?>"><?= e($meta[2]) ?></span>
                                    <?php if ($isUnread): ?>
                                        <span class="badge bg-danger">Unread</span>
                                    <?php endif; ?>
                                    <span class="small text-muted"><?= e(format_datetime($n['created_at'])) ?></span>
                                </div>
                                <div class="fw-bold text-dark"><?= e($n['title']) ?></div>
                                <div class="small text-muted"><?= e($n['message']) ?></div>
                            </div>
                        </div>
                        <div class="d-flex gap-2 align-items-center">
                            <?php if (!empty($n['link'])): ?>
                                <a href="<?= e(url($n['link'])) ?>" class="btn btn-sm btn-outline-primary">Open</a>
                            <?php endif; ?>
                            <form method="POST" action="<?= e(url('notifications/index.php')) ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                                <input type="hidden" name="action" value="<?= $isUnread ? 'mark_read' : 'mark_unread' ?>">
                                <button type="submit" class="btn btn-sm btn-light border" title="<?= $isUnread ? 'Mark as Read' : 'Mark as Unread' ?>">
                                    <i class="fa-regular <?= $isUnread ? 'fa-envelope-open' : 'fa-envelope' ?>"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

