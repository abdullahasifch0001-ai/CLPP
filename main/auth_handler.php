<?php
/**
 * auth_handler.php
 * -----------------------------------------------------------------------
 * Gateway Access Engine.
 * Handles two actions via POST: "register" and "login".
 *
 * Frontend usage (fetch/AJAX):
 *   fetch('auth_handler.php', { method: 'POST', body: formData })
 *
 * Security notes:
 * - Passwords are hashed with PHP's native password_hash() (BCRYPT).
 * - Login uses password_verify() — never compare hashes manually.
 * - All DB access uses PDO prepared statements (no string concatenation).
 * - Generic error messages on login prevent user-enumeration attacks.
 * -----------------------------------------------------------------------
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'error' => 'Invalid request method.'], 405);
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'register':
        handle_register($pdo);
        break;

    case 'login':
        handle_login($pdo);
        break;

    case 'logout':
        handle_logout();
        break;

    default:
        json_response(['success' => false, 'error' => 'Unknown action.'], 400);
}

// =============================================================================
// Registration
// =============================================================================
function handle_register(PDO $pdo): void
{
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role     = $_POST['role'] ?? 'Student';

    // --- Validation -----------------------------------------------------
    if ($name === '' || $email === '' || $password === '') {
        json_response(['success' => false, 'error' => 'Name, email, and password are required.'], 422);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_response(['success' => false, 'error' => 'Invalid email address.'], 422);
    }

    if (strlen($password) < 8) {
        json_response(['success' => false, 'error' => 'Password must be at least 8 characters.'], 422);
    }

    $allowedRoles = ['Student', 'Teacher', 'Admin'];
    if (!in_array($role, $allowedRoles, true)) {
        $role = 'Student'; // never trust client-supplied role blindly
    }

    // Admin accounts should not be self-service in a real deployment.
    // Force any "Admin" submission down to Student unless an internal flag allows it.
    if ($role === 'Admin' && getenv('ALLOW_ADMIN_SELF_REGISTER') !== 'true') {
        $role = 'Student';
    }

    try {
        // --- Uniqueness check -------------------------------------------
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$email]);
        if ($check->fetch()) {
            json_response(['success' => false, 'error' => 'An account with this email already exists.'], 409);
        }

        // --- Hash + insert ------------------------------------------------
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, $hash, $role]);

        json_response(['success' => true, 'message' => 'Registration successful. You can now log in.']);
    } catch (PDOException $e) {
        error_log('[CLP] Registration error: ' . $e->getMessage());
        json_response(['success' => false, 'error' => 'Registration failed. Please try again.'], 500);
    }
}

// =============================================================================
// Login
// =============================================================================
function handle_login(PDO $pdo): void
{
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        json_response(['success' => false, 'error' => 'Email and password are required.'], 422);
    }

    try {
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Same generic error whether the email doesn't exist OR the password
        // is wrong — prevents attackers from probing which emails are registered.
        if (!$user || !password_verify($password, $user['password_hash'])) {
            json_response(['success' => false, 'error' => 'Invalid email or password.'], 401);
        }

        // --- Regenerate session ID on privilege change (prevents fixation) ---
        session_regenerate_id(true);

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['name']    = $user['name'];
        $_SESSION['email']   = $user['email'];
        $_SESSION['role']    = $user['role']; // RBAC token used by require_role()

        // Route the frontend to the correct dashboard based on role.
        $redirect = match ($user['role']) {
            'Teacher' => 'teacher_dashboard.php',
            'Admin'   => 'admin_dashboard.php',
            default   => 'student_dashboard.php',
        };

        json_response([
            'success'  => true,
            'role'     => $user['role'],
            'redirect' => $redirect,
        ]);
    } catch (PDOException $e) {
        error_log('[CLP] Login error: ' . $e->getMessage());
        json_response(['success' => false, 'error' => 'Login failed. Please try again.'], 500);
    }
}

// =============================================================================
// Logout
// =============================================================================
function handle_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie('PHPSESSID', '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    json_response(['success' => true, 'message' => 'Logged out.']);
}
