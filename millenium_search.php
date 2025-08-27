<?php
/**
 * Millennium Explorer Backend
 * Searches code_value table in Oracle Millennium database
 * Integrates with existing oracle_utils.php
 */

// Enable error logging
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/millennium_explorer.log');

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

// Include your existing Oracle utilities
require_once 'oracle_utils.php';

/**
 * Main entry point for the API
 */
function handleRequest() {
    try {
        // Only allow POST requests for searches
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            throw new Exception('Only POST requests are allowed');
        }

        // Get and validate input
        $input = json_decode(file_get_contents('php://input'), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON in request body');
        }

        // Validate required parameters
        $searchTerm = $input['search_term'] ?? '';
        $page = intval($input['page'] ?? 1);
        $pageSize = intval($input['page_size'] ?? 50);

        if (empty(trim($searchTerm))) {
            throw new Exception('Search term is required');
        }

        if ($page < 1) $page = 1;
        if ($pageSize < 1 || $pageSize > 500) $pageSize = 50; // Limit max page size

        error_log("Millennium Explorer Search: '$searchTerm', Page: $page, Size: $pageSize");

        // Perform the search
        $results = searchCodeValues($searchTerm, $page, $pageSize);
        
        // Return successful response
        echo json_encode($results);

    } catch (Exception $e) {
        error_log("Millennium Explorer Error: " . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'error' => $e->getMessage(),
            'data' => [],
            'total' => 0,
            'page' => 1,
            'page_size' => 50
        ]);
    }
}

/**
 * Search code_value table with pagination
 */
function searchCodeValues($searchTerm, $page, $pageSize) {
    $offset = ($page - 1) * $pageSize;
    
    // Sanitize search term for Oracle LIKE operator
    $likeSearchTerm = '%' . str_replace(['%', '_'], ['\%', '\_'], $searchTerm) . '%';
    
    // SQL for getting total count
    $countSql = "
        SELECT COUNT(*) as total 
        FROM code_value 
        WHERE UPPER(display) LIKE UPPER(:search_term)
        AND active_ind = 1
    ";
    
    // SQL for getting paginated results
    $dataSql = "
        SELECT code_value, display 
        FROM (
            SELECT code_value, display,
                   ROW_NUMBER() OVER (ORDER BY display) as rn
            FROM code_value 
            WHERE UPPER(display) LIKE UPPER(:search_term)
            AND active_ind = 1
        )
        WHERE rn > :offset AND rn <= :end_row
        ORDER BY display
    ";
    
    $endRow = $offset + $pageSize;
    
    try {
        // Get total count using your existing function
        $totalResult = getMultipleRows($countSql, [
            ':search_term' => $likeSearchTerm
        ]);
        
        if (empty($totalResult)) {
            throw new Exception('Failed to get count from database');
        }
        
        $total = intval($totalResult[0]['TOTAL']);
        
        // Get paginated data using your existing function
        $dataResults = getMultipleRows($dataSql, [
            ':search_term' => $likeSearchTerm,
            ':offset' => $offset,
            ':end_row' => $endRow
        ]);
        
        // Check for Oracle errors using your global error variables
        if (isset($GLOBALS['oracle_query_error']) && $GLOBALS['oracle_query_error']) {
            throw new Exception('Database query failed: ' . $GLOBALS['oracle_query_error']);
        }
        
        // Format results for JSON response
        $formattedResults = [];
        foreach ($dataResults as $row) {
            $formattedResults[] = [
                'code_value' => $row['CODE_VALUE'],
                'display' => $row['DISPLAY']
            ];
        }
        
        error_log("Found $total total records, returning " . count($formattedResults) . " for page $page");
        
        return [
            'data' => $formattedResults,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'total_pages' => ceil($total / $pageSize)
        ];
        
    } catch (Exception $e) {
        error_log("Search error: " . $e->getMessage());
        throw new Exception("Search failed: " . $e->getMessage());
    }
}

/**
 * Alternative search function using your newer error handling approach
 */
function searchCodeValuesWithErrorHandling($searchTerm, $page, $pageSize) {
    $offset = ($page - 1) * $pageSize;
    $likeSearchTerm = '%' . str_replace(['%', '_'], ['\%', '\_'], $searchTerm) . '%';
    
    // Use your newer getOracleRowsWithErrors function for better error handling
    $countSql = "
        SELECT COUNT(*) as total 
        FROM code_value 
        WHERE UPPER(display) LIKE UPPER(:search_term)
        AND active_ind = 1
    ";
    
    $countResult = getOracleRowsWithErrors($countSql, [
        ':search_term' => $likeSearchTerm
    ], 'millennium_count');
    
    if ($countResult['error']) {
        throw new Exception('Count query failed: ' . $countResult['error']);
    }
    
    if (empty($countResult['rows'])) {
        throw new Exception('No count result returned');
    }
    
    $total = intval($countResult['rows'][0]['TOTAL']);
    
    $dataSql = "
        SELECT code_value, display 
        FROM (
            SELECT code_value, display,
                   ROW_NUMBER() OVER (ORDER BY display) as rn
            FROM code_value 
            WHERE UPPER(display) LIKE UPPER(:search_term)
            AND active_ind = 1
        )
        WHERE rn > :offset AND rn <= :end_row
        ORDER BY display
    ";
    
    $dataResult = getOracleRowsWithErrors($dataSql, [
        ':search_term' => $likeSearchTerm,
        ':offset' => $offset,
        ':end_row' => $offset + $pageSize
    ], 'millennium_data');
    
    if ($dataResult['error']) {
        throw new Exception('Data query failed: ' . $dataResult['error']);
    }
    
    $formattedResults = [];
    foreach ($dataResult['rows'] as $row) {
        $formattedResults[] = [
            'code_value' => $row['CODE_VALUE'],
            'display' => $row['DISPLAY']
        ];
    }
    
    return [
        'data' => $formattedResults,
        'total' => $total,
        'page' => $page,
        'page_size' => $pageSize,
        'total_pages' => ceil($total / $pageSize)
    ];
}

/**
 * Get all unique code set displays for exploration
 */
function getCodeSets() {
    $sql = "
        SELECT DISTINCT code_set, description
        FROM code_value cv
        JOIN code_set cs ON cv.code_set = cs.code_set
        WHERE cv.active_ind = 1 
        AND cs.active_ind = 1
        ORDER BY description
    ";
    
    try {
        $results = getMultipleRows($sql);
        return [
            'code_sets' => $results,
            'total' => count($results)
        ];
    } catch (Exception $e) {
        throw new Exception("Failed to get code sets: " . $e->getMessage());
    }
}

/**
 * Get code values for a specific code set
 */
function getCodeValuesBySet($codeSet, $page = 1, $pageSize = 50) {
    $offset = ($page - 1) * $pageSize;
    
    $countSql = "
        SELECT COUNT(*) as total 
        FROM code_value 
        WHERE code_set = :code_set
        AND active_ind = 1
    ";
    
    $dataSql = "
        SELECT code_value, display, description
        FROM (
            SELECT code_value, display, description,
                   ROW_NUMBER() OVER (ORDER BY display) as rn
            FROM code_value 
            WHERE code_set = :code_set
            AND active_ind = 1
        )
        WHERE rn > :offset AND rn <= :end_row
        ORDER BY display
    ";
    
    try {
        $countResult = getMultipleRows($countSql, [':code_set' => $codeSet]);
        $total = intval($countResult[0]['TOTAL']);
        
        $dataResults = getMultipleRows($dataSql, [
            ':code_set' => $codeSet,
            ':offset' => $offset,
            ':end_row' => $offset + $pageSize
        ]);
        
        $formattedResults = [];
        foreach ($dataResults as $row) {
            $formattedResults[] = [
                'code_value' => $row['CODE_VALUE'],
                'display' => $row['DISPLAY'],
                'description' => $row['DESCRIPTION'] ?? ''
            ];
        }
        
        return [
            'data' => $formattedResults,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'code_set' => $codeSet
        ];
        
    } catch (Exception $e) {
        throw new Exception("Failed to get code values for set $codeSet: " . $e->getMessage());
    }
}

// Execute the main request handler
handleRequest();
?>