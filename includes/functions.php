<?php
/**
 * Core Helper Functions, Security Utilities, Validation, Uploads & Stock Engine
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

/**
 * Start a hardened PHP session if not already started.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('IMS_SESSID');
    session_start();
}

/**
 * Build an application URL rooted at BASE_URL.
 */
function url(string $path = ''): string
{
    $base = defined('BASE_URL') ? BASE_URL : '';
    $path = ltrim($path, '/');
    return $path === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $path;
}

/**
 * Redirect cleanly and terminate execution.
 */
function redirect(string $path): never
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Escape HTML output against XSS.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format a numeric value as currency.
 */
function format_currency(float|int|string|null $amount): string
{
    $num = (float) ($amount ?? 0);
    $symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '$';
    $prefix = $num < 0 ? '-' . $symbol : $symbol;
    return $prefix . number_format(abs($num), 2);
}

/**
 * Format a date string safely.
 */
function format_date(?string $date, string $format = 'M d, Y'): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts === false ? e($date) : date($format, $ts);
}

/**
 * Format a datetime string safely.
 */
function format_datetime(?string $datetime, string $format = 'M d, Y h:i A'): string
{
    if (empty($datetime)) {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts === false ? e($datetime) : date($format, $ts);
}

/**
 * Set a one-time flash notification in session.
 * Types: success, danger, warning, info
 */
function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flash_messages'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear flash notifications.
 */
function get_flash_messages(): array
{
    start_secure_session();
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return is_array($messages) ? $messages : [];
}

/**
 * Generate or return the session CSRF token.
 */
function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output a hidden HTML input with the CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validate CSRF token for POST requests.
 */
function verify_csrf(?string $token = null): bool
{
    start_secure_session();
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = $_SESSION['csrf_token'] ?? '';
    return is_string($submitted) && is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
}

/**
 * Require a valid CSRF token or abort with 403 / flash redirect.
 */
function require_csrf(?string $redirectOnFail = null): void
{
    if (!verify_csrf()) {
        if ($redirectOnFail !== null) {
            set_flash('danger', 'Security verification failed (invalid CSRF token). Please try again.');
            redirect($redirectOnFail);
        }
        http_response_code(403);
        exit('Invalid CSRF token. Please refresh the page and try again.');
    }
}

/**
 * Compute stock status badge metadata.
 */
function stock_status(int $quantity, int $minLevel): array
{
    if ($quantity <= 0) {
        return ['key' => 'out', 'label' => 'Out of Stock', 'badge' => 'danger'];
    }
    if ($quantity <= $minLevel) {
        return ['key' => 'low', 'label' => 'Low Stock', 'badge' => 'warning'];
    }
    return ['key' => 'in', 'label' => 'In Stock', 'badge' => 'success'];
}

/**
 * Validate email address.
 */
function is_valid_email(string $email): bool
{
    return (bool) filter_var(trim($email), FILTER_VALIDATE_EMAIL);
}

/**
 * Validate phone number (digits, spaces, +, -, (), min 7 digits, max 20 chars).
 */
function is_valid_phone(string $phone): bool
{
    $phone = trim($phone);
    if (!preg_match('/^[0-9+\-\s().]{7,30}$/', $phone)) {
        return false;
    }
    $digits = preg_replace('/\D+/', '', $phone);
    return strlen((string) $digits) >= 7 && strlen((string) $digits) <= 15;
}

/**
 * Validate YYYY-MM-DD date string.
 */
function is_valid_date(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

/**
 * Return URL for a product image or the fallback placeholder SVG.
 */
function product_image_url(?string $image): string
{
    if (!empty($image)) {
        $safeFile = basename($image);
        $fullPath = APP_ROOT . '/uploads/products/' . $safeFile;
        if (is_file($fullPath)) {
            return url('uploads/products/' . rawurlencode($safeFile));
        }
    }
    return url('assets/images/placeholder-product.svg');
}

/**
 * Securely validate and upload a product image.
 *
 * @throws RuntimeException on validation or filesystem error
 */
function upload_product_image(array $file, ?string $oldImage = null): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return $oldImage;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed (error code ' . (int) $file['error'] . ').');
    }

    $maxBytes = 2 * 1024 * 1024; // 2 MB
    if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
        throw new RuntimeException('Product image must be smaller than 2 MB.');
    }

    $tmpPath = $file['tmp_name'] ?? '';
    if (!is_uploaded_file($tmpPath)) {
        throw new RuntimeException('Invalid uploaded file source.');
    }

    // Validate real MIME type via finfo
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    if (!isset($allowedMimes[$mime])) {
        throw new RuntimeException('Unsupported image format. Only JPG, PNG, WEBP, and GIF are allowed.');
    }

    // Secondary check on original extension
    $origExt = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $validExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($origExt, $validExts, true)) {
        throw new RuntimeException('Invalid file extension for product image.');
    }

    // Confirm valid image dimensions
    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false) {
        throw new RuntimeException('Uploaded file is not a valid image.');
    }

    $uploadDir = APP_ROOT . '/uploads/products';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new RuntimeException('Unable to prepare image upload directory.');
    }

    $newFilename = 'prod_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
    $destination = $uploadDir . '/' . $newFilename;

    if (!move_uploaded_file($tmpPath, $destination)) {
        throw new RuntimeException('Failed to save uploaded image.');
    }

    if (!empty($oldImage)) {
        delete_product_image($oldImage);
    }

    return $newFilename;
}

/**
 * Safely delete a previously uploaded product image.
 */
function delete_product_image(?string $filename): void
{
    if (empty($filename)) {
        return;
    }
    $safe = basename($filename);
    $path = APP_ROOT . '/uploads/products/' . $safe;
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Generate a unique sequential reference number (e.g. PO-2026-0004 or INV-2026-0004).
 */
function generate_reference(PDO $pdo, string $table, string $column, string $prefix): string
{
    $allowedTables = [
        'purchases'          => 'reference_number',
        'sales'              => 'invoice_number',
        'stock_transactions' => 'reference_number',
    ];
    if (!isset($allowedTables[$table]) || $allowedTables[$table] !== $column) {
        throw new InvalidArgumentException('Invalid table or column for reference generation.');
    }

    $year = date('Y');
    $like = $prefix . '-' . $year . '-%';
    $stmt = $pdo->prepare("SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$like]);
    $last = $stmt->fetchColumn();

    $nextSeq = 1;
    if (is_string($last) && preg_match('/(\d+)$/', $last, $matches)) {
        $nextSeq = ((int) $matches[1]) + 1;
    }

    return sprintf('%s-%s-%04d', $prefix, $year, $nextSeq);
}

/**
 * Create a system notification.
 */
function create_notification(PDO $pdo, string $type, string $title, string $message, ?string $link = null): void
{
    $allowed = ['low_stock', 'out_of_stock', 'new_sale', 'new_purchase', 'stock_adjustment', 'system'];
    if (!in_array($type, $allowed, true)) {
        $type = 'system';
    }

    // Prevent flooding identical unread notifications within the last hour
    $check = $pdo->prepare(
        'SELECT id FROM notifications WHERE type = ? AND title = ? AND is_read = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) LIMIT 1'
    );
    $check->execute([$type, $title]);
    if ($check->fetch()) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO notifications (type, title, message, link, is_read) VALUES (?, ?, ?, ?, 0)'
    );
    $stmt->execute([$type, $title, $message, $link]);
}

/**
 * Record a user activity log entry.
 */
function log_activity(PDO $pdo, string $action, string $module, string $description, ?int $userId = null): void
{
    if ($userId === null && isset($_SESSION['user']['id'])) {
        $userId = (int) $_SESSION['user']['id'];
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, module, description, ip_address) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $action, $module, $description, $ip]);
    } catch (Throwable $e) {
        error_log('[IMS Activity Log Error] ' . $e->getMessage());
    }
}

/**
 * Atomic, row-locked Stock Movement Engine.
 *
 * Every change to products.quantity MUST flow through this function so:
 *  - Row locking (SELECT ... FOR UPDATE) prevents race conditions
 *  - Negative stock is strictly impossible
 *  - Every movement writes an immutable stock_transactions row
 *  - Low stock / Out of stock / Important adjustment notifications fire automatically
 *
 * @param PDO    $pdo
 * @param int    $productId
 * @param string $type          'stock_in' | 'stock_out' | 'adjustment' | 'purchase' | 'sale'
 * @param int    $quantityInput Positive movement qty for in/out/purchase/sale; ACTUAL new stock for adjustment
 * @param array  $meta          Optional keys: unit_price, supplier_id, reason, reference_number, notes, transaction_date, user_id
 *
 * @return array{previous_stock:int, new_stock:int, delta:int, transaction_id:int, product:array}
 * @throws RuntimeException
 */
function record_stock_movement(PDO $pdo, int $productId, string $type, int $quantityInput, array $meta = []): array
{
    $validTypes = ['stock_in', 'stock_out', 'adjustment', 'purchase', 'sale'];
    if (!in_array($type, $validTypes, true)) {
        throw new InvalidArgumentException('Invalid stock transaction type.');
    }

    $startedTx = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $startedTx = true;
    }

    try {
        // Row-level lock to guarantee consistent concurrent stock calculations
        $stmt = $pdo->prepare('SELECT id, sku, name, quantity, min_stock_level, purchase_price, selling_price FROM products WHERE id = ? FOR UPDATE');
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if (!$product) {
            throw new RuntimeException('Selected product does not exist.');
        }

        $previousStock = (int) $product['quantity'];
        $minStock = (int) $product['min_stock_level'];

        if ($type === 'stock_in' || $type === 'purchase') {
            if ($quantityInput <= 0) {
                throw new RuntimeException('Stock-in quantity must be greater than zero.');
            }
            $newStock = $previousStock + $quantityInput;
            $storedQuantity = $quantityInput;
            $delta = $quantityInput;
        } elseif ($type === 'stock_out' || $type === 'sale') {
            if ($quantityInput <= 0) {
                throw new RuntimeException('Stock-out quantity must be greater than zero.');
            }
            if ($previousStock < $quantityInput) {
                throw new RuntimeException(sprintf(
                    'Insufficient stock for "%s" (SKU: %s). Available: %d, Requested: %d.',
                    $product['name'],
                    $product['sku'],
                    $previousStock,
                    $quantityInput
                ));
            }
            $newStock = $previousStock - $quantityInput;
            $storedQuantity = $quantityInput;
            $delta = -$quantityInput;
        } else {
            // adjustment: $quantityInput is the actual counted stock level
            if ($quantityInput < 0) {
                throw new RuntimeException('Actual stock quantity cannot be negative.');
            }
            $newStock = $quantityInput;
            $delta = $newStock - $previousStock;
            $storedQuantity = $delta;
        }

        // Update product quantity
        $update = $pdo->prepare('UPDATE products SET quantity = ? WHERE id = ?');
        $update->execute([$newStock, $productId]);

        $txDate = !empty($meta['transaction_date']) ? (string) $meta['transaction_date'] : date('Y-m-d H:i:s');
        if (strlen($txDate) === 10 && is_valid_date($txDate)) {
            $txDate .= ' ' . date('H:i:s');
        }

        $userId = isset($meta['user_id'])
            ? (int) $meta['user_id']
            : (isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null);

        $unitPrice = array_key_exists('unit_price', $meta) && $meta['unit_price'] !== null && $meta['unit_price'] !== ''
            ? (float) $meta['unit_price']
            : null;
        $supplierId = !empty($meta['supplier_id']) ? (int) $meta['supplier_id'] : null;
        $reason = isset($meta['reason']) ? trim((string) $meta['reason']) : null;
        $refNum = isset($meta['reference_number']) ? trim((string) $meta['reference_number']) : null;
        $notes = isset($meta['notes']) ? trim((string) $meta['notes']) : null;

        // Insert immutable transaction history
        $ins = $pdo->prepare(
            'INSERT INTO stock_transactions
                (product_id, transaction_type, quantity, previous_stock, new_stock, unit_price, supplier_id, reason, reference_number, notes, transaction_date, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $productId,
            $type,
            $storedQuantity,
            $previousStock,
            $newStock,
            $unitPrice,
            $supplierId,
            $reason !== '' ? $reason : null,
            $refNum !== '' ? $refNum : null,
            $notes !== '' ? $notes : null,
            $txDate,
            $userId,
        ]);

        $transactionId = (int) $pdo->lastInsertId();

        // Trigger notifications for critical stock states
        if ($newStock === 0 && $previousStock > 0) {
            create_notification(
                $pdo,
                'out_of_stock',
                'Out of Stock: ' . $product['name'],
                sprintf('Product %s (%s) has reached 0 units available.', $product['name'], $product['sku']),
                'products/view.php?id=' . $productId
            );
        } elseif ($newStock > 0 && $newStock <= $minStock && ($previousStock > $minStock || $delta < 0)) {
            create_notification(
                $pdo,
                'low_stock',
                'Low Stock: ' . $product['name'],
                sprintf('Product %s (%s) has %d units remaining (minimum level: %d).', $product['name'], $product['sku'], $newStock, $minStock),
                'products/view.php?id=' . $productId
            );
        }

        if ($type === 'adjustment' && abs($delta) > 0) {
            $sign = $delta > 0 ? '+' : '';
            create_notification(
                $pdo,
                'stock_adjustment',
                'Stock Adjusted: ' . $product['name'],
                sprintf(
                    'Adjusted %s (%s) from %d to %d (%s%d). Reason: %s',
                    $product['name'],
                    $product['sku'],
                    $previousStock,
                    $newStock,
                    $sign,
                    $delta,
                    $reason ?: 'Not specified'
                ),
                'stock/history.php?product_id=' . $productId
            );
        }

        if ($startedTx) {
            $pdo->commit();
        }

        return [
            'previous_stock' => $previousStock,
            'new_stock'      => $newStock,
            'delta'          => $delta,
            'transaction_id' => $transactionId,
            'product'        => $product,
        ];
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Get unread notification count.
 */
function get_unread_notification_count(PDO $pdo): int
{
    try {
        return (int) $pdo->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Get recent notifications for the top navbar dropdown.
 */
function get_recent_notifications(PDO $pdo, int $limit = 6): array
{
    try {
        $stmt = $pdo->prepare('SELECT * FROM notifications ORDER BY is_read ASC, created_at DESC LIMIT ?');
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Sanitize a cell value before exporting to CSV to prevent spreadsheet formula injection.
 */
function csv_safe_cell(mixed $value): string
{
    $str = (string) ($value ?? '');
    if ($str !== '' && preg_match('/^[=+@\t\r]/', $str)) {
        return "'" . $str;
    }
    if ($str !== '' && str_starts_with($str, '-') && !is_numeric($str)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Render pagination controls cleanly.
 */
function render_pagination(int $currentPage, int $totalPages, array $queryParams = []): string
{
    if ($totalPages <= 1) {
        return '';
    }

    unset($queryParams['page']);
    $buildUrl = static function (int $p) use ($queryParams): string {
        $params = array_merge($queryParams, ['page' => $p]);
        return '?' . http_build_query($params);
    };

    $html = '<nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0 justify-content-end">';

    $prevDisabled = $currentPage <= 1 ? ' disabled' : '';
    $html .= '<li class="page-item' . $prevDisabled . '"><a class="page-link" href="' . e($buildUrl(max(1, $currentPage - 1))) . '">&laquo;</a></li>';

    $start = max(1, $currentPage - 2);
    $end = min($totalPages, $currentPage + 2);
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $currentPage ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($buildUrl($i)) . '">' . $i . '</a></li>';
    }

    $nextDisabled = $currentPage >= $totalPages ? ' disabled' : '';
    $html .= '<li class="page-item' . $nextDisabled . '"><a class="page-link" href="' . e($buildUrl(min($totalPages, $currentPage + 1))) . '">&raquo;</a></li>';
    $html .= '</ul></nav>';

    return $html;
}
