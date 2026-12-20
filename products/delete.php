<?php
/**
 * Product Management — Delete Product (Admin Only, POST + CSRF)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_admin('products/index.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('products/index.php');
}

require_csrf('products/index.php');

$pdo = get_db();
$id = (int) ($_POST['id'] ?? 0);

$stmt = $pdo->prepare('SELECT id, name, sku, image FROM products WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    set_flash('danger', 'Product not found.');
    redirect('products/index.php');
}

// Check if product is referenced in purchase_items or sale_items
$pCheck = $pdo->prepare('SELECT COUNT(*) FROM purchase_items WHERE product_id = ?');
$pCheck->execute([$id]);
$purchaseRefs = (int) $pCheck->fetchColumn();

$sCheck = $pdo->prepare('SELECT COUNT(*) FROM sale_items WHERE product_id = ?');
$sCheck->execute([$id]);
$saleRefs = (int) $sCheck->fetchColumn();

if ($purchaseRefs > 0 || $saleRefs > 0) {
    set_flash(
        'warning',
        sprintf(
            'Cannot delete "%s" because it is linked to %d purchase item(s) and %d sale item(s). Keeping it preserves financial records.',
            $product['name'],
            $purchaseRefs,
            $saleRefs
        )
    );
    redirect('products/index.php');
}

try {
    $del = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $del->execute([$id]);
    delete_product_image($product['image']);
    log_activity($pdo, 'delete_product', 'products', "Deleted product #{$id} ({$product['name']} / {$product['sku']}).");
    set_flash('success', "Product \"{$product['name']}\" deleted successfully.");
} catch (Throwable $e) {
    error_log('[IMS Delete Product Error] ' . $e->getMessage());
    set_flash('danger', 'Unable to delete product due to existing database references.');
}

redirect('products/index.php');
