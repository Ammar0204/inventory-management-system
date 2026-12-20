<?php
/**
 * Application Entry Point
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();

if (!has_admin_account($pdo)) {
    redirect('setup.php');
}

if (is_logged_in()) {
    redirect('dashboard/index.php');
}

redirect('login.php');

