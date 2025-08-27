<!-- Dashboard and Cohort Information -->
<div class="cohort-info">
    <h3>📊 Dashboard Cohort Information</h3>
    <?php
    $dashboard_info = null; // Initialize immediately to prevent undefined variable warnings
    if ($dashboard_info && !empty($dashboard_info['group_sql'])) {
        echo "<p><strong>Dashboard:</strong> {$dashboard_info['title']}</p>";

        if (!empty($cohort_data)) {
            echo "<div class='cohort-summary'>";
            echo "<p><strong>Cohort Size:</strong> " . count($cohort_data) . " rows (requested: $cohort_size)</p>";

            // Show available parameters from the cohort
            if (!empty($cohort_data[0])) {
                $available_params = array_keys($cohort_data[0]);
                echo "<p><strong>Available Parameters:</strong> " . implode(', ', $available_params) . "</p>";
            }
            echo "</div>";

            // Show the cohort SQL
            echo "<details><summary>📋 View Cohort SQL</summary>";
            echo "<div class='sql-display'>" . htmlspecialchars($dashboard_info['group_sql']) . "</div>";
            echo "</details>";

            // Show first few rows of cohort
            echo "<details><summary>👁️ View Sample Cohort Data</summary>";
            echo "<div style='overflow-x: auto; margin: 10px 0;'>";
            echo "<table style='font-size: 12px;'>";

            // Table headers
            if (!empty($cohort_data[0])) {
                echo "<tr style='background-color: #f8f9fa;'>";
                foreach (array_keys($cohort_data[0]) as $header) {
                    echo "<th>" . htmlspecialchars($header) . "</th>";
                }
                echo "</tr>";
            }

            // Table rows (limit to first 3 for display)
            foreach (array_slice($cohort_data, 0, 3) as $row) {
                echo "<tr>";
                foreach ($row as $value) {
                    $display_value = $value !== null ? htmlspecialchars(substr($value, 0, 30)) : 'NULL';
                    if (strlen($value) > 30)
                        $display_value .= '...';
                    echo "<td>$display_value</td>";
                }
                echo "</tr>";
            }

            if (count($cohort_data) > 3) {
                echo "<tr><td colspan='" . count($cohort_data[0]) . "' style='text-align: center; padding: 8px; font-style: italic;'>... and " . (count($cohort_data) - 3) . " more rows</td></tr>";
            }

            echo "</table>";
            echo "</div></details>";

        } else {
            echo "<div class='warning'>⚠️ No cohort data found. Check the diagnostic tool for detailed error analysis.</div>";
        }
    } else {
        if ($dashboard_info == null) {
        } else {
            echo "<div class='error'>❌ Dashboard found but missing group_sql.</div>";
        }
    }
    ?>
</div>
<?php
$dashboard_info = null; // Initialize immediately to prevent undefined variable warnings
$cohort_data = null;
$dashboard_id = null;
$test_segment = null;
$cohort_size = 5;
$GLOBALS['dashboard_info'] = null;

/**
 * Fixed SQL Segments Tester - Oracle Compatible
 * Tests SQL segments against dashboard cohort with proper Oracle syntax
 */

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/sql_segments_test.log');
error_reporting(E_ALL);

// Include required files
include_once 'sqlite_utils.php';
include_once 'oracle_utils.php';
include_once 'general_utils.php';
include_once 'dashboard_shared_utils.php';

// Get parameters after includes
$dashboard_id = $_GET['dashboard_id'] ?? $_POST['dashboard_id'] ?? null;
$test_segment = $_POST['test_segment'] ?? null;
$cohort_size = $_POST['cohort_size'] ?? 5; // Default to 5 rows



// Get dashboard info if dashboard is selected
if ($dashboard_id) {
    try {
        $dashboard_info = getDashboardInfo($dashboard_id);
        $GLOBALS['dashboard_info'] = $dashboard_info; // Make available globally

        if ($dashboard_info && !empty($dashboard_info['group_sql'])) {
            // Get cohort data with proper Oracle syntax
            $cohort_data = getDashboardCohortFixed($dashboard_info['group_sql'], $cohort_size);
        }
    } catch (Exception $e) {
        error_log("Error initializing dashboard data: " . $e->getMessage());
        $dashboard_info = null;
        $cohort_data = null;
        $GLOBALS['dashboard_info'] = null;
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fixed SQL Segments Tester</title>
    <style>
        .hub-button {
            position: fixed;
            top: 20px;
            right: 20px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 25px;
            cursor: pointer;
            font-weight: 600;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
            transition: all 0.3s ease;
            z-index: 1000;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .hub-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }

        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background-color: #f5f5f5;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }

        select,
        input {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        button {
            background-color: #007bff;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }

        button:hover {
            background-color: #0056b3;
        }

        .results {
            margin-top: 20px;
        }

        .cohort-info {
            background-color: #e3f2fd;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
        }

        .segment-result {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 15px;
            margin-bottom: 15px;
        }

        .segment-result h4 {
            margin-top: 0;
            color: #495057;
        }

        .cohort-row {
            background-color: #fff;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 10px;
            margin: 10px 0;
        }

        .cohort-row h5 {
            margin: 0 0 10px 0;
            color: #007bff;
        }

        .sql-display {
            background-color: #2d3748;
            color: #e2e8f0;
            padding: 15px;
            border-radius: 4px;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            overflow-x: auto;
            white-space: pre-wrap;
            margin: 10px 0;
        }

        .error {
            background-color: #f8d7da;
            color: #721c24;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #f5c6cb;
        }

        .success {
            background-color: #d4edda;
            color: #155724;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #c3e6cb;
        }

        .success-with-data {
            background-color: #d1ecf1;
            color: #0c5460;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #bee5eb;
        }

        .warning {
            background-color: #fff3cd;
            color: #856404;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #ffeaa7;
        }

        .flex-container {
            display: flex;
            gap: 20px;
        }

        .flex-item {
            flex: 1;
        }

        .segment-value {
            font-size: 16px;
            font-weight: bold;
            color: #2e7d32;
            margin: 8px 0;
        }

        .segment-value.null-value {
            color: #856404;
            font-style: italic;
        }

        .segment-datetime {
            color: #666;
            font-size: 14px;
        }

        .status-update {
            background-color: #e8f4f8;
            color: #0c5460;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 12px;
            margin: 5px 0;
        }

        .parameters-info {
            background-color: #f1f3f4;
            padding: 10px;
            border-radius: 4px;
            margin: 10px 0;
            font-size: 14px;
        }

        .required-params {
            color: #d73502;
            font-weight: bold;
        }

        .test-results-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }

        .cohort-summary {
            background-color: #e8f5e8;
            padding: 10px;
            border-radius: 4px;
            margin: 10px 0;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            margin: 10px 0;
        }

        th,
        td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }

        th {
            background-color: #f8f9fa;
        }
    </style>
</head>

<body>
    <div class="container">
        <a href="launchpad.html" class="hub-button">
            🏠 Back to Hub
        </a>
        <h1>🧪 Fixed SQL Segments Tester</h1>
        <p>Test SQL segments against dashboard cohort with proper Oracle syntax support.</p>

        <!-- Status Legend -->
        <div
            style="background-color: #f8f9fa; padding: 10px; border-radius: 4px; margin-bottom: 15px; border-left: 4px solid #007bff;">
            <strong>Status Legend:</strong>
            <span style="margin-left: 15px;">🔵 Status 2 = Query successful with data</span>
            <span style="margin-left: 15px;">🟡 Status 1 = Query successful but NULL result</span>
            <span style="margin-left: 15px;">❌ Status -1 = Query failed</span>
            <span style="margin-left: 15px;">⚪ No status = Untested</span>
        </div>

        <!-- Dashboard Selection Form -->
        <form method="POST" action="">
            <div class="flex-container">
                <div class="flex-item">
                    <div class="form-group">
                        <label for="dashboard_id">Select Dashboard:</label>
                        <select name="dashboard_id" id="dashboard_id" onchange="this.form.submit()">
                            <option value="">-- Choose Dashboard --</option>
                            <?php
                            $dashboards = getAllDashboardTypesSQLite();
                            foreach ($dashboards as $dashboard) {
                                $selected = ($dashboard['id'] == $dashboard_id) ? 'selected' : '';
                                echo "<option value='{$dashboard['id']}' $selected>{$dashboard['title']}</option>";
                            }
                            ?>
                        </select>
                    </div>
                </div>
                <div class="flex-item">
                    <div class="form-group">
                        <label for="cohort_size">Cohort Size:</label>
                        <input type="number" name="cohort_size" id="cohort_size" value="<?php echo $cohort_size; ?>"
                            min="1" max="20">
                    </div>
                </div>
            </div>
        </form>

        <?php if ($dashboard_id): ?>

            <!-- Dashboard and Cohort Information -->
            <div class="cohort-info">
                <h3>📊 Dashboard Cohort Information</h3>
                <?php
                $dashboard_info = getDashboardInfo($dashboard_id);
                if ($dashboard_info && !empty($dashboard_info['group_sql'])) {
                    echo "<p><strong>Dashboard:</strong> {$dashboard_info['title']}</p>";

                    // Get cohort data with proper Oracle syntax
                    $cohort_data = getDashboardCohortFixed($dashboard_info['group_sql'], $cohort_size);

                    if (!empty($cohort_data)) {
                        echo "<div class='cohort-summary'>";
                        echo "<p><strong>Cohort Size:</strong> " . count($cohort_data) . " rows (requested: $cohort_size)</p>";

                        // Show available parameters from the cohort
                        if (!empty($cohort_data[0])) {
                            $available_params = array_keys($cohort_data[0]);
                            echo "<p><strong>Available Parameters:</strong> " . implode(', ', $available_params) . "</p>";
                        }
                        echo "</div>";

                        // Show the cohort SQL
                        echo "<details><summary>📋 View Cohort SQL</summary>";
                        echo "<div class='sql-display'>" . htmlspecialchars($dashboard_info['group_sql']) . "</div>";
                        echo "</details>";

                        // Show first few rows of cohort
                        echo "<details><summary>👁️ View Sample Cohort Data</summary>";
                        echo "<div style='overflow-x: auto; margin: 10px 0;'>";
                        echo "<table style='font-size: 12px;'>";

                        // Table headers
                        if (!empty($cohort_data[0])) {
                            echo "<tr style='background-color: #f8f9fa;'>";
                            foreach (array_keys($cohort_data[0]) as $header) {
                                echo "<th>" . htmlspecialchars($header) . "</th>";
                            }
                            echo "</tr>";
                        }

                        // Table rows (limit to first 3 for display)
                        foreach (array_slice($cohort_data, 0, 3) as $row) {
                            echo "<tr>";
                            foreach ($row as $value) {
                                $display_value = $value !== null ? htmlspecialchars(substr($value, 0, 30)) : 'NULL';
                                if (strlen($value) > 30)
                                    $display_value .= '...';
                                echo "<td>$display_value</td>";
                            }
                            echo "</tr>";
                        }

                        if (count($cohort_data) > 3) {
                            echo "<tr><td colspan='" . count($cohort_data[0]) . "' style='text-align: center; padding: 8px; font-style: italic;'>... and " . (count($cohort_data) - 3) . " more rows</td></tr>";
                        }

                        echo "</table>";
                        echo "</div></details>";

                    } else {
                        echo "<div class='warning'>⚠️ No cohort data found. Check the diagnostic tool for detailed error analysis.</div>";
                    }
                } else {
                    echo "<div class='error'>❌ Dashboard not found or missing group_sql.</div>";
                }
                ?>
            </div>

            <?php if (!empty($cohort_data)): ?>

                <!-- Segment Testing Options -->
                <div class="flex-container">
                    <div class="flex-item">
                        <form method="POST" action="">
                            <input type="hidden" name="dashboard_id" value="<?php echo $dashboard_id; ?>">
                            <input type="hidden" name="cohort_size" value="<?php echo $cohort_size; ?>">
                            <div class="form-group">
                                <label for="test_segment">Test Single Segment:</label>
                                <select name="test_segment" id="test_segment">
                                    <option value="">-- Choose Segment --</option>
                                    <?php
                                    $segments = getAllSQLSegmentsWithStatus();
                                    foreach ($segments as $segment) {
                                        $selected = ($segment['id'] == $test_segment) ? 'selected' : '';
                                        $status_icon = '';
                                        if ($segment['status'] == 2) {
                                            $status_icon = ' 🔵';
                                        } elseif ($segment['status'] == 1) {
                                            $status_icon = ' 🟡';
                                        } elseif ($segment['status'] == -1) {
                                            $status_icon = ' ❌';
                                        } else {
                                            $status_icon = ' ⚪';
                                        }
                                        echo "<option value='{$segment['id']}' $selected>{$segment['title']}$status_icon</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <button type="submit">🔍 Test Selected Segment</button>
                        </form>
                    </div>
                    <div class="flex-item">
                        <form method="POST" action="">
                            <input type="hidden" name="dashboard_id" value="<?php echo $dashboard_id; ?>">
                            <input type="hidden" name="cohort_size" value="<?php echo $cohort_size; ?>">
                            <input type="hidden" name="test_segment" value="ALL">
                            <div class="form-group">
                                <label>&nbsp;</label>
                                <button type="submit" class="test-all-btn" style="background-color: #28a745;">🧪 Test All
                                    Segments</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Results Display -->
                <div class="results">
                    <?php
                    if ($test_segment === 'ALL') {
                        echo "<h3>🧪 Testing All SQL Segments Against Cohort</h3>";
                        testAllSegmentsAgainstCohort($cohort_data);
                    } elseif ($test_segment) {
                        echo "<h3>🔍 Testing Single Segment Against Cohort</h3>";
                        testSingleSegmentAgainstCohort($cohort_data, $test_segment);
                    }
                    ?>
                </div>

            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>

</html>

<?php

/**
 * Get all available dashboards
 */
function getAllDashboardTypesSQLite()
{
    $sql = "SELECT id, title FROM dashboards WHERE active = 1 ORDER BY title";
    return getMultipleRowsSQLite($sql, []);
}

/**
 * Get dashboard information
 */
function getDashboardInfo($dashboard_id)
{
    $sql = "SELECT * FROM dashboards WHERE id = ? LIMIT 1";
    $params = [$dashboard_id];
    $result = getMultipleRowsSQLite($sql, $params);
    return $result ? $result[0] : null;
}

/**
 * Get dashboard cohort with proper Oracle syntax
 */
function getDashboardCohortFixed($group_sql, $limit = 5)
{
    try {
        // Replace placeholder with a sample ward code for testing
        $sql = str_replace('[ward_cd]', '20417393', $group_sql);
        $sql = str_replace('{{ward_cd}}', '20417393', $sql);

        // Remove any existing MySQL/PostgreSQL LIMIT clauses
        $sql = preg_replace('/\s+LIMIT\s+\d+\s*$/i', '', $sql);

        // Add Oracle-compatible row limiting
        if (stripos($sql, 'FETCH FIRST') === false && stripos($sql, 'ROWNUM') === false) {
            // Wrap the query and use ROWNUM
            $sql = "SELECT * FROM ($sql) WHERE ROWNUM <= $limit";
        }

        error_log("Getting cohort with Oracle-compatible SQL: " . $sql);
        $conn = connectToOracle('dashboard');
        $cohort = getOracleRowsWithErrors($sql, [], '_cohort', $conn)['rows'];

        //$cohort = getMultipleRows($sql, []);
        error_log("Cohort query returned " . count($cohort) . " rows");

        return $cohort;
    } catch (Exception $e) {
        error_log("Error getting cohort: " . $e->getMessage());
        return [];
    }
}

/**
 * Get all SQL segments with status
 */
function getAllSQLSegmentsWithStatus()
{
    $sql = "SELECT id, title, status, required_parameters FROM sql_segments ORDER BY title";
    return getMultipleRowsSQLite($sql, []);
}

/**
 * Get segment by ID with required parameters
 */
function getSegmentById($segment_id)
{
    $sql = "SELECT * FROM sql_segments WHERE id = ? LIMIT 1";
    $params = [$segment_id];
    $result = getMultipleRowsSQLite($sql, $params);
    return $result ? $result[0] : null;
}

/**
 * Parse required parameters from segment
 */
function parseRequiredParameters($required_params_string)
{
    if (empty($required_params_string)) {
        return ['encntr_id', 'person_id']; // Default
    }

    return array_map('trim', explode(',', $required_params_string));
}

/**
 * Check if cohort row has all required parameters
 */
function cohortHasRequiredParameters($cohort_row, $required_params)
{
    $available_params = array_keys($cohort_row);
    $missing_params = [];

    foreach ($required_params as $param) {
        if (!in_array(strtoupper($param), array_map('strtoupper', $available_params))) {
            $missing_params[] = $param;
        }
    }

    return [
        'has_all' => empty($missing_params),
        'missing' => $missing_params,
        'available' => $available_params
    ];
}

/**
 * Execute segment for cohort row with all required parameters
 */
function executeSegmentForCohortRow($cohort_row, $segment)
{
    $result = [
        'success' => false,
        'value' => null,
        'datetime' => null,
        'error' => null,
        'sql' => null,
        'debug_info' => [],
        'has_data' => false,
        'execution_msec' => null,
        'parameter_status' => null,
        'result_type' => null
    ];

    try {
        // Parse required parameters
        $required_params = parseRequiredParameters($segment['required_parameters'] ?? 'encntr_id,person_id');
        $result['debug_info']['required_params'] = $required_params;

        // Check if cohort row has all required parameters
        $param_check = cohortHasRequiredParameters($cohort_row, $required_params);
        $result['parameter_status'] = $param_check;

        if (!$param_check['has_all']) {
            $result['error'] = 'Missing required parameters: ' . implode(', ', $param_check['missing']);
            return $result;
        }

        // Get the segment expressions
        $value_expr = $segment['segment_value_expr'] ?? null;
        $dt_expr = $segment['segment_dt_expr'] ?? null;

        if (!$value_expr) {
            $result['error'] = 'No segment_value_expr defined';
            return $result;
        }

        // Process placeholders in the expressions
        $value_expr = populate_placeholder($value_expr, 'lu_cerner_codes', 'parameter', 'codes', '{', '}');
        if ($dt_expr && strtolower($dt_expr) !== 'null') {
            $dt_expr = populate_placeholder($dt_expr, 'lu_cerner_codes', 'parameter', 'codes', '{', '}');
        }

        // Store original expressions for debug
        $result['debug_info']['original_value_expr'] = $segment['segment_value_expr'] ?? 'NULL';
        $result['debug_info']['original_dt_expr'] = $segment['segment_dt_expr'] ?? 'NULL';
        $result['debug_info']['processed_value_expr'] = $value_expr;
        $result['debug_info']['processed_dt_expr'] = $dt_expr;

        // Ensure expressions are wrapped
        $value_expr = ensureWrappedExpression($value_expr);
        $dt_expr = (!$dt_expr || strtolower($dt_expr) === 'null') ? 'NULL' : ensureWrappedExpression($dt_expr);

        // Build parameter bindings from cohort row
        $param_bindings = [];
        foreach ($required_params as $param) {
            // Look for the parameter in the cohort row (case-insensitive)
            $found_value = null;
            foreach ($cohort_row as $key => $value) {
                if (strtoupper($key) === strtoupper($param)) {
                    $found_value = $value;
                    break;
                }
            }
            $param_bindings[':' . strtolower($param)] = $found_value;
        }

        $result['debug_info']['param_bindings'] = $param_bindings;

        // Get the dashboard's group_sql to use as the cohort
        $dashboard_info = $GLOBALS['dashboard_info'] ?? null;
        $group_sql = $dashboard_info['group_sql'] ?? '';

        if (empty($group_sql)) {
            $result['error'] = 'No group_sql available from dashboard';
            return $result;
        }

        // Replace placeholders in group_sql
        $cohort_sql = str_replace('[ward_cd]', '20417393', $group_sql);
        $cohort_sql = str_replace('{{ward_cd}}', '20417393', $cohort_sql);

        // Build the SQL query using CTE structure like your example
        $dt_expr_sql = ($dt_expr === 'NULL') ? 'NULL' : "TO_CHAR($dt_expr, 'YYYY-MM-DD HH24:MI:SS')";

        // Get the actual ENCNTR_ID value from the cohort row (no parameter binding)
        $actual_encntr_id = null;
        foreach ($cohort_row as $key => $value) {
            if (strtoupper($key) === 'ENCNTR_ID') {
                $actual_encntr_id = $value;
                break;
            }
        }

        if ($actual_encntr_id === null) {
            $result['error'] = 'ENCNTR_ID not found in cohort row';
            return $result;
        }

        $sql = <<<SQL
        WITH cohort AS (
            $cohort_sql
        )
        SELECT 
            a.*,
            $value_expr AS segment_value,
            $dt_expr_sql AS segment_dt_tm
        FROM cohort a
        WHERE a.encntr_id = $actual_encntr_id
        SQL;

        $result['sql'] = $sql;
        $result['debug_info']['final_sql'] = $sql;
        $result['debug_info']['cohort_sql'] = $cohort_sql;
        $result['debug_info']['actual_encntr_id'] = $actual_encntr_id;

        // Execute the query with timing (no parameter binding needed now)
        $start_time = microtime(true);
        //        $rows = getMultipleRows($sql, []); // Empty parameters array
        $conn = connectToOracle('dashboard');
        $rows = getOracleRowsWithErrors($sql, [], '_cohort', $conn)['rows'];
        $end_time = microtime(true);
        $execution_time_sec = $end_time - $start_time;
        $result['execution_msec'] = round($execution_time_sec * 1000, 2);

        $result['debug_info']['rows_returned'] = count($rows);



        if (!empty($rows)) {
            $row = $rows[0];
            $result['success'] = true;
            $result['value'] = $row['SEGMENT_VALUE'] ?? null;
            $result['datetime'] = $row['SEGMENT_DT_TM'] ?? null;
            $result['has_data'] = hasDataValue($result['value']);
            $result['debug_info']['raw_row'] = $row;
            $result['result_type'] = analyzeValueType($result['value']);
        } else {
            $result['error'] = 'No data returned from query';
        }




        // Check for Oracle errors
        if (isset($GLOBALS['oracle_query_error']) && $GLOBALS['oracle_query_error']) {
            $result['debug_info']['oracle_error'] = $GLOBALS['oracle_query_error'];
            if (isset($GLOBALS['oracle_query_error_details'])) {
                $result['debug_info']['oracle_error_details'] = $GLOBALS['oracle_query_error_details'];
            }
        }

    } catch (Exception $e) {
        $result['error'] = $e->getMessage();
        $result['debug_info']['exception'] = $e->getMessage();
        error_log("Error executing segment for cohort row: " . $e->getMessage());
    }

    return $result;
}



function analyzeValueType($value)
{
    if ($value === null || $value === '') {
        return 'null';
    }

    // Check for integers
    if (is_numeric($value) && ctype_digit(ltrim($value, '-+'))) {
        return 'integer';
    }

    // Check for floats/decimals
    if (is_numeric($value)) {
        return 'decimal';
    }

    // Check for dates (various formats)
    if (
        preg_match('/^\d{4}-\d{2}-\d{2}(\s\d{2}:\d{2}:\d{2})?$/', $value) ||
        preg_match('/^\d{2}-[A-Z]{3}-\d{4}(\s\d{2}:\d{2}:\d{2})?$/', $value)
    ) {
        return 'datetime';
    }

    // Check for boolean-like values
    if (in_array(strtoupper($value), ['Y', 'N', 'YES', 'NO', 'TRUE', 'FALSE', '1', '0'])) {
        return 'boolean';
    }

    return 'string';
}

/**
 * Determine if a value should be considered as having data
 */
function hasDataValue($value)
{
    return $value !== null && $value !== '' && strtoupper(trim($value)) !== 'NULL';
}

/**
 * Test single segment against entire cohort
 */
function testSingleSegmentAgainstCohort($cohort_data, $segment_id)
{
    $segment = getSegmentById($segment_id);
    if (!$segment) {
        echo "<div class='error'>❌ Segment not found.</div>";
        return;
    }

    echo "<div class='segment-result'>";
    echo "<h4>📊 {$segment['title']}</h4>";

    // Show required parameters info
    $required_params = parseRequiredParameters($segment['required_parameters'] ?? 'encntr_id,person_id');
    echo "<div class='parameters-info'>";
    echo "<strong>Required Parameters:</strong> <span class='required-params'>" . implode(', ', $required_params) . "</span>";
    echo "</div>";

    $total_success_with_data = 0;
    $total_success_null = 0;
    $total_failures = 0;
    $total_param_errors = 0;

    echo "<div class='test-results-grid'>";

    foreach ($cohort_data as $index => $cohort_row) {
        $row_number = $index + 1;
        echo "<div class='cohort-row'>";
        echo "<h5>🔢 Cohort Row $row_number</h5>";

        // Show key identifiers from the cohort row
        $identifiers = [];
        foreach (['ENCNTR_ID', 'PERSON_ID', 'MRN', 'NAME_LAST', 'PATIENT_NAME'] as $key) {
            if (isset($cohort_row[$key]) && $cohort_row[$key] !== null) {
                $identifiers[] = "$key: {$cohort_row[$key]}";
            }
        }
        if (!empty($identifiers)) {
            echo "<p style='font-size: 12px; color: #666; margin: 5px 0;'>" . implode(' | ', array_slice($identifiers, 0, 3)) . "</p>";
        }

        $result = executeSegmentForCohortRow($cohort_row, $segment);

        if (!empty($result['result_type'])) {
            $sql = "UPDATE sql_segments SET result_type = ? WHERE id = ?";
            $params = [$result['result_type'], $segment_id];
            executeLocal($sql, $params);
        } else {
            error_log("Result Type: not set");
        }


        // Check parameter status first
        if (!empty($result['parameter_status']) && is_array($result['parameter_status']) && isset($result['parameter_status']['has_all']) && !$result['parameter_status']['has_all']) {
            $total_param_errors++;
            $missing_params = (isset($result['parameter_status']['missing']) && is_array($result['parameter_status']['missing'])) ? $result['parameter_status']['missing'] : [];
            echo "<div class='error'>❌ Missing Parameters: " . implode(', ', $missing_params) . "</div>";
        } elseif ($result['success']) {
            if ($result['has_data']) {
                $total_success_with_data++;
                echo "<div class='segment-value'>Value: " . htmlspecialchars($result['value']) . "</div>";
                echo "<div class='success-with-data'>🔵 Success with data</div>";
                if ($result['execution_msec'] !== null) {
                    echo "<div style='color: #0c5460; font-size: 12px;'>⏱️ {$result['execution_msec']}ms</div>";
                }
            } else {
                $total_success_null++;
                echo "<div class='segment-value null-value'>Value: NULL or Empty</div>";
                echo "<div class='success'>🟡 Success (NULL)</div>";
            }

            if ($result['datetime']) {
                echo "<div class='segment-datetime'>Date/Time: " . htmlspecialchars($result['datetime']) . "</div>";
            }
        } else {
            $total_failures++;
            echo "<div class='error'>❌ Error: " . htmlspecialchars($result['error']) . "</div>";
        }

        // Show debug info in collapsed section
        if (!empty($result['debug_info'])) {
            echo "<details style='margin-top: 10px;'><summary style='font-size: 12px; cursor: pointer;'>🔍 Debug</summary>";
            echo "<div style='background-color: #f8f9fa; padding: 8px; border-radius: 4px; font-size: 11px;'>";

            // Show the complete SQL that was executed
            if (isset($result['sql'])) {
                echo "<p><strong>Complete SQL Executed:</strong></p>";
                echo "<div class='sql-display' style='font-size: 10px; padding: 8px; margin: 5px 0;'>" . htmlspecialchars($result['sql']) . "</div>";
            }

            if (isset($result['debug_info']['param_bindings'])) {
                echo "<p><strong>Parameter Bindings:</strong></p>";
                foreach ($result['debug_info']['param_bindings'] as $param => $value) {
                    $display_value = $value !== null ? htmlspecialchars($value) : 'NULL';
                    echo "<p style='margin: 2px 0;'>$param = $display_value</p>";
                }
            }

            // Show required parameters analysis
            if (isset($result['debug_info']['required_params'])) {
                echo "<p><strong>Required Parameters:</strong> " . implode(', ', $result['debug_info']['required_params']) . "</p>";
            }

            // Show parameter status
            if (isset($result['parameter_status'])) {
                echo "<p><strong>Parameter Check:</strong></p>";
                echo "<p style='margin: 2px 0;'>Has All Required: " . ($result['parameter_status']['has_all'] ? 'YES' : 'NO') . "</p>";
                if (!empty($result['parameter_status']['missing'])) {
                    echo "<p style='margin: 2px 0; color: red;'>Missing: " . implode(', ', $result['parameter_status']['missing']) . "</p>";
                }
                echo "<p style='margin: 2px 0;'>Available in Cohort: " . implode(', ', $result['parameter_status']['available']) . "</p>";
            }

            // Show execution details
            if (isset($result['debug_info']['rows_returned'])) {
                echo "<p><strong>Rows Returned:</strong> " . $result['debug_info']['rows_returned'] . "</p>";
            }

            if (isset($result['execution_msec'])) {
                echo "<p><strong>Execution Time:</strong> " . $result['execution_msec'] . "ms</p>";
            }

            // Show Oracle errors
            if (isset($result['debug_info']['oracle_error'])) {
                echo "<p style='color: red;'><strong>Oracle Error:</strong> " . htmlspecialchars($result['debug_info']['oracle_error']) . "</p>";
            }

            // Show any exceptions
            if (isset($result['debug_info']['exception'])) {
                echo "<p style='color: red;'><strong>Exception:</strong> " . htmlspecialchars($result['debug_info']['exception']) . "</p>";
            }

            // Show raw row data if available
            if (isset($result['debug_info']['raw_row'])) {
                echo "<p><strong>Raw Row Data:</strong></p>";
                echo "<pre style='font-size: 10px; background: #f1f1f1; padding: 5px; margin: 5px 0; max-height: 100px; overflow-y: auto;'>" . htmlspecialchars(print_r($result['debug_info']['raw_row'], true)) . "</pre>";
            }

            // Show segment expressions used
            if (!empty($segment['segment_value_expr'])) {
                echo "<p><strong>Original Value Expression:</strong> " . htmlspecialchars($segment['segment_value_expr']) . "</p>";
            }
            if (!empty($segment['segment_dt_expr'])) {
                echo "<p><strong>Original DateTime Expression:</strong> " . htmlspecialchars($segment['segment_dt_expr']) . "</p>";
            }

            echo "</div></details>";
        }

        echo "</div>";
    }

    echo "</div>"; // End test-results-grid

    // Show summary statistics
    $total_tested = count($cohort_data);
    $valid_tests = $total_tested - $total_param_errors;

    echo "<div style='background-color: #e3f2fd; padding: 15px; border-radius: 4px; margin-top: 20px;'>";
    echo "<h4>📊 Test Summary</h4>";
    echo "<p><strong>Total Cohort Rows Tested:</strong> $total_tested</p>";
    echo "<p><strong>❌ Parameter Errors:</strong> $total_param_errors</p>";
    echo "<p><strong>Valid Tests:</strong> $valid_tests</p>";
    echo "<p><strong>🔵 Successful with Data:</strong> $total_success_with_data</p>";
    echo "<p><strong>🟡 Successful (NULL):</strong> $total_success_null</p>";
    echo "<p><strong>❌ Failed:</strong> $total_failures</p>";

    if ($valid_tests > 0) {
        $success_rate = round((($total_success_with_data + $total_success_null) / $valid_tests) * 100, 1);
        $data_rate = round(($total_success_with_data / $valid_tests) * 100, 1);
        echo "<p><strong>Success Rate:</strong> $success_rate%</p>";
        echo "<p><strong>Data Return Rate:</strong> $data_rate%</p>";
    }

    // Determine overall status for the segment
    if ($total_param_errors == $total_tested) {
        $overall_status = -1; // All failed due to parameter errors
    } elseif ($total_success_with_data > 0) {
        $overall_status = 2; // Has some data
    } elseif ($total_success_null > 0) {
        $overall_status = 1; // Has some successes but only NULL values
    } else {
        $overall_status = -1; // All failed
    }

    // Update segment status
    $execution_msec = ($overall_status == 2) ? null : null; // Don't store execution time for cohort tests
    $status_updated = updateSegmentStatus($segment_id, $overall_status, $execution_msec);

    if ($status_updated) {
        $status_text = match ($overall_status) {
            2 => 'SUCCESS WITH DATA',
            1 => 'SUCCESS (NULL)',
            -1 => 'FAILED',
            default => 'UNKNOWN'
        };
        echo "<p><strong>📝 Updated Segment Status:</strong> $status_text ($overall_status)</p>";
    } else {
        echo "<p style='color: #856404;'>⚠️ Could not update segment status</p>";
    }

    echo "</div>";

    // Show the SQL that was executed
    if (!empty($cohort_data)) {
        $sample_result = executeSegmentForCohortRow($cohort_data[0], $segment);
        echo "<details><summary>📋 View Sample SQL (Row 1)</summary>";
        echo "<div class='sql-display'>" . htmlspecialchars($sample_result['sql'] ?? 'No SQL generated') . "</div>";
        echo "</details>";
    }

    echo "</div>";
}

/**
 * Test all segments against entire cohort
 */
function testAllSegmentsAgainstCohort($cohort_data)
{
    global $dashboard_info; // Make dashboard info available globally

    $segments = getAllSQLSegmentsWithStatus();

    $overall_success_with_data = 0;
    $overall_success_null = 0;
    $overall_failures = 0;

    echo "<div style='margin-bottom: 20px;'>";
    echo "<p>Testing " . count($segments) . " segments against " . count($cohort_data) . " cohort rows...</p>";
    echo "</div>";

    foreach ($segments as $segment_info) {
        $segment = getSegmentById($segment_info['id']);
        if (!$segment)
            continue;

        echo "<div class='segment-result'>";
        echo "<h4>📊 {$segment['title']}</h4>";

        // Show required parameters info
        $required_params = parseRequiredParameters($segment['required_parameters'] ?? 'encntr_id,person_id');
        echo "<div class='parameters-info'>";
        echo "<strong>Required Parameters:</strong> <span class='required-params'>" . implode(', ', $required_params) . "</span>";
        echo "</div>";

        $segment_success_with_data = 0;
        $segment_success_null = 0;
        $segment_failures = 0;
        $segment_param_errors = 0;

        // Test against each cohort row
        foreach ($cohort_data as $index => $cohort_row) {
            $result = executeSegmentForCohortRow($cohort_row, $segment);

            if (is_array($result['parameter_status']) && !$result['parameter_status']['has_all']) {
                $segment_param_errors++;
            } elseif ($result['success']) {
                if ($result['has_data']) {
                    $segment_success_with_data++;
                } else {
                    $segment_success_null++;
                }
            } else {
                $segment_failures++;
            }
        }

        // Display segment results summary
        $total_tested = count($cohort_data);
        $valid_tests = $total_tested - $segment_param_errors;

        if ($segment_success_with_data > 0) {
            $overall_success_with_data++;
            echo "<div class='success-with-data'>🔵 Success with data on $segment_success_with_data/$valid_tests valid tests</div>";
        } elseif ($segment_success_null > 0) {
            $overall_success_null++;
            echo "<div class='success'>🟡 Success (NULL) on $segment_success_null/$valid_tests valid tests</div>";
        } else {
            $overall_failures++;
            echo "<div class='error'>❌ Failed on all tests</div>";
        }

        if ($segment_param_errors > 0) {
            echo "<div class='warning'>⚠️ Parameter errors on $segment_param_errors/$total_tested tests</div>";
        }

        // Show detailed breakdown
        echo "<div style='font-size: 12px; color: #666; margin: 5px 0;'>";
        echo "Breakdown: $segment_success_with_data data, $segment_success_null null, $segment_failures failed, $segment_param_errors param errors";
        echo "</div>";

        // Determine overall status for this segment
        if ($segment_param_errors == $total_tested) {
            $overall_status = -1; // All failed due to parameter errors
        } elseif ($segment_success_with_data > 0) {
            $overall_status = 2; // Has some data
        } elseif ($segment_success_null > 0) {
            $overall_status = 1; // Has some successes but only NULL values
        } else {
            $overall_status = -1; // All failed
        }

        // Update segment status
        $status_updated = updateSegmentStatus($segment_info['id'], $overall_status, null, $result['result_type']);

        if ($status_updated) {
            $status_text = match ($overall_status) {
                2 => 'DATA',
                1 => 'NULL',
                -1 => 'FAILED',
                default => 'UNKNOWN'
            };
            echo "<div class='status-update'>📝 Status: $status_text</div>";
        }

        echo "</div>";
    }

    // Show overall summary
    echo "<div style='background-color: #e3f2fd; padding: 15px; border-radius: 4px; margin-top: 20px;'>";
    echo "<h4>📊 Overall Test Summary</h4>";
    echo "<p><strong>Total Segments:</strong> " . count($segments) . "</p>";
    echo "<p><strong>Cohort Size:</strong> " . count($cohort_data) . " rows</p>";
    echo "<p><strong>🔵 Segments with Data:</strong> $overall_success_with_data</p>";
    echo "<p><strong>🟡 Segments with NULL Only:</strong> $overall_success_null</p>";
    echo "<p><strong>❌ Failed Segments:</strong> $overall_failures</p>";
    $total_success = $overall_success_with_data + $overall_success_null;
    echo "<p><strong>Overall Success Rate:</strong> " . round(($total_success / max(1, count($segments))) * 100, 1) . "%</p>";
    echo "<p><strong>Data Return Rate:</strong> " . round(($overall_success_with_data / max(1, count($segments))) * 100, 1) . "%</p>";
    echo "</div>";
}

/**
 * Update segment status in database
 */
function updateSegmentStatus($segment_id, $status, $execution_msec = null, $result_type = null)
{
    try {
        error_log("Updating segment $segment_id with status $status");

        // Check current status first
        $current_status_sql = "SELECT status FROM sql_segments WHERE id = ?";
        $current_status = getScalarValueSQLite($current_status_sql, [$segment_id]);

        // Don't downgrade from status 2 to status 1
        if ($current_status == 2 && $status == 1) {
            error_log("Not downgrading segment $segment_id from status 2 to status 1");
            return true;
        }

        // Build SQL based on whether we're updating execution time
        if ($execution_msec !== null && $status == 2) {
            $sql = "UPDATE sql_segments SET status = ?, execution_msec = ? WHERE id = ?";
            $params = [$status, $execution_msec, $segment_id];
        } else {
            $sql = "UPDATE sql_segments SET status = ? WHERE id = ?";
            $params = [$status, $segment_id];
        }

        $result = executeSQLite($sql, $params);

        // Build SQL based on updating result_type
        error_log("Result Type to update: " . ($result_type ?? 'NULL'));
        if ($result_type !== null && $status == 2) {
            $sql = "UPDATE sql_segments SET result_type = ? WHERE id = ?";
            error_log("Updating segment $segment_id with result_type $result_type");
            $params = [$result_type, $segment_id];
            $result = executeSQLite($sql, $params);
        }

        if ($result) {
            error_log("Successfully updated segment $segment_id status to $status");
            return true;
        } else {
            error_log("executeSQLite returned false for segment $segment_id");
            return false;
        }
    } catch (Exception $e) {
        error_log("Exception updating segment status: " . $e->getMessage());
        return false;
    }
}

/**
 * Ensure expression is wrapped in parentheses
 */
/*
function ensureWrappedExpression($sql) {
    $sql = rtrim($sql, ";\n\r\t ");
    $sql = trim($sql);

    if (!str_starts_with($sql, '(')) {
        $sql = "($sql)";
    }

    return $sql;
}
    */

// Note: populate_placeholder() function is already declared in general_utils.php

?>