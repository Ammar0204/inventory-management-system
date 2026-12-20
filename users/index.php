<?php
/**
 * User Management (STRICTLY ADMIN-ONLY, Server-Side Enforced)
 * Create Staff/Admin accounts, Edit, Activate/Deactivate, Reset Passwords, View Activity Logs
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_admin('dashboard/index.php');

$pdo = get_db();
$currentAdminId = (int) current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('users/index.php');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $role     = (string) ($_POST['role'] ?? 'staff');
        $password = (string) ($_POST['password'] ?? '');

        $errs = [];
        if (strlen($fullName) < 2) $errs[] = 'Full name is required.';
        if (!preg_match('/^[a-zA-Z0-9._-]{3,40}$/', $username)) $errs[] = 'Username must be 3-40 characters (letters, numbers, ., _, -).';
        if (!is_valid_email($email)) $errs[] = 'Valid email address is required.';
        if (!in_array($role, ['admin', 'staff'], true)) $errs[] = 'Invalid user role.';
        $pwErr = validate_password_strength($password);
        if ($pwErr !== null) $errs[] = $pwErr;

        if (!empty($errs)) {
            set_flash('danger', implode(' ', $errs));
            redirect('users/index.php');
        }

        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (full_name, username, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$fullName, $username, $email, $hash, $role]);
            log_activity($pdo, 'create_user', 'users', "Created {$role} account \"{$username}\" ({$fullName}).");
            set_flash('success', "Account \"{$username}\" created successfully.");
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                set_flash('danger', 'Username or email is already registered.');
            } else {
                set_flash('danger', 'Failed to create user account.');
            }
        }
        redirect('users/index.php');
    }

    if ($action === 'update') {
        $id       = (int) ($_POST['id'] ?? 0);
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $role     = (string) ($_POST['role'] ?? 'staff');

        if ($id <= 0 || strlen($fullName) < 2 || !is_valid_email($email) || !in_array($role, ['admin', 'staff'], true)) {
            set_flash('danger', 'Please provide valid user details.');
            redirect('users/index.php');
        }

        // Prevent demoting the last active administrator
        if ($role !== 'admin') {
            $curRoleStmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
            $curRoleStmt->execute([$id]);
            $curRole = (string) $curRoleStmt->fetchColumn();
            if ($curRole === 'admin') {
                $admCntStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active' AND id <> ?");
                $admCntStmt->execute([$id]);
                $activeAdmins = (int) $admCntStmt->fetchColumn();
                if ($activeAdmins < 1) {
                    set_flash('danger', 'Cannot change role: at least one active administrator account must remain.');
                    redirect('users/index.php');
                }
            }
        }

        try {
            $stmt = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, role = ? WHERE id = ?');
            $stmt->execute([$fullName, $email, $role, $id]);
            log_activity($pdo, 'update_user', 'users', "Updated user #{$id} ({$fullName}, role: {$role}).");
            set_flash('success', 'User account updated successfully.');
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                set_flash('danger', 'That email address is already in use by another account.');
            } else {
                set_flash('danger', 'Failed to update user account.');
            }
        }
        redirect('users/index.php');
    }

    if ($action === 'toggle_status') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id === $currentAdminId) {
            set_flash('danger', 'You cannot deactivate your own currently signed-in account.');
            redirect('users/index.php');
        }

        $uStmt = $pdo->prepare('SELECT id, username, role, status FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([$id]);
        $target = $uStmt->fetch();
        if (!$target) {
            set_flash('danger', 'User account not found.');
            redirect('users/index.php');
        }

        $newStatus = $target['status'] === 'active' ? 'inactive' : 'active';
        if ($newStatus === 'inactive' && $target['role'] === 'admin') {
            $otherAdmStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active' AND id <> ?");
            $otherAdmStmt->execute([$id]);
            $otherAdmins = (int) $otherAdmStmt->fetchColumn();
            if ($otherAdmins < 1) {
                set_flash('danger', 'Cannot deactivate the last active administrator.');
                redirect('users/index.php');
            }
        }

        $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
        log_activity($pdo, 'toggle_user_status', 'users', "Changed status of \"{$target['username']}\" to {$newStatus}.");
        set_flash('success', "Account \"{$target['username']}\" is now " . ucfirst($newStatus) . '.');
        redirect('users/index.php');
    }

    if ($action === 'reset_password') {
        $id = (int) ($_POST['id'] ?? 0);
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $pwErr = validate_password_strength($newPassword);
        if ($pwErr !== null) {
            set_flash('danger', $pwErr);
            redirect('users/index.php');
        }

        $uStmt = $pdo->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([$id]);
        $uname = $uStmt->fetchColumn();
        if (!$uname) {
            set_flash('danger', 'User not found.');
            redirect('users/index.php');
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
        log_activity($pdo, 'reset_password', 'users', "Reset password for user \"{$uname}\".");
        set_flash('success', "Password reset successfully for \"{$uname}\".");
        redirect('users/index.php');
    }
}

$users = $pdo->query('SELECT id, full_name, username, email, role, status, last_login, created_at FROM users ORDER BY role ASC, created_at ASC')->fetchAll();

$logUserId = (int) ($_GET['activity_user'] ?? 0);
$logParams = [];
$logWhere = '';
if ($logUserId > 0) {
    $logWhere = 'WHERE al.user_id = ?';
    $logParams[] = $logUserId;
}

$logStmt = $pdo->prepare("
    SELECT al.*, u.username, u.full_name
    FROM activity_logs al
    LEFT JOIN users u ON u.id = al.user_id
    {$logWhere}
    ORDER BY al.created_at DESC, al.id DESC
    LIMIT 30
");
$logStmt->execute($logParams);
$activityLogs = $logStmt->fetchAll();

$pageTitle = 'User Management';
$activePage = 'users';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-primary-green mb-0">User &amp; Role Management</h2>
        <p class="text-muted small mb-0">Admin-only control for staff accounts, access activation, password resets, and audit logs.</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createUserModal">
        <i class="fa-solid fa-user-plus me-1"></i> Create Account
    </button>
</div>

<!-- Users Table -->
<div class="ims-card mb-4">
    <div class="ims-card-header">
        <h3 class="ims-card-title"><i class="fa-solid fa-users-gear text-emerald"></i> System Accounts (<?= count($users) ?>)</h3>
    </div>
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name &amp; Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Last Login</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td class="text-muted small">#<?= (int) $u['id'] ?></td>
                        <td>
                            <div class="fw-semibold">
                                <?= e($u['full_name']) ?>
                                <?php if ((int) $u['id'] === $currentAdminId): ?>
                                    <span class="badge bg-soft-emerald ms-1">You</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted">@<?= e($u['username']) ?></div>
                        </td>
                        <td class="small"><?= e($u['email']) ?></td>
                        <td>
                            <span class="badge <?= $u['role'] === 'admin' ? 'bg-primary-green' : 'badge-soft-secondary' ?> text-uppercase">
                                <?= e($u['role']) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $u['status'] === 'active' ? 'badge-soft-success' : 'badge-soft-danger' ?> text-uppercase">
                                <?= e($u['status']) ?>
                            </span>
                        </td>
                        <td class="small text-muted text-nowrap"><?= e(format_datetime($u['last_login'])) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('users/index.php?activity_user=' . (int) $u['id'] . '#activitySection')) ?>" class="btn btn-sm btn-light border" title="View User Activity">
                                <i class="fa-solid fa-clock-rotate-left"></i>
                            </a>
                            <button type="button"
                                    class="btn btn-sm btn-light border btn-edit-user"
                                    data-user="<?= e(json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"
                                    title="Edit Account">
                                <i class="fa-regular fa-pen-to-square text-primary"></i>
                            </button>
                            <button type="button"
                                    class="btn btn-sm btn-light border btn-reset-pw"
                                    data-id="<?= (int) $u['id'] ?>"
                                    data-username="<?= e($u['username']) ?>"
                                    title="Reset Password">
                                <i class="fa-solid fa-key text-warning"></i>
                            </button>
                            <?php if ((int) $u['id'] !== $currentAdminId): ?>
                                <form method="POST" action="<?= e(url('users/index.php')) ?>" class="d-inline" id="toggle-user-<?= (int) $u['id'] ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                    <button type="button"
                                            class="btn btn-sm <?= $u['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                                            data-confirm-form="toggle-user-<?= (int) $u['id'] ?>"
                                            data-confirm-title="<?= $u['status'] === 'active' ? 'Deactivate Account' : 'Activate Account' ?>"
                                            data-confirm-message="Are you sure you want to <?= $u['status'] === 'active' ? 'deactivate' : 'activate' ?> account @<?= e($u['username']) ?>?"
                                            data-confirm-btn-class="<?= $u['status'] === 'active' ? 'btn-danger' : 'btn-success' ?>"
                                            data-confirm-btn-text="<?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?>">
                                        <?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- User Activity Logs -->
<div class="ims-card" id="activitySection">
    <div class="ims-card-header">
        <h3 class="ims-card-title"><i class="fa-solid fa-list-check text-emerald"></i> User Activity Logs</h3>
        <form method="GET" action="<?= e(url('users/index.php')) ?>#activitySection" class="d-flex gap-2 align-items-center">
            <select class="form-select form-select-sm" name="activity_user" onchange="this.form.submit()">
                <option value="0">All Users</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?= (int) $u['id'] ?>" <?= $logUserId === (int) $u['id'] ? 'selected' : '' ?>>
                        <?= e($u['full_name']) ?> (@<?= e($u['username']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-ims">
            <thead>
                <tr>
                    <th>Date &amp; Time</th>
                    <th>User</th>
                    <th>Module</th>
                    <th>Action</th>
                    <th>Description</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($activityLogs)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No activity logs found.</td></tr>
                <?php else: ?>
                    <?php foreach ($activityLogs as $log): ?>
                        <tr>
                            <td class="small text-nowrap text-muted"><?= e(format_datetime($log['created_at'])) ?></td>
                            <td class="small fw-semibold"><?= e($log['full_name'] ? ($log['full_name'] . ' (@' . $log['username'] . ')') : 'System') ?></td>
                            <td><span class="badge badge-soft-secondary text-uppercase"><?= e($log['module']) ?></span></td>
                            <td class="small fw-semibold"><?= e($log['action']) ?></td>
                            <td class="small"><?= e($log['description']) ?></td>
                            <td class="small text-muted"><code><?= e($log['ip_address'] ?: '—') ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create User Modal -->
<div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= e(url('users/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-primary-green">Create Staff / Admin Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="full_name" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Username <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="username" required placeholder="e.g. jdoe">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Role <span class="text-danger">*</span></label>
                            <select class="form-select" name="role" required>
                                <option value="staff">Staff</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" class="form-control" name="email" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">Initial Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" name="password" minlength="8" required placeholder="Min 8 chars, letters &amp; numbers">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= e(url('users/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="edit_user_id">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-primary-green">Edit User Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_user_name" name="full_name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" class="form-control" id="edit_user_email" name="email" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">Role <span class="text-danger">*</span></label>
                        <select class="form-select" id="edit_user_role" name="role" required>
                            <option value="staff">Staff</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPwModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= e(url('users/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="id" id="reset_pw_id">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-primary-green">Reset Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">Set a new secure password for account <strong id="reset_pw_username"></strong>.</p>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">New Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" name="new_password" minlength="8" required placeholder="Min 8 chars, include letters &amp; numbers">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning fw-semibold">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
    const editEl = document.getElementById('editUserModal');
    const editModal = editEl ? new bootstrap.Modal(editEl) : null;
    document.querySelectorAll('.btn-edit-user').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const u = JSON.parse(btn.dataset.user || '{}');
            document.getElementById('edit_user_id').value = u.id || 0;
            document.getElementById('edit_user_name').value = u.full_name || '';
            document.getElementById('edit_user_email').value = u.email || '';
            document.getElementById('edit_user_role').value = u.role || 'staff';
            if (editModal) editModal.show();
        });
    });

    const resetEl = document.getElementById('resetPwModal');
    const resetModal = resetEl ? new bootstrap.Modal(resetEl) : null;
    document.querySelectorAll('.btn-reset-pw').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('reset_pw_id').value = btn.dataset.id;
            document.getElementById('reset_pw_username').textContent = '@' + btn.dataset.username;
            if (resetModal) resetModal.show();
        });
    });
});
</script>
HTML;

require_once dirname(__DIR__) . '/includes/footer.php';
?>
