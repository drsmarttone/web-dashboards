<?php
/**
 * Millenium Explorer Backend - Simple Version
 * Basic search without usage statistics
 */

// Force output and error display for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Enable error logging
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/millenium_simple.log');

// Set headers for JSON API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Start output buffering to catch any errors
ob_start();

try {
    error_log("=== SIMPLE MILLENIUM EXPLORER START ===");
    
    // Include Oracle utilities
    if (!file_exists('oracle_utils.php')) {
        throw new Exception('oracle_utils.php not found');
    }
    
    require_once 'oracle_utils.php';
    error_log("Oracle utils loaded successfully");
    
    // Only allow POST requests for searches
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Only POST requests are allowed');
    }

    // Get and validate input
    $rawInput = file_get_contents('php://input');
    error_log("Raw input received: " . $rawInput);
    
    if (empty($rawInput)) {
        throw new Exception('No input data received');
    }
    
    $input = json_decode($rawInput, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON: ' . json_last_error_msg());
    }

    // Extract parameters
    $searchTerm = trim($input['search_term'] ?? '');
    $page = intval($input['page'] ?? 1);
    $pageSize = intval($input['page_size'] ?? 50);
    $activeOnly = $input['active_only'] ?? true;  // New parameter

    if (empty($searchTerm)) {
        throw new Exception('Search term is required');
    }

    if ($page < 1) $page = 1;
    if ($pageSize < 1 || $pageSize > 500) $pageSize = 50;

    error_log("Processing search: '$searchTerm', page $page, size $pageSize, active_only: " . ($activeOnly ? 'true' : 'false'));

    // Calculate pagination
    $offset = ($page - 1) * $pageSize;
    $likePattern = '%' . $searchTerm . '%';
    
    error_log("Like pattern: $likePattern, offset: $offset");

    // Debug: First check if there are ANY recent clinical events at all
    $debugRecentSql = "
        SELECT COUNT(*) as total 
        FROM clinical_event c 
        JOIN encounter e ON c.encntr_id = e.encntr_id 
        WHERE c.event_end_dt_tm > SYSDATE - 7
        AND e.active_ind = 1
        AND e.loc_facility_cd IN (20366637, 20366657, 20366777)
    ";
    $debugRecentResult = getMultipleRows($debugRecentSql, []);
    $totalRecentEvents = $debugRecentResult[0]['TOTAL'] ?? 0;
    error_log("Total recent events (all codes, last 7 days): $totalRecentEvents");

    // Debug: Check if sodium codes exist at all
    $debugSodiumSql = "SELECT COUNT(*) as total FROM code_value WHERE UPPER(display) LIKE UPPER(:search_term) AND active_ind = 1";
    $debugSodiumResult = getMultipleRows($debugSodiumSql, [':search_term' => $likePattern]);
    $totalSodiumCodes = $debugSodiumResult[0]['TOTAL'] ?? 0;
    error_log("Total sodium-related codes (all time): $totalSodiumCodes");

    // Get total count - conditional based on activeOnly parameter
    if ($activeOnly) {
        // Only codes used in last 7 days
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
        error_log("Using ACTIVE ONLY count query");
    } else {
        // All codes (original approach)
        $countSql = "SELECT COUNT(*) as total FROM code_value WHERE UPPER(display) LIKE UPPER(:search_term) AND active_ind = 1";
        error_log("Using ALL CODES count query");
    }
    
    $countResult = getMultipleRows($countSql, [':search_term' => $likePattern]);
    
    if (empty($countResult)) {
        throw new Exception('Count query failed');
    }
    
    $total = intval($countResult[0]['TOTAL']);
    error_log("Total ACTIVE records found (last 7 days): $total");
    
    // If no active results but activeOnly is true, try with all codes
    if ($total == 0 && $activeOnly) {
        error_log("No active results found, checking all codes...");
        $fallbackCountSql = "SELECT COUNT(*) as total FROM code_value WHERE UPPER(display) LIKE UPPER(:search_term) AND active_ind = 1";
        $fallbackCountResult = getMultipleRows($fallbackCountSql, [':search_term' => $likePattern]);
        $fallbackTotal = $fallbackCountResult[0]['TOTAL'] ?? 0;
        error_log("Fallback count (all codes): $fallbackTotal");
        
        if ($fallbackTotal > 0) {
            // Switch to showing all codes with usage stats
            $activeOnly = false;
            $total = $fallbackTotal;
            error_log("Switching to ALL CODES mode");
        }
    }

    // Get data - conditional query based on activeOnly
    $dataResults = [];
    if ($total > 0) {
        if ($activeOnly) {
            // ACTIVE ONLY MODE: Get codes used in last 7 days with built-in usage stats
            if ($page == 1) {
                $dataSql = "
                    SELECT 
                        cv.code_value, 
                        cv.display,
                        COUNT(*) as event_count,
                        COUNT(DISTINCT c.result_val) as distinct_values,
                        MAX(c.event_end_dt_tm) as last_used
                    FROM code_value cv
                    JOIN clinical_event c ON cv.code_value = c.event_cd
                    JOIN encounter e ON c.encntr_id = e.encntr_id
                    WHERE UPPER(cv.display) LIKE UPPER(:search_term) 
                    AND cv.active_ind = 1
                    AND e.loc_facility_cd IN (20366637, 20366657, 20366777)
                    AND c.event_end_dt_tm > SYSDATE - 7
                    AND e.active_ind = 1
                    AND c.event_end_dt_tm < SYSDATE
                    GROUP BY cv.code_value, cv.display
                    ORDER BY cv.display
                ";
                
                $dataSql = "SELECT * FROM ($dataSql) WHERE ROWNUM <= $pageSize";
                $dataResults = getMultipleRows($dataSql, [':search_term' => $likePattern]);
            } else {
                // Pagination for active codes
                $startRow = $offset + 1;
                $endRow = $offset + $pageSize;
                
                $dataSql = "
                    SELECT * FROM (
                        SELECT 
                            cv.code_value, 
                            cv.display,
                            COUNT(*) as event_count,
                            COUNT(DISTINCT c.result_val) as distinct_values,
                            MAX(c.event_end_dt_tm) as last_used,
                            ROWNUM rnum
                        FROM (
                            SELECT 
                                cv.code_value, 
                                cv.display,
                                COUNT(*) as event_count,
                                COUNT(DISTINCT c.result_val) as distinct_values,
                                MAX(c.event_end_dt_tm) as last_used
                            FROM code_value cv
                            JOIN clinical_event c ON cv.code_value = c.event_cd
                            JOIN encounter e ON c.encntr_id = e.encntr_id
                            WHERE UPPER(cv.display) LIKE UPPER(:search_term) 
                            AND cv.active_ind = 1
                            AND e.loc_facility_cd IN (20366637, 20366657, 20366777)
                            AND c.event_end_dt_tm > SYSDATE - 7
                            AND e.active_ind = 1
                            AND c.event_end_dt_tm < SYSDATE
                            GROUP BY cv.code_value, cv.display
                            ORDER BY cv.display
                        ) subquery
                    ) WHERE rnum BETWEEN $startRow AND $endRow
                ";
                
                $dataResults = getMultipleRows($dataSql, [':search_term' => $likePattern]);
            }
        } else {
            // ALL CODES MODE: Show all codes, calculate usage separately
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
    }
    
    error_log("Data query returned: " . count($dataResults) . " rows");

    // Format results - handle both active and all modes
    $formattedResults = [];
    foreach ($dataResults as $index => $row) {
        if ($activeOnly) {
            // Usage stats already included in query for active mode
            $result = [
                'code_value' => $row['CODE_VALUE'] ?? $row['code_value'] ?? '',
                'display' => $row['DISPLAY'] ?? $row['display'] ?? '',
                'event_count' => intval($row['EVENT_COUNT'] ?? 0),
                'distinct_values' => intval($row['DISTINCT_VALUES'] ?? 0),
                'last_used' => $row['LAST_USED'] ?? null
            ];
            
            error_log("Active code {$result['code_value']}: {$result['event_count']} events, {$result['distinct_values']} distinct values");
        } else {
            // Calculate usage stats separately for all codes mode
            $codeValue = $row['CODE_VALUE'] ?? $row['code_value'] ?? '';
            $result = [
                'code_value' => $codeValue,
                'display' => $row['DISPLAY'] ?? $row['display'] ?? '',
                'event_count' => 0,
                'distinct_values' => 0,
                'last_used' => null
            ];
            
            // Get usage stats for first 20 items only
            if ($index < 20 && !empty($codeValue)) {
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
                        $result['event_count'] = intval($stats['EVENT_COUNT'] ?? 0);
                        $result['distinct_values'] = intval($stats['DISTINCT_VALUES'] ?? 0);
                        $result['last_used'] = $stats['LAST_USED'] ?? null;
                    }
                } catch (Exception $e) {
                    error_log("Usage stats failed for $codeValue: " . $e->getMessage());
                }
            }
        }
        
        $formattedResults[] = $result;
    }

    // Create response
    $response = [
        'data' => $formattedResults,
        'total' => $total,
        'page' => $page,
        'page_size' => $pageSize,
        'total_pages' => ceil($total / $pageSize)
    ];

    error_log("Sending response with " . count($formattedResults) . " records");
    
    // Clear any output buffer content and send JSON
    ob_clean();
    echo json_encode($response);
    
} catch (Exception $e) {
    error_log("ERROR: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    
    // Clear output buffer and send error response
    ob_clean();
    http_response_code(500);
    echo json_encode([
        'error' => $e->getMessage(),
        'data' => [],
        'total' => 0,
        'page' => 1,
        'page_size' => 50
    ]);
} catch (Error $e) {
    error_log("FATAL ERROR: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    
    ob_clean();
    http_response_code(500);
    echo json_encode([
        'error' => 'Fatal error: ' . $e->getMessage(),
        'data' => [],
        'total' => 0,
        'page' => 1,
        'page_size' => 50
    ]);
}

ob_end_flush();
?>