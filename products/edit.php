<?php
/**
 * Product Management — Edit Product
 * Note: Stock quantity cannot be edited directly here; all stock changes must go through Stock Management.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    set_flash('danger', 'Product not found.');
    redirect('products/index.php');
}

$errors = [];
$form = [
    'sku'             => (string) $product['sku'],
    'barcode'         => (string) ($product['barcode'] ?? ''),
    'name'            => (string) $product['name'],
    'category_id'     => (string) $product['category_id'],
    'supplier_id'     => (string) ($product['supplier_id'] ?? ''),
    'description'     => (string) ($product['description'] ?? ''),
    'purchase_price'  => (string) $product['purchase_price'],
    'selling_price'   => (string) $product['selling_price'],
    'min_stock_level' => (string) $product['min_stock_level'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('products/edit.php?id=' . $id);

    foreach ($form as $k => $v) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    $sku           = strtoupper($form['sku']);
    $barcode       = $form['barcode'] !== '' ? $form['barcode'] : null;
    $name          = $form['name'];
    $categoryId    = (int) $form['category_id'];
    $supplierId    = $form['supplier_id'] !== '' ? (int) $form['supplier_id'] : null;
    $description   = $form['description'];
    $purchasePrice = is_numeric($form['purchase_price']) ? (float) $form['purchase_price'] : -1;
    $sellingPrice  = is_numeric($form['selling_price']) ? (float) $form['selling_price'] : -1;
    $minStock      = filter_var($form['min_stock_level'], FILTER_VALIDATE_INT);
    $removeImage   = !empty($_POST['remove_image']);

    if ($sku === '' || strlen($sku) < 2) {
        $errors[] = 'Product SKU is required.';
    }
    if ($name === '' || strlen($name) < 2) {
        $errors[] = 'Product name is required.';
    }
    if ($categoryId <= 0) {
        $errors[] = 'Please select a valid category.';
    }
    if ($purchasePrice < 0) {
        $errors[] = 'Purchase price must be 0 or greater.';
    }
    if ($sellingPrice < 0) {
        $errors[] = 'Selling price must be 0 or greater.';
    }
    if ($minStock === false || $minStock < 0) {
        $errors[] = 'Minimum stock level must be a whole number (0 or greater).';
    }

    if (empty($errors)) {
        $chk = $pdo->prepare('SELECT id FROM products WHERE sku = ? AND id <> ? LIMIT 1');
        $chk->execute([$sku, $id]);
        if ($chk->fetch()) {
            $errors[] = 'Another product already uses SKU "' . $sku . '".';
        }
        if ($barcode !== null) {
            $chkBc = $pdo->prepare('SELECT id FROM products WHERE barcode = ? AND id <> ? LIMIT 1');
            $chkBc->execute([$barcode, $id]);
            if ($chkBc->fetch()) {
                $errors[] = 'Another product already uses Barcode "' . $barcode . '".';
            }
        }
    }

    $imageName = $product['image'];
    if (empty($errors)) {
        try {
            if ($removeImage && !empty($imageName)) {
                delete_product_image($imageName);
                $imageName = null;
            }
            if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $imageName = upload_product_image($_FILES['image'], $imageName);
            }
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }

    if (empty($errors)) {
        try {
            $upd = $pdo->prepare(
                'UPDATE products
                 SET sku = ?, barcode = ?, name = ?, category_id = ?, supplier_id = ?, description = ?,
                     purchase_price = ?, selling_price = ?, min_stock_level = ?, image = ?
                 WHERE id = ?'
            );
            $upd->execute([
                $sku,
                $barcode,
                $name,
                $categoryId,
                $supplierId,
                $description !== '' ? $description : null,
                $purchasePrice,
                $sellingPrice,
                (int) $minStock,
                $imageName,
                $id,
            ]);

            log_activity($pdo, 'update_product', 'products', "Updated product #{$id} ({$name} / {$sku}).");
            set_flash('success', "Product \"{$name}\" updated successfully.");
            redirect('products/view.php?id=' . $id);
        } catch (Throwable $e) {
            error_log('[IMS Update Product Error] ' . $e->getMessage());
            $errors[] = 'Failed to update product.';
        }
    }
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$suppliers  = $pdo->query('SELECT id, name FROM suppliers ORDER BY name ASC')->fetchAll();

$pageTitle = 'Edit Product';
$activePage = 'products';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Edit Product: <?= e($product['name']) ?></h2>
        <p class="text-muted small mb-0">SKU: <code><?= e($product['sku']) ?></code> &bull; ID #<?= (int) $product['id'] ?></p>
    </div>
    <a href="<?= e(url('products/view.php?id=' . $id)) ?>" class="btn btn-light border btn-sm">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Details
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger border-0 shadow-sm">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="<?= e(url('products/edit.php?id=' . $id)) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="ims-card">
                <div class="ims-card-header">
                    <h3 class="ims-card-title"><i class="fa-regular fa-pen-to-square text-emerald"></i> Product Information</h3>
                </div>
                <div class="ims-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="sku" class="form-label fw-semibold">Product SKU <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="sku" name="sku" value="<?= e($form['sku']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="barcode" class="form-label fw-semibold">Barcode</label>
                            <input type="text" class="form-control" id="barcode" name="barcode" value="<?= e($form['barcode']) ?>">
                        </div>
                        <div class="col-12">
                            <label for="name" class="form-label fw-semibold">Product Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" value="<?= e($form['name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="category_id" class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="category_id" name="category_id" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>" <?= (string) $form['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="supplier_id" class="form-label fw-semibold">Preferred Supplier</label>
                            <select class="form-select" id="supplier_id" name="supplier_id">
                                <option value="">-- None --</option>
                                <?php foreach ($suppliers as $sup): ?>
                                    <option value="<?= (int) $sup['id'] ?>" <?= (string) $form['supplier_id'] === (string) $sup['id'] ? 'selected' : '' ?>>
                                        <?= e($sup['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="description" class="form-label fw-semibold">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?= e($form['description']) ?></textarea>
                        </div>
                    </div>

                    <hr class="my-4">
                    <h6 class="fw-bold text-primary-green mb-3">Pricing &amp; Stock Control</h6>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label for="purchase_price" class="form-label fw-semibold">Purchase Price <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><?= e(CURRENCY_SYMBOL) ?></span>
                                <input type="number" step="0.01" min="0" class="form-control" id="purchase_price" name="purchase_price" value="<?= e($form['purchase_price']) ?>" required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label for="selling_price" class="form-label fw-semibold">Selling Price <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><?= e(CURRENCY_SYMBOL) ?></span>
                                <input type="number" step="0.01" min="0" class="form-control" id="selling_price" name="selling_price" value="<?= e($form['selling_price']) ?>" required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Current Stock</label>
                            <input type="text" class="form-control bg-light fw-bold" value="<?= (int) $product['quantity'] ?> units" disabled>
                            <div class="form-text">
                                <a href="<?= e(url('stock/adjustment.php?product_id=' . $id)) ?>" class="text-emerald text-decoration-none">Adjust via Stock Control</a>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label for="min_stock_level" class="form-label fw-semibold">Min Stock Level <span class="text-danger">*</span></label>
                            <input type="number" step="1" min="0" class="form-control" id="min_stock_level" name="min_stock_level" value="<?= e($form['min_stock_level']) ?>" required>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="ims-card mb-3">
                <div class="ims-card-header">
                    <h3 class="ims-card-title"><i class="fa-regular fa-image text-emerald"></i> Product Image</h3>
                </div>
                <div class="ims-card-body text-center">
                    <img id="productImgPreview" src="<?= e(product_image_url($product['image'])) ?>" alt="<?= e($product['name']) ?>" class="product-detail-img mb-3">
                    <input type="file" class="form-control form-control-sm" id="image" name="image" accept=".jpg,.jpeg,.png,.webp,.gif" data-preview-target="productImgPreview">
                    <?php if (!empty($product['image'])): ?>
                        <div class="form-check text-start mt-2">
                            <input class="form-check-input" type="checkbox" value="1" id="remove_image" name="remove_image">
                            <label class="form-check-label small text-danger" for="remove_image">Remove current image</label>
                        </div>
                    <?php endif; ?>
                    <div class="form-text mt-2">Allowed: JPG, PNG, WEBP, GIF &bull; Max size: 2 MB.</div>
                </div>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary py-2 fw-semibold">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Save Changes
                </button>
                <a href="<?= e(url('products/view.php?id=' . $id)) ?>" class="btn btn-light border">Cancel</a>
            </div>
        </div>
    </div>
</form>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

