<?php
/**
 * MockMyData.com - Cleanup Script
 * Automatically deletes expired API endpoints to save storage space.
 * Can be run manually or as a scheduled task (cron job) under XAMPP.
 */

// Allow console or web execution
header('Content-Type: application/json; charset=UTF-8');

// Require DB connection helper
require_once 'db.php';

try {
    // Delete endpoints where expires_at is in the past (older than 48 hours)
    $stmt = $pdo->prepare('DELETE FROM api_endpoints WHERE expires_at IS NOT NULL AND expires_at < NOW()');
    $stmt->execute();
    $deletedEndpoints = $stmt->rowCount();

    // Also clean up old rate limit logs (older than 1 hour) to keep database lightweight
    $oneHourAgo = time() - 3600;
    $stmt2 = $pdo->prepare('DELETE FROM rate_limits WHERE request_time < ?');
    $stmt2->execute([$oneHourAgo]);
    $deletedRateLimits = $stmt2->rowCount();

    echo json_encode([
        'success' => true,
        'message' => 'Cleanup process completed successfully.',
        'purged_endpoints_count' => $deletedEndpoints,
        'purged_rate_limit_logs' => $deletedRateLimits
    ]);
    
} catch (\PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Database cleanup query failed: ' . $e->getMessage()
    ]);
}
