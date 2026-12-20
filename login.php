<?php
/**
 * Login Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();

if (!has_admin_account($pdo)) {
    redirect('setup.php');
}

if (is_logged_in()) {
    redirect('dashboard/index.php');
}

$error = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf('login.php');

    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');

    $result = attempt_login($pdo, $identifier, $password);
    if ($result['ok']) {
        set_flash('success', 'Welcome back, ' . $result['user']['full_name'] . '!');
        redirect('dashboard/index.php');
    } else {
        $error = $result['error'] ?? 'Authentication failed.';
    }
}

$flashes = get_flash_messages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-body">
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header text-center">
                <div class="auth-logo mx-auto mb-3">
                    <i class="fa-solid fa-boxes-stacked"></i>
                </div>
                <h1 class="h4 fw-bold mb-1"><?= e(APP_NAME) ?></h1>
                <p class="text-muted small mb-0">Sign in with your administrator or staff credentials</p>
            </div>

            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show py-2 px-3 small" role="alert">
                    <?= e($f['message']) ?>
                    <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endforeach; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger py-2 px-3 small">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i><?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('login.php')) ?>" novalidate>
                <?= csrf_field() ?>

                <div class="mb-3">
                    <label for="identifier" class="form-label fw-semibold">Username or Email</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-regular fa-user"></i></span>
                        <input type="text" class="form-control" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="Enter username or email" required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label fw-semibold">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" required>
                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password" aria-label="Show password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="fa-solid fa-right-to-bracket me-2"></i>Sign In
                </button>
            </form>

            <div class="text-center mt-4 pt-3 border-top">
                <span class="text-muted small">
                    <i class="fa-solid fa-lock text-success me-1"></i>Protected Session &bull; Role-Based Access Control
                </span>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= e(url('assets/js/script.js')) ?>"></script>
</body>
</html>

