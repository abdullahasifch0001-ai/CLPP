<?php
/**
 * config/db.php
 * -----------------------------------------------------------------------
 * Secure, environment-driven PDO MySQL connection.
 *
 * No credentials are hardcoded. On cloud platforms (Render, Railway, AWS)
 * you set these as environment variables in the service/container config:
 *
 *   DB_HOST  - e.g. mysql-xxxx.aivencloud.com
 *   DB_NAME  - e.g. clp_database
 *   DB_USER  - e.g. avnadmin
 *   DB_PASS  - the database password
 *   DB_PORT  - e.g. 3306 (or a custom port some managed providers use, e.g. 12345)
 *
 * Usage elsewhere in the app:
 *   require_once __DIR__ . '/../config/db.php';
 *   $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
 * -----------------------------------------------------------------------
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// 1. Pull credentials from environment variables (never hardcode secrets).
//    getenv() works for env vars injected by the hosting platform.
//    A local .env file can be loaded by your platform's env loader, or by
//    a tiny vlucas/phpdotenv-style loader if you add Composer later.
// ---------------------------------------------------------------------------
$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbName = getenv('DB_NAME') ?: 'clp_database';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') ?: '';
$dbPort = getenv('DB_PORT') ?: '3306';

// ---------------------------------------------------------------------------
// 2. Fail fast and loudly (in logs, not to the browser) if critical vars
//    are missing in a production environment. This prevents the app from
//    silently trying — and failing — to connect with empty strings.
// ---------------------------------------------------------------------------
$missing = [];
foreach (['DB_HOST' => $dbHost, 'DB_NAME' => $dbName, 'DB_USER' => $dbUser] as $key => $val) {
    if (empty($val)) {
        $missing[] = $key;
    }
}

if (!empty($missing) && getenv('APP_ENV') === 'production') {
    error_log('[CLP] Missing required DB environment variables: ' . implode(', ', $missing));
    http_response_code(500);
    die(json_encode(['success' => false, 'error' => 'Server configuration error.']));
}

// ---------------------------------------------------------------------------
// 3. Build the DSN. charset=utf8mb4 is important for emoji / multi-language
//    chat messages (chat_messages.message_text) and Urdu/Hindi content.
// ---------------------------------------------------------------------------
$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $dbHost,
    $dbPort,
    $dbName
);

// ---------------------------------------------------------------------------
// 4. Many managed MySQL providers (Aiven, PlanetScale) REQUIRE SSL/TLS.
//    DB_SSL_CA can point to a CA cert file path if your provider supplies one.
//    If not set, we still attempt the connection (PlanetScale/Aiven often
//    accept verify_server_cert = false for simpler setups — adjust as needed).
// ---------------------------------------------------------------------------
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false, // use real prepared statements
];

$sslCaPath = getenv('DB_SSL_CA');
if ($sslCaPath && file_exists($sslCaPath)) {
    $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCaPath;
    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
}

// ---------------------------------------------------------------------------
// 5. Connect. Wrapped in try/catch so we never leak DB credentials or raw
//    PDOException internals (host, user) to the client in production.
// ---------------------------------------------------------------------------
try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (PDOException $e) {
    error_log('[CLP] Database connection failed: ' . $e->getMessage());

    http_response_code(500);
    if (getenv('APP_ENV') === 'production') {
        die(json_encode(['success' => false, 'error' => 'Unable to connect to the database.']));
    } else {
        // In dev, show the real error to speed up debugging.
        die(json_encode(['success' => false, 'error' => $e->getMessage()]));
    }
}

// $pdo is now available to any file that requires this script.
