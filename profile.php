<?php
/**
 * User Profile & Change Password
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = get_db();
$userId = (int) current_user()['id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('profile.php');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));

        if (strlen($fullName) < 2) {
            $errors[] = 'Full name must be at least 2 characters.';
        }
        if (!is_valid_email($email)) {
            $errors[] = 'Please provide a valid email address.';
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?');
                $stmt->execute([$fullName, $email, $userId]);
                $_SESSION['user']['full_name'] = $fullName;
                $_SESSION['user']['email'] = $email;
                log_activity($pdo, 'update_profile', 'users', 'Updated own profile details.');
                set_flash('success', 'Profile updated successfully.');
                redirect('profile.php');
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $errors[] = 'That email address is already used by another account.';
                } else {
                    $errors[] = 'Unable to update profile at this time.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword     = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $hash = (string) $stmt->fetchColumn();

        if (!password_verify($currentPassword, $hash)) {
            $errors[] = 'Current password is incorrect.';
        }
        $pwErr = validate_password_strength($newPassword);
        if ($pwErr !== null) {
            $errors[] = $pwErr;
        }
        if ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirmation do not match.';
        }

        if (empty($errors)) {
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $userId]);
            session_regenerate_id(true);
            log_activity($pdo, 'change_password', 'auth', 'Changed account password.');
            set_flash('success', 'Password changed successfully.');
            redirect('profile.php');
        }
    }
}

$stmt = $pdo->prepare('SELECT id, full_name, username, email, role, status, last_login, created_at FROM users WHERE id = ?');
$stmt->execute([$userId]);
$userRow = $stmt->fetch();

$actStmt = $pdo->prepare('SELECT action, module, description, ip_address, created_at FROM activity_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 10');
$actStmt->execute([$userId]);
$myActivity = $actStmt->fetchAll();

$pageTitle = 'My Profile & Security';
$activePage = 'profile';
require_once __DIR__ . '/includes/header.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger border-0 shadow-sm">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="ims-card h-100">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-regular fa-id-card text-emerald"></i> Account Details</h2>
                <span class="badge <?= $userRow['role'] === 'admin' ? 'bg-primary-green' : 'bg-secondary' ?> text-uppercase"><?= e($userRow['role']) ?></span>
            </div>
            <div class="ims-card-body">
                <form method="POST" action="<?= e(url('profile.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Username</label>
                        <input type="text" class="form-control bg-light" value="<?= e($userRow['username']) ?>" disabled>
                    </div>
                    <div class="mb-3">
                        <label for="full_name" class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="full_name" name="full_name" value="<?= e($userRow['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= e($userRow['email']) ?>" required>
                    </div>
                    <div class="row g-2 small text-muted mb-3">
                        <div class="col-6">Last Login: <strong><?= e(format_datetime($userRow['last_login'])) ?></strong></div>
                        <div class="col-6">Member Since: <strong><?= e(format_date($userRow['created_at'])) ?></strong></div>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save Profile
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="ims-card h-100">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-solid fa-key text-emerald"></i> Change Password</h2>
            </div>
            <div class="ims-card-body">
                <form method="POST" action="<?= e(url('profile.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-3">
                        <label for="current_password" class="form-label fw-semibold">Current Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="current_password" name="current_password" required>
                    </div>
                    <div class="mb-3">
                        <label for="new_password" class="form-label fw-semibold">New Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" placeholder="Min 8 chars, include letters &amp; numbers" required>
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label fw-semibold">Confirm New Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-shield-halved me-1"></i> Update Password
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="ims-card">
            <div class="ims-card-header">
                <h2 class="ims-card-title"><i class="fa-solid fa-clock-rotate-left text-emerald"></i> My Recent Activity</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-ims">
                    <thead>
                        <tr>
                            <th>Date &amp; Time</th>
                            <th>Module</th>
                            <th>Action</th>
                            <th>Description</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($myActivity)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No activity recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($myActivity as $log): ?>
                                <tr>
                                    <td class="text-nowrap small"><?= e(format_datetime($log['created_at'])) ?></td>
                                    <td><span class="badge badge-soft-secondary text-uppercase"><?= e($log['module']) ?></span></td>
                                    <td class="fw-semibold small"><?= e($log['action']) ?></td>
                                    <td class="small"><?= e($log['description']) ?></td>
                                    <td class="small text-muted"><code><?= e($log['ip_address']) ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

