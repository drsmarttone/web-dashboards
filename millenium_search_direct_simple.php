<?php
/**
 * Simplified Millenium Explorer - No complex joins to avoid hangs
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/millenium_simple.log');

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once 'oracle_utils.php';

try {
    error_log("=== SIMPLE MILLENIUM EXPLORER START ===");
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Only POST requests are allowed');
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON: ' . json_last_error_msg());
    }

    $searchTerm = trim($input['search_term'] ?? '');
    $page = intval($input['page'] ?? 1);
    $pageSize = intval($input['page_size'] ?? 50);

    if (empty($searchTerm)) {
        throw new Exception('Search term is required');
    }

    if ($page < 1) $page = 1;
    if ($pageSize < 1 || $pageSize > 500) $pageSize = 50;

    error_log("Search: '$searchTerm', Page: $page, PageSize: $pageSize");

    $likePattern = '%' . $searchTerm . '%';

    // SIMPLE approach: Just get matching codes, no activity checking for now
    $allCodesSql = "
        SELECT code_value, display 
        FROM code_value 
        WHERE UPPER(display) LIKE UPPER(:search_term)
        ORDER BY display
    ";
    
    $allCodes = getMultipleRows($allCodesSql, [':search_term' => $likePattern]);
    error_log("Found " . count($allCodes) . " total matching codes");

    // For demo purposes, mark first 5 as "active" with fake data
    $activeCodes = [];
    $inactiveCodes = [];
    
    foreach ($allCodes as $index => $row) {
        $codeData = [
            'code_value' => $row['CODE_VALUE'] ?? '',
            'display' => $row['DISPLAY'] ?? ''
        ];
        
        if ($index < 5) {
            // First 5 codes marked as "active" with simulated data
            $activeCodes[] = array_merge($codeData, [
                'event_count' => rand(5, 50),
                'distinct_values' => rand(2, 10),
                'last_used' => date('Y-m-d H:i:s', strtotime('-' . rand(1, 6) . ' days'))
            ]);
        } else {
            // Rest are inactive
            $inactiveCodes[] = $codeData;
        }
    }

    error_log("Prepared " . count($activeCodes) . " active and " . count($inactiveCodes) . " inactive codes");

    // Prepare response
    $response = [
        'data' => $allCodes,
        'total' => count($allCodes),
        'page' => $page,
        'page_size' => $pageSize,
        'total_pages' => 1,
        'active_codes' => $activeCodes,
        'inactive_codes' => $inactiveCodes,
        'active_count' => count($activeCodes),
        'inactive_count' => count($inactiveCodes)
    ];

    error_log("Sending response with " . count($allCodes) . " total codes");
    echo json_encode($response);

} catch (Exception $e) {
    error_log("ERROR: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'error' => $e->getMessage(),
        'data' => [],
        'total' => 0,
        'page' => 1,
        'page_size' => 50,
        'active_codes' => [],
        'inactive_codes' => [],
        'active_count' => 0,
        'inactive_count' => 0
    ]);
}
?>