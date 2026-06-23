<?php
/**
 * MockMyData.com - Database Connection Helper (Secure Env & Logging Version)
 * Loads MySQL configuration dynamically from a local .env file or system variables.
 * Masks database exceptions and writes detailed debug outputs to a private log file.
 */

// =========================================================================
// PRODUCTION CONFIGURATION:
// Optional: Define a base URL for your API endpoints in production.
// If defined, the app will use this instead of dynamically detecting it.
// Make sure to include a trailing slash: e.g., 'https://mockmydata.com/'
//
// define('BASE_URL', 'https://mockmydata.com/');
// =========================================================================

/**
 * Private database error logging helper.
 * Appends technical trace information securely to a private folder.
 */
function logDatabaseError($errorMessage) {
    $logDir = __DIR__ . '/logs';
    
    // Automatically verify or create the logs directory with secure permissions (755)
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $logFile = $logDir . '/db_errors.log';
    $timestamp = date('Y-m-d H:i:s');
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    
    $logMessage = "[$timestamp] [IP: $clientIp] $errorMessage\n";
    
    // Append error privately to logs/db_errors.log
    error_log($logMessage, 3, $logFile);
}

/**
 * Lightweight, native helper to load environment variables from a local .env file.
 * Avoids external Composer dependencies for easy XAMPP deployment.
 */
function loadEnvFile($dir) {
    $path = $dir . '/.env';
    if (!file_exists($path)) {
        return; // File doesn't exist; falls back to system environment variables (cPanel)
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        // Skip comment lines
        if (strpos($line, '#') === 0 || empty($line)) {
            continue;
        }

        // Split by the first equals sign (=)
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $key = trim($parts[0]);
            $val = trim($parts[1]);

            // Strip enclosing quotes (single or double) from values
            $val = preg_replace('/^["\']|["\']$/', '', $val);

            // Populate system variables if not already overridden by the OS
            if (getenv($key) === false) {
                putenv("$key=$val");
            }
            if (!isset($_ENV[$key])) {
                $_ENV[$key] = $val;
            }
            if (!isset($_SERVER[$key])) {
                $_SERVER[$key] = $val;
            }
        }
    }
}

// Load env configurations from the current root directory
loadEnvFile(__DIR__);

// Retrieve configuration variables dynamically
$host = getenv('DB_HOST');
$db   = getenv('DB_NAME');
$user = getenv('DB_USER');
$pass = getenv('DB_PASS');

// If critical database details are missing, block execution, log privately, and show generic safe error
if ($host === false || $db === false || $user === false) {
    logDatabaseError("Configuration Error: Missing environment variables (DB_HOST, DB_NAME, or DB_USER).");
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'A system error occurred. Please try again later.'
    ]);
    exit;
}

// Normalize password to empty string if not set
$pass = ($pass === false) ? '' : $pass;

$charset = 'utf8mb4';
$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
     // Log technical error privately
     logDatabaseError("Connection Failed: " . $e->getMessage());

     // Return generic error message to browser, hiding DB names, hosts, or username leaks
     header('Content-Type: application/json');
     http_response_code(500);
     echo json_encode([
         'success' => false,
         'error' => 'A system error occurred. Please try again later.'
     ]);
     exit;
}
