<?php
/**
 * Local Configuration Example
 *
 * Copy this file to config/config.local.php and update with your MySQL credentials.
 * config/config.local.php is ignored by Git so credentials are never exposed.
 */

return [
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'inventory_db',
    'db_user' => 'root',
    'db_pass' => '',
    'app_name' => 'Inventory Management System',
    'app_env' => 'development', // 'development' or 'production'
    'currency_symbol' => '$',
    'timezone' => 'UTC',
    // Leave empty for automatic base URL detection (e.g., '/inventory-management-system')
    'base_url' => '',
];

