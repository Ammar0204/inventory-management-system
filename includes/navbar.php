<?php
/**
 * Top Navigation Bar
 */

declare(strict_types=1);

$initials = '';
foreach (preg_split('/\s+/', trim((string) $currentUser['full_name'])) as $part) {
    if ($part !== '') {
        $initials .= strtoupper($part[0]);
    }
    if (strlen($initials) >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'U';
}
?>
<header class="top-navbar no-print">
    <div class="d-flex align-items-center gap-3">
        <button class="nav-icon-btn d-lg-none" type="button" id="sidebarToggleBtn" aria-label="Toggle sidebar">
            <i class="fa-solid fa-bars"></i>
        </button>
        <div>
            <h1 class="navbar-page-title"><?= e($pageTitle) ?></h1>
        </div>
    </div>

    <div class="navbar-actions">
        <a href="<?= e(url('sales/create.php')) ?>" class="btn btn-sm btn-primary d-none d-md-inline-flex align-items-center gap-1">
            <i class="fa-solid fa-plus"></i> New Sale
        </a>
        <a href="<?= e(url('stock/stock-in.php')) ?>" class="btn btn-sm btn-outline-primary d-none d-lg-inline-flex align-items-center gap-1">
            <i class="fa-solid fa-arrow-down"></i> Stock In
        </a>

        <!-- Notifications Dropdown -->
        <div class="dropdown">
            <button class="nav-icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                <i class="fa-regular fa-bell"></i>
                <?php if ($unreadNotifCount > 0): ?>
                    <span class="notif-badge"><?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?></span>
                <?php endif; ?>
            </button>
            <div class="dropdown-menu dropdown-menu-end notif-dropdown">
                <div class="px-3 py-2 bg-primary-green text-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold small">Notifications</span>
                    <span class="badge bg-light text-dark"><?= $unreadNotifCount ?> unread</span>
                </div>
                <div style="max-height: 310px; overflow-y: auto;">
                    <?php if (empty($recentNotifs)): ?>
                        <div class="p-4 text-center text-muted small">
                            <i class="fa-regular fa-bell-slash fa-lg mb-2 d-block"></i>
                            No notifications yet.
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentNotifs as $n): ?>
                            <?php
                            $nIcon = match ($n['type']) {
                                'out_of_stock'     => 'fa-circle-xmark text-danger',
                                'low_stock'        => 'fa-triangle-exclamation text-warning',
                                'new_sale'         => 'fa-receipt text-success',
                                'new_purchase'     => 'fa-cart-flatbed text-primary',
                                'stock_adjustment' => 'fa-sliders text-info',
                                default            => 'fa-circle-info text-secondary',
                            };
                            $nLink = !empty($n['link']) ? url($n['link']) : url('notifications/index.php');
                            ?>
                            <a href="<?= e($nLink) ?>" class="notif-item <?= (int) $n['is_read'] === 0 ? 'unread' : '' ?>">
                                <div class="d-flex gap-2 align-items-start">
                                    <i class="fa-solid <?= $nIcon ?> mt-1"></i>
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="fw-semibold small text-truncate"><?= e($n['title']) ?></div>
                                        <div class="text-muted" style="font-size: 0.78rem; line-height: 1.35;"><?= e($n['message']) ?></div>
                                        <div class="text-muted mt-1" style="font-size: 0.7rem;"><?= e(format_datetime($n['created_at'])) ?></div>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="p-2 text-center border-top bg-light">
                    <a href="<?= e(url('notifications/index.php')) ?>" class="small fw-semibold text-decoration-none text-primary-green">
                        View All Notifications <i class="fa-solid fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- User Profile Dropdown -->
        <div class="dropdown">
            <button class="user-pill-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="user-avatar"><?= e($initials) ?></span>
                <span class="d-none d-sm-inline text-start lh-1">
                    <span class="d-block fw-semibold small"><?= e($currentUser['full_name']) ?></span>
                    <span class="d-block text-muted" style="font-size: 0.7rem;"><?= ucfirst(e($currentUser['role'])) ?></span>
                </span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border">
                <li class="px-3 py-2 border-bottom">
                    <div class="fw-semibold small"><?= e($currentUser['full_name']) ?></div>
                    <div class="text-muted" style="font-size: 0.75rem;"><?= e($currentUser['email']) ?></div>
                </li>
                <li>
                    <a class="dropdown-item py-2" href="<?= e(url('profile.php')) ?>">
                        <i class="fa-regular fa-id-badge me-2 text-emerald"></i>Profile &amp; Password
                    </a>
                </li>
                <?php if (is_admin()): ?>
                    <li>
                        <a class="dropdown-item py-2" href="<?= e(url('users/index.php')) ?>">
                            <i class="fa-solid fa-user-shield me-2 text-emerald"></i>Manage Users
                        </a>
                    </li>
                <?php endif; ?>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <form method="POST" action="<?= e(url('logout.php')) ?>" class="m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="dropdown-item py-2 text-danger">
                            <i class="fa-solid fa-right-from-bracket me-2"></i>Sign Out
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>

