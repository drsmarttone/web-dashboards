<?php
/**
 * Real Code Analysis API - Connects to Oracle Millennium database
 * Save this as: code_analysis_api.php
 */

// Prevent any output before JSON
ini_set('display_errors', 0);
error_reporting(0);

// Clean any previous output
while (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    echo json_encode(['status' => 'options_ok']);
    exit;
}

// Load Oracle utilities
if (!file_exists('oracle_utils.php')) {
    echo json_encode([
        'success' => false, 
        'message' => 'oracle_utils.php not found. Please ensure it exists in the same directory.',
        'debug_info' => [
            'current_directory' => getcwd(),
            'files_in_directory' => array_slice(scandir('.'), 0, 10)
        ]
    ]);
    exit;
}

try {
    require_once 'oracle_utils.php';
} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'message' => 'Failed to load oracle_utils.php: ' . $e->getMessage(),
        'suggestion' => 'Check if oracle_utils.php is accessible and has no syntax errors'
    ]);
    exit;
}

// Check if required functions exist
$requiredFunctions = ['getScalarValue', 'getMultipleRows'];
$missingFunctions = [];

foreach ($requiredFunctions as $func) {
    if (!function_exists($func)) {
        $missingFunctions[] = $func;
    }
}

if (!empty($missingFunctions)) {
    echo json_encode([
        'success' => false,
        'message' => 'Required Oracle functions not found: ' . implode(', ', $missingFunctions),
        'suggestion' => 'Verify oracle_utils.php contains the required database functions'
    ]);
    exit;
}

// Get and validate input
$rawInput = file_get_contents('php://input');
if (empty($rawInput)) {
    echo json_encode([
        'success' => false, 
        'message' => 'No input received',
        'expected_format' => [
            'action' => 'get_result_values',
            'event_code' => '12345678',
            'limit' => 50
        ]
    ]);
    exit;
}

$input = json_decode($rawInput, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode([
        'success' => false, 
        'message' => 'Invalid JSON input: ' . json_last_error_msg(),
        'received_data' => substr($rawInput, 0, 200)
    ]);
    exit;
}

$action = $input['action'] ?? '';
$eventCode = trim($input['event_code'] ?? '');
$limit = intval($input['limit'] ?? 50);

// Validate inputs
if ($action !== 'get_result_values') {
    echo json_encode([
        'success' => false, 
        'message' => 'Invalid action. Expected: get_result_values, Received: ' . $action
    ]);
    exit;
}

if (empty($eventCode) || !is_numeric($eventCode)) {
    echo json_encode([
        'success' => false, 
        'message' => 'Valid numeric event code is required. Received: ' . $eventCode
    ]);
    exit;
}

if ($limit < 1 || $limit > 100) {
    $limit = 50;
}

try {
    // Step 1: Test basic database connectivity
    $testSql = "SELECT 1 FROM DUAL";
    $testResult = getScalarValue($testSql, []);
    
    if ($testResult === null || $testResult === false) {
        echo json_encode([
            'success' => false,
            'message' => 'Database connection test failed - unable to execute basic query',
            'suggestion' => 'Check Oracle database connection in oracle_utils.php'
        ]);
        exit;
    }

    // Step 2: Check if the code exists in code_value table
    $codeDisplaySql = "SELECT display FROM code_value WHERE code_value = :event_code";
    $codeDisplay = getScalarValue($codeDisplaySql, [':event_code' => $eventCode]);
    
    if (!$codeDisplay) {
        echo json_encode([
            'success' => false,
            'message' => 'Event code not found in code_value table: ' . $eventCode,
            'suggestion' => 'Verify the code exists in the Millennium system. Try searching for it first.',
            'debug_info' => [
                'query_used' => $codeDisplaySql,
                'parameters' => [':event_code' => $eventCode]
            ]
        ]);
        exit;
    }

    // Step 3: Use your EXACT SQL - no changes at all
    $resultValuesSql = "
        SELECT result_val, COUNT(*) as frequency
        FROM clinical_event 
        WHERE event_cd = :event_code 
        AND event_end_dt_tm > SYSDATE - 7 
        GROUP BY result_val 
        ORDER BY COUNT(*) DESC
    ";
    
    $startTime = microtime(true);
    $results = getMultipleRows($resultValuesSql, [':event_code' => $eventCode]);
    $queryTime = round((microtime(true) - $startTime) * 1000, 2);

    if (empty($results)) {
        echo json_encode([
            'success' => true,
            'event_code' => $eventCode,
            'code_display' => $codeDisplay,
            'total_records' => 0,
            'unique_values' => 0,
            'showing_top' => 0,
            'result_values' => [],
            'message' => 'No result values found for this code in the last 7 days',
            'query_time_ms' => $queryTime
        ]);
        exit;
    }

    // Calculate total count from results
    $totalCount = array_sum(array_column($results, 'FREQUENCY')) ?: array_sum(array_column($results, 'frequency'));
    
    // Limit results if needed
    $limitedResults = array_slice($results, 0, $limit);
    // Step 5: Process and format results
    $processedResults = [];
    
    if ($results && is_array($results)) {
        foreach ($results as $row) {
            $resultVal = $row['RESULT_VAL'] ?? $row['result_val'] ?? '';
            $frequency = intval($row['FREQUENCY'] ?? $row['frequency'] ?? 0);
            $percentage = floatval($row['PERCENTAGE'] ?? $row['percentage'] ?? 0);
            
            // Simple value type detection
            $valueType = 'text';
            if (is_numeric($resultVal)) {
                $valueType = strpos($resultVal, '.') !== false ? 'decimal' : 'integer';
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}/', $resultVal)) {
                $valueType = 'date';
            } elseif (preg_match('/^(yes|no|true|false|positive|negative|normal|abnormal)$/i', $resultVal)) {
                $valueType = 'boolean';
            } elseif (strlen($resultVal) > 50) {
                $valueType = 'long_text';
            }
            
            $processedResults[] = [
                'result_val' => $resultVal,
                'frequency' => $frequency,
                'percentage' => $percentage,
                'value_type' => $valueType
            ];
        }
    }

    // Step 6: Generate analysis summary
    $summary = [
        'total_analyzed' => count($processedResults),
        'data_quality' => 'good',
        'time_period' => 'last_7_days'
    ];
    
    if (!empty($processedResults)) {
        $topValue = $processedResults[0];
        $summary['top_value'] = $topValue['result_val'];
        $summary['top_percentage'] = $topValue['percentage'];
        
        // Simple data quality assessment
        if ($topValue['percentage'] > 80) {
            $summary['data_quality'] = 'low_variance';
        } elseif (count($processedResults) > intval($totalCount) * 0.8) {
            $summary['data_quality'] = 'highly_variable';
        } elseif (count($processedResults) <= 50 && intval($totalCount) > 50) {
            $summary['data_quality'] = 'categorical';
        }
    }

    // Return successful results
    echo json_encode([
        'success' => true,
        'event_code' => $eventCode,
        'code_display' => $codeDisplay,
        'total_records' => intval($totalCount),
        'unique_values' => count($processedResults),
        'showing_top' => count($processedResults),
        'limit' => $limit,
        'result_values' => $processedResults,
        'analysis_summary' => $summary,
        'query_timestamp' => date('Y-m-d H:i:s'),
        'status' => 'real_data',
        'performance_info' => [
            'query_time_ms' => $queryTime,
            'based_on_working_sql' => true
        ],
        'sql_used' => $resultValuesSql
    ]);

} catch (Exception $e) {
    // Detailed error information for debugging
    echo json_encode([
        'success' => false,
        'message' => 'Oracle database error: ' . $e->getMessage(),
        'event_code' => $eventCode,
        'error_details' => [
            'error_type' => get_class($e),
            'error_file' => basename($e->getFile()),
            'error_line' => $e->getLine(),
            'trace_summary' => array_slice(explode("\n", $e->getTraceAsString()), 0, 3)
        ],
        'troubleshooting' => [
            'check_oracle_connection' => 'Verify oracle_utils.php database connection settings',
            'check_table_access' => 'Ensure access to clinical_event and code_value tables',
            'check_permissions' => 'Verify database user has SELECT permissions',
            'test_simple_query' => 'Try: SELECT COUNT(*) FROM clinical_event WHERE ROWNUM = 1'
        ]
    ]);
}
?>