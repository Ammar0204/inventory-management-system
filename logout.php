<?php
/**
 * Secure Logout Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('dashboard/index.php');
    logout_user();
    set_flash('success', 'You have been signed out securely.');
    redirect('login.php');
}

// Fallback for direct GET navigation (only if already logged out)
if (!is_logged_in()) {
    redirect('login.php');
}

// Require POST with CSRF to prevent CSRF-forced logouts
set_flash('warning', 'Please use the Sign Out button in the navigation bar.');
redirect('dashboard/index.php');

