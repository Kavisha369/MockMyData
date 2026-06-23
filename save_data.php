<?php
/**
 * MockMyData.com - Save Data Endpoint (Premium Simulator Version)
 * Receives JSON payload via POST (new mock or edits), enforces rate limits,
 * handles auto-expiration, saves network simulator variables, and resolves URLs.
 */

// Allow cross-origin requests for local testing and developer fetching
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Content-Type: application/json; charset=UTF-8");

// Handle OPTIONS preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Method Not Allowed. Use POST.'
    ]);
    exit;
}

// Require db connection helper
require_once 'db.php';

// ==========================================
// 1. IP-BASED RATE LIMITING (5 requests/min)
// ==========================================
$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$currentTime = time();
$window = 60; // 1 minute
$limit = 5;

try {
    // Delete rate limit logs older than 1 minute to keep active count accurate
    $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE request_time < ?');
    $stmt->execute([$currentTime - $window]);

    // Count requests from current IP in last 60 seconds
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE ip_address = ? AND request_time >= ?');
    $stmt->execute([$ip, $currentTime - $window]);
    $requestCount = $stmt->fetchColumn();

    if ($requestCount >= $limit) {
        http_response_code(429);
        header("Retry-After: 60");
        echo json_encode([
            'success' => false,
            'error' => 'Too Many Requests. Rate limit of 5 creations/updates per minute exceeded. Please wait.'
        ]);
        exit;
    }

    // Log the current request
    $stmt = $pdo->prepare('INSERT INTO rate_limits (ip_address, request_time) VALUES (?, ?)');
    $stmt->execute([$ip, $currentTime]);

} catch (\PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Rate limiter database check failed: ' . $e->getMessage()
    ]);
    exit;
}

// ==========================================
// 2. PARSE AND ROUTE REQUEST (CREATE OR EDIT)
// ==========================================
$input = file_get_contents('php://input');
$decoded = json_decode($input, true);

// Validate JSON syntax
if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid JSON payload received.'
    ]);
    exit;
}

$hash = '';
$jsonData = '';
$delayMs = 0;
$httpStatus = 200;
$isEdit = false;

// Check if request is wrapped in config (containing 'data', and optionally simulator options)
if (is_array($decoded) && isset($decoded['data'])) {
    $jsonData = json_encode($decoded['data']);
    $delayMs = isset($decoded['delay_ms']) ? (int)$decoded['delay_ms'] : 0;
    $httpStatus = isset($decoded['http_status']) ? (int)$decoded['http_status'] : 200;

    // Check if it's an EDIT request
    if (isset($decoded['hash'])) {
        $hash = trim($decoded['hash']);
        $isEdit = true;
    }
} else {
    // Legacy support: direct array creation
    $jsonData = json_encode($decoded);
}

// Sanitize simulator values
$delayMs = max(0, min($delayMs, 5000)); // cap delay at 5 seconds
$httpStatus = ($httpStatus >= 200 && $httpStatus <= 599) ? $httpStatus : 200;

// Ensure payload has data rows
if (empty($jsonData) || $jsonData === '[]' || $jsonData === 'null') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Empty data. Cannot save empty mock endpoints.'
    ]);
    exit;
}

// Helper to generate a random alphanumeric string of length 6
function generateRandomHash($length = 6) {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        try {
            $randomString .= $characters[random_int(0, $charactersLength - 1)];
        } catch (Exception $e) {
            $randomString .= $characters[rand(0, $charactersLength - 1)];
        }
    }
    return $randomString;
}

try {
    if ($isEdit) {
        // Confirm the hash exists and has not expired
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM api_endpoints WHERE endpoint_hash = ? AND (expires_at IS NULL OR expires_at > NOW())');
        $stmt->execute([$hash]);
        $exists = $stmt->fetchColumn();

        if (!$exists) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'error' => 'Cannot edit. Mock endpoint does not exist or has already expired.'
            ]);
            exit;
        }

        // Update existing mock data and reset expiration to +48 hours
        $stmt = $pdo->prepare('UPDATE api_endpoints SET json_data = ?, delay_ms = ?, http_status = ?, expires_at = DATE_ADD(NOW(), INTERVAL 48 HOUR) WHERE endpoint_hash = ?');
        $stmt->execute([$jsonData, $delayMs, $httpStatus, $hash]);

    } else {
        // Create new Mock - generate unique hash
        $unique = false;
        $maxTries = 10;
        $tries = 0;

        while (!$unique && $tries < $maxTries) {
            $hash = generateRandomHash(6);
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM api_endpoints WHERE endpoint_hash = ?');
            $stmt->execute([$hash]);
            if ($stmt->fetchColumn() == 0) {
                $unique = true;
            }
            $tries++;
        }

        if (!$unique) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Failed to generate a unique endpoint hash. Please try again.'
            ]);
            exit;
        }

        // Insert new record with expires_at set to +48 hours
        $stmt = $pdo->prepare('INSERT INTO api_endpoints (endpoint_hash, json_data, delay_ms, http_status, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 48 HOUR))');
        $stmt->execute([$hash, $jsonData, $delayMs, $httpStatus]);
    }

    // ===================================================
    // 3. ROBUST, PRODUCTION-SAFE BASE URL GENERATION
    // ===================================================
    if (defined('BASE_URL')) {
        $baseUrl = BASE_URL;
    } else {
        // Dynamic fallback detection
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
        $host = $_SERVER['HTTP_HOST'];
        
        $dir = dirname($_SERVER['PHP_SELF']);
        $dir = str_replace('\\', '/', $dir);
        $dir = ($dir === '/') ? '' : $dir;
        
        $baseUrl = "$protocol://$host$dir";
    }

    // Clean slashes to prevent double slash pathing errors (e.g. domain.com//api.php)
    $baseUrl = rtrim($baseUrl, '/');
    $apiUrl = $baseUrl . "/api.php?hash=" . $hash;
    
    echo json_encode([
        'success' => true,
        'hash' => $hash,
        'apiUrl' => $apiUrl,
        'action' => $isEdit ? 'updated' : 'created'
    ]);

} catch (\PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Failed to execute query: ' . $e->getMessage()
    ]);
}
