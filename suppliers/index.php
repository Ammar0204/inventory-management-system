<?php
/**
 * Supplier Management — Add, View, Edit, Delete, Search, View Supplier Details
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('suppliers/index.php');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create' || $action === 'update') {
        $id            = (int) ($_POST['id'] ?? 0);
        $name          = trim((string) ($_POST['name'] ?? ''));
        $companyName   = trim((string) ($_POST['company_name'] ?? ''));
        $contactPerson = trim((string) ($_POST['contact_person'] ?? ''));
        $phone         = trim((string) ($_POST['phone'] ?? ''));
        $email         = trim((string) ($_POST['email'] ?? ''));
        $address       = trim((string) ($_POST['address'] ?? ''));
        $city          = trim((string) ($_POST['city'] ?? ''));
        $notes         = trim((string) ($_POST['notes'] ?? ''));

        $errs = [];
        if (strlen($name) < 2) $errs[] = 'Supplier name is required.';
        if (strlen($companyName) < 2) $errs[] = 'Company name is required.';
        if (strlen($contactPerson) < 2) $errs[] = 'Contact person is required.';
        if (!is_valid_phone($phone)) $errs[] = 'Please enter a valid phone number (7-15 digits).';
        if (!is_valid_email($email)) $errs[] = 'Please enter a valid email address.';

        if (!empty($errs)) {
            set_flash('danger', implode(' ', $errs));
            redirect('suppliers/index.php');
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO suppliers (name, company_name, contact_person, phone, email, address, city, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $name, $companyName, $contactPerson, $phone, $email,
                $address !== '' ? $address : null,
                $city !== '' ? $city : null,
                $notes !== '' ? $notes : null,
            ]);
            log_activity($pdo, 'create_supplier', 'suppliers', "Added supplier \"{$name}\" ({$companyName}).");
            set_flash('success', "Supplier \"{$name}\" added successfully.");
        } else {
            $stmt = $pdo->prepare(
                'UPDATE suppliers
                 SET name = ?, company_name = ?, contact_person = ?, phone = ?, email = ?, address = ?, city = ?, notes = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $name, $companyName, $contactPerson, $phone, $email,
                $address !== '' ? $address : null,
                $city !== '' ? $city : null,
                $notes !== '' ? $notes : null,
                $id,
            ]);
            log_activity($pdo, 'update_supplier', 'suppliers', "Updated supplier #{$id} ({$name}).");
            set_flash('success', "Supplier \"{$name}\" updated successfully.");
        }
        redirect('suppliers/index.php');
    }

    if ($action === 'delete') {
        require_admin('suppliers/index.php');
        $id = (int) ($_POST['id'] ?? 0);

        $chk = $pdo->prepare('SELECT id, name FROM suppliers WHERE id = ?');
        $chk->execute([$id]);
        $sup = $chk->fetch();
        if (!$sup) {
            set_flash('danger', 'Supplier not found.');
            redirect('suppliers/index.php');
        }

        $pChk = $pdo->prepare('SELECT COUNT(*) FROM purchases WHERE supplier_id = ?');
        $pChk->execute([$id]);
        $purchaseCount = (int) $pChk->fetchColumn();

        if ($purchaseCount > 0) {
            set_flash('warning', "Cannot delete supplier \"{$sup['name']}\" because {$purchaseCount} purchase order(s) reference this supplier.");
            redirect('suppliers/index.php');
        }

        $pdo->prepare('DELETE FROM suppliers WHERE id = ?')->execute([$id]);
        log_activity($pdo, 'delete_supplier', 'suppliers', "Deleted supplier #{$id} ({$sup['name']}).");
        set_flash('success', "Supplier \"{$sup['name']}\" deleted successfully.");
        redirect('suppliers/index.php');
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$viewId = (int) ($_GET['view'] ?? 0);

$whereSql = '';
$params = [];
if ($search !== '') {
    $whereSql = 'WHERE s.name LIKE ? OR s.company_name LIKE ? OR s.contact_person LIKE ? OR s.email LIKE ? OR s.phone LIKE ? OR s.city LIKE ?';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like, $like, $like];
}

$stmt = $pdo->prepare("
    SELECT s.*,
           (SELECT COUNT(*) FROM products p WHERE p.supplier_id = s.id) AS product_count,
           (SELECT COUNT(*) FROM purchases pu WHERE pu.supplier_id = s.id) AS purchase_count,
           (SELECT COALESCE(SUM(pu.total_amount), 0) FROM purchases pu WHERE pu.supplier_id = s.id AND pu.status = 'received') AS total_purchased
    FROM suppliers s
    {$whereSql}
    ORDER BY s.name ASC
");
$stmt->execute($params);
$suppliers = $stmt->fetchAll();

// Optional supplier detail panel
$viewSupplier = null;
$viewProducts = [];
$viewPurchases = [];
if ($viewId > 0) {
    $vs = $pdo->prepare('SELECT * FROM suppliers WHERE id = ? LIMIT 1');
    $vs->execute([$viewId]);
    $viewSupplier = $vs->fetch() ?: null;

    if ($viewSupplier) {
        $vp = $pdo->prepare('SELECT id, sku, name, quantity, purchase_price FROM products WHERE supplier_id = ? ORDER BY name ASC');
        $vp->execute([$viewId]);
        $viewProducts = $vp->fetchAll();

        $vpo = $pdo->prepare('SELECT id, reference_number, purchase_date, status, total_amount FROM purchases WHERE supplier_id = ? ORDER BY purchase_date DESC LIMIT 10');
        $vpo->execute([$viewId]);
        $viewPurchases = $vpo->fetchAll();
    }
}

$pageTitle = 'Suppliers';
$activePage = 'suppliers';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Supplier Directory</h2>
        <p class="text-muted small mb-0">Manage vendor contacts, supplied products, and purchase relationships.</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" id="btnAddSupplier">
        <i class="fa-solid fa-plus me-1"></i> Add Supplier
    </button>
</div>

<?php if ($viewSupplier): ?>
    <div class="ims-card mb-4 border-success">
        <div class="ims-card-header bg-soft-emerald">
            <h3 class="ims-card-title">
                <i class="fa-solid fa-building"></i> Supplier Details: <?= e($viewSupplier['name']) ?>
            </h3>
            <a href="<?= e(url('suppliers/index.php' . ($search !== '' ? '?search=' . urlencode($search) : ''))) ?>" class="btn btn-sm btn-light border">
                <i class="fa-solid fa-xmark me-1"></i> Close
            </a>
        </div>
        <div class="ims-card-body">
            <div class="row g-4">
                <div class="col-md-4">
                    <h6 class="fw-bold text-primary-green mb-2">Contact Information</h6>
                    <dl class="row small mb-0">
                        <dt class="col-5 text-muted">Company</dt><dd class="col-7 fw-semibold"><?= e($viewSupplier['company_name']) ?></dd>
                        <dt class="col-5 text-muted">Contact Person</dt><dd class="col-7"><?= e($viewSupplier['contact_person']) ?></dd>
                        <dt class="col-5 text-muted">Phone</dt><dd class="col-7"><?= e($viewSupplier['phone']) ?></dd>
                        <dt class="col-5 text-muted">Email</dt><dd class="col-7"><?= e($viewSupplier['email']) ?></dd>
                        <dt class="col-5 text-muted">Address</dt><dd class="col-7"><?= e(trim(($viewSupplier['address'] ?? '') . ', ' . ($viewSupplier['city'] ?? ''), ', ') ?: '—') ?></dd>
                        <dt class="col-5 text-muted">Created</dt><dd class="col-7"><?= e(format_date($viewSupplier['created_at'])) ?></dd>
                    </dl>
                    <?php if (!empty($viewSupplier['notes'])): ?>
                        <div class="mt-2 p-2 bg-light rounded small"><strong>Notes:</strong> <?= nl2br(e($viewSupplier['notes'])) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <h6 class="fw-bold text-primary-green mb-2">Supplied Products (<?= count($viewProducts) ?>)</h6>
                    <?php if (empty($viewProducts)): ?>
                        <p class="text-muted small">No products currently linked to this supplier.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($viewProducts as $vp): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                    <a href="<?= e(url('products/view.php?id=' . (int) $vp['id'])) ?>" class="text-decoration-none text-dark fw-semibold">
                                        <?= e($vp['name']) ?>
                                    </a>
                                    <span class="badge bg-soft-emerald"><?= (int) $vp['quantity'] ?> in stock</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <h6 class="fw-bold text-primary-green mb-2">Recent Purchases (<?= count($viewPurchases) ?>)</h6>
                    <?php if (empty($viewPurchases)): ?>
                        <p class="text-muted small">No purchase orders placed with this supplier yet.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($viewPurchases as $vpo): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                    <div>
                                        <a href="<?= e(url('purchases/view.php?id=' . (int) $vpo['id'])) ?>" class="fw-semibold text-decoration-none text-primary-green">
                                            <?= e($vpo['reference_number']) ?>
                                        </a>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= e(format_date($vpo['purchase_date'])) ?></div>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-semibold"><?= e(format_currency($vpo['total_amount'])) ?></div>
                                        <span class="badge <?= $vpo['status'] === 'received' ? 'badge-soft-success' : ($vpo['status'] === 'pending' ? 'badge-soft-warning' : 'badge-soft-danger') ?>">
                                            <?= ucfirst(e($vpo['status'])) ?>
                                        </span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Search Bar -->
<div class="ims-card mb-4">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('suppliers/index.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" class="form-control" name="search" value="<?= e($search) ?>" placeholder="Search by supplier, company, contact, phone, email, city...">
                </div>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm">Search</button>
                <?php if ($search !== ''): ?>
                    <a href="<?= e(url('suppliers/index.php')) ?>" class="btn btn-light border btn-sm">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Suppliers Table -->
<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Supplier &amp; Company</th>
                    <th>Contact Person</th>
                    <th>Phone &amp; Email</th>
                    <th>City</th>
                    <th class="text-end">Products</th>
                    <th class="text-end">Received POs</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($suppliers)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-5">No suppliers found.</td></tr>
                <?php else: ?>
                    <?php foreach ($suppliers as $sup): ?>
                        <tr>
                            <td class="text-muted small">#<?= (int) $sup['id'] ?></td>
                            <td>
                                <a href="<?= e(url('suppliers/index.php?view=' . (int) $sup['id'])) ?>" class="fw-semibold text-decoration-none text-primary-green d-block">
                                    <?= e($sup['name']) ?>
                                </a>
                                <span class="small text-muted"><?= e($sup['company_name']) ?></span>
                            </td>
                            <td class="small"><?= e($sup['contact_person']) ?></td>
                            <td class="small">
                                <div><i class="fa-solid fa-phone text-muted me-1"></i><?= e($sup['phone']) ?></div>
                                <div class="text-muted"><i class="fa-regular fa-envelope me-1"></i><?= e($sup['email']) ?></div>
                            </td>
                            <td class="small"><?= e($sup['city'] ?: '—') ?></td>
                            <td class="text-end"><span class="badge bg-soft-emerald"><?= (int) $sup['product_count'] ?></span></td>
                            <td class="text-end small">
                                <div class="fw-semibold"><?= e(format_currency($sup['total_purchased'])) ?></div>
                                <div class="text-muted"><?= (int) $sup['purchase_count'] ?> PO(s)</div>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('suppliers/index.php?view=' . (int) $sup['id'])) ?>" class="btn btn-sm btn-light border" title="View Details">
                                    <i class="fa-regular fa-eye"></i>
                                </a>
                                <button type="button"
                                        class="btn btn-sm btn-light border btn-edit-supplier"
                                        data-supplier="<?= e(json_encode($sup, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"
                                        title="Edit Supplier">
                                    <i class="fa-regular fa-pen-to-square text-primary"></i>
                                </button>
                                <?php if (is_admin()): ?>
                                    <form method="POST" action="<?= e(url('suppliers/index.php')) ?>" class="d-inline" id="del-sup-<?= (int) $sup['id'] ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $sup['id'] ?>">
                                        <button type="button"
                                                class="btn btn-sm btn-light border"
                                                title="Delete Supplier"
                                                data-confirm-form="del-sup-<?= (int) $sup['id'] ?>"
                                                data-confirm-title="Delete Supplier"
                                                data-confirm-message="Delete supplier &quot;<?= e($sup['name']) ?>&quot;?"
                                                data-confirm-btn-text="Delete">
                                            <i class="fa-regular fa-trash-can text-danger"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Supplier Modal -->
<div class="modal fade" id="supplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= e(url('suppliers/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="sup_action" value="create">
                <input type="hidden" name="id" id="sup_id" value="0">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-primary-green" id="supModalTitle">Add Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="sup_name" class="form-label fw-semibold">Supplier Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="sup_name" name="name" required>
                        </div>
                        <div class="col-md-6">
                            <label for="sup_company" class="form-label fw-semibold">Company Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="sup_company" name="company_name" required>
                        </div>
                        <div class="col-md-4">
                            <label for="sup_contact" class="form-label fw-semibold">Contact Person <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="sup_contact" name="contact_person" required>
                        </div>
                        <div class="col-md-4">
                            <label for="sup_phone" class="form-label fw-semibold">Phone Number <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="sup_phone" name="phone" required placeholder="+1-555-000-0000">
                        </div>
                        <div class="col-md-4">
                            <label for="sup_email" class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="sup_email" name="email" required placeholder="vendor@company.com">
                        </div>
                        <div class="col-md-8">
                            <label for="sup_address" class="form-label fw-semibold">Address</label>
                            <input type="text" class="form-control" id="sup_address" name="address">
                        </div>
                        <div class="col-md-4">
                            <label for="sup_city" class="form-label fw-semibold">City</label>
                            <input type="text" class="form-control" id="sup_city" name="city">
                        </div>
                        <div class="col-12">
                            <label for="sup_notes" class="form-label fw-semibold">Notes</label>
                            <textarea class="form-control" id="sup_notes" name="notes" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="supSubmitBtn">Save Supplier</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('supplierModal');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;

    function resetForm() {
        document.getElementById('sup_action').value = 'create';
        document.getElementById('sup_id').value = '0';
        document.getElementById('supModalTitle').textContent = 'Add Supplier';
        document.getElementById('supSubmitBtn').textContent = 'Save Supplier';
        ['sup_name','sup_company','sup_contact','sup_phone','sup_email','sup_address','sup_city','sup_notes'].forEach(function (id) {
            document.getElementById(id).value = '';
        });
    }

    document.getElementById('btnAddSupplier')?.addEventListener('click', function () {
        resetForm();
        if (modal) modal.show();
    });

    document.querySelectorAll('.btn-edit-supplier').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const s = JSON.parse(btn.dataset.supplier || '{}');
            document.getElementById('sup_action').value = 'update';
            document.getElementById('sup_id').value = s.id || 0;
            document.getElementById('supModalTitle').textContent = 'Edit Supplier';
            document.getElementById('supSubmitBtn').textContent = 'Update Supplier';
            document.getElementById('sup_name').value = s.name || '';
            document.getElementById('sup_company').value = s.company_name || '';
            document.getElementById('sup_contact').value = s.contact_person || '';
            document.getElementById('sup_phone').value = s.phone || '';
            document.getElementById('sup_email').value = s.email || '';
            document.getElementById('sup_address').value = s.address || '';
            document.getElementById('sup_city').value = s.city || '';
            document.getElementById('sup_notes').value = s.notes || '';
            if (modal) modal.show();
        });
    });
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>

