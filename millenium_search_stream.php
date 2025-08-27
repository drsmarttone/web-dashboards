<?php
/**
 * Millenium Explorer - Progressive Loading Backend
 * Returns basic results immediately, then streams usage statistics
 */

// Force output and error display for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Enable error logging
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/millenium_stream.log');

// Set headers for streaming JSON
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-cache');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include Oracle utilities
require_once 'oracle_utils.php';

try {
    error_log("=== STREAMING MILLENIUM EXPLORER START ===");
    
    // Only allow POST requests for searches
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Only POST requests are allowed');
    }

    // Get and validate input
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON: ' . json_last_error_msg());
    }

    // Extract parameters
    $searchTerm = trim($input['search_term'] ?? '');
    $page = intval($input['page'] ?? 1);
    $pageSize = intval($input['page_size'] ?? 50);
    $activeOnly = $input['active_only'] ?? true;
    $requestType = $input['request_type'] ?? 'initial'; // 'initial' or 'usage_stats'

    if (empty($searchTerm)) {
        throw new Exception('Search term is required');
    }

    if ($page < 1) $page = 1;
    if ($pageSize < 1 || $pageSize > 500) $pageSize = 50;

    error_log("Request type: $requestType, Search: '$searchTerm', Page: $page, ActiveOnly: " . ($activeOnly ? 'true' : 'false'));

    $offset = ($page - 1) * $pageSize;
    $likePattern = '%' . $searchTerm . '%';

    if ($requestType === 'usage_stats') {
        // Handle usage statistics request for specific codes
        $codeValues = $input['code_values'] ?? [];
        $usageStats = [];
        
        foreach ($codeValues as $codeValue) {
            $usageStats[$codeValue] = getUsageStats($codeValue);
            error_log("Usage stats for $codeValue: " . json_encode($usageStats[$codeValue]));
        }
        
        echo json_encode([
            'type' => 'usage_stats',
            'usage_stats' => $usageStats
        ]);
        exit();
    }

    // Initial search - get basic results fast
    if ($activeOnly) {
        // Try active only first
        $countSql = "
            SELECT COUNT(DISTINCT cv.code_value) as total 
            FROM code_value cv
            JOIN clinical_event c ON cv.code_value = c.event_cd
            JOIN encounter e ON c.encntr_id = e.encntr_id
            WHERE UPPER(cv.display) LIKE UPPER(:search_term) 
            AND cv.active_ind = 1
            AND e.loc_facility_cd IN (20366637, 20366657, 20366777)
            AND c.event_end_dt_tm > SYSDATE - 7
            AND e.active_ind = 1
            AND c.event_end_dt_tm < SYSDATE
        ";
        
        $countResult = getMultipleRows($countSql, [':search_term' => $likePattern]);
        $total = intval($countResult[0]['TOTAL'] ?? 0);
        
        if ($total == 0) {
            // Fallback to all codes
            $activeOnly = false;
            $countSql = "SELECT COUNT(*) as total FROM code_value WHERE UPPER(display) LIKE UPPER(:search_term) AND active_ind = 1";
            $countResult = getMultipleRows($countSql, [':search_term' => $likePattern]);
            $total = intval($countResult[0]['TOTAL'] ?? 0);
            error_log("Fallback to all codes: $total found");
        }
    } else {
        // All codes
        $countSql = "SELECT COUNT(*) as total FROM code_value WHERE UPPER(display) LIKE UPPER(:search_term) AND active_ind = 1";
        $countResult = getMultipleRows($countSql, [':search_term' => $likePattern]);
        $total = intval($countResult[0]['TOTAL'] ?? 0);
    }

    // Get basic data (without usage stats for speed)
    $dataResults = [];
    if ($total > 0) {
        if ($page == 1) {
            $dataSql = "SELECT code_value, display FROM code_value WHERE UPPER(display) LIKE UPPER(:search_term) AND active_ind = 1 AND ROWNUM <= $pageSize ORDER BY display";
            $dataResults = getMultipleRows($dataSql, [':search_term' => $likePattern]);
        } else {
            $startRow = $offset + 1;
            $endRow = $offset + $pageSize;
            
            $dataSql = "
                SELECT code_value, display FROM (
                    SELECT code_value, display, ROWNUM rnum FROM (
                        SELECT code_value, display 
                        FROM code_value 
                        WHERE UPPER(display) LIKE UPPER(:search_term) 
                        AND active_ind = 1 
                        ORDER BY display
                    )
                ) WHERE rnum BETWEEN $startRow AND $endRow
            ";
            
            $dataResults = getMultipleRows($dataSql, [':search_term' => $likePattern]);
        }
    }

    // Format basic results (without usage stats)
    $formattedResults = [];
    $codeValues = [];
    
    foreach ($dataResults as $row) {
        $codeValue = $row['CODE_VALUE'] ?? $row['code_value'] ?? '';
        $codeValues[] = $codeValue;
        
        $formattedResults[] = [
            'code_value' => $codeValue,
            'display' => $row['DISPLAY'] ?? $row['display'] ?? '',
            'event_count' => null, // Will be filled by client
            'distinct_values' => null,
            'last_used' => null,
            'loading_stats' => true
        ];
    }

    // Send immediate response with basic data
    $response = [
        'type' => 'initial',
        'data' => $formattedResults,
        'total' => $total,
        'page' => $page,
        'page_size' => $pageSize,
        'total_pages' => ceil($total / $pageSize),
        'mode' => $activeOnly ? 'active_only' : 'all_codes',
        'code_values' => $codeValues // For follow-up usage stats request
    ];

    echo json_encode($response);

} catch (Exception $e) {
    error_log("ERROR: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'type' => 'error',
        'error' => $e->getMessage(),
        'data' => [],
        'total' => 0,
        'page' => 1,
        'page_size' => 50
    ]);
}

/**
 * Get usage statistics for a single code value
 */
function getUsageStats($codeValue) {
    try {
        $statsSql = "
            SELECT 
                COUNT(*) as event_count,
                COUNT(DISTINCT result_val) as distinct_values,
                MAX(event_end_dt_tm) as last_used
            FROM clinical_event c 
            JOIN encounter e ON c.encntr_id = e.encntr_id 
            WHERE c.event_cd = :code_value
            AND e.loc_facility_cd IN (20366637, 20366657, 20366777)
            AND c.event_end_dt_tm > SYSDATE - 7
            AND e.active_ind = 1
            AND c.event_end_dt_tm < SYSDATE
        ";
        
        $statsResult = getMultipleRows($statsSql, [':code_value' => $codeValue]);
        
        if (!empty($statsResult)) {
            $stats = $statsResult[0];
            return [
                'event_count' => intval($stats['EVENT_COUNT'] ?? 0),
                'distinct_values' => intval($stats['DISTINCT_VALUES'] ?? 0),
                'last_used' => $stats['LAST_USED'] ?? null
            ];
        }
        
        return [
            'event_count' => 0,
            'distinct_values' => 0,
            'last_used' => null
        ];
        
    } catch (Exception $e) {
        error_log("Usage stats error for $codeValue: " . $e->getMessage());
        return [
            'event_count' => 0,
            'distinct_values' => 0,
            'last_used' => null
        ];
    }
}
?>