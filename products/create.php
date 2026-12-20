<?php
/**
 * Product Management — Add New Product
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();
$errors = [];

$form = [
    'sku'             => '',
    'barcode'         => '',
    'name'            => '',
    'category_id'     => '',
    'supplier_id'     => '',
    'description'     => '',
    'purchase_price'  => '0.00',
    'selling_price'   => '0.00',
    'quantity'        => '0',
    'min_stock_level' => '10',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('products/create.php');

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
    $quantity      = filter_var($form['quantity'], FILTER_VALIDATE_INT);
    $minStock      = filter_var($form['min_stock_level'], FILTER_VALIDATE_INT);

    if ($sku === '' || strlen($sku) < 2) {
        $errors[] = 'Product SKU is required (at least 2 characters).';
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
    if ($quantity === false || $quantity < 0) {
        $errors[] = 'Opening quantity must be a whole number (0 or greater).';
    }
    if ($minStock === false || $minStock < 0) {
        $errors[] = 'Minimum stock level must be a whole number (0 or greater).';
    }

    // Check unique SKU & Barcode
    if (empty($errors)) {
        $chk = $pdo->prepare('SELECT id FROM products WHERE sku = ? LIMIT 1');
        $chk->execute([$sku]);
        if ($chk->fetch()) {
            $errors[] = 'A product with SKU "' . $sku . '" already exists.';
        }

        if ($barcode !== null) {
            $chkBc = $pdo->prepare('SELECT id FROM products WHERE barcode = ? LIMIT 1');
            $chkBc->execute([$barcode]);
            if ($chkBc->fetch()) {
                $errors[] = 'A product with Barcode "' . $barcode . '" already exists.';
            }
        }
    }

    $uploadedImage = null;
    if (empty($errors) && isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $uploadedImage = upload_product_image($_FILES['image']);
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Insert product with quantity = 0 first, then apply opening stock through record_stock_movement()
            // so every single unit of stock has an audited stock_transactions record.
            $stmt = $pdo->prepare(
                'INSERT INTO products (sku, barcode, name, category_id, supplier_id, description, purchase_price, selling_price, quantity, min_stock_level, image)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)'
            );
            $stmt->execute([
                $sku,
                $barcode,
                $name,
                $categoryId,
                $supplierId,
                $description !== '' ? $description : null,
                $purchasePrice,
                $sellingPrice,
                (int) $minStock,
                $uploadedImage,
            ]);

            $productId = (int) $pdo->lastInsertId();

            if ((int) $quantity > 0) {
                record_stock_movement($pdo, $productId, 'stock_in', (int) $quantity, [
                    'unit_price'       => $purchasePrice,
                    'supplier_id'      => $supplierId,
                    'reason'           => 'Initial opening stock',
                    'reference_number' => 'INIT-' . $sku,
                    'notes'            => 'Opening balance recorded when product was created.',
                ]);
            }

            log_activity($pdo, 'create_product', 'products', "Created product {$name} (SKU: {$sku}) with opening stock {$quantity}.");
            $pdo->commit();

            set_flash('success', "Product \"{$name}\" added successfully.");
            redirect('products/view.php?id=' . $productId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($uploadedImage !== null) {
                delete_product_image($uploadedImage);
            }
            error_log('[IMS Create Product Error] ' . $e->getMessage());
            $errors[] = 'Failed to create product. Please verify all inputs and try again.';
        }
    }
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$suppliers  = $pdo->query('SELECT id, name FROM suppliers ORDER BY name ASC')->fetchAll();

$pageTitle = 'Add Product';
$activePage = 'products';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Add New Product</h2>
        <p class="text-muted small mb-0">Create a catalog item with pricing, reorder threshold, and optional opening stock.</p>
    </div>
    <a href="<?= e(url('products/index.php')) ?>" class="btn btn-light border btn-sm">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Products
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

<form method="POST" action="<?= e(url('products/create.php')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="ims-card">
                <div class="ims-card-header">
                    <h3 class="ims-card-title"><i class="fa-solid fa-box text-emerald"></i> Product Information</h3>
                </div>
                <div class="ims-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="sku" class="form-label fw-semibold">Product SKU <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="sku" name="sku" value="<?= e($form['sku']) ?>" placeholder="e.g. ELC-MS-1009" required>
                        </div>
                        <div class="col-md-6">
                            <label for="barcode" class="form-label fw-semibold">Barcode (Optional)</label>
                            <input type="text" class="form-control" id="barcode" name="barcode" value="<?= e($form['barcode']) ?>" placeholder="e.g. 890100100199">
                        </div>
                        <div class="col-12">
                            <label for="name" class="form-label fw-semibold">Product Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" value="<?= e($form['name']) ?>" placeholder="Enter descriptive product name" required>
                        </div>
                        <div class="col-md-6">
                            <label for="category_id" class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="category_id" name="category_id" required>
                                <option value="">-- Select Category --</option>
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
                            <textarea class="form-control" id="description" name="description" rows="3" placeholder="Specifications, packaging details, warranty info..."><?= e($form['description']) ?></textarea>
                        </div>
                    </div>

                    <hr class="my-4">
                    <h6 class="fw-bold text-primary-green mb-3">Pricing &amp; Inventory Levels</h6>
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
                            <label for="quantity" class="form-label fw-semibold">Opening Quantity <span class="text-danger">*</span></label>
                            <input type="number" step="1" min="0" class="form-control" id="quantity" name="quantity" value="<?= e($form['quantity']) ?>" required>
                            <div class="form-text">Recorded automatically as a Stock In entry.</div>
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
                    <img id="productImgPreview" src="<?= e(url('assets/images/placeholder-product.svg')) ?>" alt="Preview" class="product-detail-img mb-3">
                    <input type="file" class="form-control form-control-sm" id="image" name="image" accept=".jpg,.jpeg,.png,.webp,.gif" data-preview-target="productImgPreview">
                    <div class="form-text mt-2">Allowed: JPG, PNG, WEBP, GIF &bull; Max size: 2 MB.</div>
                </div>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary py-2 fw-semibold">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Save Product
                </button>
                <a href="<?= e(url('products/index.php')) ?>" class="btn btn-light border">Cancel</a>
            </div>
        </div>
    </div>
</form>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>

