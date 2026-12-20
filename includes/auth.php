<?php
/**
 * Authentication, Session Security, and Role-Based Authorization
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

start_secure_session();

// 30-minute idle session timeout
const IMS_SESSION_TIMEOUT = 1800;

/**
 * Check if at least one administrator account exists in the database.
 */
function has_admin_account(PDO $pdo): bool
{
    $count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    return $count > 0;
}

/**
 * Check whether a user is currently authenticated.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user']) && !empty($_SESSION['user']['id']);
}

/**
 * Return current authenticated user array or null.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Check if current user is an administrator.
 */
function is_admin(): bool
{
    return is_logged_in() && (($_SESSION['user']['role'] ?? '') === 'admin');
}

/**
 * Enforce authenticated session and active user status on every protected page.
 */
function require_login(): void
{
    $pdo = get_db();

    if (!is_logged_in()) {
        if (!has_admin_account($pdo)) {
            redirect('setup.php');
        }
        set_flash('warning', 'Please sign in to access the Inventory Management System.');
        redirect('login.php');
    }

    // Idle timeout enforcement
    if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > IMS_SESSION_TIMEOUT) {
        logout_user();
        set_flash('warning', 'Your session expired due to inactivity. Please sign in again.');
        redirect('login.php');
    }
    $_SESSION['last_activity'] = time();

    // Verify account is still active and sync role/name from DB (prevents stale privileges)
    $stmt = $pdo->prepare('SELECT id, full_name, username, email, role, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user']['id']]);
    $dbUser = $stmt->fetch();

    if (!$dbUser || $dbUser['status'] !== 'active') {
        logout_user();
        set_flash('danger', 'Your account is no longer active. Please contact an administrator.');
        redirect('login.php');
    }

    $_SESSION['user'] = [
        'id'        => (int) $dbUser['id'],
        'full_name' => $dbUser['full_name'],
        'username'  => $dbUser['username'],
        'email'     => $dbUser['email'],
        'role'      => $dbUser['role'],
        'status'    => $dbUser['status'],
    ];
}

/**
 * Server-side enforcement for Administrator-only routes and actions.
 */
function require_admin(string $redirectTo = 'dashboard/index.php'): void
{
    require_login();
    if (!is_admin()) {
        set_flash('danger', 'Access denied. Administrator privileges are required for this action.');
        redirect($redirectTo);
    }
}

/**
 * Authenticate a user by username or email + password.
 *
 * @return array{ok:bool, error?:string, user?:array}
 */
function attempt_login(PDO $pdo, string $identifier, string $password): array
{
    $identifier = trim($identifier);
    if ($identifier === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both username/email and password.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, full_name, username, email, password_hash, role, status
         FROM users
         WHERE username = ? OR email = ?
         LIMIT 1'
    );
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        return ['ok' => false, 'error' => 'Invalid username/email or password.'];
    }

    if ($user['status'] !== 'active') {
        return ['ok' => false, 'error' => 'Your account has been deactivated. Please contact an administrator.'];
    }

    // Rehash password automatically if PHP's default algorithm/cost changed
    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $upd->execute([$newHash, (int) $user['id']]);
    }

    // Regenerate session ID to prevent session fixation
    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id'        => (int) $user['id'],
        'full_name' => $user['full_name'],
        'username'  => $user['username'],
        'email'     => $user['email'],
        'role'      => $user['role'],
        'status'    => $user['status'],
    ];
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([(int) $user['id']]);
    log_activity($pdo, 'login', 'auth', 'User signed in successfully.', (int) $user['id']);

    return ['ok' => true, 'user' => $_SESSION['user']];
}

/**
 * Securely terminate the current session.
 */
function logout_user(): void
{
    start_secure_session();
    if (!empty($_SESSION['user']['id'])) {
        try {
            $pdo = get_db();
            log_activity($pdo, 'logout', 'auth', 'User signed out.', (int) $_SESSION['user']['id']);
        } catch (Throwable $e) {
            // Ignore logging failures during logout
        }
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
    start_secure_session();
}

/**
 * Validate password strength (minimum 8 chars, at least one letter and one number).
 */
function validate_password_strength(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one letter and one number.';
    }
    return null;
}

