<?php
/**
 * Customer Management — Add, Edit, Delete, View, Search & Purchase History
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('customers/index.php');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create' || $action === 'update') {
        $id      = (int) ($_POST['id'] ?? 0);
        $name    = trim((string) ($_POST['name'] ?? ''));
        $phone   = trim((string) ($_POST['phone'] ?? ''));
        $email   = trim((string) ($_POST['email'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));

        $errs = [];
        if (strlen($name) < 2) $errs[] = 'Customer name is required.';
        if (!is_valid_phone($phone)) $errs[] = 'Please provide a valid phone number.';
        if ($email !== '' && !is_valid_email($email)) $errs[] = 'Please provide a valid email address.';

        if (!empty($errs)) {
            set_flash('danger', implode(' ', $errs));
            redirect('customers/index.php');
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO customers (name, phone, email, address) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $phone, $email !== '' ? $email : null, $address !== '' ? $address : null]);
            log_activity($pdo, 'create_customer', 'customers', "Added customer \"{$name}\".");
            set_flash('success', "Customer \"{$name}\" added successfully.");
        } else {
            $stmt = $pdo->prepare('UPDATE customers SET name = ?, phone = ?, email = ?, address = ? WHERE id = ?');
            $stmt->execute([$name, $phone, $email !== '' ? $email : null, $address !== '' ? $address : null, $id]);
            log_activity($pdo, 'update_customer', 'customers', "Updated customer #{$id} ({$name}).");
            set_flash('success', "Customer \"{$name}\" updated successfully.");
        }
        redirect('customers/index.php');
    }

    if ($action === 'delete') {
        require_admin('customers/index.php');
        $id = (int) ($_POST['id'] ?? 0);

        $chk = $pdo->prepare('SELECT id, name FROM customers WHERE id = ?');
        $chk->execute([$id]);
        $cust = $chk->fetch();

        if (!$cust) {
            set_flash('danger', 'Customer not found.');
            redirect('customers/index.php');
        }

        // Sales FK has ON DELETE SET NULL while retaining customer_name snapshot on invoice
        $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$id]);
        log_activity($pdo, 'delete_customer', 'customers', "Deleted customer #{$id} ({$cust['name']}).");
        set_flash('success', "Customer \"{$cust['name']}\" deleted. Past invoices retain the customer's name.");
        redirect('customers/index.php');
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$viewId = (int) ($_GET['view'] ?? 0);

$whereSql = '';
$params = [];
if ($search !== '') {
    $whereSql = 'WHERE c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.address LIKE ?';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
}

$stmt = $pdo->prepare("
    SELECT c.*,
           (SELECT COUNT(*) FROM sales s WHERE s.customer_id = c.id) AS order_count,
           (SELECT COALESCE(SUM(s.grand_total), 0) FROM sales s WHERE s.customer_id = c.id) AS total_spent
    FROM customers c
    {$whereSql}
    ORDER BY c.name ASC
");
$stmt->execute($params);
$customers = $stmt->fetchAll();

$viewCustomer = null;
$viewSales = [];
if ($viewId > 0) {
    $vc = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
    $vc->execute([$viewId]);
    $viewCustomer = $vc->fetch() ?: null;

    if ($viewCustomer) {
        $vs = $pdo->prepare('SELECT id, invoice_number, sale_date, subtotal, discount, grand_total, payment_method FROM sales WHERE customer_id = ? ORDER BY sale_date DESC, id DESC');
        $vs->execute([$viewId]);
        $viewSales = $vs->fetchAll();
    }
}

$pageTitle = 'Customers';
$activePage = 'customers';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Customer Directory</h2>
        <p class="text-muted small mb-0">Maintain customer profiles and review invoice purchase history.</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" id="btnAddCustomer">
        <i class="fa-solid fa-user-plus me-1"></i> Add Customer
    </button>
</div>

<?php if ($viewCustomer): ?>
    <div class="ims-card mb-4 border-success">
        <div class="ims-card-header bg-soft-emerald">
            <h3 class="ims-card-title">
                <i class="fa-solid fa-user-check"></i> Customer Profile &amp; Purchase History: <?= e($viewCustomer['name']) ?>
            </h3>
            <div class="d-flex gap-2">
                <a href="<?= e(url('sales/create.php?customer_id=' . (int) $viewCustomer['id'])) ?>" class="btn btn-sm btn-primary">
                    <i class="fa-solid fa-plus me-1"></i> New Sale
                </a>
                <a href="<?= e(url('customers/index.php')) ?>" class="btn btn-sm btn-light border">Close</a>
            </div>
        </div>
        <div class="ims-card-body">
            <div class="row g-4">
                <div class="col-md-4">
                    <h6 class="fw-bold text-primary-green mb-2">Contact Details</h6>
                    <dl class="row small mb-0">
                        <dt class="col-4 text-muted">Phone</dt><dd class="col-8 fw-semibold"><?= e($viewCustomer['phone']) ?></dd>
                        <dt class="col-4 text-muted">Email</dt><dd class="col-8"><?= e($viewCustomer['email'] ?: '—') ?></dd>
                        <dt class="col-4 text-muted">Address</dt><dd class="col-8"><?= e($viewCustomer['address'] ?: '—') ?></dd>
                        <dt class="col-4 text-muted">Joined</dt><dd class="col-8"><?= e(format_date($viewCustomer['created_at'])) ?></dd>
                    </dl>
                </div>
                <div class="col-md-8">
                    <h6 class="fw-bold text-primary-green mb-2">Purchase History (<?= count($viewSales) ?> invoice(s))</h6>
                    <?php if (empty($viewSales)): ?>
                        <p class="text-muted small mb-0">No sales invoices recorded for this customer yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-ims table-sm">
                                <thead>
                                    <tr>
                                        <th>Invoice #</th>
                                        <th>Date</th>
                                        <th>Payment</th>
                                        <th class="text-end">Discount</th>
                                        <th class="text-end">Grand Total</th>
                                        <th class="text-end">Invoice</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $lifetimeTotal = 0; foreach ($viewSales as $s): $lifetimeTotal += (float) $s['grand_total']; ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e($s['invoice_number']) ?></td>
                                            <td class="small"><?= e(format_date($s['sale_date'])) ?></td>
                                            <td class="small text-capitalize"><?= e(str_replace('_', ' ', $s['payment_method'])) ?></td>
                                            <td class="text-end small text-muted"><?= e(format_currency($s['discount'])) ?></td>
                                            <td class="text-end fw-bold"><?= e(format_currency($s['grand_total'])) ?></td>
                                            <td class="text-end">
                                                <a href="<?= e(url('sales/invoice.php?id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-light border">
                                                    <i class="fa-solid fa-file-invoice"></i> View
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-light">
                                        <td colspan="4" class="text-end fw-bold">Lifetime Spend:</td>
                                        <td class="text-end fw-bold text-emerald"><?= e(format_currency($lifetimeTotal)) ?></td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Search Bar -->
<div class="ims-card mb-4">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('customers/index.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" class="form-control" name="search" value="<?= e($search) ?>" placeholder="Search customers by name, phone, email, address...">
                </div>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm">Search</button>
                <?php if ($search !== ''): ?>
                    <a href="<?= e(url('customers/index.php')) ?>" class="btn btn-light border btn-sm">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Customers Table -->
<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Customer Name</th>
                    <th>Phone</th>
                    <th>Email</th>
                    <th>Address</th>
                    <th class="text-end">Purchases</th>
                    <th class="text-end">Total Spend</th>
                    <th>Created</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-5">No customers found.</td></tr>
                <?php else: ?>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td class="text-muted small">#<?= (int) $c['id'] ?></td>
                            <td>
                                <a href="<?= e(url('customers/index.php?view=' . (int) $c['id'])) ?>" class="fw-semibold text-decoration-none text-primary-green">
                                    <?= e($c['name']) ?>
                                </a>
                            </td>
                            <td class="small text-nowrap"><?= e($c['phone']) ?></td>
                            <td class="small text-muted"><?= e($c['email'] ?: '—') ?></td>
                            <td class="small text-muted" style="max-width: 220px;"><?= e($c['address'] ?: '—') ?></td>
                            <td class="text-end"><span class="badge bg-soft-emerald"><?= (int) $c['order_count'] ?></span></td>
                            <td class="text-end fw-semibold"><?= e(format_currency($c['total_spent'])) ?></td>
                            <td class="small text-muted text-nowrap"><?= e(format_date($c['created_at'])) ?></td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e(url('customers/index.php?view=' . (int) $c['id'])) ?>" class="btn btn-sm btn-light border" title="View Purchase History">
                                    <i class="fa-regular fa-eye"></i>
                                </a>
                                <button type="button"
                                        class="btn btn-sm btn-light border btn-edit-customer"
                                        data-customer="<?= e(json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"
                                        title="Edit Customer">
                                    <i class="fa-regular fa-pen-to-square text-primary"></i>
                                </button>
                                <?php if (is_admin()): ?>
                                    <form method="POST" action="<?= e(url('customers/index.php')) ?>" class="d-inline" id="del-cust-<?= (int) $c['id'] ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                        <button type="button"
                                                class="btn btn-sm btn-light border"
                                                title="Delete Customer"
                                                data-confirm-form="del-cust-<?= (int) $c['id'] ?>"
                                                data-confirm-title="Delete Customer"
                                                data-confirm-message="Delete customer &quot;<?= e($c['name']) ?>&quot;? Existing invoices will remain intact."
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

<!-- Add / Edit Customer Modal -->
<div class="modal fade" id="customerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= e(url('customers/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="cust_action" value="create">
                <input type="hidden" name="id" id="cust_id" value="0">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-primary-green" id="custModalTitle">Add Customer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="cust_name" class="form-label fw-semibold">Customer Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="cust_name" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="cust_phone" class="form-label fw-semibold">Phone Number <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="cust_phone" name="phone" required placeholder="+1-555-000-0000">
                    </div>
                    <div class="mb-3">
                        <label for="cust_email" class="form-label fw-semibold">Email Address</label>
                        <input type="email" class="form-control" id="cust_email" name="email" placeholder="customer@example.com">
                    </div>
                    <div class="mb-0">
                        <label for="cust_address" class="form-label fw-semibold">Address</label>
                        <textarea class="form-control" id="cust_address" name="address" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="custSubmitBtn">Save Customer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('customerModal');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;

    document.getElementById('btnAddCustomer')?.addEventListener('click', function () {
        document.getElementById('cust_action').value = 'create';
        document.getElementById('cust_id').value = '0';
        document.getElementById('custModalTitle').textContent = 'Add Customer';
        document.getElementById('custSubmitBtn').textContent = 'Save Customer';
        ['cust_name','cust_phone','cust_email','cust_address'].forEach(id => document.getElementById(id).value = '');
        if (modal) modal.show();
    });

    document.querySelectorAll('.btn-edit-customer').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const c = JSON.parse(btn.dataset.customer || '{}');
            document.getElementById('cust_action').value = 'update';
            document.getElementById('cust_id').value = c.id || 0;
            document.getElementById('custModalTitle').textContent = 'Edit Customer';
            document.getElementById('custSubmitBtn').textContent = 'Update Customer';
            document.getElementById('cust_name').value = c.name || '';
            document.getElementById('cust_phone').value = c.phone || '';
            document.getElementById('cust_email').value = c.email || '';
            document.getElementById('cust_address').value = c.address || '';
            if (modal) modal.show();
        });
    });
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>

