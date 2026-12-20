<?php
/**
 * Left Navigation Sidebar (Dark Green Theme)
 */

declare(strict_types=1);
?>
<aside class="sidebar no-print" id="appSidebar">
    <a href="<?= e(url('dashboard/index.php')) ?>" class="sidebar-brand">
        <div class="sidebar-brand-icon">
            <i class="fa-solid fa-boxes-stacked"></i>
        </div>
        <div class="sidebar-brand-text">
            <span class="sidebar-brand-title">InventoryPro</span>
            <span class="sidebar-brand-sub">Stock &amp; Operations</span>
        </div>
    </a>

    <nav class="sidebar-nav" aria-label="Main navigation">
        <div class="sidebar-section-label">Overview</div>
        <a href="<?= e(url('dashboard/index.php')) ?>" class="sidebar-link <?= $activePage === 'dashboard' ? 'active' : '' ?>">
            <i class="fa-solid fa-chart-line"></i>
            <span>Dashboard</span>
        </a>
        <a href="<?= e(url('notifications/index.php')) ?>" class="sidebar-link <?= $activePage === 'notifications' ? 'active' : '' ?>">
            <i class="fa-regular fa-bell"></i>
            <span>Notifications</span>
            <?php if ($unreadNotifCount > 0): ?>
                <span class="badge bg-danger badge-pill-nav"><?= $unreadNotifCount ?></span>
            <?php endif; ?>
        </a>

        <div class="sidebar-section-label">Catalog</div>
        <a href="<?= e(url('products/index.php')) ?>" class="sidebar-link <?= $activePage === 'products' ? 'active' : '' ?>">
            <i class="fa-solid fa-box-open"></i>
            <span>Products</span>
            <?php if ($lowStockBadgeCount > 0): ?>
                <span class="badge bg-warning text-dark badge-pill-nav" title="Low or out of stock items"><?= $lowStockBadgeCount ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= e(url('categories/index.php')) ?>" class="sidebar-link <?= $activePage === 'categories' ? 'active' : '' ?>">
            <i class="fa-solid fa-tags"></i>
            <span>Categories</span>
        </a>
        <a href="<?= e(url('suppliers/index.php')) ?>" class="sidebar-link <?= $activePage === 'suppliers' ? 'active' : '' ?>">
            <i class="fa-solid fa-truck-field"></i>
            <span>Suppliers</span>
        </a>
        <a href="<?= e(url('customers/index.php')) ?>" class="sidebar-link <?= $activePage === 'customers' ? 'active' : '' ?>">
            <i class="fa-solid fa-users"></i>
            <span>Customers</span>
        </a>

        <div class="sidebar-section-label">Stock Control</div>
        <a href="<?= e(url('stock/index.php')) ?>" class="sidebar-link <?= $activePage === 'stock' ? 'active' : '' ?>">
            <i class="fa-solid fa-warehouse"></i>
            <span>Stock Overview</span>
        </a>
        <a href="<?= e(url('stock/stock-in.php')) ?>" class="sidebar-link <?= $activePage === 'stock-in' ? 'active' : '' ?>">
            <i class="fa-solid fa-arrow-down-short-wide"></i>
            <span>Stock In</span>
        </a>
        <a href="<?= e(url('stock/stock-out.php')) ?>" class="sidebar-link <?= $activePage === 'stock-out' ? 'active' : '' ?>">
            <i class="fa-solid fa-arrow-up-wide-short"></i>
            <span>Stock Out</span>
        </a>
        <a href="<?= e(url('stock/adjustment.php')) ?>" class="sidebar-link <?= $activePage === 'adjustment' ? 'active' : '' ?>">
            <i class="fa-solid fa-sliders"></i>
            <span>Stock Adjustment</span>
        </a>
        <a href="<?= e(url('stock/history.php')) ?>" class="sidebar-link <?= $activePage === 'stock-history' ? 'active' : '' ?>">
            <i class="fa-solid fa-clock-rotate-left"></i>
            <span>Stock History</span>
        </a>

        <div class="sidebar-section-label">Transactions</div>
        <a href="<?= e(url('purchases/index.php')) ?>" class="sidebar-link <?= $activePage === 'purchases' ? 'active' : '' ?>">
            <i class="fa-solid fa-cart-flatbed"></i>
            <span>Purchases</span>
        </a>
        <a href="<?= e(url('sales/index.php')) ?>" class="sidebar-link <?= $activePage === 'sales' ? 'active' : '' ?>">
            <i class="fa-solid fa-cash-register"></i>
            <span>Sales &amp; Invoices</span>
        </a>

        <div class="sidebar-section-label">Analytics &amp; System</div>
        <a href="<?= e(url('reports/index.php')) ?>" class="sidebar-link <?= $activePage === 'reports' ? 'active' : '' ?>">
            <i class="fa-solid fa-file-chart-column fa-chart-pie"></i>
            <span>Reports</span>
        </a>
        <?php if (is_admin()): ?>
            <a href="<?= e(url('users/index.php')) ?>" class="sidebar-link <?= $activePage === 'users' ? 'active' : '' ?>">
                <i class="fa-solid fa-user-shield"></i>
                <span>User Management</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="d-flex align-items-center justify-content-between small">
            <div>
                <div class="fw-semibold text-white text-truncate" style="max-width: 155px;"><?= e($currentUser['full_name']) ?></div>
                <span class="badge <?= is_admin() ? 'bg-emerald' : 'bg-secondary' ?> text-uppercase" style="font-size: 0.65rem;">
                    <?= e($currentUser['role']) ?>
                </span>
            </div>
            <a href="<?= e(url('profile.php')) ?>" class="btn btn-sm btn-outline-light border-0" title="Account &amp; Password">
                <i class="fa-solid fa-gear"></i>
            </a>
        </div>
    </div>
</aside>

