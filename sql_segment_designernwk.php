<?php
/**
 * SQL Segment Designer with Enhanced Parameter Dropdown and SQL Assistant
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
if (in_array($action, ['test_segment', 'duplicate_segment', 'test_segment_with_dashboard', 'get_placeholders', 'get_cerner_parameters'])) {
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

        $sql = "SELECT id, title, segment_value_expr as value_expr, segment_dt_expr as dt_expr FROM sql_segments WHERE id != ? order by when_created desc LIMIT 40";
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

function displayOracleConnectionStatus()
{
    echo "<div style='background-color: #f8f9fa; padding: 10px; border-radius: 4px; margin-bottom: 20px; border-left: 4px solid #007bff;'>";
    echo "<strong>🗄️ Oracle Connection Status:</strong> ";

    try {
        $test_result = getSingleValueOracle("SELECT SYSDATE FROM dual");
        if ($test_result) {
            echo "<span style='color: #28a745; font-weight: bold;'>✅ Connected</span> ";
            echo "<small>(Test query successful: " . htmlspecialchars($test_result) . ")</small>";
        } else {
            echo "<span style='color: #dc3545; font-weight: bold;'>❌ Query Failed</span>";
        }
    } catch (Exception $e) {
        echo "<span style='color: #dc3545; font-weight: bold;'>❌ Connection Failed</span> ";
        echo "<small>(" . htmlspecialchars($e->getMessage()) . ")</small>";
    }

    echo "</div>";
}

function handleAjaxRequest($action)
{
    header('Content-Type: application/json');

    try {
        switch ($action) {
            case 'get_placeholders':
                getPlaceholdersAjax();
                break;
            case 'get_cerner_parameters':
                getCernerParametersAjax();
                break;
            case 'test_segment':
                testSegmentAjax();
                break;
            case 'duplicate_segment':
                duplicateSegmentAjax();
                break;
            case 'test_segment_with_dashboard':
                testSegmentWithDashboardAjax();
                break;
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

function testSegmentWithDashboardAjax()
{
    $segment_id = $_POST['segment_id'] ?? null;
    $dashboard_id = $_POST['dashboard_id'] ?? null;
    $cohort_size = $_POST['cohort_size'] ?? 5;

    if (!$segment_id || !$dashboard_id) {
        echo json_encode(['success' => false, 'error' => 'Segment ID and Dashboard ID required']);
        return;
    }

    // This would be implemented to test segments against specific dashboards
    echo json_encode(['success' => false, 'error' => 'Function not fully implemented yet']);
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

function handleSegmentDelete($segment_id)
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
        $sql = "DELETE FROM sql_segments WHERE id = ?";
        $result = executeSQLite($sql, [$segment_id]);

        if ($result) {
            echo "<div class='success'>✅ Segment deleted successfully!</div>";
            echo "<script>setTimeout(() => window.location.href = '?action=list', 1500);</script>";
        } else {
            echo "<div class='error'>❌ Failed to delete segment.</div>";
        }
        return;
    }

    $segment = getSegmentById($segment_id);
    if (!$segment) {
        echo "<div class='error'>Segment not found.</div>";
        return;
    }

    echo "<h2>🗑️ Delete SQL Segment</h2>";
    echo "<div class='warning' style='background-color: #fff3cd; color: #856404; padding: 15px; border: 1px solid #ffeaa7; border-radius: 4px; margin: 15px 0;'>";
    echo "<h4>⚠️ Confirm Deletion</h4>";
    echo "<p>Are you sure you want to delete the segment: <strong>" . htmlspecialchars($segment['title']) . "</strong>?</p>";
    echo "<p>This action cannot be undone.</p>";
    echo "<form method='POST'>";
    echo "<button type='submit' name='confirm_delete' value='1' class='delete' style='background-color: #dc3545; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; margin-right: 10px;'>🗑️ Yes, Delete</button>";
    echo "<a href='?action=list' style='background-color: #6c757d; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px;'>Cancel</a>";
    echo "</form>";
    echo "</div>";
}

function showSegmentForm($segment = null, $preserve_title = null, $preserve_description = null, $preserve_value_expr = null, $preserve_dt_expr = null)
{
    $title = $preserve_title !== null ? $preserve_title : ($segment['title'] ?? '');
    $description = $preserve_description !== null ? $preserve_description : ($segment['DESCRIPTION'] ?? '');
    $segment_value_expr = $preserve_value_expr !== null ? $preserve_value_expr : ($segment['segment_value_expr'] ?? '');
    $segment_dt_expr = $preserve_dt_expr !== null ? $preserve_dt_expr : ($segment['segment_dt_expr'] ?? '');
    $is_edit = !empty($segment);

    $form_title = $is_edit ? "✏️ Edit Segment Configuration" : "➕ New Segment Configuration";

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

    // Add SQL Assistant button next to examples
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

    echo "<form method='POST'>";
    echo "<input type='hidden' name='action' value='test_with_dashboard'>";
    echo "<div style='display: flex; gap: 15px; align-items: end; margin-bottom: 15px;'>";

    echo "<div style='flex: 1;'>";
    echo "<label for='dashboard_id'><strong>Select Dashboard:</strong></label>";
    echo "<select name='dashboard_id' id='dashboard_id' style='width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;'>";
    echo "<option value=''>-- Choose Dashboard --</option>";
    foreach ($dashboards as $dashboard) {
        echo "<option value='{$dashboard['id']}'>" . htmlspecialchars($dashboard['title']) . "</option>";
    }
    echo "</select>";
    echo "</div>";

    echo "<div>";
    echo "<label for='cohort_size'><strong>Cohort Size:</strong></label>";
    echo "<input type='number' name='cohort_size' id='cohort_size' value='5' min='1' max='20' style='width: 80px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;'>";
    echo "</div>";

    echo "<div>";
    echo "<button type='submit' style='background: #28a745; color: white; border: none; padding: 10px 16px; border-radius: 4px; cursor: pointer; font-weight: bold;'>🧪 Test Segment</button>";
    echo "</div>";

    echo "</div>";
    echo "</form>";
}

// MAIN EXECUTION LOGIC
try {
    switch ($action) {
        case 'create':
            echo "<h2>➕ Create New SQL Segment</h2>";
            handleSegmentCreateNew();
            break;

        case 'edit':
            handleSegmentEdit($segment_id);
            break;

        case 'delete':
            handleSegmentDelete($segment_id);
            break;

        case 'list':
        default:
            showSegmentList();
            break;
    }
} catch (Exception $e) {
    echo "<div class='error'>❌ <strong>Application Error:</strong> " . htmlspecialchars($e->getMessage()) . "</div>";
    if (error_reporting() & E_ALL) {
        echo "<div style='background-color: #f8f9fa; padding: 10px; border-radius: 4px; margin: 10px 0; font-family: monospace; font-size: 12px;'>";
        echo "<strong>Debug Info:</strong><br>";
        echo htmlspecialchars($e->getTraceAsString());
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

        button.success {
            background-color: #28a745;
        }

        button.success:hover {
            background-color: #218838;
        }

        button.delete {
            background-color: #dc3545;
        }

        button.delete:hover {
            background-color: #c82333;
        }

        .sql-textarea {
            font-family: 'Courier New', monospace;
        }

        /* Status badges */
        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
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
            color: #383d41;
        }

        /* Alert styles */
        .error {
            background-color: #f8d7da;
            color: #721c24;
            padding: 15px;
            border: 1px solid #f5c6cb;
            border-radius: 4px;
            margin: 15px 0;
        }

        .success {
            background-color: #d4edda;
            color: #155724;
            padding: 15px;
            border: 1px solid #c3e6cb;
            border-radius: 4px;
            margin: 15px 0;
        }

        .warning {
            background-color: #fff3cd;
            color: #856404;
            padding: 15px;
            border: 1px solid #ffeaa7;
            border-radius: 4px;
            margin: 15px 0;
        }

        .info {
            background-color: #d1ecf1;
            color: #0c5460;
            padding: 15px;
            border: 1px solid #bee5eb;
            border-radius: 4px;
            margin: 15px 0;
        }

        /* Segment list styles */
        .segment-list {
            display: grid;
            gap: 15px;
        }

        .segment-item {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            background: #f8f9fa;
            padding: 15px;
            border-radius: 6px;
            border: 1px solid #dee2e6;
            transition: box-shadow 0.2s ease;
        }

        .segment-item:hover {
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .segment-item.hidden {
            display: none;
        }

        .segment-info {
            flex: 1;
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

        /* SQL Assistant Modal Styles */
        .form-section {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }

        .form-section:last-child {
            border-bottom: none;
        }

        #sqlAssistantModal input[type="radio"]:checked+label,
        #sqlAssistantModal label:has(input[type="radio"]:checked) {
            color: #28a745;
            font-weight: bold;
        }

        #sqlAssistantModal input[type="radio"]:checked {
            accent-color: #28a745;
        }

        .parameter-item {
            padding: 10px;
            cursor: pointer;
            border-bottom: 1px solid #f0f0f0;
            transition: background-color 0.2s;
        }

        .parameter-item:hover {
            background-color: #f8f9fa;
        }

        .parameter-item:last-child {
            border-bottom: none;
        }

        .parameter-name {
            font-weight: bold;
            color: #007bff;
            margin-bottom: 2px;
        }

        .parameter-codes {
            font-size: 11px;
            color: #666;
            font-family: monospace;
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
        </div>

        <!-- Main Content -->
        <?php
        // Main content is output by the switch statement above
        ?>
    </div>

    <!-- Enhanced SQL Assistant Modal -->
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
    <script>
        // Global variables for SQL Assistant
        let selectedParameter = null;
        let searchTimeout = null;

        // SQL Assistant Functions
        function openSQLAssistant() {
            document.getElementById('sqlAssistantModal').style.display = 'block';
            // Load initial parameters
            searchParameters();
            // Focus on search input
            setTimeout(() => {
                document.getElementById('parameterSearch').focus();
            }, 100);
        }

        function closeSQLAssistant() {
            document.getElementById('sqlAssistantModal').style.display = 'none';
            // Reset form
            resetSQLAssistantForm();
        }

        function resetSQLAssistantForm() {
            selectedParameter = null;
            document.getElementById('parameterSearch').value = '';
            document.getElementById('selectedParameterDisplay').style.display = 'none';
            document.getElementById('queryTypeSection').style.display = 'none';
            document.getElementById('sqlPreviewSection').style.display = 'none';
            document.getElementById('parameterDropdown').style.display = 'none';

            // Clear radio buttons
            const radios = document.querySelectorAll('input[name="queryType"]');
            radios.forEach(radio => {
                radio.checked = false;
                radio.onchange = null;
            });

            // Clear and disable number inputs
            const numberInputs = ['mostRecentDays', 'mostRecentPriorDays', 'firstAdmissionDays', 'highestDays', 'lowestDays'];
            numberInputs.forEach(id => {
                const input = document.getElementById(id);
                input.value = '';
                input.disabled = true;
            });

            document.getElementById('applySQLButton').disabled = true;
        }

        function searchParameters() {
            const searchTerm = document.getElementById('parameterSearch').value;

            // Clear previous timeout
            if (searchTimeout) {
                clearTimeout(searchTimeout);
            }

            // Debounce search
            searchTimeout = setTimeout(() => {
                fetch(`?action=get_cerner_parameters&search=${encodeURIComponent(searchTerm)}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            displayParameterDropdown(data.parameters);
                        } else {
                            console.error('Error loading parameters:', data.error);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                    });
            }, 300);
        }

        function displayParameterDropdown(parameters) {
            const dropdown = document.getElementById('parameterDropdown');

            if (parameters.length === 0) {
                dropdown.innerHTML = '<div style="padding: 10px; color: #666; text-align: center;">No parameters found</div>';
                dropdown.style.display = 'block';
                return;
            }

            let html = '';
            parameters.forEach(param => {
                const codesPreview = param.codes ?
                    (param.codes.length > 60 ? param.codes.substring(0, 60) + '...' : param.codes) :
                    'No codes available';

                html += `
                    <div class="parameter-item" onclick="selectParameter('${param.parameter}', '${param.codes || ''}')">
                        <div class="parameter-name">${param.parameter}</div>
                        <div class="parameter-codes">${codesPreview}</div>
                    </div>
                `;
            });

            dropdown.innerHTML = html;
            dropdown.style.display = 'block';
        }

        function selectParameter(parameter, codes) {
            selectedParameter = {
                name: parameter,
                codes: codes
            };

            // Update display
            document.getElementById('selectedParameterName').textContent = parameter;
            document.getElementById('selectedParameterCodes').textContent = codes || 'No codes available';
            document.getElementById('selectedParameterDisplay').style.display = 'block';
            document.getElementById('parameterDropdown').style.display = 'none';
            document.getElementById('parameterSearch').value = parameter;

            // Show query type section
            document.getElementById('queryTypeSection').style.display = 'block';

            // Setup radio button handlers
            setupQueryTypeHandlers();
        }

        function clearParameterSelection() {
            selectedParameter = null;
            document.getElementById('parameterSearch').value = '';
            document.getElementById('selectedParameterDisplay').style.display = 'none';
            document.getElementById('queryTypeSection').style.display = 'none';
            document.getElementById('sqlPreviewSection').style.display = 'none';
            document.getElementById('parameterDropdown').style.display = 'none';
            document.getElementById('applySQLButton').disabled = true;

            // Focus back on search
            document.getElementById('parameterSearch').focus();
        }

        function setupQueryTypeHandlers() {
            const radios = document.querySelectorAll('input[name="queryType"]');
            const numberInputs = {
                'most_recent_admission_days': 'mostRecentDays',
                'most_recent_prior_days': 'mostRecentPriorDays',
                'first_admission_days': 'firstAdmissionDays',
                'highest_days': 'highestDays',
                'lowest_days': 'lowestDays'
            };

            radios.forEach(radio => {
                radio.onchange = function () {
                    // Enable/disable associated number inputs
                    Object.keys(numberInputs).forEach(radioValue => {
                        const inputId = numberInputs[radioValue];
                        const input = document.getElementById(inputId);
                        input.disabled = (radioValue !== this.value);
                        if (radioValue !== this.value) {
                            input.value = '';
                        }
                    });

                    // Generate SQL if this radio button is selected
                    if (this.checked) {
                        generateSQL();
                    }
                };
            });

            // Add change handlers to number inputs
            Object.values(numberInputs).forEach(inputId => {
                const input = document.getElementById(inputId);
                input.onchange = function () {
                    const checkedRadio = document.querySelector('input[name="queryType"]:checked');
                    if (checkedRadio) {
                        generateSQL();
                    }
                };
            });
        }

        function generateSQL() {
            if (!selectedParameter) return;

            const checkedRadio = document.querySelector('input[name="queryType"]:checked');
            if (!checkedRadio) return;

            const queryType = checkedRadio.value;
            let sql = '';
            let days = '';

            // Get days value if needed
            const daysInputMap = {
                'most_recent_admission_days': 'mostRecentDays',
                'most_recent_prior_days': 'mostRecentPriorDays',
                'first_admission_days': 'firstAdmissionDays',
                'highest_days': 'highestDays',
                'lowest_days': 'lowestDays'
            };

            if (daysInputMap[queryType]) {
                const daysInput = document.getElementById(daysInputMap[queryType]);
                days = daysInput.value;
                if (!days) {
                    // Don't generate SQL if days are required but not provided
                    document.getElementById('sqlPreviewSection').style.display = 'none';
                    document.getElementById('applySQLButton').disabled = true;
                    return;
                }
            }

            // Generate placeholder SQL (you'll replace these with actual SQL)
            const parameter = selectedParameter.name;

            switch (queryType) {
                case 'most_recent_admission':
                    sql = `-- Most recent ${parameter} this admission\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND encntr_id = a.encntr_id)`;
                    break;
                case 'most_recent_admission_days':
                    sql = `-- Most recent ${parameter} this admission within ${days} days\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND encntr_id = a.encntr_id AND days_constraint = ${days})`;
                    break;
                case 'most_recent_prior':
                    sql = `-- Most recent ${parameter} prior to this admission\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND prior_to_admission = 1)`;
                    break;
                case 'most_recent_prior_days':
                    sql = `-- Most recent ${parameter} prior to admission within ${days} days\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND prior_to_admission = 1 AND days_constraint = ${days})`;
                    break;
                case 'first_admission':
                    sql = `-- First ${parameter} result during admission\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND encntr_id = a.encntr_id ORDER BY result_date)`;
                    break;
                case 'first_admission_days':
                    sql = `-- First ${parameter} result within ${days} days of admission\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND encntr_id = a.encntr_id AND days_from_admission <= ${days})`;
                    break;
                case 'highest_admission':
                    sql = `-- Highest ${parameter} this admission\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND encntr_id = a.encntr_id ORDER BY numeric_value DESC)`;
                    break;
                case 'lowest_admission':
                    sql = `-- Lowest ${parameter} this admission\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND encntr_id = a.encntr_id ORDER BY numeric_value ASC)`;
                    break;
                case 'highest_days':
                    sql = `-- Highest ${parameter} in past ${days} days\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND days_back <= ${days} ORDER BY numeric_value DESC)`;
                    break;
                case 'lowest_days':
                    sql = `-- Lowest ${parameter} in past ${days} days\n(SELECT /* SQL TO BE PROVIDED */ FROM clinical_data WHERE parameter IN [${parameter}] AND days_back <= ${days} ORDER BY numeric_value ASC)`;
                    break;
            }

            // Display the generated SQL
            document.getElementById('generatedSQL').value = sql;
            document.getElementById('sqlPreviewSection').style.display = 'block';
            document.getElementById('applySQLButton').disabled = false;
        }

        function copyToClipboard() {
            const textarea = document.getElementById('generatedSQL');
            textarea.select();
            document.execCommand('copy');

            // Show feedback
            const button = event.target;
            const originalText = button.innerHTML;
            button.innerHTML = '✓ Copied!';
            button.style.background = '#28a745';
            setTimeout(() => {
                button.innerHTML = originalText;
                button.style.background = '#17a2b8';
            }, 1500);
        }

        function applySQLFromAssistant() {
            const generatedSQL = document.getElementById('generatedSQL').value;
            if (!generatedSQL) {
                alert('No SQL generated to apply.');
                return;
            }

            // Insert into the main textarea
            const valueExpr = document.getElementById('segment_value_expr');
            if (valueExpr) {
                valueExpr.value = generatedSQL;
                valueExpr.focus();

                // Show success message
                alert('✅ SQL expression has been applied to the Value Expression field!');
                closeSQLAssistant();
            } else {
                alert('❌ Could not find the Value Expression field.');
            }
        }

        // Original functions from the existing file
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
                        window.location.reload();
                    } else {
                        alert('❌ Error: ' + (data.error || 'Unknown error'));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('❌ Error duplicating segment');
                });
        }

        function filterSegments() {
            const searchInput = document.getElementById('searchInput');
            const searchTerm = searchInput.value.toLowerCase();
            const segmentItems = document.querySelectorAll('.segment-item');
            const resultsDiv = document.getElementById('search-results');

            let visibleCount = 0;

            segmentItems.forEach(item => {
                const searchData = item.getAttribute('data-search');
                if (searchTerm === '' || searchData.includes(searchTerm)) {
                    item.classList.remove('hidden');
                    visibleCount++;

                    // Highlight matching text
                    if (searchTerm !== '') {
                        const textEl = item.querySelector('.segment-info');
                        if (textEl) {
                            // Simple highlighting - just change background temporarily
                            textEl.style.backgroundColor = '#fff3cd';
                            setTimeout(() => {
                                textEl.style.backgroundColor = '';
                            }, 2000);
                        }
                    }
                } else {
                    item.classList.add('hidden');
                }
            });

            // Update results count
            if (searchTerm === '') {
                resultsDiv.textContent = '';
            } else {
                resultsDiv.textContent = `Showing ${visibleCount} of ${segmentItems.length} segments`;
            }
        }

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

        // Clear search on page load
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.value = '';
            }
        });

        // Close modal when clicking outside
        window.onclick = function (event) {
            const modal = document.getElementById('sqlAssistantModal');
            if (event.target == modal) {
                closeSQLAssistant();
            }

            // Also close parameter dropdown when clicking outside
            const dropdown = document.getElementById('parameterDropdown');
            const searchInput = document.getElementById('parameterSearch');
            if (dropdown && !dropdown.contains(event.target) && event.target !== searchInput) {
                dropdown.style.display = 'none';
            }
        }
    </script>
</body>

</html>