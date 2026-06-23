<?php
/**
 * MockMyData.com - Live API Endpoint (Premium Simulator Version)
 * Serves the stored JSON data for a given hash with simulated delay and custom HTTP status codes.
 * Accepts a meta=true parameter to return configuration metadata for editing.
 */

// Allow anyone to fetch this data (CORS support for developers)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");
header("Content-Type: application/json; charset=UTF-8");

// Validate input hash
if (!isset($_GET['hash']) || empty(trim($_GET['hash']))) {
    http_response_code(400);
    echo json_encode([
        'error' => 'Bad Request',
        'message' => 'Missing parameter: hash'
    ]);
    exit;
}

$hash = trim($_GET['hash']);
$meta = isset($_GET['meta']) && $_GET['meta'] === 'true';

// Require db connection helper
require_once 'db.php';

try {
    // Lookup endpoint, checking simulator parameters and expiration
    $stmt = $pdo->prepare('SELECT json_data, delay_ms, http_status FROM api_endpoints WHERE endpoint_hash = ? AND (expires_at IS NULL OR expires_at > NOW())');
    $stmt->execute([$hash]);
    $row = $stmt->fetch();
    
    if ($row === false) {
        http_response_code(404);
        echo json_encode([
            'error' => 'Not Found',
            'message' => 'The requested API endpoint does not exist or has expired.'
        ]);
        exit;
    }
    
    $jsonData = $row['json_data'];
    $delayMs = (int)$row['delay_ms'];
    $httpStatus = (int)$row['http_status'];

    if ($meta) {
        // If meta=true, return JSON object wrapper containing config metadata and records
        echo json_encode([
            'success' => true,
            'hash' => $hash,
            'data' => json_decode($jsonData),
            'delay_ms' => $delayMs,
            'http_status' => $httpStatus
        ]);
        exit;
    }

    // 1. Simulating Network Latency Delay (Max 5 seconds to prevent execution timeout)
    if ($delayMs > 0) {
        $delayMs = min($delayMs, 5000); // cap delay at 5000ms
        usleep($delayMs * 1000); // usleep takes microseconds
    }

    // 2. Set Custom HTTP Status Code
    if ($httpStatus >= 200 && $httpStatus <= 599) {
        http_response_code($httpStatus);
    } else {
        http_response_code(200); // default fallback
    }
    
    // Output the JSON string directly
    echo $jsonData;
    
} catch (\PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal Server Error',
        'message' => 'Failed to retrieve data: ' . $e->getMessage()
    ]);
}
