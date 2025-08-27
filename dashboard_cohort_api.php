<?php
/**
 * Dashboard Cohort API for Millennium Explorer
 * Provides cohort data from dashboards for code value search filtering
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

// Load required files
try {
    if (file_exists('sqlite_utils.php')) {
        require_once 'sqlite_utils.php';
    }
    require_once 'oracle_utils.php';
    require_once 'dashboard_shared_utils.php';
} catch (Exception $e) {
    echo json_encode(['error' => 'Failed to load required files: ' . $e->getMessage()]);
    exit;
}

// Get input data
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

$action = $input['action'] ?? '';

try {
    switch ($action) {
        case 'get_dashboards':
            handleGetDashboards();
            break;
            
        case 'get_cohort':
            handleGetCohort($input);
            break;
        
        default:
            echo json_encode(['error' => 'Unknown action: ' . $action]);
            break;
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
}

function handleGetDashboards() {
    try {
        // Get dashboards from SQLite database
        $dashboards = getDashboardsFromSQLite();
        
        echo json_encode([
            'success' => !empty($dashboards),
            'dashboards' => $dashboards,
            'count' => count($dashboards)
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to load dashboards: ' . $e->getMessage()
        ]);
    }
}

function handleGetCohort($input) {
    $dashboardId = $input['dashboard_id'] ?? '';
    $wardCode = $input['ward_code'] ?? null; // Make ward optional
    $cohortSize = intval($input['cohort_size'] ?? 10);
    
    // Validate inputs - ward is now optional
    if (empty($dashboardId)) {
        echo json_encode([
            'success' => false,
            'error' => 'Dashboard ID is required'
        ]);
        return;
    }
    
    if ($cohortSize < 1 || $cohortSize > 50) {
        $cohortSize = 10;
    }
    
    // Get dashboard information
    $dashboardInfo = getDashboardInfo($dashboardId);
    if (!$dashboardInfo) {
        echo json_encode([
            'success' => false,
            'error' => 'Dashboard not found'
        ]);
        return;
    }
    
    $dashboardName = $dashboardInfo['title'] ?? 'Unknown Dashboard';
    $groupSql = $dashboardInfo['group_sql'] ?? '';
    
    if (empty($groupSql)) {
        echo json_encode([
            'success' => false,
            'error' => 'Dashboard has no cohort SQL defined'
        ]);
        return;
    }
    
    // Get ward name (optional)
    $wardName = $wardCode ? getWardNameByCode($wardCode) : 'All Wards';
    
    // Get cohort data
    $cohort = getCohortFromDashboard($groupSql, $wardCode, $cohortSize);
    
    if (empty($cohort)) {
        echo json_encode([
            'success' => false,
            'error' => 'No patients found in cohort'
        ]);
        return;
    }
    
    // Format response
    echo json_encode([
        'success' => true,
        'cohort' => $cohort,
        'cohort_size' => count($cohort),
        'dashboard_name' => $dashboardName,
        'ward_name' => $wardName,
        'ward_code' => $wardCode,
        'debug' => [
            'dashboard_id' => $dashboardId,
            'original_sql' => $groupSql,
            'requested_size' => $cohortSize,
            'ward_required' => !empty($wardCode)
        ]
    ]);
}

function getDashboardsFromSQLite() {
    try {
        // Connect to the SQLite database
        $dbPath = realpath(__DIR__ . '/../sqlite/dashboard.db');
        if (!$dbPath || !file_exists($dbPath)) {
            error_log("SQLite database not found at: " . __DIR__ . '/../sqlite/dashboard.db');
            return [];
        }
        
        $pdo = new PDO("sqlite:$dbPath", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
        
        // Get dashboards from the dashboards table only
        $sql = "SELECT id, title, group_sql FROM dashboards WHERE active = 1 ORDER BY title";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $results = $stmt->fetchAll();
        
        return $results;
        
    } catch (Exception $e) {
        error_log("Error getting dashboards from SQLite: " . $e->getMessage());
        return [];
    }
}

function getDashboardInfo($dashboardId) {
    try {
        // Get dashboard from SQLite database only
        $dbPath = realpath(__DIR__ . '/../sqlite/dashboard.db');
        if (!$dbPath || !file_exists($dbPath)) {
            error_log("SQLite database not found");
            return null;
        }
        
        $pdo = new PDO("sqlite:$dbPath", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
        
        $sql = "SELECT id, title, group_sql FROM dashboards WHERE id = ? AND active = 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$dashboardId]);
        $result = $stmt->fetch();
        
        if ($result) {
            return [
                'id' => $result['id'],
                'title' => $result['title'],
                'group_sql' => $result['group_sql']
            ];
        }
        
        return null;
        
    } catch (Exception $e) {
        error_log("Error getting dashboard info: " . $e->getMessage());
        return null;
    }
}

function getWardNameByCode($wardCode) {
    // Predefined ward mapping
    $wardMap = [
        '20417393' => 'BA-Beech',
        '20417637' => 'BA-Cedar', 
        '20418325' => 'BA-Damson Ward',
        '20419145' => 'BA-Larch',
        '20421737' => 'BA-ED'
    ];
    
    if (isset($wardMap[$wardCode])) {
        return $wardMap[$wardCode];
    }
    
    // Try to get from database
    try {
        $sql = "SELECT display FROM code_value WHERE code_value = :ward_code";
        $params = [':ward_code' => $wardCode];
        $wardName = getScalarValue($sql, $params);
        
        if ($wardName) {
            return $wardName;
        }
    } catch (Exception $e) {
        error_log("Error getting ward name: " . $e->getMessage());
    }
    
    return "Ward " . $wardCode;
}

function getCohortFromDashboard($groupSql, $wardCode, $limit) {
    try {
        // Replace placeholders in the SQL
        $sql = $groupSql;
        
        // Only replace ward placeholders if ward code is provided
        if ($wardCode) {
            $sql = str_replace('[ward_cd]', $wardCode, $sql);
            $sql = str_replace('{{ward_cd}}', $wardCode, $sql);
        } else {
            // If no ward specified, remove ward filters or use a default
            // This depends on your dashboard SQL structure
            $sql = str_replace('[ward_cd]', '20417393', $sql); // Default ward for testing
            $sql = str_replace('{{ward_cd}}', '20417393', $sql);
        }
        
        // Add Oracle-compatible row limiting
        if (stripos($sql, 'FETCH FIRST') === false && stripos($sql, 'ROWNUM') === false) {
            // Remove any existing LIMIT clauses
            $sql = preg_replace('/\s+LIMIT\s+\d+\s*$/i', '', $sql);
            
            // Wrap the query and use ROWNUM for Oracle
            $sql = "SELECT * FROM ($sql) WHERE ROWNUM <= $limit";
        }
        
        error_log("Executing cohort SQL: " . $sql);
        
        // Execute the query
        $rows = getMultipleRows($sql, []);
        
        if (!is_array($rows)) {
            error_log("Cohort query failed or returned invalid result");
            return [];
        }
        
        error_log("Cohort query returned " . count($rows) . " rows");
        
        // Ensure we have encounter IDs
        $cohort = [];
        foreach ($rows as $row) {
            $encntrId = $row['ENCNTR_ID'] ?? $row['encntr_id'] ?? null;
            
            if ($encntrId) {
                $cohort[] = [
                    'ENCNTR_ID' => $encntrId,
                    'NAME_FULL_FORMATTED' => $row['NAME_FULL_FORMATTED'] ?? $row['name_full_formatted'] ?? 'Unknown Patient',
                    'AGE' => $row['AGE'] ?? $row['age'] ?? 'N/A',
                    'BED_LABEL' => $row['BED_LABEL'] ?? $row['bed_label'] ?? 'N/A'
                ];
            }
        }
        
        return $cohort;
        
    } catch (Exception $e) {
        error_log("Error getting cohort from dashboard: " . $e->getMessage());
        return [];
    }
}

?>