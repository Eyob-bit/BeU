<?php
/**
 * Database Connection
 * BeU Delivery Platform
 */

// Load config if it exists, otherwise use defaults
if (file_exists(__DIR__ . '/../config.php')) {
    require_once __DIR__ . '/../config.php';
} else {
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'beu_delivery_v2');
    define('APP_URL', 'http://localhost/BeU');
    define('CURRENCY_SYMBOL', 'Br');
    define('DEFAULT_CURRENCY', 'ETB');
    define('TAX_RATE', 0.08);
    define('DEFAULT_DELIVERY_FEE', 30.00);
}

$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if (!$conn) {
    error_log("Database connection failed: " . mysqli_connect_error());
    if (defined('APP_ENV') && APP_ENV === 'development') {
        die(json_encode(['error' => 'Database connection failed: ' . mysqli_connect_error()]));
    } else {
        die('Service temporarily unavailable. Please try again later.');
    }
}

mysqli_set_charset($conn, 'utf8mb4');

/**
 * Helper: sanitize string for SQL (use prepared statements instead where possible)
 */
function db_escape($conn, $value) {
    return mysqli_real_escape_string($conn, trim($value));
}

/**
 * Helper: format currency in ETB
 */
function format_currency($amount) {
    $symbol = defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : 'Br';
    return $symbol . ' ' . number_format((float)$amount, 2);
}
