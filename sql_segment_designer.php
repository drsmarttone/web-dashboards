<?php
/**
 * SQL Segment Designer with Enhanced Parameter Dropdown
 * Create, edit, and manage SQL segments for dashboard columns
 * 
 * Save this as 'sql_segment_designer.php'
 */

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/sql_segment_designer.log');
error_reporting(E_ALL);

// Include required files
include_once 'sqlite_utils.php';
include_once 'oracle_utils.php';
include_once 'general_utils.php';
include_once 'dashboard_shared_utils.php';

// Get parameters
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$segment_id = $_GET['segment_id'] ?? $_POST['segment_id'] ?? null;

// Handle AJAX requests first (before any HTML output)
if (in_array($action, ['test_segment', 'duplicate_segment', 'test_segment_with_dashboard', 'get_placeholders'])) {
    handleAjaxRequest($action);
    exit;
}

// Helper Functions
function getSegmentById($segment_id)
{
    $sql = "SELECT * FROM sql_segments WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$segment_id]);
    return $result ? $result[0] : null;
}

function getStatusClass($status)
{
    switch ($status) {
        case 2:
            return 'status-2';
        case 1:
            return 'status-1';
        case -1:
            return 'status--1';
        default:
            return 'status-null';
    }
}

function getStatusText($status)
{
    switch ($status) {
        case 2:
            return '🔵 With Data';
        case 1:
            return '🟡 Success (NULL)';
        case -1:
            return '❌ Failed';
        default:
            return '⚪ Untested';
    }
}

function getAvailablePlaceholders()
{
    try {
        $sql = "SELECT parameter, codes FROM lu_cerner_codes ORDER BY parameter";
        $result = getMultipleRowsSQLite($sql, []);
        return $result ?: [];
    } catch (Exception $e) {
        error_log("Error getting placeholders: " . $e->getMessage());
        return [];
    }
}

function getSQLExamples()
{
    try {
        $current_segment_id = $_GET['segment_id'] ?? $_POST['segment_id'] ?? 0;

        $test_sql = "SELECT name FROM sqlite_master WHERE type='table' AND name='sql_segments'";
        $table_check = getMultipleRowsSQLite($test_sql, []);

        if (empty($table_check)) {
            return getDefaultTemplates();
        }

        $sql = "SELECT id, title, segment_value_expr as value_expr, segment_dt_expr as dt_expr FROM sql_segments WHERE id != ?  order by when_created desc LIMIT 40";
        $examples = getMultipleRowsSQLite($sql, [$current_segment_id]);

        if (!empty($examples)) {
            $formatted_examples = [];
            foreach ($examples as $example) {
                $formatted_examples[] = [
                    'id' => $example['id'],
                    'title' => $example['title'],
                    'value_expr' => $example['value_expr'] ?: '',
                    'dt_expr' => $example['dt_expr'] ?: ''
                ];
            }
            return $formatted_examples;
        }

        return [];

    } catch (Exception $e) {
        error_log("Error getting SQL examples: " . $e->getMessage());
        return getDefaultTemplates();
    }
}

function getDefaultTemplates()
{
    return [
        [
            'id' => 'template_latest_lab',
            'title' => '📋 Latest Lab Result',
            'value_expr' => '(SELECT MAX(result_value) FROM lab_results WHERE lab_cd IN [your_lab_codes] AND encntr_id = a.encntr_id AND result_value IS NOT NULL)',
            'dt_expr' => '(SELECT MAX(result_dt_tm) FROM lab_results WHERE lab_cd IN [your_lab_codes] AND encntr_id = a.encntr_id AND result_value IS NOT NULL)'
        ],
        [
            'id' => 'template_current_vitals',
            'title' => '💓 Current Vital Signs',
            'value_expr' => '(SELECT result_value FROM vital_signs WHERE vital_type_cd IN [your_vital_codes] AND encntr_id = a.encntr_id ORDER BY result_dt_tm DESC LIMIT 1)',
            'dt_expr' => '(SELECT MAX(result_dt_tm) FROM vital_signs WHERE vital_type_cd IN [your_vital_codes] AND encntr_id = a.encntr_id)'
        ]
    ];
}

// Dashboard Testing Functions (from dsst.php)
function getDashboardInfo($dashboard_id)
{
    $sql = "SELECT * FROM dashboards WHERE id = ? LIMIT 1";
    $params = [$dashboard_id];
    $result = getMultipleRowsSQLite($sql, $params);
    return $result ? $result[0] : null;
}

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
        //$cohort = getMultipleRows($sql, []);

        $conn = connectToOracle('dashboard');
        $cohort = getOracleRowsWithErrors($sql, [], '_cohort', $conn)['rows'];

        error_log("Cohort query returned " . count($cohort) . " rows");

        return $cohort;
    } catch (Exception $e) {
        error_log("Error getting cohort: " . $e->getMessage());
        return [];
    }
}

function parseRequiredParameters($required_params_string)
{
    if (empty($required_params_string)) {
        return ['encntr_id', 'person_id']; // Default
    }

    return array_map('trim', explode(',', $required_params_string));
}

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



function hasDataValue($value)
{
    return $value !== null && $value !== '' && strtoupper(trim($value)) !== 'NULL';
}

function executeSegmentForCohortRow($cohort_row, $segment, $dashboard_info)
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
        'parameter_status' => null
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

        $conn = connectToOracle('dashboard');
        $rows = getOracleRowsWithErrors($sql, [], '_cohort', $conn)['rows'];

        //  $rows = getMultipleRows($sql, []); // Empty parameters array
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

function updateSegmentStatus($segment_id, $status, $execution_msec = null)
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

// Main Functions
function handleSegmentCreateNew()
{
    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $segment_value_expr = $_POST['segment_value_expr'] ?? '';
    $segment_dt_expr = $_POST['segment_dt_expr'] ?? '';
    $save_attempted = false;
    $error_occurred = false;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $save_attempted = true;

        if (empty($title)) {
            echo "<div class='error'>❌ <strong>Validation Error:</strong> Segment title is required.</div>";
            $error_occurred = true;
        } elseif (empty($segment_value_expr)) {
            echo "<div class='error'>❌ <strong>Validation Error:</strong> Value expression is required.</div>";
            $error_occurred = true;
        } else {
            try {
                $check_sql = "SELECT id, title FROM sql_segments WHERE LOWER(TRIM(title)) = LOWER(TRIM(?))";
                $check_result = getMultipleRowsSQLite($check_sql, [$title]);

                if (!empty($check_result)) {
                    $existing_id = $check_result[0]['id'];
                    $existing_title = $check_result[0]['title'];
                    echo "<div class='error'>❌ <strong>Duplicate Title Error:</strong> A segment with the title '" . htmlspecialchars($existing_title) . "' already exists (ID: $existing_id). Please choose a different title.</div>";
                    $error_occurred = true;
                } else {
                    $created_by = $_SESSION['username'] ?? $_SERVER['USER'] ?? getenv('USER') ?? 'system';
                    $sql = "INSERT INTO sql_segments (title, description, segment_value_expr, segment_dt_expr, when_created, created_by) VALUES (?, ?, ?, ?, datetime('now'), ?)";

                    try {
                        $result = executeSQLite($sql, [$title, $description, $segment_value_expr, $segment_dt_expr, $created_by]);

                        if ($result) {
                            $segment_id = null;
                            try {
                                $id_sql = "SELECT last_insert_rowid() as new_id";
                                $id_result = getMultipleRowsSQLite($id_sql, []);
                                if (!empty($id_result)) {
                                    $segment_id = $id_result[0]['new_id'];
                                }
                            } catch (Exception $id_e) {
                                error_log("Error getting last insert rowid: " . $id_e->getMessage());
                            }

                            echo "<div class='success'>✅ SQL Segment created successfully!" . ($segment_id ? " (ID: $segment_id)" : "") . "</div>";

                            if ($segment_id && is_numeric($segment_id)) {
                                echo "<script>setTimeout(() => window.location.href = '?action=edit&segment_id=$segment_id', 1500);</script>";
                            } else {
                                echo "<script>setTimeout(() => window.location.href = '?action=list', 1500);</script>";
                            }
                            return;
                        } else {
                            echo "<div class='error'>❌ <strong>Database Write Error:</strong> Database INSERT operation returned false.</div>";
                            $error_occurred = true;
                        }
                    } catch (Exception $e) {
                        echo "<div class='error'>❌ <strong>SQL Exception:</strong> " . htmlspecialchars($e->getMessage()) . "</div>";
                        $error_occurred = true;
                    }
                }
            } catch (Exception $e) {
                echo "<div class='error'>❌ <strong>Database Connection Error:</strong> " . htmlspecialchars($e->getMessage()) . "</div>";
                $error_occurred = true;
            }
        }
    }

    if ($save_attempted && $error_occurred) {
        echo "<div class='info'>📝 <strong>Form data preserved.</strong> Fix the error above and try saving again.</div>";
    }

    showSegmentForm(null, $title, $description, $segment_value_expr, $segment_dt_expr);
}

function handleSegmentEdit($segment_id)
{
    if (!$segment_id) {
        echo "<div class='error'>Segment ID required.</div>";
        return;
    }

    $segment = getSegmentById($segment_id);
    if (!$segment) {
        echo "<div class='error'>Segment not found.</div>";
        return;
    }

    $title = $segment['title'];
    $description = $segment['DESCRIPTION'] ?? '';
    $segment_value_expr = $segment['segment_value_expr'];
    $segment_dt_expr = $segment['segment_dt_expr'];

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $title = $_POST['title'] ?? '';
        $description = $_POST['description'] ?? '';
        $segment_value_expr = $_POST['segment_value_expr'] ?? '';
        $segment_dt_expr = $_POST['segment_dt_expr'] ?? '';

        if (empty($title) || empty($segment_value_expr)) {
            echo "<div class='error'>❌ Title and Value Expression are required.</div>";
        } else {
            try {
                $check_sql = "SELECT COUNT(*) as count FROM sql_segments WHERE title = ? AND id != ?";
                $check_result = getMultipleRowsSQLite($check_sql, [$title, $segment_id]);

                if ($check_result[0]['count'] > 0) {
                    echo "<div class='error'>❌ A segment with this title already exists. Please choose a different title.</div>";
                } else {
                    $update_sql = "UPDATE sql_segments SET title = ?, description = ?, segment_value_expr = ?, segment_dt_expr = ? WHERE id = ?";

                    try {
                        $updated = executeSQLite($update_sql, [$title, $description, $segment_value_expr, $segment_dt_expr, $segment_id]);

                        if ($updated) {
                            echo "<div class='success'>✅ Segment updated successfully!</div>";
                            $segment = getSegmentById($segment_id);
                            $title = $segment['title'];
                            $description = $segment['DESCRIPTION'] ?? '';
                            $segment_value_expr = $segment['segment_value_expr'];
                            $segment_dt_expr = $segment['segment_dt_expr'];
                        } else {
                            echo "<div class='error'>❌ Failed to update segment.</div>";
                        }
                    } catch (Exception $e) {
                        echo "<div class='error'>❌ <strong>SQL Error:</strong> " . htmlspecialchars($e->getMessage()) . "</div>";
                    }
                }
            } catch (Exception $e) {
                echo "<div class='error'>❌ <strong>Database Error:</strong> " . htmlspecialchars($e->getMessage()) . "</div>";
            }
        }
    }

    echo "<h2>✏️ Edit SQL Segment</h2>";
    showSegmentForm($segment, $title, $description, $segment_value_expr, $segment_dt_expr);
    showTestArea($segment_id);
}

function showSegmentForm($segment = null, $preserve_title = null, $preserve_description = null, $preserve_value_expr = null, $preserve_dt_expr = null)
{
    $title = $preserve_title !== null ? $preserve_title : ($segment['title'] ?? '');
    $description = $preserve_description !== null ? $preserve_description : ($segment['DESCRIPTION'] ?? '');
    $segment_value_expr = $preserve_value_expr !== null ? $preserve_value_expr : ($segment['segment_value_expr'] ?? '');
    $segment_dt_expr = $preserve_dt_expr !== null ? $preserve_dt_expr : ($segment['segment_dt_expr'] ?? '');
    $is_edit = !empty($segment);

    $form_title = $is_edit ? "📝 Edit Segment Configuration" : "📝 New Segment Configuration";

    echo "<h3>$form_title</h3>";
    showPlaceholderHelp();

    echo "<form method='POST'>";

    echo "<div class='form-group'>";
    echo "<label for='title'>Segment Title * <small>(max 100 characters, must be unique)</small></label>";
    echo "<input type='text' id='title' name='title' maxlength='100' value='" . htmlspecialchars($title) . "' required>";
    echo "<small style='color: #6c757d;'>Descriptive name for this segment (e.g., 'Latest Troponin', 'Current Medications')</small>";
    echo "</div>";

    echo "<div class='form-group'>";
    echo "<label for='description'>Description <small>(optional, max 500 characters)</small></label>";
    echo "<textarea id='description' name='description' maxlength='500' placeholder='Brief description of what this segment does and when to use it...'>" . htmlspecialchars($description) . "</textarea>";
    echo "<small style='color: #6c757d;'>Optional: Describe what this segment calculates and how it should be used in dashboards.</small>";
    echo "</div>";

    echo "<div class='form-group'>";
    echo "<label for='segment_value_expr'>Value Expression * <small>(max 4000 characters)</small></label>";

    echo "<div style='display: flex; align-items: flex-start; gap: 15px; margin-bottom: 10px;'>";
    echo "<div style='flex: 1;'>";
    showExampleSelector();
    echo "</div>";
    echo "<div>";
    echo "<button type='button' onclick='openSQLAssistant()' style='background: #28a745; color: white; border: none; padding: 8px 12px; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: 500; white-space: nowrap;' title='Open SQL Assistant to help create your query'>🤖 SQL Assistant</button>";
    echo "</div>";
    echo "</div>";

    echo "<div style='position: relative;'>";
    echo "<textarea id='segment_value_expr' name='segment_value_expr' class='large-textarea sql-textarea' maxlength='4000' required placeholder='Example: (SELECT distinct first_value(result_value) over (partition by person_id order by event_end_dt_tm desc) FROM clinical_event WHERE event_cd IN [troponin] AND person_id = a.person_id)'>" . htmlspecialchars($segment_value_expr) . "</textarea>";
    echo "<button type='button' onclick='formatSQL(\"segment_value_expr\", event)' style='position: absolute; top: 5px; right: 5px; background: #17a2b8; color: white; border: none; padding: 4px 8px; font-size: 11px; border-radius: 3px; cursor: pointer;' title='Format SQL'>🎨 Format</button>";
    echo "</div>";
    echo "<small>Use 'a.encntr_id' to reference the patient's encounter ID. Expression should return a single value.</small>";
    echo "</div>";

    echo "<div class='form-group'>";
    echo "<label for='segment_dt_expr'>Date/Time Expression <small>(optional, max 4000 characters)</small></label>";
    echo "<div style='position: relative;'>";
    echo "<textarea id='segment_dt_expr' name='segment_dt_expr' class='sql-textarea' maxlength='4000' placeholder='Example: (SELECT distinct first_value(event_end_dt_tm) over (partition by person_id order by event_end_dt_tm desc) FROM clinical_event WHERE event_cd IN [troponin] AND person_id = a.person_id)'>" . htmlspecialchars($segment_dt_expr) . "</textarea>";
    echo "<button type='button' onclick='formatSQL(\"segment_dt_expr\", event)' style='position: absolute; top: 5px; right: 5px; background: #17a2b8; color: white; border: none; padding: 4px 8px; font-size: 11px; border-radius: 3px; cursor: pointer;' title='Format SQL'>🎨 Format</button>";
    echo "</div>";
    echo "<small style='color: #6c757d;'>Optional: SQL expression to get the date/time associated with the value. Leave blank if not needed.</small>";
    echo "</div>";

    $button_text = $is_edit ? "💾 Update Segment" : "💾 Create Segment";
    echo "<button type='submit' class='success'>$button_text</button>";

    if ($is_edit) {
        echo "<a href='?action=list' style='margin-left: 10px; padding: 10px 20px; background-color: #6c757d; color: white; text-decoration: none; border-radius: 4px;'>Cancel</a>";
        echo "<a href='?action=reset_status&segment_id={$segment['id']}' onclick='return confirm(\"Reset testing status for this segment?\")' style='margin-left: 10px; padding: 10px 20px; background-color: #ffc107; color: #212529; text-decoration: none; border-radius: 4px;'>🔄 Reset Status</a>";
    }

    echo "</form>";
}

function showPlaceholderHelp()
{
    $placeholders = getAvailablePlaceholders();

    echo "<div style='background-color: #e3f2fd; padding: 10px; border-radius: 4px; margin: 10px 0; border: 1px solid #bee5eb;'>";
    echo "<h5 style='margin-top: 0; color: #0c5460;'>🔧 Available Placeholders</h5>";
    echo "<p>Use these placeholders in your SQL expressions. They will be automatically replaced with actual code values:</p>";

    if (!empty($placeholders)) {
        echo "<div style='margin: 10px 0;'>";
        $count = 0;
        foreach ($placeholders as $placeholder) {
            if ($count >= 10)
                break;
            $param = htmlspecialchars($placeholder['parameter']);
            echo "<button type='button' onclick=\"insertPlaceholder('[$param]')\" style='margin: 3px; padding: 4px 8px; font-size: 12px; background: #007bff; color: white; border: 1px solid #0056b3; border-radius: 4px; cursor: pointer;'>[$param]</button> ";
            $count++;
        }
        if (count($placeholders) > 10) {
            echo "<br><small>... and " . (count($placeholders) - 10) . " more available</small>";
        }
        echo "</div>";
    } else {
        echo "<div class='warning'>No placeholders found in lu_cerner_codes table.</div>";
    }

    echo "<div style='margin-top: 15px;'>";
    echo "<strong>Other References:</strong><br>";
    echo "<code>a.encntr_id</code> - Patient encounter ID | ";
    echo "<code>a.person_id</code> - Patient person ID | ";
    echo "<code>[ward_cd]</code> - Current ward code";
    echo "</div>";

    echo "<p style='margin-top: 10px;'><strong>Example:</strong> <code>(SELECT MAX(result_value) FROM lab_results WHERE lab_cd IN [troponin_codes] AND encntr_id = a.encntr_id)</code></p>";
    echo "</div>";
}

function showExampleSelector()
{
    $examples = getSQLExamples();

    echo "<div style='background-color: #f8f9fa; padding: 10px; border-radius: 4px; margin-bottom: 10px; border: 1px solid #dee2e6;'>";
    echo "<strong>📚 Load from Examples:</strong> ";

    if (!empty($examples)) {
        echo "<select onchange='loadExample(this.value)' style='width: auto; margin: 0 5px;'>";
        echo "<option value=''>-- Choose Example (" . count($examples) . " available) --</option>";

        foreach ($examples as $example) {
            echo "<option value='{$example['id']}'>" . htmlspecialchars($example['title']) . "</option>";
        }

        echo "</select>";
    } else {
        echo "<select style='width: auto; margin: 0 5px;' disabled>";
        echo "<option>No examples available</option>";
        echo "</select>";
    }

    echo "<button type='button' onclick='clearExpressions()' style='background: #dc3545; margin-left: 5px; padding: 4px 8px; font-size: 12px; color: white; border: none; border-radius: 4px; cursor: pointer;'>🗑️ Clear</button>";
    echo "<small style='display: block; margin-top: 5px; color: #6c757d;'>Examples are loaded from existing SQL segments in your database.</small>";
    echo "</div>";
}

function showSegmentList()
{
    echo "<h2>📋 SQL Segment List</h2>";

    // Add search bar
    echo "<div class='search-container'>";
    echo "<div class='search-bar'>";
    echo "<input type='text' id='searchInput' placeholder='🔍 Search segments by title, description, or SQL expressions...' onkeyup='filterSegments()' style='width: 100%; padding: 10px; border: 2px solid #ddd; border-radius: 6px; font-size: 14px; margin-bottom: 15px;'>";
    echo "</div>";
    echo "<div id='search-results' style='font-size: 12px; color: #6c757d; margin-bottom: 10px;'></div>";
    echo "</div>";

    $sql = "SELECT *, datetime(when_created) as created_date FROM sql_segments ORDER BY title";
    $segments = getMultipleRowsSQLite($sql, []);

    if (empty($segments)) {
        echo "<div class='info'>No segments found. <a href='?action=create'>Create your first segment</a>.</div>";
        return;
    }

    echo "<div class='segment-list' id='segmentList'>";
    foreach ($segments as $segment) {
        $status_class = getStatusClass($segment['status']);
        $status_text = getStatusText($segment['status']);
        $created_date = $segment['created_date'] ? date('Y-m-d', strtotime($segment['created_date'])) : 'Unknown';
        $created_by = !empty($segment['created_by']) ? ' by ' . htmlspecialchars($segment['created_by']) : '';

        // Prepare search data attributes
        $search_data = strtolower(
            $segment['title'] . ' ' .
            ($segment['DESCRIPTION'] ?? '') . ' ' .
            ($segment['segment_value_expr'] ?? '') . ' ' .
            ($segment['segment_dt_expr'] ?? '')
        );

        echo "<div class='segment-item' data-search='" . htmlspecialchars($search_data) . "'>";
        echo "<div class='segment-info'>";
        echo "<h4>{$segment['title']}</h4>";
        echo "<p><span class='status-badge $status_class'>$status_text</span>";
        echo " • Created {$created_date}{$created_by}</p>";

        if (!empty($segment['DESCRIPTION'])) {
            $description = strlen($segment['DESCRIPTION']) > 150
                ? substr($segment['DESCRIPTION'], 0, 150) . '...'
                : $segment['DESCRIPTION'];
            echo "<p style='font-size: 13px; color: #6c757d; margin: 5px 0;'>" . htmlspecialchars($description) . "</p>";
        }

        if (!empty($segment['segment_value_expr'])) {
            $preview = strlen($segment['segment_value_expr']) > 100
                ? substr($segment['segment_value_expr'], 0, 100) . '...'
                : $segment['segment_value_expr'];
            echo "<p style='font-size: 12px; color: #666; font-family: monospace;'>" . htmlspecialchars($preview) . "</p>";
        }

        echo "</div>";
        echo "<div class='segment-actions'>";
        echo "<a href='?action=edit&segment_id={$segment['id']}' class='edit'>✏️ Edit</a>";
        echo "<a href='javascript:duplicateSegment({$segment['id']})' class='duplicate'>📄 Duplicate</a>";
        echo "<a href='?action=delete&segment_id={$segment['id']}' class='delete' onclick='return confirm(\"Are you sure?\")'>🗑️ Delete</a>";
        echo "</div>";
        echo "</div>";
    }
    echo "</div>";
}

function showTestArea($segment_id)
{
    echo "<hr style='margin: 30px 0;'>";
    echo "<h3>🧪 Test Segment Against Dashboard</h3>";

    $dashboard_sql = "SELECT id, title, group_sql FROM dashboards WHERE active = 1 ORDER BY title";
    $dashboards = getMultipleRowsSQLite($dashboard_sql, []);

    if (empty($dashboards)) {
        echo "<div class='warning'>No active dashboards found. Create a dashboard first to test segments.</div>";
        return;
    }

    echo "<div style='background-color: #e3f2fd; padding: 15px; border-radius: 4px; margin: 15px 0; border-left: 4px solid #2196f3;'>";
    echo "<h4>🎛️ Dashboard Selection</h4>";
    echo "<p>Select a dashboard to test your segment against all its patients and compare with the dashboard's first column.</p>";

    echo "<div class='form-group'>";
    echo "<label for='test-dashboard'>Select Dashboard for Testing:</label>";
    echo "<select id='test-dashboard' onchange='showDashboardInfo()' style='width: 100%; margin-bottom: 15px;'>";
    echo "<option value=''>-- Choose Dashboard --</option>";

    foreach ($dashboards as $dashboard) {
        $column_sql = "
            SELECT dc.column_title, ss.title as segment_title
            FROM dashboard_columns dc
            JOIN sql_segments ss ON dc.sql_segment_id = ss.id
            WHERE dc.dashboard_id = ? AND dc.include = 1
            ORDER BY dc.column_position
            LIMIT 1
        ";
        $column_result = getMultipleRowsSQLite($column_sql, [$dashboard['id']]);
        $first_column = $column_result ? $column_result[0] : null;
        $column_title = $first_column ? ($first_column['column_title'] ?: $first_column['segment_title']) : 'No columns';

        echo "<option value='{$dashboard['id']}' data-sql='" . htmlspecialchars($dashboard['group_sql']) . "' data-column-title='" . htmlspecialchars($column_title) . "'>";
        echo htmlspecialchars($dashboard['title']) . " (First column: $column_title)";
        echo "</option>";
    }
    echo "</select>";
    echo "</div>";

    echo "<div class='form-group'>";
    echo "<label for='cohort-size'>Cohort Size for Testing:</label>";
    echo "<input type='number' id='cohort-size' value='5' min='1' max='20' style='width: auto; margin-bottom: 15px;'>";
    echo "<small style='display: block; color: #6c757d;'>Number of patient records to test against (1-20)</small>";
    echo "</div>";

    echo "<div id='dashboard-info' style='display: none; background-color: #f8f9fa; padding: 10px; border-radius: 4px; margin: 10px 0; border: 1px solid #dee2e6;'></div>";

    echo "<div style='margin-top: 15px;'>";
    echo "<button onclick='testSegmentWithDashboard($segment_id)' class='success'>🔍 Test Segment Against Dashboard</button>";
    echo "</div>";

    echo "</div>";

    echo "<div id='test-results' style='display: none; margin-top: 20px;'></div>";
}

function handleSegmentDelete($segment_id)
{
    if (!$segment_id) {
        echo "<div class='error'>Segment ID required.</div>";
        return;
    }

    try {
        $usage_sql = "SELECT COUNT(*) as count FROM dashboard_columns WHERE sql_segment_id = ?";
        $usage_result = getMultipleRowsSQLite($usage_sql, [$segment_id]);
        $usage_count = $usage_result[0]['count'] ?? 0;

        if ($usage_count > 0) {
            echo "<div class='error'>Cannot delete this segment because it is used in $usage_count dashboard column(s). Remove it from all dashboards first.</div>";
            echo "<script>setTimeout(() => window.location.href = '?action=list', 3000);</script>";
            return;
        }
    } catch (Exception $e) {
        error_log("Note: Could not check dashboard usage: " . $e->getMessage());
    }

    try {
        $sql = "DELETE FROM sql_segments WHERE id = ?";
        $result = executeSQLite($sql, [$segment_id]);

        if ($result) {
            echo "<div class='success'>Segment deleted successfully!</div>";
            echo "<script>setTimeout(() => window.location.href = '?action=list', 1500);</script>";
        } else {
            echo "<div class='error'>Failed to delete segment.</div>";
        }
    } catch (Exception $e) {
        echo "<div class='error'>Error deleting segment: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

function handleResetStatus($segment_id)
{
    if (!$segment_id) {
        echo "<div class='error'>Segment ID required.</div>";
        return;
    }

    try {
        $sql = "UPDATE sql_segments SET status = NULL, execution_msec = NULL WHERE id = ?";
        $result = executeSQLite($sql, [$segment_id]);

        if ($result) {
            echo "<div class='success'>Segment status reset successfully!</div>";
            echo "<script>setTimeout(() => window.location.href = '?action=edit&segment_id=$segment_id', 1500);</script>";
        } else {
            echo "<div class='error'>Failed to reset segment status.</div>";
        }
    } catch (Exception $e) {
        echo "<div class='error'>Error resetting status: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

// AJAX Request Handler
// Minimal AJAX Request Handler for Testing
function handleAjaxRequest($action)
{
    // Kill all output buffers
    while (ob_get_level()) {
        ob_end_clean();
    }

    // Set headers immediately
    header('Content-Type: application/json');
    header('Cache-Control: no-cache, must-revalidate');

    try {
        switch ($action) {
            case 'test_segment_with_dashboard':
                testSegmentWithDashboardAjax();
                // Exit immediately after the function
                exit;
            case 'test_segment':
                testSegmentAjax();
                exit;
            case 'duplicate_segment':
                duplicateSegmentAjax();
                exit;
            case 'get_placeholders':
                getPlaceholdersAjax();
                exit;
            default:
                echo json_encode(['success' => false, 'error' => 'Unknown action: ' . $action]);
                exit;
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}
function getPlaceholdersAjax()
{
    $search = $_GET['search'] ?? '';

    try {
        if ($search) {
            $sql = "SELECT parameter, codes FROM lu_cerner_codes WHERE parameter LIKE ? ORDER BY parameter LIMIT 20";
            $placeholders = getMultipleRowsSQLite($sql, ['%' . $search . '%']);
        } else {
            $sql = "SELECT parameter, codes FROM lu_cerner_codes ORDER BY parameter LIMIT 20";
            $placeholders = getMultipleRowsSQLite($sql, []);
        }

        echo json_encode(['success' => true, 'placeholders' => $placeholders]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function testSegmentAjax()
{
    echo json_encode(['success' => false, 'error' => 'Function not implemented yet']);
}

function duplicateSegmentAjax()
{
    $segment_id = $_POST['segment_id'] ?? null;
    $new_title = $_POST['new_title'] ?? null;

    if (!$segment_id || !$new_title) {
        echo json_encode(['success' => false, 'error' => 'Segment ID and new title required']);
        return;
    }

    $original = getSegmentById($segment_id);
    if (!$original) {
        echo json_encode(['success' => false, 'error' => 'Original segment not found']);
        return;
    }

    $sql = "INSERT INTO sql_segments (title, description, segment_value_expr, segment_dt_expr, when_created, created_by) VALUES (?, ?, ?, ?, datetime('now'), ?)";
    $created_by = $_SESSION['username'] ?? $_SERVER['USER'] ?? 'system';
    $params = [$new_title, $original['DESCRIPTION'], $original['segment_value_expr'], $original['segment_dt_expr'], $created_by];

    $result = executeSQLite($sql, $params);

    if ($result) {
        $new_id_result = getMultipleRowsSQLite("SELECT last_insert_rowid() as new_id", []);
        $new_id = $new_id_result[0]['new_id'] ?? null;
        echo json_encode(['success' => true, 'new_segment_id' => $new_id]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to create duplicate']);
    }
}

function getCernerParametersAjax()
{
    $search = $_GET['search'] ?? '';

    try {
        if ($search) {
            $sql = "SELECT parameter, codes FROM lu_cerner_codes WHERE parameter LIKE ? ORDER BY parameter LIMIT 50";
            $parameters = getMultipleRowsSQLite($sql, ['%' . $search . '%']);
        } else {
            $sql = "SELECT parameter, codes FROM lu_cerner_codes ORDER BY parameter LIMIT 50";
            $parameters = getMultipleRowsSQLite($sql, []);
        }

        echo json_encode(['success' => true, 'parameters' => $parameters]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function testSegmentWithDashboardAjax()
{
    $segment_id = $_POST['segment_id'] ?? null;
    $dashboard_id = $_POST['dashboard_id'] ?? null;
    $cohort_size = $_POST['cohort_size'] ?? 5;

    if (!$segment_id || !$dashboard_id) {
        echo json_encode(['success' => false, 'error' => 'Segment ID and Dashboard ID required']);
        exit; // Important: exit immediately after JSON output
    }

    try {
        // Step 1: Get segment (suppress any output)
        ob_start();
        $segment = getSegmentById($segment_id);
        ob_end_clean();

        if (!$segment) {
            echo json_encode(['success' => false, 'error' => 'Segment not found']);
            exit;
        }

        // Step 2: Get dashboard info (suppress any output)
        ob_start();
        $dashboard_info = getDashboardInfo($dashboard_id);
        ob_end_clean();

        if (!$dashboard_info) {
            echo json_encode(['success' => false, 'error' => 'Dashboard not found']);
            exit;
        }

        if (empty($dashboard_info['group_sql'])) {
            echo json_encode(['success' => false, 'error' => 'Dashboard missing group_sql']);
            exit;
        }

        // Step 3: Get cohort data (suppress any output)
        ob_start();
        $cohort_data = getDashboardCohortFixed($dashboard_info['group_sql'], $cohort_size);
        ob_end_clean();

        if (empty($cohort_data)) {
            echo json_encode(['success' => false, 'error' => 'No cohort data found']);
            exit;
        }

        // Step 4: Test segment against cohort
        $results = [];
        $total_success_with_data = 0;
        $total_success_null = 0;
        $total_failures = 0;
        $total_param_errors = 0;

        foreach ($cohort_data as $index => $cohort_row) {
            // Suppress output for each test
            ob_start();
            $result = executeSegmentForCohortRow($cohort_row, $segment, $dashboard_info);
            ob_end_clean();

            // Build result for this row
            $row_result = [
                'row_number' => $index + 1,
                'success' => $result['success'],
                'has_data' => $result['has_data'],
                'value' => $result['value'],
                'datetime' => $result['datetime'],
                'error' => $result['error'],
                'execution_msec' => $result['execution_msec'],
                'identifiers' => []
            ];

            // Get identifiers from cohort row
            foreach (['ENCNTR_ID', 'PERSON_ID', 'MRN', 'NAME_LAST', 'PATIENT_NAME'] as $key) {
                if (isset($cohort_row[$key]) && $cohort_row[$key] !== null) {
                    $row_result['identifiers'][] = "$key: {$cohort_row[$key]}";
                }
            }

            // Count results
            if ($result['parameter_status'] && !$result['parameter_status']['has_all']) {
                $total_param_errors++;
                $row_result['parameter_error'] = true;
                $row_result['missing_params'] = $result['parameter_status']['missing'];
            } elseif ($result['success']) {
                if ($result['has_data']) {
                    $total_success_with_data++;
                } else {
                    $total_success_null++;
                }
            } else {
                $total_failures++;
            }

            $results[] = $row_result;
        }

        // Step 5: Determine overall status
        $total_tested = count($cohort_data);
        $valid_tests = $total_tested - $total_param_errors;

        if ($total_param_errors == $total_tested) {
            $overall_status = -1;
        } elseif ($total_success_with_data > 0) {
            $overall_status = 2;
        } elseif ($total_success_null > 0) {
            $overall_status = 1;
        } else {
            $overall_status = -1;
        }

        // Step 6: Update segment status (suppress output)
        ob_start();
        $status_updated = updateSegmentStatus($segment_id, $overall_status, null);
        ob_end_clean();

        // Step 7: Build summary
        $summary = [
            'total_tested' => $total_tested,
            'valid_tests' => $valid_tests,
            'success_with_data' => $total_success_with_data,
            'success_null' => $total_success_null,
            'failures' => $total_failures,
            'param_errors' => $total_param_errors,
            'overall_status' => $overall_status,
            'status_updated' => $status_updated
        ];

        if ($valid_tests > 0) {
            $summary['success_rate'] = round((($total_success_with_data + $total_success_null) / $valid_tests) * 100, 1);
            $summary['data_rate'] = round(($total_success_with_data / $valid_tests) * 100, 1);
        }

        // Step 8: Return success response and exit immediately
        echo json_encode([
            'success' => true,
            'segment_title' => $segment['title'],
            'dashboard_title' => $dashboard_info['title'],
            'cohort_size' => count($cohort_data),
            'results' => $results,
            'summary' => $summary
        ]);

        // Critical: Exit immediately after outputting JSON
        exit;

    } catch (Exception $e) {
        error_log("Error in testSegmentWithDashboardAjax: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'System error: ' . $e->getMessage()]);
        exit;
    }
}

function displayOracleConnectionStatus()
{
    try {
        if (function_exists('getOracleRowsWithErrors')) {
            $test_result = getOracleRowsWithErrors("SELECT 1 as test_col FROM dual", [], 'connection_test');

            if (isset($test_result['error']) && $test_result['error']) {
                echo "<div class='oracle-status oracle-disconnected'>";
                echo "🔴 <strong>Oracle Database:</strong> " . htmlspecialchars($test_result['error']);
                echo "</div>";
            } else {
                echo "<div class='oracle-status oracle-connected'>";
                echo "🟢 <strong>Oracle Database:</strong> Connected successfully";
                echo "</div>";
            }
        } else {
            echo "<div class='oracle-status oracle-disconnected'>";
            echo "🔴 <strong>Oracle Database:</strong> Oracle functions not available";
            echo "</div>";
        }
    } catch (Exception $e) {
        echo "<div class='oracle-status oracle-disconnected'>";
        echo "🔴 <strong>Oracle Database:</strong> Connection error - " . htmlspecialchars($e->getMessage());
        echo "</div>";
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SQL Segment Designer</title>
    <style>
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

        .nav-buttons {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            border-left: 4px solid #007bff;
        }

        .nav-buttons a {
            display: inline-block;
            background-color: #007bff;
            color: white;
            padding: 8px 16px;
            text-decoration: none;
            border-radius: 4px;
            margin-right: 10px;
            font-size: 14px;
        }

        .nav-buttons a:hover {
            background-color: #0056b3;
        }

        .nav-buttons a.active {
            background-color: #28a745;
        }

        .search-container {
            margin-bottom: 20px;
        }

        .search-bar input {
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }

        .search-bar input:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
            outline: none;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }

        input,
        textarea,
        select {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            box-sizing: border-box;
        }

        textarea {
            height: 120px;
            font-family: 'Courier New', monospace;
            resize: vertical;
        }

        .large-textarea {
            height: 200px;
        }

        button {
            background-color: #007bff;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            margin-right: 10px;
        }

        button:hover {
            background-color: #0056b3;
        }

        button.danger {
            background-color: #dc3545;
        }

        button.danger:hover {
            background-color: #c82333;
        }

        button.success {
            background-color: #28a745;
        }

        button.success:hover {
            background-color: #218838;
        }

        .error {
            background-color: #f8d7da;
            color: #721c24;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #f5c6cb;
            margin: 10px 0;
        }

        .success {
            background-color: #d4edda;
            color: #155724;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #c3e6cb;
            margin: 10px 0;
        }

        .warning {
            background-color: #fff3cd;
            color: #856404;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #ffeaa7;
            margin: 10px 0;
        }

        .info {
            background-color: #d1ecf1;
            color: #0c5460;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #bee5eb;
            margin: 10px 0;
        }

        .status-badge {
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
        }

        .status-2 {
            background-color: #d1ecf1;
            color: #0c5460;
        }

        .status-1 {
            background-color: #fff3cd;
            color: #856404;
        }

        .status--1 {
            background-color: #f8d7da;
            color: #721c24;
        }

        .status-null {
            background-color: #e2e3e5;
            color: #495057;
        }

        .oracle-status {
            padding: 8px 12px;
            border-radius: 4px;
            margin: 10px 0;
            font-size: 13px;
        }

        .oracle-connected {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .oracle-disconnected {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .segment-list {
            background-color: #f8f9fa;
            border-radius: 4px;
            overflow: hidden;
        }

        .segment-item {
            padding: 15px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: background-color 0.2s ease;
        }

        .segment-item:last-child {
            border-bottom: none;
        }

        .segment-item:hover {
            background-color: #e9ecef;
        }

        .segment-item.hidden {
            display: none;
        }

        .segment-info h4 {
            margin: 0 0 5px 0;
            color: #495057;
        }

        .segment-info p {
            margin: 0;
            color: #6c757d;
            font-size: 14px;
        }

        .segment-actions a {
            margin-left: 10px;
            padding: 6px 12px;
            background-color: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-size: 12px;
        }

        .segment-actions a:hover {
            background-color: #5a6268;
        }

        .segment-actions a.edit {
            background-color: #007bff;
        }

        .segment-actions a.edit:hover {
            background-color: #0056b3;
        }

        .segment-actions a.test {
            background-color: #28a745;
        }

        .segment-actions a.test:hover {
            background-color: #218838;
        }

        .segment-actions a.duplicate {
            background-color: #ffc107;
            color: #212529;
        }

        .segment-actions a.duplicate:hover {
            background-color: #e0a800;
        }

        .segment-actions a.delete {
            background-color: #dc3545;
        }

        .segment-actions a.delete:hover {
            background-color: #c82333;
        }

        /* Test Results Styles */
        .test-results {
            background-color: #f8f9fa;
            border-radius: 4px;
            padding: 15px;
            margin-top: 15px;
        }

        .test-summary {
            background-color: #e3f2fd;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 15px;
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
            font-size: 14px;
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

        .test-results-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }

        .loading {
            text-align: center;
            padding: 20px;
            color: #666;
        }

        .success-with-data {
            background-color: #d1ecf1;
            color: #0c5460;
            padding: 8px;
            border-radius: 4px;
            margin: 5px 0;
        }

        /* Autocomplete Dropdown Styles */
        .autocomplete-dropdown {
            position: absolute;
            background: white;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            z-index: 1000;
            max-height: 300px;
            overflow-y: auto;
            display: none;
            min-width: 200px;
        }

        .autocomplete-item {
            padding: 8px 12px;
            cursor: pointer;
            border-bottom: 1px solid #f0f0f0;
            font-size: 13px;
        }

        .autocomplete-item:hover,
        .autocomplete-item.selected {
            background-color: #e3f2fd;
        }

        .autocomplete-item .parameter {
            font-weight: bold;
            color: #007bff;
        }

        .autocomplete-item .codes {
            font-size: 11px;
            color: #666;
            margin-top: 2px;
        }

        .autocomplete-hint {
            padding: 8px 12px;
            color: #666;
            font-size: 12px;
            font-style: italic;
            border-top: 1px solid #ddd;
        }

        .sql-textarea {
            position: relative;
        }
    </style>
</head>

<body>
    <div class="container">
        <h1>🔧 SQL Segment Designer v3.9</h1>
        <p>Create, edit, and manage SQL segments for dashboard columns.</p>

        <!-- Oracle Connection Status -->
        <?php displayOracleConnectionStatus(); ?>

        <!-- Navigation -->
        <div class="nav-buttons">
            <a href="?action=list" <?php echo ($action == 'list') ? 'class="active"' : ''; ?>>📋 Segment List</a>
            <a href="?action=create" <?php echo ($action == 'create') ? 'class="active"' : ''; ?>>➕ Create New Segment</a>
            <?php if ($segment_id): ?>
                <a href="?action=edit&segment_id=<?php echo $segment_id; ?>" <?php echo ($action == 'edit') ? 'class="active"' : ''; ?>>✏️ Edit Segment</a>
            <?php endif; ?>
            <a href="dsst.php" target="_blank">🧪 Test Segments</a>
            <a href="dashboard_designer.php">🎛️ Dashboard Designer</a>
        </div>

        <?php
        // Handle regular page actions
        switch ($action) {
            case 'list':
                showSegmentList();
                break;
            case 'create':
                handleSegmentCreateNew();
                break;
            case 'edit':
                handleSegmentEdit($segment_id);
                break;
            case 'delete':
                handleSegmentDelete($segment_id);
                break;
            case 'reset_status':
                handleResetStatus($segment_id);
                break;
            default:
                showSegmentList();
        }
        ?>
    </div>

    <!-- Autocomplete Dropdown -->
    <div id="autocomplete-dropdown" class="autocomplete-dropdown"></div>

    <script>
        // Autocomplete functionality
        let currentTextarea = null;
        let selectedIndex = -1;
        let placeholders = [];
        let autocompleteTimeout = null;

        // Initialize autocomplete on SQL textareas
        document.addEventListener('DOMContentLoaded', function () {
            const sqlTextareas = document.querySelectorAll('.sql-textarea');
            sqlTextareas.forEach(textarea => {
                textarea.addEventListener('input', handleTextareaInput);
                textarea.addEventListener('keydown', handleTextareaKeydown);
                textarea.addEventListener('blur', () => {
                    // Delay hiding to allow click on dropdown items
                    setTimeout(() => hideAutocomplete(), 200);
                });
            });

            // Fetch all placeholders on page load
            fetchPlaceholders();
        });

        function fetchPlaceholders(search = '') {
            fetch('?action=get_placeholders&search=' + encodeURIComponent(search))
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        placeholders = data.placeholders;
                        if (currentTextarea) {
                            showAutocomplete();
                        }
                    }
                })
                .catch(error => console.error('Error fetching placeholders:', error));
        }

        function handleTextareaInput(event) {
            currentTextarea = event.target;
            const cursorPos = currentTextarea.selectionStart;
            const text = currentTextarea.value;

            // Check if we're typing after a '[' character
            const beforeCursor = text.substring(0, cursorPos);
            const lastBracketIndex = beforeCursor.lastIndexOf('[');
            const lastCloseBracketIndex = beforeCursor.lastIndexOf(']');

            if (lastBracketIndex > lastCloseBracketIndex && lastBracketIndex !== -1) {
                // We're inside brackets, show autocomplete
                const searchText = beforeCursor.substring(lastBracketIndex + 1);

                // Clear previous timeout
                if (autocompleteTimeout) {
                    clearTimeout(autocompleteTimeout);
                }

                // Debounce the search
                autocompleteTimeout = setTimeout(() => {
                    if (searchText.length > 0) {
                        fetchPlaceholders(searchText);
                    } else {
                        showAutocomplete();
                    }
                }, 300);
            } else {
                hideAutocomplete();
            }
        }

        function handleTextareaKeydown(event) {
            const dropdown = document.getElementById('autocomplete-dropdown');
            if (dropdown.style.display !== 'block') return;

            const items = dropdown.querySelectorAll('.autocomplete-item');

            switch (event.key) {
                case 'ArrowDown':
                    event.preventDefault();
                    selectedIndex = Math.min(selectedIndex + 1, items.length - 1);
                    updateSelection(items);
                    break;
                case 'ArrowUp':
                    event.preventDefault();
                    selectedIndex = Math.max(selectedIndex - 1, 0);
                    updateSelection(items);
                    break;
                case 'Enter':
                    if (selectedIndex >= 0 && selectedIndex < items.length) {
                        event.preventDefault();
                        const selectedItem = items[selectedIndex];
                        insertParameter(selectedItem.dataset.parameter);
                    }
                    break;
                case 'Escape':
                    hideAutocomplete();
                    break;
            }
        }

        function showAutocomplete() {
            if (!currentTextarea || placeholders.length === 0) return;

            const dropdown = document.getElementById('autocomplete-dropdown');
            dropdown.innerHTML = '';

            // Get current search text
            const cursorPos = currentTextarea.selectionStart;
            const text = currentTextarea.value;
            const beforeCursor = text.substring(0, cursorPos);
            const lastBracketIndex = beforeCursor.lastIndexOf('[');
            const searchText = beforeCursor.substring(lastBracketIndex + 1).toLowerCase();

            // Filter placeholders
            const filtered = placeholders.filter(p =>
                p.parameter.toLowerCase().includes(searchText)
            );

            if (filtered.length === 0) {
                dropdown.innerHTML = '<div class="autocomplete-hint">No matching parameters found</div>';
            } else {
                filtered.forEach((placeholder, index) => {
                    const item = document.createElement('div');
                    item.className = 'autocomplete-item';
                    if (index === selectedIndex) {
                        item.classList.add('selected');
                    }
                    item.dataset.parameter = placeholder.parameter;

                    const paramDiv = document.createElement('div');
                    paramDiv.className = 'parameter';
                    paramDiv.textContent = '[' + placeholder.parameter + ']';

                    const codesDiv = document.createElement('div');
                    codesDiv.className = 'codes';
                    if (placeholder.codes) {
                        const codes = placeholder.codes.split(',').slice(0, 3).join(', ');
                        codesDiv.textContent = 'Codes: ' + codes + (placeholder.codes.split(',').length > 3 ? '...' : '');
                    }

                    item.appendChild(paramDiv);
                    if (placeholder.codes) {
                        item.appendChild(codesDiv);
                    }

                    item.addEventListener('click', () => insertParameter(placeholder.parameter));
                    item.addEventListener('mouseenter', () => {
                        selectedIndex = index;
                        updateSelection(dropdown.querySelectorAll('.autocomplete-item'));
                    });

                    dropdown.appendChild(item);
                });

                // Add hint at bottom
                const hint = document.createElement('div');
                hint.className = 'autocomplete-hint';
                hint.textContent = 'Use ↑↓ arrows and Enter to select';
                dropdown.appendChild(hint);
            }

            // Position the dropdown
            const rect = currentTextarea.getBoundingClientRect();
            const textareaStyles = window.getComputedStyle(currentTextarea);
            const lineHeight = parseInt(textareaStyles.lineHeight) || 20;

            // Estimate cursor position (simplified)
            const lines = text.substring(0, cursorPos).split('\n');
            const currentLine = lines.length;
            const offsetY = Math.min(currentLine * lineHeight, currentTextarea.scrollHeight);

            dropdown.style.left = rect.left + 'px';
            dropdown.style.top = (rect.top + offsetY + 20) + 'px';
            dropdown.style.display = 'block';

            // Reset selection
            selectedIndex = 0;
            updateSelection(dropdown.querySelectorAll('.autocomplete-item'));
        }

        function hideAutocomplete() {
            const dropdown = document.getElementById('autocomplete-dropdown');
            dropdown.style.display = 'none';
            selectedIndex = -1;
        }

        function updateSelection(items) {
            items.forEach((item, index) => {
                if (index === selectedIndex) {
                    item.classList.add('selected');
                    item.scrollIntoView({ block: 'nearest' });
                } else {
                    item.classList.remove('selected');
                }
            });
        }

        function insertParameter(parameter) {
            if (!currentTextarea) return;

            const cursorPos = currentTextarea.selectionStart;
            const text = currentTextarea.value;
            const beforeCursor = text.substring(0, cursorPos);
            const afterCursor = text.substring(cursorPos);
            const lastBracketIndex = beforeCursor.lastIndexOf('[');

            // Replace from the last '[' to cursor with the full parameter
            const newText = beforeCursor.substring(0, lastBracketIndex) +
                '[' + parameter + ']' +
                afterCursor;

            // Fix any double brackets that might have been created
            const fixedText = newText.replace(/\]\]/g, ']');

            currentTextarea.value = fixedText;

            // Set cursor position after the inserted parameter
            // Adjust position if we fixed double brackets
            const positionAdjustment = newText.length - fixedText.length;
            const newCursorPos = lastBracketIndex + parameter.length + 2 - positionAdjustment;
            currentTextarea.setSelectionRange(newCursorPos, newCursorPos);
            currentTextarea.focus();

            hideAutocomplete();
        }

        // Original functions
        function insertPlaceholder(placeholder) {
            const valueExpr = document.getElementById('segment_value_expr');
            if (valueExpr) {
                const cursorPos = valueExpr.selectionStart;
                const textBefore = valueExpr.value.substring(0, cursorPos);
                const textAfter = valueExpr.value.substring(valueExpr.selectionEnd, valueExpr.value.length);
                valueExpr.value = textBefore + placeholder + textAfter;
                valueExpr.focus();
                valueExpr.setSelectionRange(cursorPos + placeholder.length, cursorPos + placeholder.length);
            }
        }

        function loadExample(exampleId) {
            const examples = <?php echo json_encode(getSQLExamples()); ?>;
            const example = examples.find(ex => ex.id == exampleId);

            if (example) {
                document.getElementById('segment_value_expr').value = example.value_expr;
                if (example.dt_expr && document.getElementById('segment_dt_expr')) {
                    document.getElementById('segment_dt_expr').value = example.dt_expr;
                }
            }
        }

        function clearExpressions() {
            if (confirm('Clear all expressions? This cannot be undone.')) {
                document.getElementById('segment_value_expr').value = '';
                if (document.getElementById('segment_dt_expr')) {
                    document.getElementById('segment_dt_expr').value = '';
                }
            }
        }

        function duplicateSegment(segmentId) {
            const newTitle = prompt('Enter title for the duplicated segment:');
            if (!newTitle) return;

            const formData = new FormData();
            formData.append('segment_id', segmentId);
            formData.append('new_title', newTitle);

            fetch('?action=duplicate_segment', {
                method: 'POST',
                body: formData
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('✅ Segment duplicated successfully!');
                        window.location.href = '?action=edit&segment_id=' + data.new_segment_id;
                    } else {
                        alert('❌ Failed to duplicate: ' + (data.error || 'Unknown error'));
                    }
                })
                .catch(error => {
                    alert('❌ Error duplicating segment');
                });
        }

        function testSegmentWithDashboard(segmentId) {
            const dashboardSelect = document.getElementById('test-dashboard');
            const cohortSize = document.getElementById('cohort-size');
            const resultsDiv = document.getElementById('test-results');

            if (!dashboardSelect.value) {
                alert('⚠️ Please select a dashboard first.');
                return;
            }

            // Show loading
            resultsDiv.style.display = 'block';
            resultsDiv.innerHTML = '<div class="loading">🔄 Testing segment against dashboard cohort...</div>';

            const formData = new FormData();
            formData.append('segment_id', segmentId);
            formData.append('dashboard_id', dashboardSelect.value);
            formData.append('cohort_size', cohortSize.value);

            fetch('?action=test_segment_with_dashboard', {
                method: 'POST',
                body: formData
            })
                .then(response => {
                    // Get response as text first
                    return response.text();
                })
                .then(text => {
                    // The response should be pure JSON, but let's clean it just in case
                    let cleanJson = text.trim();

                    // If there's any HTML mixed in, try to extract just the JSON part
                    if (cleanJson.startsWith('{"') && cleanJson.includes('}')) {
                        // Find the last complete JSON object
                        let lastBrace = cleanJson.lastIndexOf('}');
                        if (lastBrace > 0) {
                            cleanJson = cleanJson.substring(0, lastBrace + 1);
                        }
                    }

                    try {
                        const data = JSON.parse(cleanJson);
                        console.log('✅ Successfully parsed JSON:', data);

                        if (data.success) {
                            displayTestResults(data);
                        } else {
                            resultsDiv.innerHTML = '<div class="error">❌ Test failed: ' + (data.error || 'Unknown error') + '</div>';
                        }
                    } catch (jsonError) {
                        console.error('❌ JSON Parse Error:', jsonError);
                        console.log('Raw response:', text);

                        resultsDiv.innerHTML = `
                <div class="error">
                    <h4>❌ JSON Parse Error</h4>
                    <p><strong>Error:</strong> ${jsonError.message}</p>
                    <details>
                        <summary>Show raw response</summary>
                        <pre style="background: #f8f9fa; padding: 10px; border-radius: 4px; max-height: 300px; overflow-y: auto; font-size: 11px;">${escapeHtml(text)}</pre>
                    </details>
                </div>
            `;
                    }
                })
                .catch(error => {
                    console.error('❌ Fetch Error:', error);
                    resultsDiv.innerHTML = '<div class="error">❌ Network error: ' + error.message + '</div>';
                });
        }

        function escapeHtml(text) {
            if (text === null || text === undefined) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function showDashboardInfo() {
            const dashboardSelect = document.getElementById('test-dashboard');
            const dashboardInfo = document.getElementById('dashboard-info');

            if (!dashboardSelect || !dashboardInfo) return;

            if (!dashboardSelect.value) {
                dashboardInfo.style.display = 'none';
                return;
            }

            const selectedOption = dashboardSelect.options[dashboardSelect.selectedIndex];
            const dashboardSql = selectedOption.getAttribute('data-sql');
            const columnTitle = selectedOption.getAttribute('data-column-title');

            dashboardInfo.innerHTML =
                '<strong>First Column:</strong> ' + columnTitle + '<br>' +
                '<strong>Patient Cohort SQL:</strong><br>' +
                '<code style="font-size: 11px; display: block; background: #f8f9fa; padding: 5px; margin-top: 5px; border-radius: 3px;">' +
                dashboardSql +
                '</code>';
            dashboardInfo.style.display = 'block';
        }

        function filterSegments() {
            const searchInput = document.getElementById('searchInput');
            const searchTerm = searchInput.value.toLowerCase();
            const segmentItems = document.querySelectorAll('.segment-item');
            const searchResults = document.getElementById('search-results');

            let visibleCount = 0;
            let totalCount = segmentItems.length;

            segmentItems.forEach(item => {
                const searchData = item.getAttribute('data-search');

                if (searchData && searchData.includes(searchTerm)) {
                    item.classList.remove('hidden');
                    visibleCount++;
                } else {
                    item.classList.add('hidden');
                }
            });

            // Update search results counter
            if (searchTerm.trim() === '') {
                searchResults.textContent = '';
            } else {
                searchResults.textContent = `Showing ${visibleCount} of ${totalCount} segments`;

                // Highlight search matches (simple highlighting)
                if (searchTerm.length > 2) {
                    segmentItems.forEach(item => {
                        if (!item.classList.contains('hidden')) {
                            highlightSearchTerms(item, searchTerm);
                        }
                    });
                }
            }
        }

        function highlightSearchTerms(element, searchTerm) {
            // Simple highlighting - can be enhanced further
            const textElements = element.querySelectorAll('h4, p');
            textElements.forEach(textEl => {
                if (textEl.textContent.toLowerCase().includes(searchTerm)) {
                    // Add subtle highlighting by adjusting opacity or background
                    textEl.style.backgroundColor = '#fff3cd';
                    setTimeout(() => {
                        textEl.style.backgroundColor = '';
                    }, 2000);
                }
            });
        }

        // Clear search on page load
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.value = '';
            }
        });

        function formatSQL(textareaId, event) {
            const textarea = document.getElementById(textareaId);
            if (!textarea) return;

            let sql = textarea.value.trim();
            if (!sql) return;

            // Basic SQL formatting
            sql = sql
                // Add line breaks before major keywords
                .replace(/\b(SELECT|FROM|WHERE|JOIN|LEFT JOIN|RIGHT JOIN|INNER JOIN|ORDER BY|GROUP BY|HAVING|UNION|AND|OR)\b/gi, '\n$1')
                // Format parentheses
                .replace(/\(\s*/g, '(\n    ')
                .replace(/\s*\)/g, '\n)')
                // Clean up extra whitespace
                .replace(/\n\s*\n/g, '\n')
                .replace(/^\s+/gm, function (match) {
                    return '    '.repeat(Math.max(0, Math.floor(match.length / 4)));
                })
                // Capitalize SQL keywords
                .replace(/\b(select|from|where|join|left|right|inner|order|group|by|having|union|and|or|in|not|null|is|as|on|distinct|max|min|count|sum|avg|case|when|then|else|end)\b/gi, function (match) {
                    return match.toUpperCase();
                })
                .trim();

            textarea.value = sql;

            // Show feedback
            const button = event ? event.target : null;
            if (button) {
                const originalText = button.innerHTML;
                button.innerHTML = '✓ Formatted';
                button.style.background = '#28a745';
                setTimeout(() => {
                    button.innerHTML = originalText;
                    button.style.background = '#17a2b8';
                }, 1500);
            }
        }
        // SQL Assistant Functions
        function openSQLAssistant() {
            document.getElementById('sqlAssistantModal').style.display = 'block';
        }

        function closeSQLAssistant() {
            document.getElementById('sqlAssistantModal').style.display = 'none';
        }

        function applySQLFromAssistant() {
            // This will be implemented when the assistant functionality is created
            alert('SQL Assistant functionality will be implemented next. For now, please use the examples or write SQL manually.');
            closeSQLAssistant();
        }

        // Close modal when clicking outside of it
        window.onclick = function (event) {
            var modal = document.getElementById('sqlAssistantModal');
            if (event.target == modal) {
                closeSQLAssistant();
            }
        }        
    </script>
    <!-- SQL Assistant Modal -->
    <div id="sqlAssistantModal"
        style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5);">
        <div
            style="background-color: #fefefe; margin: 3% auto; padding: 0; border: 1px solid #888; width: 90%; max-width: 900px; border-radius: 8px; max-height: 90vh; overflow: hidden; display: flex; flex-direction: column;">
            <!-- Header -->
            <div
                style="background: linear-gradient(135deg, #28a745, #20c997); color: white; padding: 20px; border-radius: 8px 8px 0 0;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <h3 style="margin: 0; font-size: 24px;">🤖 SQL Assistant</h3>
                        <p style="margin: 5px 0 0 0; opacity: 0.9;">Generate SQL expressions for clinical data retrieval
                        </p>
                    </div>
                    <button onclick="closeSQLAssistant()"
                        style="background: rgba(255,255,255,0.2); border: none; font-size: 24px; cursor: pointer; color: white; width: 40px; height: 40px; border-radius: 20px; display: flex; align-items: center; justify-content: center;">&times;</button>
                </div>
            </div>

            <!-- Content -->
            <div style="flex: 1; overflow-y: auto; padding: 30px;">
                <form id="sqlAssistantForm">
                    <!-- Step 1: Parameter Selection -->
                    <div class="form-section">
                        <h4 style="color: #28a745; margin-bottom: 15px; display: flex; align-items: center;">
                            <span
                                style="background: #28a745; color: white; width: 24px; height: 24px; border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-right: 10px; font-size: 14px;">1</span>
                            Select Clinical Parameter
                        </h4>

                        <div style="margin-bottom: 20px;">
                            <label style="display: block; margin-bottom: 8px; font-weight: bold;">Search for
                                Parameter:</label>
                            <div style="position: relative;">
                                <input type="text" id="parameterSearch"
                                    placeholder="Type to search parameters (e.g., troponin, creatinine, hemoglobin)..."
                                    style="width: 100%; padding: 12px; border: 2px solid #ddd; border-radius: 6px; font-size: 14px; box-sizing: border-box;"
                                    onkeyup="searchParameters()" />
                                <div id="parameterDropdown"
                                    style="display: none; position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #ddd; border-top: none; border-radius: 0 0 6px 6px; max-height: 200px; overflow-y: auto; z-index: 1001; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                                </div>
                            </div>
                        </div>

                        <div id="selectedParameterDisplay"
                            style="display: none; background: #e8f5e8; padding: 15px; border-radius: 6px; border-left: 4px solid #28a745;">
                            <div style="display: flex; align-items: center; margin-bottom: 10px;">
                                <strong style="color: #28a745;">Selected Parameter:</strong>
                                <span id="selectedParameterName" style="margin-left: 10px; font-weight: bold;"></span>
                                <button type="button" onclick="clearParameterSelection()"
                                    style="margin-left: auto; background: #dc3545; color: white; border: none; padding: 4px 8px; border-radius: 4px; font-size: 12px; cursor: pointer;">Change</button>
                            </div>
                            <div>
                                <strong>Codes:</strong> <span id="selectedParameterCodes"
                                    style="font-family: monospace; font-size: 12px; color: #666;"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: Query Type Selection -->
                    <div class="form-section" id="queryTypeSection" style="display: none;">
                        <h4 style="color: #28a745; margin-bottom: 15px; display: flex; align-items: center;">
                            <span
                                style="background: #28a745; color: white; width: 24px; height: 24px; border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-right: 10px; font-size: 14px;">2</span>
                            Choose Query Type
                        </h4>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                            <!-- Most Recent Options -->
                            <div>
                                <h5 style="color: #007bff; margin-bottom: 10px;">📅 Most Recent</h5>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="most_recent_admission"
                                        style="margin-right: 8px;">
                                    Most recent this admission
                                </label>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="most_recent_admission_days"
                                        style="margin-right: 8px;">
                                    Most recent this admission within
                                    <input type="number" id="mostRecentDays" step="0.1" min="0" placeholder="days"
                                        style="width: 80px; margin: 0 5px; padding: 4px; border: 1px solid #ddd; border-radius: 3px;"
                                        disabled>
                                    days
                                </label>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="most_recent_prior"
                                        style="margin-right: 8px;">
                                    Most recent prior to this admission
                                </label>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="most_recent_prior_days"
                                        style="margin-right: 8px;">
                                    Most recent prior to admission within
                                    <input type="number" id="mostRecentPriorDays" step="0.1" min="0" placeholder="days"
                                        style="width: 80px; margin: 0 5px; padding: 4px; border: 1px solid #ddd; border-radius: 3px;"
                                        disabled>
                                    days
                                </label>
                            </div>

                            <!-- First and Extreme Values -->
                            <div>
                                <h5 style="color: #dc3545; margin-bottom: 10px;">🎯 First & Extreme Values</h5>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="first_admission"
                                        style="margin-right: 8px;">
                                    First result during admission
                                </label>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="first_admission_days"
                                        style="margin-right: 8px;">
                                    First result within
                                    <input type="number" id="firstAdmissionDays" step="0.1" min="0" placeholder="days"
                                        style="width: 80px; margin: 0 5px; padding: 4px; border: 1px solid #ddd; border-radius: 3px;"
                                        disabled>
                                    days of admission
                                </label>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="highest_admission"
                                        style="margin-right: 8px;">
                                    Highest this admission
                                </label>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="lowest_admission"
                                        style="margin-right: 8px;">
                                    Lowest this admission
                                </label>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="highest_days"
                                        style="margin-right: 8px;">
                                    Highest in past
                                    <input type="number" id="highestDays" step="0.1" min="0" placeholder="days"
                                        style="width: 80px; margin: 0 5px; padding: 4px; border: 1px solid #ddd; border-radius: 3px;"
                                        disabled>
                                    days
                                </label>
                                <label style="display: block; margin-bottom: 8px; cursor: pointer;">
                                    <input type="radio" name="queryType" value="lowest_days" style="margin-right: 8px;">
                                    Lowest in past
                                    <input type="number" id="lowestDays" step="0.1" min="0" placeholder="days"
                                        style="width: 80px; margin: 0 5px; padding: 4px; border: 1px solid #ddd; border-radius: 3px;"
                                        disabled>
                                    days
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Generated SQL Preview -->
                    <div class="form-section" id="sqlPreviewSection" style="display: none;">
                        <h4 style="color: #28a745; margin-bottom: 15px; display: flex; align-items: center;">
                            <span
                                style="background: #28a745; color: white; width: 24px; height: 24px; border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-right: 10px; font-size: 14px;">3</span>
                            Generated SQL Expression
                        </h4>

                        <div style="background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 6px; padding: 15px;">
                            <div
                                style="display: flex; justify-content: between; align-items: center; margin-bottom: 10px;">
                                <strong>SQL Expression:</strong>
                                <button type="button" onclick="copyToClipboard()"
                                    style="background: #17a2b8; color: white; border: none; padding: 4px 8px; border-radius: 4px; font-size: 12px; cursor: pointer; margin-left: auto;">📋
                                    Copy</button>
                            </div>
                            <textarea id="generatedSQL" readonly
                                style="width: 100%; height: 120px; font-family: 'Courier New', monospace; font-size: 12px; border: 1px solid #ddd; border-radius: 4px; padding: 10px; background: white; resize: vertical;"></textarea>
                            <div style="margin-top: 10px; font-size: 12px; color: #666;">
                                <strong>Note:</strong> This expression will be inserted into your Value Expression
                                field. You can modify it as needed.
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Footer -->
            <div
                style="background: #f8f9fa; padding: 20px; border-top: 1px solid #dee2e6; display: flex; justify-content: space-between; align-items: center;">
                <div style="font-size: 12px; color: #666;">
                    💡 Tip: Select a parameter and query type to generate SQL
                </div>
                <div>
                    <button type="button" onclick="closeSQLAssistant()"
                        style="background: #6c757d; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; margin-right: 10px;">Cancel</button>
                    <button type="button" id="applySQLButton" onclick="applySQLFromAssistant()" disabled
                        style="background: #28a745; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer;">Apply
                        to Expression</button>
                </div>
            </div>
        </div>
    </div>
</body>

</html>