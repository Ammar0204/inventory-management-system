<?php
/**
 * Database Connection & Core App Configuration
 *
 * Uses PDO with prepared statements and strict error handling.
 * Credentials can be provided via environment variables or config/config.local.php
 * (which is gitignored to avoid exposing sensitive values in version control).
 */

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

// Load optional local configuration override (gitignored)
$localConfigPath = __DIR__ . '/config.local.php';
$localConfig = is_file($localConfigPath) ? (array) require $localConfigPath : [];

$appConfig = [
    'db_host'         => $localConfig['db_host']         ?? (getenv('IMS_DB_HOST') ?: '127.0.0.1'),
    'db_port'         => $localConfig['db_port']         ?? (getenv('IMS_DB_PORT') ?: '3306'),
    'db_name'         => $localConfig['db_name']         ?? (getenv('IMS_DB_NAME') ?: 'inventory_db'),
    'db_user'         => $localConfig['db_user']         ?? (getenv('IMS_DB_USER') ?: 'root'),
    'db_pass'         => array_key_exists('db_pass', $localConfig)
                            ? $localConfig['db_pass']
                            : (getenv('IMS_DB_PASS') !== false ? getenv('IMS_DB_PASS') : ''),
    'app_name'        => $localConfig['app_name']        ?? 'Inventory Management System',
    'app_env'         => $localConfig['app_env']         ?? (getenv('IMS_APP_ENV') ?: 'production'),
    'currency_symbol' => $localConfig['currency_symbol'] ?? '$',
    'timezone'        => $localConfig['timezone']        ?? 'UTC',
    'base_url'        => $localConfig['base_url']        ?? '',
];

date_default_timezone_set($appConfig['timezone']);

if (!defined('APP_NAME')) {
    define('APP_NAME', $appConfig['app_name']);
}
if (!defined('CURRENCY_SYMBOL')) {
    define('CURRENCY_SYMBOL', $appConfig['currency_symbol']);
}
if (!defined('APP_ENV')) {
    define('APP_ENV', $appConfig['app_env']);
}

// Configure secure error handling
error_reporting(E_ALL);
ini_set('display_errors', APP_ENV === 'development' ? '1' : '0');
ini_set('log_errors', '1');

// Automatically determine BASE_URL relative to document root so links work in XAMPP subfolders or root
if (!defined('BASE_URL')) {
    if (!empty($appConfig['base_url'])) {
        define('BASE_URL', rtrim((string) $appConfig['base_url'], '/'));
    } else {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $appRoot = realpath(APP_ROOT);
        $detectedBase = '';
        if ($docRoot && $appRoot) {
            $docRootNorm = str_replace('\\', '/', rtrim($docRoot, '\\/'));
            $appRootNorm = str_replace('\\', '/', rtrim($appRoot, '\\/'));
            if (stripos($appRootNorm, $docRootNorm) === 0) {
                $detectedBase = substr($appRootNorm, strlen($docRootNorm));
                $detectedBase = rtrim($detectedBase, '/');
            }
        }
        define('BASE_URL', $detectedBase);
    }
}

/**
 * Returns a shared PDO database instance.
 */
function get_db(): PDO
{
    static $pdo = null;
    global $appConfig;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $appConfig['db_host'],
        $appConfig['db_port'],
        $appConfig['db_name']
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, (string) $appConfig['db_user'], (string) $appConfig['db_pass'], $options);
    } catch (PDOException $e) {
        error_log('[IMS DB Connection Error] ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            throw $e;
        }
        http_response_code(503);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Database Connection Error</title>'
            . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#F5F7F5;color:#1F2937;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}'
            . '.box{background:#fff;border:1px solid #d1d5db;border-top:4px solid #123D2B;border-radius:12px;max-width:520px;padding:28px;box-shadow:0 8px 24px rgba(0,0,0,.06);}'
            . 'h1{margin:0 0 10px;font-size:20px;color:#123D2B;}p{margin:0 0 12px;line-height:1.6;font-size:14px;}code{background:#f3f4f6;padding:2px 6px;border-radius:4px;}</style></head>'
            . '<body><div class="box"><h1>Unable to Connect to Database</h1>'
            . '<p>The application could not connect to the MySQL database <code>inventory_db</code>.</p>'
            . '<p>Please ensure MySQL is running in XAMPP, <code>database.sql</code> has been imported, and your credentials in <code>config/database.php</code> or <code>config/config.local.php</code> are correct.</p>'
            . '</div></body></html>';
        exit;
    }

    return $pdo;
}

