<?php
/**
 * Category Management — Add, View, Edit, Delete (with Reassignment Guard), Search
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_login();

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('categories/index.php');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        if (strlen($name) < 2) {
            set_flash('danger', 'Category name must be at least 2 characters.');
            redirect('categories/index.php');
        }

        try {
            $stmt = $pdo->prepare('INSERT INTO categories (name, description) VALUES (?, ?)');
            $stmt->execute([$name, $description !== '' ? $description : null]);
            log_activity($pdo, 'create_category', 'categories', "Created category \"{$name}\".");
            set_flash('success', "Category \"{$name}\" added successfully.");
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                set_flash('danger', "A category named \"{$name}\" already exists.");
            } else {
                set_flash('danger', 'Failed to create category.');
            }
        }
        redirect('categories/index.php');
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        if ($id <= 0 || strlen($name) < 2) {
            set_flash('danger', 'Valid category ID and name are required.');
            redirect('categories/index.php');
        }

        try {
            $stmt = $pdo->prepare('UPDATE categories SET name = ?, description = ? WHERE id = ?');
            $stmt->execute([$name, $description !== '' ? $description : null, $id]);
            log_activity($pdo, 'update_category', 'categories', "Updated category #{$id} to \"{$name}\".");
            set_flash('success', "Category \"{$name}\" updated successfully.");
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                set_flash('danger', "Another category already uses the name \"{$name}\".");
            } else {
                set_flash('danger', 'Failed to update category.');
            }
        }
        redirect('categories/index.php');
    }

    if ($action === 'delete') {
        require_admin('categories/index.php');
        $id = (int) ($_POST['id'] ?? 0);
        $reassignTo = (int) ($_POST['reassign_to'] ?? 0);

        $catStmt = $pdo->prepare('SELECT id, name FROM categories WHERE id = ? LIMIT 1');
        $catStmt->execute([$id]);
        $cat = $catStmt->fetch();

        if (!$cat) {
            set_flash('danger', 'Category not found.');
            redirect('categories/index.php');
        }

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
        $cntStmt->execute([$id]);
        $assignedCount = (int) $cntStmt->fetchColumn();

        if ($assignedCount > 0 && $reassignTo <= 0) {
            set_flash(
                'warning',
                sprintf(
                    'Cannot delete category "%s" because %d product(s) are assigned to it. Reassign those products to another category first.',
                    $cat['name'],
                    $assignedCount
                )
            );
            redirect('categories/index.php');
        }

        if ($assignedCount > 0 && $reassignTo === $id) {
            set_flash('danger', 'Please select a different target category for reassignment.');
            redirect('categories/index.php');
        }

        try {
            $pdo->beginTransaction();

            if ($assignedCount > 0) {
                $targetChk = $pdo->prepare('SELECT id, name FROM categories WHERE id = ? LIMIT 1');
                $targetChk->execute([$reassignTo]);
                $targetCat = $targetChk->fetch();
                if (!$targetCat) {
                    $pdo->rollBack();
                    set_flash('danger', 'Target reassignment category does not exist.');
                    redirect('categories/index.php');
                }
                $pdo->prepare('UPDATE products SET category_id = ? WHERE category_id = ?')->execute([$reassignTo, $id]);
            }

            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            $note = $assignedCount > 0
                ? "Deleted category \"{$cat['name']}\" after reassigning {$assignedCount} product(s) to category #{$reassignTo}."
                : "Deleted category \"{$cat['name']}\".";
            log_activity($pdo, 'delete_category', 'categories', $note);

            $pdo->commit();
            set_flash('success', $note);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[IMS Delete Category Error] ' . $e->getMessage());
            set_flash('danger', 'Unable to delete category.');
        }
        redirect('categories/index.php');
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$params = [];
$whereSql = '';
if ($search !== '') {
    $whereSql = 'WHERE c.name LIKE ? OR c.description LIKE ?';
    $like = '%' . $search . '%';
    $params = [$like, $like];
}

$stmt = $pdo->prepare("
    SELECT c.*, COUNT(p.id) AS product_count, COALESCE(SUM(p.quantity), 0) AS total_units
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    {$whereSql}
    GROUP BY c.id
    ORDER BY c.name ASC
");
$stmt->execute($params);
$categories = $stmt->fetchAll();

$allCategories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

$pageTitle = 'Categories';
$activePage = 'categories';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">Category Management</h2>
        <p class="text-muted small mb-0">Organize inventory items into clear reporting categories.</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
        <i class="fa-solid fa-plus me-1"></i> Add Category
    </button>
</div>

<!-- Search Bar -->
<div class="ims-card mb-4">
    <div class="ims-card-body py-3">
        <form method="GET" action="<?= e(url('categories/index.php')) ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" class="form-control" name="search" value="<?= e($search) ?>" placeholder="Search categories by name or description...">
                </div>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm">Search</button>
                <?php if ($search !== ''): ?>
                    <a href="<?= e(url('categories/index.php')) ?>" class="btn btn-light border btn-sm">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Categories Table -->
<div class="ims-card">
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Category Name</th>
                    <th>Description</th>
                    <th class="text-end">Products</th>
                    <th class="text-end">Total Stock</th>
                    <th>Created Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categories)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-5">No categories found.</td></tr>
                <?php else: ?>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td class="text-muted small">#<?= (int) $cat['id'] ?></td>
                            <td class="fw-semibold">
                                <a href="<?= e(url('products/index.php?category_id=' . (int) $cat['id'])) ?>" class="text-decoration-none text-primary-green">
                                    <?= e($cat['name']) ?>
                                </a>
                            </td>
                            <td class="small text-muted"><?= e($cat['description'] ?: '—') ?></td>
                            <td class="text-end">
                                <span class="badge bg-soft-emerald"><?= (int) $cat['product_count'] ?></span>
                            </td>
                            <td class="text-end fw-semibold"><?= number_format((int) $cat['total_units']) ?></td>
                            <td class="small text-muted text-nowrap"><?= e(format_date($cat['created_at'])) ?></td>
                            <td class="text-end text-nowrap">
                                <button type="button"
                                        class="btn btn-sm btn-light border btn-edit-category"
                                        data-id="<?= (int) $cat['id'] ?>"
                                        data-name="<?= e($cat['name']) ?>"
                                        data-description="<?= e($cat['description'] ?? '') ?>"
                                        title="Edit Category">
                                    <i class="fa-regular fa-pen-to-square text-primary"></i>
                                </button>
                                <?php if (is_admin()): ?>
                                    <?php if ((int) $cat['product_count'] === 0): ?>
                                        <form method="POST" action="<?= e(url('categories/index.php')) ?>" class="d-inline" id="del-cat-<?= (int) $cat['id'] ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                            <button type="button"
                                                    class="btn btn-sm btn-light border"
                                                    title="Delete Category"
                                                    data-confirm-form="del-cat-<?= (int) $cat['id'] ?>"
                                                    data-confirm-title="Delete Category"
                                                    data-confirm-message="Delete category &quot;<?= e($cat['name']) ?>&quot;?"
                                                    data-confirm-btn-text="Delete">
                                                <i class="fa-regular fa-trash-can text-danger"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button"
                                                class="btn btn-sm btn-light border btn-reassign-delete"
                                                data-id="<?= (int) $cat['id'] ?>"
                                                data-name="<?= e($cat['name']) ?>"
                                                data-count="<?= (int) $cat['product_count'] ?>"
                                                title="Reassign Products &amp; Delete">
                                            <i class="fa-regular fa-trash-can text-danger"></i>
                                        </button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= e(url('categories/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-primary-green">Add Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="add_cat_name" class="form-label fw-semibold">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="add_cat_name" name="name" required placeholder="e.g. Packaging Materials">
                    </div>
                    <div class="mb-0">
                        <label for="add_cat_desc" class="form-label fw-semibold">Description</label>
                        <textarea class="form-control" id="add_cat_desc" name="description" rows="3" placeholder="Optional category notes..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Category Modal -->
<div class="modal fade" id="editCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= e(url('categories/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_cat_id">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-primary-green">Edit Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_cat_name" class="form-label fw-semibold">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_cat_name" name="name" required>
                    </div>
                    <div class="mb-0">
                        <label for="edit_cat_desc" class="form-label fw-semibold">Description</label>
                        <textarea class="form-control" id="edit_cat_desc" name="description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (is_admin()): ?>
<!-- Reassign & Delete Category Modal -->
<div class="modal fade" id="reassignCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= e(url('categories/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="reassign_cat_id">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-danger">Reassign Products &amp; Delete Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning small">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        Category <strong id="reassign_cat_name"></strong> currently has <strong id="reassign_cat_count"></strong> assigned product(s).
                        To delete it, choose another category to reassign those products to.
                    </div>
                    <div class="mb-0">
                        <label for="reassign_to" class="form-label fw-semibold">Reassign Products To <span class="text-danger">*</span></label>
                        <select class="form-select" id="reassign_to" name="reassign_to" required>
                            <option value="">-- Select Target Category --</option>
                            <?php foreach ($allCategories as $ac): ?>
                                <option value="<?= (int) $ac['id'] ?>"><?= e($ac['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reassign &amp; Delete</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const editModalEl = document.getElementById('editCategoryModal');
    const editModal = editModalEl ? new bootstrap.Modal(editModalEl) : null;

    document.querySelectorAll('.btn-edit-category').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit_cat_id').value = btn.dataset.id;
            document.getElementById('edit_cat_name').value = btn.dataset.name;
            document.getElementById('edit_cat_desc').value = btn.dataset.description;
            if (editModal) editModal.show();
        });
    });

    const reassignEl = document.getElementById('reassignCategoryModal');
    const reassignModal = reassignEl ? new bootstrap.Modal(reassignEl) : null;
    document.querySelectorAll('.btn-reassign-delete').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const catId = btn.dataset.id;
            document.getElementById('reassign_cat_id').value = catId;
            document.getElementById('reassign_cat_name').textContent = btn.dataset.name;
            document.getElementById('reassign_cat_count').textContent = btn.dataset.count;
            const select = document.getElementById('reassign_to');
            select.value = '';
            Array.from(select.options).forEach(function (opt) {
                opt.disabled = (opt.value === catId);
            });
            if (reassignModal) reassignModal.show();
        });
    });
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>

