<?php
// get_sparkline_data.php - Endpoint to fetch sparkline data
include_once 'oracle_utils.php';
include_once 'general_utils.php';

// Set headers for JSON response
header('Content-Type: application/json');
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Enable error logging
ini_set('error_log', 'C:/xampp/logs/sparkline.log');
ini_set('log_errors', 1);
ini_set('display_errors', 0);
error_reporting(E_ALL);

try {
    // Check if this is a GET request
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        throw new Exception('Only GET requests allowed');
    }

    // Get parameters
    $paramName = $_GET['param'] ?? null;
    $encntrId = $_GET['encounter'] ?? null;

    error_log("DEBUG: Sparkline request - Param: $paramName, Encounter: $encntrId");

    if (!$paramName || !$encntrId) {
        throw new Exception('Missing required parameters: param and encounter');
    }

    // Validate encounter ID is numeric
    if (!is_numeric($encntrId)) {
        throw new Exception('Invalid encounter ID');
    }

    // First, get the event codes for this parameter
    $eventCodesSQL = "SELECT LISTAGG(CODE, ',') WITHIN GROUP (ORDER BY CODE) AS CODES 
                      FROM LU_TEST_CODES 
                      WHERE UPPER(TEST) = :param_name";
    
    $eventCodesParams = [':param_name' => strtoupper($paramName)];
    
    error_log("DEBUG: Getting event codes with SQL: $eventCodesSQL");
    error_log("DEBUG: Event codes params: " . print_r($eventCodesParams, true));
    
    $eventCodes = getScalarValue($eventCodesSQL, $eventCodesParams);
    
    if (!$eventCodes) {
        error_log("ERROR: No event codes found for parameter: $paramName");
        throw new Exception("No event codes found for parameter: $paramName");
    }

    error_log("DEBUG: Event codes found: $eventCodes");

    // Get normal range for this parameter
    $normalRangeSQL = "SELECT LOW_NORMAL, HIGH_NORMAL 
                       FROM BACKEND.LU_TEST_NORM_RANGE 
                       WHERE UPPER(TEST) = UPPER(:param_name)";
    
    $normalRangeParams = [':param_name' => $paramName];
    
    error_log("DEBUG: Getting normal range with SQL: $normalRangeSQL");
    error_log("DEBUG: Normal range params - Original: '$paramName', Upper: '" . strtoupper($paramName) . "'");
    error_log("DEBUG: Normal range params array: " . print_r($normalRangeParams, true));
    
    $normalRangeResult = getMultipleRows($normalRangeSQL, $normalRangeParams);
    
    error_log("DEBUG: Normal range query returned: " . print_r($normalRangeResult, true));
    
    $normalRange = null;
    if ($normalRangeResult && count($normalRangeResult) > 0) {
        $normalRange = [
            'low' => floatval($normalRangeResult[0]['LOW_NORMAL']),
            'high' => floatval($normalRangeResult[0]['HIGH_NORMAL'])
        ];
        error_log("DEBUG: Normal range found - Low: {$normalRange['low']}, High: {$normalRange['high']}");
    } else {
        error_log("WARNING: No normal range found for parameter: '$paramName' (searched as: '" . strtoupper($paramName) . "')");
        
        // Additional debug: Let's see what's actually in the table
        $debugSQL = "SELECT TEST, LOW_NORMAL, HIGH_NORMAL FROM BACKEND.LU_TEST_NORM_RANGE WHERE UPPER(TEST) LIKE '%' || UPPER(:param_debug) || '%'";
        $debugParams = [':param_debug' => $paramName];
        $debugResults = getMultipleRows($debugSQL, $debugParams);
        error_log("DEBUG: Similar tests in BACKEND.LU_TEST_NORM_RANGE: " . print_r($debugResults, true));
    }

    // Now get the clinical event data
    $dataSQL = "SELECT CE.EVENT_END_DT_TM, CE.RESULT_VAL
                FROM CLINICAL_EVENT CE
                WHERE CE.ENCNTR_ID = :encounter_id
                  AND CE.EVENT_CD IN ($eventCodes)
                  AND CE.RESULT_VAL IS NOT NULL
                  AND CE.EVENT_END_DT_TM IS NOT NULL
                ORDER BY CE.EVENT_END_DT_TM ASC";

    $dataParams = [':encounter_id' => $encntrId];
    
    error_log("DEBUG: Getting sparkline data with SQL: $dataSQL");
    error_log("DEBUG: Data params: " . print_r($dataParams, true));

    // Get multiple rows of data
    $rawData = getMultipleRows($dataSQL, $dataParams);
    
    if (!$rawData || count($rawData) === 0) {
        error_log("WARNING: No data found for sparkline");
        // Return empty dataset rather than error
        echo json_encode([
            'success' => true,
            'data' => [],
            'count' => 0,
            'message' => 'No data available',
            'normal_range' => $normalRange
        ]);
        exit;
    }

    error_log("DEBUG: Raw data count: " . count($rawData));

    // Process the data
    $processedData = [];
    foreach ($rawData as $row) {
        $timestamp = $row['EVENT_END_DT_TM'];
        $value = $row['RESULT_VAL'];
        
        // Convert Oracle timestamp to Unix timestamp if needed
        // Assuming EVENT_END_DT_TM is already a proper timestamp
        if ($timestamp && is_numeric($value)) {
            $processedData[] = [
                'timestamp' => $timestamp,
                'value' => floatval($value)
            ];
        }
    }

    error_log("DEBUG: Processed data count: " . count($processedData));

    // Return the data with normal range
    echo json_encode([
        'success' => true,
        'data' => $processedData,
        'count' => count($processedData),
        'param' => $paramName,
        'encounter' => $encntrId,
        'event_codes' => $eventCodes,
        'normal_range' => $normalRange
    ]);

} catch (Exception $e) {
    error_log("ERROR in get_sparkline_data.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
} catch (Error $e) {
    error_log("FATAL ERROR in get_sparkline_data.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Fatal error: ' . $e->getMessage()
    ]);
}
?>