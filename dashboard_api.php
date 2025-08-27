<?php
/**
 * Dashboard API for Millennium Explorer - Live Oracle Data Version with Patient Names
 * Provides dashboard selection and cohort retrieval using actual Oracle queries
 * Enhanced to include patient names from person table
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

// Load required utilities
if (!file_exists('sqlite_utils.php')) {
    echo json_encode([
        'success' => false,
        'message' => 'sqlite_utils.php not found. Dashboard functionality requires SQLite utilities.',
        'dashboards' => []
    ]);
    exit;
}

try {
    require_once 'sqlite_utils.php';
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load sqlite_utils.php: ' . $e->getMessage(),
        'dashboards' => []
    ]);
    exit;
}

// Load Oracle utilities for cohort queries
$oracle_available = false;
try {
    if (file_exists('oracle_utils.php')) {
        require_once 'oracle_utils.php';
        $oracle_available = true;
    }
} catch (Exception $e) {
    error_log("Oracle utilities not available: " . $e->getMessage());
}

// Get and validate input
$rawInput = file_get_contents('php://input');
if (empty($rawInput)) {
    echo json_encode([
        'success' => false,
        'message' => 'No input received',
        'expected_actions' => ['get_dashboards', 'get_dashboard_cohort']
    ]);
    exit;
}

$input = json_decode($rawInput, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid JSON input: ' . json_last_error_msg()
    ]);
    exit;
}

$action = $input['action'] ?? '';

try {
    switch ($action) {
        case 'get_dashboards':
            echo json_encode(getDashboards());
            break;

        case 'get_dashboard_cohort':
            $dashboardId = intval($input['dashboard_id'] ?? 0);
            echo json_encode(getDashboardCohort($dashboardId));
            break;

        default:
            echo json_encode([
                'success' => false,
                'message' => 'Invalid action: ' . $action,
                'available_actions' => ['get_dashboards', 'get_dashboard_cohort']
            ]);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'API error: ' . $e->getMessage(),
        'action' => $action
    ]);
}

/**
 * Get all available dashboards from SQLite database
 */
function getDashboards()
{
    try {
        $sql = "SELECT id, title FROM dashboards WHERE active = 1 ORDER BY title";
        $dashboards = getMultipleRowsSQLite($sql, []);

        // Convert to proper format
        $formattedDashboards = [];
        foreach ($dashboards as $dashboard) {
            $formattedDashboards[] = [
                'id' => intval($dashboard['id']),
                'title' => $dashboard['title'] ?? 'Untitled Dashboard'
            ];
        }

        return [
            'success' => true,
            'dashboards' => $formattedDashboards,
            'count' => count($formattedDashboards)
        ];

    } catch (Exception $e) {
        error_log("Failed to get dashboards: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Failed to retrieve dashboards: ' . $e->getMessage(),
            'dashboards' => []
        ];
    }
}

/**
 * Get dashboard cohort - patient encounter IDs for a specific dashboard
 */
function getDashboardCohort($dashboardId)
{
    global $oracle_available;

    if (!$oracle_available) {
        return [
            'success' => false,
            'message' => 'Oracle database connection not available. Cannot retrieve patient cohort.',
            'dashboard' => null,
            'encounter_ids' => [],
            'sample_data' => []
        ];
    }

    try {
        // Get dashboard info from SQLite
        $sql = "SELECT id, title, group_sql FROM dashboards WHERE id = ? LIMIT 1";
        $params = [$dashboardId];
        $dashboardRows = getMultipleRowsSQLite($sql, $params);

        if (empty($dashboardRows)) {
            return [
                'success' => false,
                'message' => 'Dashboard not found: ' . $dashboardId,
                'dashboard' => null,
                'encounter_ids' => [],
                'sample_data' => []
            ];
        }

        $dashboard = $dashboardRows[0];
        $groupSql = $dashboard['group_sql'] ?? '';

        if (empty($groupSql)) {
            return [
                'success' => false,
                'message' => 'Dashboard has no group_sql defined',
                'dashboard' => $dashboard,
                'encounter_ids' => [],
                'sample_data' => []
            ];
        }

        // Execute the cohort query against Oracle with patient names
        $cohortData = executeCohortQueryWithNames($groupSql);

        if ($cohortData['success']) {
            return [
                'success' => true,
                'dashboard' => [
                    'id' => intval($dashboard['id']),
                    'title' => $dashboard['title'],
                    'group_sql' => $groupSql
                ],
                'encounter_ids' => $cohortData['encounter_ids'],
                'sample_data' => $cohortData['sample_data'],
                'count' => count($cohortData['encounter_ids']),
                'query_time_ms' => $cohortData['query_time_ms'] ?? 0
            ];
        } else {
            return [
                'success' => false,
                'message' => $cohortData['message'],
                'dashboard' => $dashboard,
                'encounter_ids' => [],
                'sample_data' => [],
                'debug_info' => $cohortData['debug_info'] ?? []
            ];
        }

    } catch (Exception $e) {
        error_log("Failed to get dashboard cohort: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Failed to retrieve dashboard cohort: ' . $e->getMessage(),
            'dashboard' => null,
            'encounter_ids' => [],
            'sample_data' => []
        ];
    }
}

/**
 * Execute cohort query against Oracle database with patient names included
 */
function executeCohortQueryWithNames($groupSql)
{
    try {
        $startTime = microtime(true);

        // Log the original SQL for debugging
        error_log("Original group_sql: " . $groupSql);

        // Replace ward placeholder with a sample ward for testing
        $testWardCode = '20417393'; // BA-Beech ward code - adjust as needed
        $cohortSql = str_replace('[ward_cd]', $testWardCode, $groupSql);
        $cohortSql = str_replace('{{ward_cd}}', $testWardCode, $cohortSql);

        // Enhance the SQL to include patient names
        $enhancedSql = addPatientNamesToQuery($cohortSql);

        // Log the processed SQL
        error_log("Enhanced cohort SQL with patient names: " . $enhancedSql);

        // Add Oracle-compatible row limiting if none exists
        if (stripos($enhancedSql, 'LIMIT') === false && stripos($enhancedSql, 'ROWNUM') === false && stripos($enhancedSql, 'FETCH FIRST') === false) {
            $enhancedSql = "SELECT * FROM ($enhancedSql) WHERE ROWNUM <= 100";
        }

        // Execute the query using Oracle utilities
        $cohortRows = getMultipleRows($enhancedSql, []);

        $queryTime = round((microtime(true) - $startTime) * 1000, 2);

        // Log query results for debugging
        error_log("Cohort query with names executed in {$queryTime}ms, returned " . count($cohortRows) . " rows");

        if (empty($cohortRows)) {
            return [
                'success' => false,
                'message' => 'No patients found in cohort query. Check ward code and dashboard SQL.',
                'encounter_ids' => [],
                'sample_data' => [],
                'query_time_ms' => $queryTime,
                'debug_info' => [
                    'query_executed' => $enhancedSql,
                    'ward_code_used' => $testWardCode,
                    'rows_returned' => 0,
                    'original_sql' => $groupSql
                ]
            ];
        }

        // Extract encounter IDs and build sample data with patient names
        $encounterIds = [];
        $sampleData = [];

        foreach ($cohortRows as $row) {
            // Handle both uppercase and lowercase column names from Oracle
            $encntrId = $row['ENCNTR_ID'] ?? $row['encntr_id'] ?? null;
            if ($encntrId) {
                $encounterIds[] = intval($encntrId);

                // Get patient name from the enhanced query result
                $patientName = $row['NAME_FULL_FORMATTED'] ?? $row['name_full_formatted'] ??
                    $row['PATIENT_NAME'] ?? $row['patient_name'] ??
                    'Patient ' . $encntrId;

                // Collect sample data for preview (first 50 rows for timeline analyzer)
                if (count($sampleData) < 50) {
                    $sampleData[] = [
                        'encntr_id' => intval($encntrId),
                        'patient_name' => $patientName,
                        'bed_label' => $row['BED_LABEL'] ?? $row['bed_label'] ?? 'N/A',
                        'age' => $row['AGE'] ?? $row['age'] ?? null,
                        'ward_name' => $row['WARD_NAME'] ?? $row['ward_name'] ?? 'Unknown Ward'
                    ];
                }
            }
        }

        if (empty($encounterIds)) {
            return [
                'success' => false,
                'message' => 'No valid encounter IDs found in cohort results. Check SQL column names.',
                'encounter_ids' => [],
                'sample_data' => [],
                'query_time_ms' => $queryTime,
                'debug_info' => [
                    'query_executed' => $enhancedSql,
                    'rows_returned' => count($cohortRows),
                    'sample_row_columns' => !empty($cohortRows) ? array_keys($cohortRows[0]) : [],
                    'ward_code_used' => $testWardCode
                ]
            ];
        }

        // Log successful execution
        error_log("Successfully extracted " . count($encounterIds) . " encounter IDs with patient names from cohort");

        return [
            'success' => true,
            'encounter_ids' => $encounterIds,
            'sample_data' => $sampleData,
            'query_time_ms' => $queryTime,
            'debug_info' => [
                'query_executed' => $enhancedSql,
                'ward_code_used' => $testWardCode,
                'total_patients' => count($encounterIds),
                'sample_size' => count($sampleData),
                'original_sql' => $groupSql
            ]
        ];

    } catch (Exception $e) {
        error_log("Cohort query execution failed: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Cohort query failed: ' . $e->getMessage(),
            'encounter_ids' => [],
            'sample_data' => [],
            'query_time_ms' => 0,
            'debug_info' => [
                'error' => $e->getMessage(),
                'query_attempted' => $groupSql ?? 'N/A',
                'error_file' => $e->getFile(),
                'error_line' => $e->getLine()
            ]
        ];
    }
}

/**
 * Add patient names to an existing cohort query
 * Uses the SQL pattern: SELECT p.name_full_formatted FROM person p JOIN encounter e ON p.person_id=e.person_id
 */
function addPatientNamesToQuery($sql)
{
    // Check if the query already includes patient names
    if (stripos($sql, 'name_full_formatted') !== false) {
        error_log("Query already includes name_full_formatted");
        return $sql;
    }

    // Method 1: Check if there's already a person table join
    if (stripos($sql, 'JOIN person') !== false || stripos($sql, 'LEFT JOIN person') !== false) {
        error_log("Query already has person join, adding name_full_formatted to SELECT");
        // Just add the name_full_formatted column to the SELECT clause
        if (preg_match('/SELECT\s+(.+?)\s+FROM/i', $sql, $matches)) {
            $existingColumns = trim($matches[1]);
            $newColumns = $existingColumns . ', p.name_full_formatted';
            $sql = str_replace($existingColumns, $newColumns, $sql);
        }
        return $sql;
    }

    // Method 2: Look for encounter table and add person join
    if (preg_match('/FROM\s+encounter\s+e(?!\s*[,\s]*(?:LEFT\s+)?JOIN\s+person)/i', $sql)) {
        error_log("Adding person join to encounter table");

        // Add person join and name column
        $sql = preg_replace(
            '/FROM\s+encounter\s+e/i',
            'FROM encounter e LEFT JOIN person p ON e.person_id = p.person_id',
            $sql
        );

        // Add name_full_formatted to SELECT clause
        if (preg_match('/SELECT\s+(.+?)\s+FROM/i', $sql, $matches)) {
            $existingColumns = trim($matches[1]);
            $newColumns = $existingColumns . ', p.name_full_formatted';
            $sql = str_replace($existingColumns, $newColumns, $sql);
        }
        return $sql;
    }

    // Method 3: If the query structure is different, wrap it and add names via subquery
    error_log("Wrapping query to add patient names via subquery");

    $wrappedSql = "
        SELECT 
            cohort.*,
            p.name_full_formatted
        FROM (
            $sql
        ) cohort
        LEFT JOIN person p ON cohort.person_id = p.person_id
    ";

    return $wrappedSql;
}
?>