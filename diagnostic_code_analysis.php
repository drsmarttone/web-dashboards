<?php
/**
 * Diagnostic Code Analysis - Debug what's in the clinical_event records
 */

// Load Oracle utilities
require_once 'oracle_utils.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    echo json_encode(['status' => 'options_ok']);
    exit;
}

$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);
$eventCode = trim($input['event_code'] ?? '');

if (empty($eventCode)) {
    echo json_encode(['success' => false, 'message' => 'Event code required']);
    exit;
}

try {
    // Step 1: Get basic stats about ALL records for this code
    $allRecordsSql = "
        SELECT 
            COUNT(*) as total_all_time,
            COUNT(CASE WHEN event_end_dt_tm > SYSDATE - 7 THEN 1 END) as total_recent,
            COUNT(result_val) as has_result_val_all_time,
            COUNT(CASE WHEN event_end_dt_tm > SYSDATE - 7 AND result_val IS NOT NULL THEN 1 END) as has_result_val_recent,
            COUNT(CASE WHEN TRIM(result_val) != '' AND result_val IS NOT NULL THEN 1 END) as non_empty_result_val_all_time,
            COUNT(CASE WHEN event_end_dt_tm > SYSDATE - 7 AND TRIM(result_val) != '' AND result_val IS NOT NULL THEN 1 END) as non_empty_result_val_recent
        FROM clinical_event 
        WHERE event_cd = :event_code
    ";
    
    $stats = getMultipleRows($allRecordsSql, [':event_code' => $eventCode]);
    $basicStats = $stats[0] ?? [];

    // Step 2: Get sample records to see what's actually there
    $sampleSql = "
        SELECT * FROM (
            SELECT 
                result_val,
                event_end_dt_tm,
                CASE 
                    WHEN result_val IS NULL THEN 'NULL'
                    WHEN TRIM(result_val) = '' THEN 'EMPTY_STRING'
                    WHEN LENGTH(result_val) = 0 THEN 'ZERO_LENGTH'
                    ELSE 'HAS_VALUE'
                END as result_status,
                LENGTH(result_val) as result_length
            FROM clinical_event 
            WHERE event_cd = :event_code 
            AND event_end_dt_tm > SYSDATE - 7
            ORDER BY event_end_dt_tm DESC
        ) WHERE ROWNUM <= 20
    ";
    
    $samples = getMultipleRows($sampleSql, [':event_code' => $eventCode]);

    // Step 3: Get distinct result_val patterns
    $patternSql = "
        SELECT 
            CASE 
                WHEN result_val IS NULL THEN 'NULL_VALUES'
                WHEN TRIM(result_val) = '' THEN 'EMPTY_STRINGS'
                WHEN result_val = ' ' THEN 'SINGLE_SPACE'
                WHEN REGEXP_LIKE(result_val, '^[[:space:]]+$') THEN 'WHITESPACE_ONLY'
                ELSE 'ACTUAL_VALUES'
            END as pattern_type,
            COUNT(*) as count,
            MIN(LENGTH(result_val)) as min_length,
            MAX(LENGTH(result_val)) as max_length
        FROM clinical_event 
        WHERE event_cd = :event_code 
        AND event_end_dt_tm > SYSDATE - 7
        GROUP BY 
            CASE 
                WHEN result_val IS NULL THEN 'NULL_VALUES'
                WHEN TRIM(result_val) = '' THEN 'EMPTY_STRINGS'
                WHEN result_val = ' ' THEN 'SINGLE_SPACE'
                WHEN REGEXP_LIKE(result_val, '^[[:space:]]+$') THEN 'WHITESPACE_ONLY'
                ELSE 'ACTUAL_VALUES'
            END
        ORDER BY COUNT(*) DESC
    ";
    
    $patterns = getMultipleRows($patternSql, [':event_code' => $eventCode]);

    // Step 4: If there are actual values, get a few examples
    $actualValuesSql = "
        SELECT * FROM (
            SELECT 
                result_val,
                COUNT(*) as frequency
            FROM clinical_event 
            WHERE event_cd = :event_code 
            AND event_end_dt_tm > SYSDATE - 7
            AND result_val IS NOT NULL
            AND TRIM(result_val) != ''
            GROUP BY result_val
            ORDER BY COUNT(*) DESC
        ) WHERE ROWNUM <= 10
    ";
    
    $actualValues = getMultipleRows($actualValuesSql, [':event_code' => $eventCode]);

    // Step 5: Check what columns exist in clinical_event for this code
    $columnSql = "
        SELECT * FROM (
            SELECT 
                result_val,
                result_units_cd,
                normal_ref_range_txt,
                critical_high_ref_range,
                critical_low_ref_range,
                event_end_dt_tm
            FROM clinical_event 
            WHERE event_cd = :event_code 
            AND event_end_dt_tm > SYSDATE - 7
            ORDER BY event_end_dt_tm DESC
        ) WHERE ROWNUM <= 5
    ";
    
    $columnSamples = getMultipleRows($columnSql, [':event_code' => $eventCode]);

    // Return comprehensive diagnostic information
    echo json_encode([
        'success' => true,
        'event_code' => $eventCode,
        'diagnostic_info' => [
            'basic_stats' => $basicStats,
            'sample_records' => $samples,
            'result_patterns' => $patterns,
            'actual_values' => $actualValues,
            'column_samples' => $columnSamples
        ],
        'analysis' => [
            'total_records_recent' => $basicStats['TOTAL_RECENT'] ?? $basicStats['total_recent'] ?? 0,
            'has_result_val_recent' => $basicStats['HAS_RESULT_VAL_RECENT'] ?? $basicStats['has_result_val_recent'] ?? 0,
            'non_empty_result_val_recent' => $basicStats['NON_EMPTY_RESULT_VAL_RECENT'] ?? $basicStats['non_empty_result_val_recent'] ?? 0,
            'actual_values_found' => count($actualValues),
        ],
        'recommendations' => [
            'check_result_val_nulls' => 'See if result_val is mostly NULL',
            'check_other_columns' => 'Maybe data is in result_units_cd or other columns',
            'check_time_period' => 'Try extending beyond 7 days',
            'check_data_entry' => 'This might be a documentation-only code with no numeric results'
        ]
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage(),
        'event_code' => $eventCode
    ]);
}
?>