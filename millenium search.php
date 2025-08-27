<?php
/**
 * Millenium Explorer - Enhanced v6 with lu_cerner_codes lookup
 * Supports variable time periods from 1-30 days and SQLite integration
 */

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
    $timePeriodDays = intval($input['time_period_days'] ?? 7);

    if (empty($searchTerm)) {
        throw new Exception('Search term is required');
    }

    if ($page < 1) $page = 1;
    if ($pageSize < 1 || $pageSize > 500) $pageSize = 50;
    
    // Validate time period - must be between 1 and 30 days
    if ($timePeriodDays < 1 || $timePeriodDays > 30) {
        $timePeriodDays = 7; // Default to 7 days if invalid
    }

    $likePattern = '%' . $searchTerm . '%';

    // Step 1: Get all matching codes first
    $allCodesSql = "
        SELECT code_value, display 
        FROM code_value 
        WHERE UPPER(display) LIKE UPPER(:search_term)
        ORDER BY display
    ";
    
    $allCodes = getMultipleRows($allCodesSql, [':search_term' => $likePattern]);

    if (empty($allCodes)) {
        // No codes found at all
        $response = [
            'data' => [],
            'total' => 0,
            'page' => $page,
            'page_size' => $pageSize,
            'total_pages' => 0,
            'active_codes' => [],
            'inactive_codes' => [],
            'active_count' => 0,
            'inactive_count' => 0,
            'time_period_days' => $timePeriodDays,
            'missing_from_lu_cerner_codes' => [],
            'total_active_events' => 0
        ];
        echo json_encode($response);
        exit();
    }

    // Step 2: Get ALL active codes in one efficient query with flexible time period
    $activeCodes = [];
    $inactiveCodes = [];
    $missing_from_lu = [];
    
    try {
        // Build query with dynamic time period using string concatenation
        $batchActivitySql = "
            SELECT 
                cv.code_value,
                cv.display,
                COUNT(*) as total_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366637 THEN 1 ELSE 0 END) as hospital_1_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366657 THEN 1 ELSE 0 END) as hospital_2_events,
                SUM(CASE WHEN e.loc_facility_cd = 20366777 THEN 1 ELSE 0 END) as hospital_3_events,
                MAX(c.event_end_dt_tm) as last_used
            FROM code_value cv
            JOIN clinical_event c ON cv.code_value = c.event_cd
            JOIN encounter e ON c.encntr_id = e.encntr_id
            WHERE UPPER(cv.display) LIKE UPPER(:search_term)
            AND e.active_ind = 1 
            AND c.event_end_dt_tm > SYSDATE - {$timePeriodDays}
            AND c.event_end_dt_tm < SYSDATE
            AND e.loc_facility_cd IN (20366637, 20366657, 20366777)
            GROUP BY cv.code_value, cv.display
            HAVING COUNT(*) > 0
            ORDER BY COUNT(*) DESC, cv.display
        ";
        
        $activeResults = getMultipleRows($batchActivitySql, [
            ':search_term' => $likePattern
        ]);
        
        // Get hospital names separately
        $hospitalNames = [
            'hospital_1_name' => 'H1',
            'hospital_2_name' => 'H2', 
            'hospital_3_name' => 'H3'
        ];
        
        try {
            $hospitalSql = "
                SELECT code_value, display 
                FROM code_value 
                WHERE code_value IN (20366637, 20366657, 20366777)
                ORDER BY code_value
            ";
            $hospitalResults = getMultipleRows($hospitalSql);
            
            foreach ($hospitalResults as $hospital) {
                $code = $hospital['CODE_VALUE'] ?? $hospital['code_value'];
                $name = $hospital['DISPLAY'] ?? $hospital['display'];
                
                if ($code == 20366637) $hospitalNames['hospital_1_name'] = $name;
                if ($code == 20366657) $hospitalNames['hospital_2_name'] = $name;
                if ($code == 20366777) $hospitalNames['hospital_3_name'] = $name;
            }
        } catch (Exception $e) {
            // Use defaults if hospital lookup fails
        }
        
        // Process active results with case handling
        $activeCodeValues = [];
        foreach ($activeResults as $row) {
            // Handle both uppercase and lowercase column names
            $codeValue = $row['CODE_VALUE'] ?? $row['code_value'] ?? '';
            $display = $row['DISPLAY'] ?? $row['display'] ?? '';
            $totalEvents = $row['TOTAL_EVENTS'] ?? $row['total_events'] ?? 0;
            $hospital1Events = $row['HOSPITAL_1_EVENTS'] ?? $row['hospital_1_events'] ?? 0;
            $hospital2Events = $row['HOSPITAL_2_EVENTS'] ?? $row['hospital_2_events'] ?? 0;
            $hospital3Events = $row['HOSPITAL_3_EVENTS'] ?? $row['hospital_3_events'] ?? 0;
            $lastUsed = $row['LAST_USED'] ?? $row['last_used'] ?? null;
            
            $activeCodes[] = [
                'code_value' => $codeValue,
                'display' => $display,
                'total_events' => intval($totalEvents),
                'hospital_1_events' => intval($hospital1Events),
                'hospital_2_events' => intval($hospital2Events),
                'hospital_3_events' => intval($hospital3Events),
                'hospital_1_name' => $hospitalNames['hospital_1_name'],
                'hospital_2_name' => $hospitalNames['hospital_2_name'],
                'hospital_3_name' => $hospitalNames['hospital_3_name'],
                'last_used' => $lastUsed,
                'time_period_days' => $timePeriodDays
            ];
            $activeCodeValues[] = $codeValue;
        }
        
        // Check which active codes are NOT in lu_cerner_codes table
        if (!empty($activeCodeValues)) {
            try {
                // Connect to SQLite dashboard.db to check lu_cerner_codes table
                $dashboardDb = new SQLite3(__DIR__ . '/dashboard.db');
                
                // Build a query to check which codes are missing
                $placeholders = str_repeat('?,', count($activeCodeValues) - 1) . '?';
                $checkSql = "SELECT parameter FROM lu_cerner_codes WHERE parameter IN ($placeholders)";
                
                $stmt = $dashboardDb->prepare($checkSql);
                foreach ($activeCodeValues as $index => $codeValue) {
                    $stmt->bindValue($index + 1, $codeValue);
                }
                
                $result = $stmt->execute();
                $foundCodes = [];
                while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                    $foundCodes[] = $row['parameter'];
                }
                
                // Find which codes are missing
                $missing_from_lu = array_diff($activeCodeValues, $foundCodes);
                $dashboardDb->close();
                
            } catch (Exception $e) {
                // If SQLite check fails, continue without this feature
                $missing_from_lu = [];
            }
        }
        
        // Mark remaining codes as inactive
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
        
    } catch (Exception $e) {
        // Fallback: mark all as inactive if batch query fails
        $missing_from_lu = [];
        foreach ($allCodes as $codeRow) {
            $inactiveCodes[] = [
                'code_value' => $codeRow['CODE_VALUE'] ?? $codeRow['code_value'] ?? '',
                'display' => $codeRow['DISPLAY'] ?? $codeRow['display'] ?? '',
                'time_period_days' => $timePeriodDays
            ];
        }
    }

    // Calculate total active events
    $totalActiveEvents = array_sum(array_column($activeCodes, 'total_events'));

    // Prepare response
    $response = [
        'data' => array_merge($activeCodes, $inactiveCodes),
        'total' => count($allCodes),
        'page' => $page,
        'page_size' => $pageSize,
        'total_pages' => 1,
        'active_codes' => $activeCodes,
        'inactive_codes' => $inactiveCodes,
        'active_count' => count($activeCodes),
        'inactive_count' => count($inactiveCodes),
        'time_period_days' => $timePeriodDays,
        'search_term' => $searchTerm,
        'missing_from_lu_cerner_codes' => array_values($missing_from_lu ?? []),
        'total_active_events' => $totalActiveEvents
    ];

    echo json_encode($response);

} catch (Exception $e) {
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
        'inactive_count' => 0,
        'time_period_days' => $timePeriodDays ?? 7,
        'missing_from_lu_cerner_codes' => [],
        'total_active_events' => 0
    ]);
}
?>