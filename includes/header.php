<?php
/**
 * Common Page Header Layout
 *
 * Expected optional variables from calling page:
 *  - $pageTitle (string)
 *  - $activePage (string) e.g. 'dashboard', 'products', 'categories', 'suppliers', 'customers',
 *                         'stock', 'stock-in', 'stock-out', 'adjustment', 'stock-history',
 *                         'purchases', 'sales', 'reports', 'users', 'notifications', 'profile'
 *  - $loadChartJs (bool)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_login();

$pdo = get_db();
$currentUser = current_user();
$pageTitle = $pageTitle ?? 'Dashboard';
$activePage = $activePage ?? '';
$unreadNotifCount = get_unread_notification_count($pdo);
$recentNotifs = get_recent_notifications($pdo, 6);
$lowStockBadgeCount = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE quantity <= min_stock_level')->fetchColumn();
$flashMessages = get_flash_messages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
    <?php if (!empty($loadChartJs)): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <?php endif; ?>
</head>
<body>
<div class="app-wrapper">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="main-panel">
        <?php require __DIR__ . '/navbar.php'; ?>

        <main class="content-wrapper">
            <?php if (!empty($flashMessages)): ?>
                <div class="mb-3 no-print">
                    <?php foreach ($flashMessages as $flash): ?>
                        <?php
                        $type = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true) ? $flash['type'] : 'info';
                        $icon = match ($type) {
                            'success' => 'fa-circle-check',
                            'danger'  => 'fa-circle-exclamation',
                            'warning' => 'fa-triangle-exclamation',
                            default   => 'fa-circle-info',
                        };
                        $autoDismiss = $type !== 'danger' ? ' alert-auto-dismiss' : '';
                        ?>
                        <div class="alert alert-<?= e($type) ?> alert-dismissible fade show shadow-sm border-0<?= $autoDismiss ?>" role="alert">
                            <i class="fa-solid <?= $icon ?> me-2"></i><?= e($flash['message']) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

