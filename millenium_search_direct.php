<?php
/**
 * Enhanced Millennium Explorer - v7 with Dashboard Cohort Support
 * Supports both standard searches and cohort-based searches using dashboard patient lists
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

// Load database utilities - prioritize SQLite, fallback to Oracle if needed
$use_sqlite = false;
try {
    if (file_exists('sqlite_utils.php')) {
        require_once 'sqlite_utils.php';
        $use_sqlite = true;
        error_log("Using SQLite for lu_cerner_codes lookup");
    }
} catch (Exception $e) {
    error_log("SQLite not available: " . $e->getMessage());
}

// Always load Oracle utils for main search functionality
if (!file_exists('oracle_utils.php')) {
    echo json_encode(['error' => 'oracle_utils.php not found']);
    exit;
}

try {
    require_once 'oracle_utils.php';
} catch (Exception $e) {
    echo json_encode(['error' => 'Failed to load oracle_utils.php: ' . $e->getMessage()]);
    exit;
}

// Test if we can get input
$rawInput = file_get_contents('php://input');
if (empty($rawInput)) {
    echo json_encode(['error' => 'No input received']);
    exit;
}

$input = json_decode($rawInput, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['error' => 'Invalid JSON input']);
    exit;
}

$searchTerm = trim($input['search_term'] ?? '');
$timePeriodDays = intval($input['time_period_days'] ?? 7);
$searchType = $input['search_type'] ?? 'standard';
$cohortEncntrIds = $input['cohort_encounter_ids'] ?? [];
$dashboardId = $input['dashboard_id'] ?? null;

if (empty($searchTerm)) {
    echo json_encode(['error' => 'Search term is required']);
    exit;
}

// Validate time period
if ($timePeriodDays < 1 || $timePeriodDays > 30) {
    $timePeriodDays = 7;
}

// Validate cohort data for cohort searches
if ($searchType === 'cohort') {
    if (empty($cohortEncntrIds) || !is_array($cohortEncntrIds)) {
        echo json_encode(['error' => 'Cohort encounter IDs required for cohort search']);
        exit;
    }

    // Validate and sanitize encounter IDs
    $cohortEncntrIds = array_map('intval', array_filter($cohortEncntrIds, 'is_numeric'));
    if (empty($cohortEncntrIds)) {
        echo json_encode(['error' => 'No valid encounter IDs in cohort']);
        exit;
    }
}

$likePattern = '%' . $searchTerm . '%';

try {
    // Step 1: Get all matching codes from Oracle
    $allCodesSql = "SELECT code_value, display FROM code_value WHERE UPPER(display) LIKE UPPER(:search_term) ORDER BY display";
    $allCodes = getMultipleRows($allCodesSql, [':search_term' => $likePattern]);

    // Debug: return info about the search
    $debugInfo = [
        'search_term' => $searchTerm,
        'like_pattern' => $likePattern,
        'all_codes_count' => count($allCodes),
        'time_period_days' => $timePeriodDays,
        'search_type' => $searchType,
        'cohort_size' => $searchType === 'cohort' ? count($cohortEncntrIds) : 0,
        'use_sqlite_for_lu' => $use_sqlite
    ];

    if (empty($allCodes)) {
        echo json_encode([
            'data' => [],
            'total' => 0,
            'active_codes' => [],
            'inactive_codes' => [],
            'active_count' => 0,
            'inactive_count' => 0,
            'time_period_days' => $timePeriodDays,
            'search_type' => $searchType,
            'missing_from_lu_cerner_codes' => [],
            'total_active_events' => 0,
            'status' => 'no_results',
            'debug' => $debugInfo
        ]);
        exit;
    }

    // Step 2: Get active codes - modify query based on search type
    $activeCodes = [];
    $activeCodeValues = [];

    if ($searchType === 'cohort' && !empty($cohortEncntrIds)) {
        // Cohort-specific search: limit to specific encounter IDs
        $encntrIdList = implode(',', array_map('intval', $cohortEncntrIds));

        $batchActivitySql = "
            SELECT 
                cv.code_value,
                cv.display,
                COUNT(*) as total_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366637 THEN 1 ELSE 0 END) as hospital_1_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366657 THEN 1 ELSE 0 END) as hospital_2_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366777 THEN 1 ELSE 0 END) as hospital_3_events,
                TO_CHAR(MAX(c.event_end_dt_tm), 'YYYY-MM-DD HH24:MI:SS') as last_used
            FROM code_value cv
            JOIN clinical_event c ON cv.code_value = c.event_cd
            JOIN encounter e ON c.encntr_id = e.encntr_id
            WHERE UPPER(cv.display) LIKE UPPER(:search_term)
            AND e.active_ind = 1 
            AND c.event_end_dt_tm > SYSDATE - $timePeriodDays
            AND c.event_end_dt_tm < SYSDATE
            AND c.encntr_id IN ($encntrIdList)
            GROUP BY cv.code_value, cv.display
            HAVING COUNT(*) > 0
            ORDER BY COUNT(*) DESC, cv.display
        ";

        $debugInfo['cohort_search'] = true;
        $debugInfo['cohort_encntr_ids_sample'] = array_slice($cohortEncntrIds, 0, 5);

    } else {
        // Standard search: all patients across specified hospitals
        $batchActivitySql = "
            SELECT 
                cv.code_value,
                cv.display,
                COUNT(*) as total_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366637 THEN 1 ELSE 0 END) as hospital_1_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366657 THEN 1 ELSE 0 END) as hospital_2_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366777 THEN 1 ELSE 0 END) as hospital_3_events,
                TO_CHAR(MAX(c.event_end_dt_tm), 'YYYY-MM-DD HH24:MI:SS') as last_used
            FROM code_value cv
            JOIN clinical_event c ON cv.code_value = c.event_cd
            JOIN encounter e ON c.encntr_id = e.encntr_id
            WHERE UPPER(cv.display) LIKE UPPER(:search_term)
            AND e.active_ind = 1 
            AND c.event_end_dt_tm > SYSDATE - $timePeriodDays
            AND c.event_end_dt_tm < SYSDATE
            AND e.loc_facility_cd IN (20366637, 20366657, 20366777)
            GROUP BY cv.code_value, cv.display
            HAVING COUNT(*) > 0
            ORDER BY COUNT(*) DESC, cv.display
        ";

        $debugInfo['cohort_search'] = false;
    }

    $activeResults = getMultipleRows($batchActivitySql, [':search_term' => $likePattern]);

    $debugInfo['active_results_count'] = count($activeResults);

    // Hard-coded hospital names mapped to facility codes
    $hospitalMapping = [
        20366637 => 'Barnet Hospital',
        20366657 => 'Chase Farm Hospital',
        20366777 => 'Royal Free Hospital'
    ];

    $hospitalNames = [
        'Barnet Hospital' => $hospitalMapping[20366637],
        'Chase Farm Hospital' => $hospitalMapping[20366657],
        'Royal Free Hospital' => $hospitalMapping[20366777]
    ];

    // Debug info
    $debugInfo['hospital_lookups'] = [
        20366637 => ['code' => 20366637, 'name' => $hospitalMapping[20366637], 'method' => 'hard_coded'],
        20366657 => ['code' => 20366657, 'name' => $hospitalMapping[20366657], 'method' => 'hard_coded'],
        20366777 => ['code' => 20366777, 'name' => $hospitalMapping[20366777], 'method' => 'hard_coded']
    ];

    $debugInfo['final_hospital_names'] = $hospitalNames;

    // Process active results
    foreach ($activeResults as $row) {
        $codeValue = $row['CODE_VALUE'] ?? $row['code_value'] ?? '';
        $display = $row['DISPLAY'] ?? $row['display'] ?? '';
        $totalEvents = $row['TOTAL_EVENTS'] ?? $row['total_events'] ?? 0;
        $hospital1Events = $row['HOSPITAL_1_EVENTS'] ?? $row['hospital_1_events'] ?? 0;
        $hospital2Events = $row['HOSPITAL_2_EVENTS'] ?? $row['hospital_2_events'] ?? 0;
        $hospital3Events = $row['HOSPITAL_3_EVENTS'] ?? $row['hospital_3_events'] ?? 0;
        $lastUsed = $row['LAST_USED'] ?? $row['last_used'] ?? null;
        error_log($lastUsed);

        $activeCodes[] = [
            'code_value' => $codeValue,
            'display' => $display,
            'total_events' => intval($totalEvents),
            'hospital_1_events' => intval($hospital1Events),
            'hospital_2_events' => intval($hospital2Events),
            'hospital_3_events' => intval($hospital3Events),
            'Barnet Hospital' => $hospitalNames['Barnet Hospital'],
            'Chase Farm Hospital' => $hospitalNames['Chase Farm Hospital'],
            'Royal Free Hospital' => $hospitalNames['Royal Free Hospital'],
            'last_used' => $lastUsed,
            'time_period_days' => $timePeriodDays
        ];
        $activeCodeValues[] = $codeValue;
    }

    // Step 3: Check which active codes are NOT in lu_cerner_codes table (using SQLite if available)
    $missing_from_lu = [];
    if (!empty($activeCodeValues)) {

        if ($use_sqlite) {
            try {
                // Initialize lu_cerner_codes table if it doesn't exist
                initializeLuCernerCodesTableSQLite();

                // Get all codes from lu_cerner_codes table
                $luParameters = getLuCernerParametersSQLite();

                $foundCodes = [];
                foreach ($luParameters as $param) {
                    $codesString = $param['codes'] ?? '';
                    if (!empty($codesString)) {
                        // Split comma-separated codes and trim whitespace
                        $codes = array_map('trim', explode(',', $codesString));
                        $foundCodes = array_merge($foundCodes, $codes);
                    }
                }

                // Remove duplicates and empty values
                $foundCodes = array_filter(array_unique($foundCodes));

                // Find which codes are missing
                $missing_from_lu = array_diff($activeCodeValues, $foundCodes);

                $debugInfo['lu_lookup_performed'] = true;
                $debugInfo['lu_method'] = 'SQLite via enhanced sqlite_utils.php';
                $debugInfo['lu_parameters_count'] = count($luParameters);
                $debugInfo['lu_found_codes_count'] = count($foundCodes);
                $debugInfo['lu_missing_codes'] = array_values($missing_from_lu);
                $debugInfo['lu_table_exists'] = true;

            } catch (Exception $e) {
                $debugInfo['lu_lookup_performed'] = false;
                $debugInfo['lu_lookup_error'] = $e->getMessage();

                // Fallback to demo mode for testing
                $testMissingCodes = ['365459891', '365467987'];
                $missing_from_lu = array_intersect($activeCodeValues, $testMissingCodes);
                $debugInfo['lu_demo_mode'] = true;
                $debugInfo['lu_demo_missing'] = $missing_from_lu;
            }
        } else {
            // No SQLite available - demo mode
            $debugInfo['lu_lookup_performed'] = false;
            $debugInfo['lu_error'] = 'SQLite not available';

            // Demo: assume some codes are missing for testing
            $testMissingCodes = ['365459891', '365467987', '123456789'];
            $missing_from_lu = array_intersect($activeCodeValues, $testMissingCodes);
            $debugInfo['lu_demo_mode'] = true;
            $debugInfo['lu_demo_missing'] = $missing_from_lu;
        }

    } else {
        $debugInfo['lu_lookup_performed'] = false;
        $debugInfo['lu_no_active_codes'] = true;
    }

    // Mark remaining codes as inactive
    $inactiveCodes = [];
    foreach ($allCodes as $codeRow) {
        $codeValue = $codeRow['CODE_VALUE'] ?? $codeRow['code_value'] ?? '';
        if (!in_array($codeValue, $activeCodeValues)) {
            $inactiveCodes[] = [
                'code_value' => $codeValue,
                'display' => $codeRow['DISPLAY'] ?? $codeRow['display'] ?? '',
                'time_period_days' => $timePeriodDays
            ];
        }
    }

    $totalActiveEvents = array_sum(array_column($activeCodes, 'total_events'));

    $response = [
        'data' => array_merge($activeCodes, $inactiveCodes),
        'total' => count($allCodes),
        'page' => 1,
        'page_size' => 50,
        'total_pages' => 1,
        'active_codes' => $activeCodes,
        'inactive_codes' => $inactiveCodes,
        'active_count' => count($activeCodes),
        'inactive_count' => count($inactiveCodes),
        'time_period_days' => $timePeriodDays,
        'search_term' => $searchTerm,
        'search_type' => $searchType,
        'missing_from_lu_cerner_codes' => array_values($missing_from_lu),
        'total_active_events' => $totalActiveEvents,
        'status' => 'success',
        'debug' => $debugInfo
    ];

    echo json_encode($response);
    exit;

} catch (Exception $e) {
    echo json_encode([
        'error' => 'Database error: ' . $e->getMessage(),
        'status' => 'error'
    ]);
    exit;
}
?>