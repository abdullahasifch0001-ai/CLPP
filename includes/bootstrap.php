<?php
/**
 * includes/bootstrap.php
 * -----------------------------------------------------------------------
 * Shared bootstrap included by every protected page/handler.
 * - Starts a secure session
 * - Provides RBAC helper functions
 * - Provides a JSON response helper
 * -----------------------------------------------------------------------
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Secure session cookie settings (must be set BEFORE session_start()).
// httponly + samesite mitigate session hijacking / CSRF via cookie theft.
// 'secure' should be true once you're served over HTTPS in production.
// ---------------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/db.php';

/**
 * Send a JSON response and terminate execution.
 */
function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

/**
 * Returns true if a user is currently logged in.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

/**
 * Enforce that the current session belongs to one of the given roles.
 * Halts the request (redirect for pages, JSON 403 for AJAX) if unauthorized.
 *
 * @param string[] $allowedRoles e.g. ['Teacher', 'Admin']
 */
function require_role(array $allowedRoles): void
{
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    if (!is_logged_in()) {
        if ($isAjax) {
            json_response(['success' => false, 'error' => 'Not authenticated.'], 401);
        }
        header('Location: /login.php');
        exit;
    }

    if (!in_array($_SESSION['role'], $allowedRoles, true)) {
        if ($isAjax) {
            json_response(['success' => false, 'error' => 'Forbidden: insufficient role.'], 403);
        }
        http_response_code(403);
        die('403 Forbidden: you do not have access to this resource.');
    }
}

/**
 * Generates a random 6-character alphanumeric invite code for study groups.
 * Uses random_int (CSPRNG) rather than rand()/mt_rand() for unpredictability.
 */
function generate_invite_code(int $length = 6): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // ambiguous chars (0,O,1,I) removed
    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $code;
}

/**
 * Basic CSRF token helpers (token stored in session, embedded in forms).
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_verify(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
