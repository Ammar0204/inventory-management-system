<?php
/**
 * Secure Initial Administrator Setup
 *
 * Only accessible when zero administrator accounts exist in `users`.
 * Permanently locks itself once the first administrator is created.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();

// Lock setup once an administrator exists
if (has_admin_account($pdo)) {
    set_flash('info', 'Initial administrator setup has already been completed. Please sign in.');
    redirect('login.php');
}

$errors = [];
$fullName = '';
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('setup.php');

    // Re-check inside POST to prevent race condition
    if (has_admin_account($pdo)) {
        set_flash('info', 'An administrator account already exists.');
        redirect('login.php');
    }

    $fullName        = trim((string) ($_POST['full_name'] ?? ''));
    $username        = trim((string) ($_POST['username'] ?? ''));
    $email           = trim((string) ($_POST['email'] ?? ''));
    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($fullName === '' || strlen($fullName) < 2) {
        $errors[] = 'Full name must be at least 2 characters.';
    }
    if (!preg_match('/^[a-zA-Z0-9._-]{3,40}$/', $username)) {
        $errors[] = 'Username must be 3-40 characters (letters, numbers, dots, underscores, or hyphens).';
    }
    if (!is_valid_email($email)) {
        $errors[] = 'Please enter a valid email address.';
    }
    $pwError = validate_password_strength($password);
    if ($pwError !== null) {
        $errors[] = $pwError;
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Double-check with lock
            $count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' FOR UPDATE")->fetchColumn();
            if ($count > 0) {
                $pdo->rollBack();
                redirect('login.php');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                "INSERT INTO users (full_name, username, email, password_hash, role, status)
                 VALUES (?, ?, ?, ?, 'admin', 'active')"
            );
            $stmt->execute([$fullName, $username, $email, $hash]);
            $adminId = (int) $pdo->lastInsertId();

            log_activity($pdo, 'initial_setup', 'users', 'Initial administrator account created securely.', $adminId);
            create_notification(
                $pdo,
                'system',
                'System Initialized',
                'Welcome to the Inventory Management System! Initial administrator account "' . $username . '" is ready.',
                'dashboard/index.php'
            );

            $pdo->commit();

            set_flash('success', 'Administrator account created successfully. You can now sign in.');
            redirect('login.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $errors[] = 'Username or email is already registered.';
            } else {
                error_log('[IMS Setup Error] ' . $e->getMessage());
                $errors[] = 'Could not create the administrator account. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Initial Admin Setup — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-body">
    <div class="auth-container">
        <div class="auth-card auth-card-wide">
            <div class="auth-header text-center">
                <div class="auth-logo mx-auto mb-3">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <h1 class="h4 fw-bold mb-1">Initial Administrator Setup</h1>
                <p class="text-muted small mb-0">Create the first Admin account to secure your Inventory Management System.</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger py-2 px-3 small">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('setup.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="full_name" class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fa-regular fa-user"></i></span>
                            <input type="text" class="form-control" id="full_name" name="full_name" value="<?= e($fullName) ?>" placeholder="e.g. Alex Morgan" required autofocus>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="username" class="form-label fw-semibold">Username <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fa-solid fa-at"></i></span>
                            <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>" placeholder="admin" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="email" class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fa-regular fa-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" placeholder="admin@company.com" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="password" class="form-label fw-semibold">Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" placeholder="Min 8 chars, letters & numbers" required minlength="8">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="confirm_password" class="form-label fw-semibold">Confirm Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fa-solid fa-check-double"></i></span>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Re-enter password" required minlength="8">
                        </div>
                    </div>
                </div>

                <div class="alert alert-light border small mt-3 mb-3 py-2">
                    <i class="fa-solid fa-circle-info text-success me-1"></i>
                    Passwords are encrypted using PHP's <code>password_hash()</code>. This setup page automatically locks once the first admin is created.
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="fa-solid fa-user-shield me-2"></i>Create Administrator Account
                </button>
            </form>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

