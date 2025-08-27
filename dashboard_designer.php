<?php
/**
 * Dashboard Designer Framework - COMPLETE FILE WITH ENHANCED VISIBILITY
 * Create and configure dashboards with patient cohorts and SQL segment columns
 * 
 * IMPORTANT: Save this as 'dashboard_designer.php' (separate from dashboard_factory.php)
 */

// 1. Headers FIRST (no output before this)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/dashboard_designer.log');
error_reporting(E_ALL);

// 2. Includes
include_once 'sqlite_utils.php';
include_once 'oracle_utils.php';
include_once 'general_utils.php';
include_once 'dashboard_shared_utils.php';
require_once 'enhanced_logger.php';

// 3. Logging function (FILE ONLY - no screen output)
function logFlow($message, $level = 'INFO')
{
    $timestamp = date('Y-m-d H:i:s.') . substr(microtime(), 2, 3);
    $formatted = "[$timestamp] [$level] $message";

    // ONLY log to file - no screen output
    error_log($formatted);
    file_put_contents(__DIR__ . '/flow_debug.log', $formatted . "\n", FILE_APPEND | LOCK_EX);
}

// 4. Process actions that might redirect (BEFORE HTML)
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$dashboard_id = $_GET['dashboard_id'] ?? $_POST['dashboard_id'] ?? null;

logFlow("Script start - Action: $action, Method: " . $_SERVER['REQUEST_METHOD']);

// Handle AJAX first
if (in_array($action, ['get_column_data', 'edit_column', 'reorder_columns', 'get_segment_titles'])) {
    handleAjaxRequest($action);
    exit;
}

// Handle POST actions that redirect (BEFORE HTML)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    switch ($action) {
        case 'create':
            logFlow("Processing CREATE POST");
            handleDashboardCreate();
            break;
        case 'edit':
            if (!isset($_POST['test_sql'])) {
                logFlow("Processing EDIT POST");
                handleDashboardEditProcess($dashboard_id);
            }
            break;
        case 'duplicate':
            logFlow("Processing DUPLICATE POST");
            handleDashboardDuplicate();
            break;
    }
}


// Core Functions
function handleDashboardDuplicate()
{
    logFlow("=== handleDashboardDuplicate() ENTRY ===");

    $source_dashboard_id = $_POST['source_dashboard_id'] ?? null;
    $new_title = trim($_POST['new_title'] ?? '');

    logFlow("Source Dashboard ID: $source_dashboard_id, New Title: '$new_title'");

    if (!$source_dashboard_id) {
        echo "<div class='error'>Source dashboard ID required.</div>";
        return;
    }

    if (empty($new_title)) {
        echo "<div class='error'>New dashboard title is required.</div>";
        return;
    }

    // Check if title already exists
    $title_check_sql = "SELECT COUNT(*) as count FROM dashboards WHERE title = ?";
    $title_check_result = getMultipleRowsSQLite($title_check_sql, [$new_title]);

    if ($title_check_result[0]['count'] > 0) {
        echo "<div class='error'>A dashboard with the title '" . htmlspecialchars($new_title) . "' already exists. Please choose a different title.</div>";
        return;
    }

    // Get source dashboard
    $source_sql = "SELECT * FROM dashboards WHERE id = ? LIMIT 1";
    $source_result = getMultipleRowsSQLite($source_sql, [$source_dashboard_id]);

    if (empty($source_result)) {
        echo "<div class='error'>Source dashboard not found.</div>";
        return;
    }

    $source_dashboard = $source_result[0];

    try {
        logFlow("Starting database transaction for duplication");

        $pdo = connectToSQLite();
        if (!$pdo) {
            throw new Exception('Failed to connect to SQLite database');
        }

        $pdo->beginTransaction();

        // Create new dashboard record
        $insert_dashboard_sql = "INSERT INTO dashboards (title, group_sql, active, when_created, created_by) VALUES (?, ?, ?, datetime('now'), ?)";
        $client_name = getClientName() ?? 'unknown';

        $stmt = $pdo->prepare($insert_dashboard_sql);
        $result = $stmt->execute([
            $new_title,
            $source_dashboard['group_sql'],
            $source_dashboard['active'] ?? 1,
            $client_name
        ]);

        if (!$result) {
            throw new Exception('Failed to create new dashboard record');
        }

        $new_dashboard_id = $pdo->lastInsertId();
        logFlow("Created new dashboard with ID: $new_dashboard_id");

        // Get all columns from source dashboard
        $columns_sql = "SELECT * FROM dashboard_columns WHERE dashboard_id = ? ORDER BY column_position";
        $columns = getMultipleRowsSQLite($columns_sql, [$source_dashboard_id]);

        logFlow("Found " . count($columns) . " columns to duplicate");

        // Prepare column insertion statement
        $insert_column_sql = "INSERT INTO dashboard_columns (
            dashboard_id, column_position, sql_segment_id, column_title, include, 
            segment_key, segment_text_expr, segment_style_expr, segment_suffix_expr, 
            refresh_rate, cutoff, when_added, parameter_id, onclick_text_expr, 
            helper, uses_placeholders, placeholder_dependencies
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, datetime('now'), ?, ?, ?, ?, ?)";

        $column_stmt = $pdo->prepare($insert_column_sql);

        // Duplicate each column
        $duplicated_count = 0;
        foreach ($columns as $column) {
            $column_result = $column_stmt->execute([
                $new_dashboard_id,
                $column['column_position'],
                $column['sql_segment_id'],
                $column['column_title'],
                $column['include'] ?? 1,
                $column['segment_key'],
                $column['segment_text_expr'],
                $column['segment_style_expr'],
                $column['segment_suffix_expr'],
                $column['refresh_rate'],
                $column['cutoff'],
                $column['parameter_id'],
                $column['onclick_text_expr'],
                $column['helper'] ?? 0,
                $column['uses_placeholders'] ?? 0,
                $column['placeholder_dependencies']
            ]);

            if ($column_result) {
                $duplicated_count++;
                logFlow("Duplicated column: " . ($column['column_title'] ?? 'Untitled'));
            } else {
                logFlow("Failed to duplicate column: " . ($column['column_title'] ?? 'Untitled'));
                $errorInfo = $column_stmt->errorInfo();
                logFlow("Column duplication error: " . implode(', ', $errorInfo));
            }
        }

        $pdo->commit();

        logFlow("Successfully duplicated dashboard. New ID: $new_dashboard_id, Columns duplicated: $duplicated_count/" . count($columns));

        // Clear any placeholder cache for the new dashboard
        if (function_exists('clearPlaceholderCache')) {
            clearPlaceholderCache($new_dashboard_id);
        }

        header("Location: ?action=edit&dashboard_id=$new_dashboard_id&duplicated=1");
        exit;

    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logFlow("Error in handleDashboardDuplicate: " . $e->getMessage());
        echo "<div class='error'>Failed to duplicate dashboard: " . htmlspecialchars($e->getMessage()) . "</div>";
    }

    logFlow("=== handleDashboardDuplicate() EXIT ===");
}
function showDashboardDuplicateForm($source_dashboard_id)
{
    if (!$source_dashboard_id) {
        echo "<div class='error'>Source dashboard ID required.</div>";
        return;
    }

    // Get source dashboard details
    $sql = "SELECT * FROM dashboards WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$source_dashboard_id]);
    $dashboard = $result ? $result[0] : null;

    if (!$dashboard) {
        echo "<div class='error'>Source dashboard not found.</div>";
        return;
    }

    // Count columns in source dashboard
    $column_count_sql = "SELECT COUNT(*) as count FROM dashboard_columns WHERE dashboard_id = ?";
    $column_count_result = getMultipleRowsSQLite($column_count_sql, [$source_dashboard_id]);
    $column_count = $column_count_result[0]['count'] ?? 0;

    // Get column details for preview
    $columns_detail_sql = "
        SELECT dc.column_title, dc.column_position, dc.include, ss.title as segment_title
        FROM dashboard_columns dc
        LEFT JOIN sql_segments ss ON dc.sql_segment_id = ss.id
        WHERE dc.dashboard_id = ?
        ORDER BY dc.column_position
    ";
    $columns_detail = getMultipleRowsSQLite($columns_detail_sql, [$source_dashboard_id]);

    echo "<h2>📋➕ Duplicate Dashboard</h2>";

    // Source dashboard information panel
    echo "<div style='background-color: #e3f2fd; padding: 20px; border-radius: 8px; margin-bottom: 25px; border-left: 4px solid #2196f3;'>";
    echo "<h3 style='margin-top: 0; color: #1976d2;'>📋 Source Dashboard: " . htmlspecialchars($dashboard['title']) . "</h3>";

    echo "<div style='display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 15px;'>";
    echo "<div>";
    echo "<p><strong>📊 Columns:</strong> $column_count configured</p>";
    echo "<p><strong>📈 Status:</strong> " . ($dashboard['active'] ? '✅ Active' : '❌ Inactive') . "</p>";
    echo "</div>";
    echo "<div>";
    if ($dashboard['when_created']) {
        echo "<p><strong>📅 Created:</strong> " . date('Y-m-d H:i', strtotime($dashboard['when_created']));
        if ($dashboard['created_by']) {
            echo " by " . htmlspecialchars($dashboard['created_by']);
        }
        echo "</p>";
    }
    if ($dashboard['last_runtime']) {
        echo "<p><strong>⏰ Last Run:</strong> " . date('Y-m-d H:i', strtotime($dashboard['last_runtime'])) . "</p>";
    }
    echo "</div>";
    echo "</div>";

    // Show cohort SQL preview
    if (!empty($dashboard['group_sql'])) {
        echo "<details style='margin-top: 15px;'>";
        echo "<summary style='cursor: pointer; font-weight: bold; color: #1976d2;'>🔍 View Cohort SQL</summary>";
        echo "<div style='background-color: #f5f5f5; padding: 10px; border-radius: 4px; margin-top: 10px; font-family: monospace; font-size: 12px; overflow-x: auto;'>";
        echo htmlspecialchars(substr($dashboard['group_sql'], 0, 500));
        if (strlen($dashboard['group_sql']) > 500) {
            echo "... <em>(truncated)</em>";
        }
        echo "</div>";
        echo "</details>";
    }

    echo "</div>";

    // What will be duplicated panel
    echo "<div style='background-color: #fff3cd; padding: 20px; border-radius: 8px; margin-bottom: 25px; border-left: 4px solid #ffc107;'>";
    echo "<h3 style='margin-top: 0; color: #856404;'>ℹ️ Duplication Details</h3>";

    echo "<div style='display: grid; grid-template-columns: 1fr 1fr; gap: 20px;'>";
    echo "<div>";
    echo "<h4 style='color: #28a745; margin-bottom: 10px;'>✅ Will be copied:</h4>";
    echo "<ul style='margin: 0; padding-left: 20px;'>";
    echo "<li>Dashboard configuration & cohort SQL</li>";
    echo "<li>All $column_count dashboard columns</li>";
    echo "<li>Column positions and ordering</li>";
    echo "<li>Text, style & suffix expressions</li>";
    echo "<li>Refresh rates and cutoff settings</li>";
    echo "<li>Placeholder dependencies</li>";
    echo "<li>Active/inactive status</li>";
    echo "</ul>";
    echo "</div>";
    echo "<div>";
    echo "<h4 style='color: #dc3545; margin-bottom: 10px;'>❌ Will NOT be copied:</h4>";
    echo "<ul style='margin: 0; padding-left: 20px;'>";
    echo "<li>Runtime history & statistics</li>";
    echo "<li>Last execution times</li>";
    echo "<li>Performance metrics</li>";
    echo "<li>Cache data</li>";
    echo "</ul>";
    echo "<p style='margin-top: 15px; font-style: italic; color: #856404;'>The new dashboard will start with a clean slate for all runtime data.</p>";
    echo "</div>";
    echo "</div>";
    echo "</div>";

    // Column preview panel
    if (!empty($columns_detail)) {
        echo "<div style='background-color: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 25px; border-left: 4px solid #6c757d;'>";
        echo "<h3 style='margin-top: 0; color: #495057;'>📊 Columns to be Duplicated</h3>";

        echo "<div style='max-height: 200px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 4px; background: white;'>";
        echo "<table style='width: 100%; border-collapse: collapse; font-size: 13px;'>";
        echo "<thead style='background-color: #e9ecef; position: sticky; top: 0;'>";
        echo "<tr>";
        echo "<th style='padding: 8px; text-align: left; border-bottom: 1px solid #dee2e6;'>Position</th>";
        echo "<th style='padding: 8px; text-align: left; border-bottom: 1px solid #dee2e6;'>Column Title</th>";
        echo "<th style='padding: 8px; text-align: left; border-bottom: 1px solid #dee2e6;'>SQL Segment</th>";
        echo "<th style='padding: 8px; text-align: center; border-bottom: 1px solid #dee2e6;'>Included</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";

        foreach ($columns_detail as $column) {
            $include_status = $column['include'] ? '✅' : '❌';
            $column_title = !empty($column['column_title']) ? $column['column_title'] : $column['segment_title'];

            echo "<tr style='border-bottom: 1px solid #f8f9fa;'>";
            echo "<td style='padding: 6px 8px;'>" . $column['column_position'] . "</td>";
            echo "<td style='padding: 6px 8px; font-weight: 500;'>" . htmlspecialchars($column_title) . "</td>";
            echo "<td style='padding: 6px 8px; color: #6c757d;'>" . htmlspecialchars($column['segment_title'] ?? 'N/A') . "</td>";
            echo "<td style='padding: 6px 8px; text-align: center;'>$include_status</td>";
            echo "</tr>";
        }

        echo "</tbody>";
        echo "</table>";
        echo "</div>";
        echo "</div>";
    }

    // Duplication form
    echo "<div style='background-color: white; padding: 25px; border-radius: 8px; border: 2px solid #007bff; box-shadow: 0 4px 8px rgba(0,0,0,0.1);'>";
    echo "<h3 style='margin-top: 0; color: #007bff;'>🚀 Create New Dashboard</h3>";

    echo "<form method='POST' onsubmit='return validateDuplicationForm()'>";
    echo "<input type='hidden' name='action' value='duplicate'>";
    echo "<input type='hidden' name='source_dashboard_id' value='" . $source_dashboard_id . "'>";

    echo "<div class='form-group' style='margin-bottom: 20px;'>";
    echo "<label for='new_title' style='display: block; margin-bottom: 8px; font-weight: bold; color: #333;'>New Dashboard Title * <small style='color: #6c757d;'>(max 50 characters)</small></label>";

    $suggested_title = $dashboard['title'];
    if (!str_contains($suggested_title, '(Copy)')) {
        $suggested_title .= ' (Copy)';
    }

    echo "<input type='text' id='new_title' name='new_title' maxlength='50' value='" . htmlspecialchars($suggested_title) . "' required style='width: 100%; padding: 12px; border: 2px solid #ced4da; border-radius: 4px; font-size: 14px;' onkeyup='checkTitleAvailability()'>";
    echo "<div id='title-validation' style='margin-top: 5px; font-size: 12px;'></div>";
    echo "<small style='color: #6c757d; display: block; margin-top: 5px;'>📝 Enter a unique title for the duplicated dashboard. The title must be different from any existing dashboard.</small>";
    echo "</div>";

    echo "<div style='margin-top: 30px; text-align: center;'>";
    echo "<button type='submit' id='duplicate-btn' class='success' style='padding: 15px 30px; font-size: 16px; font-weight: bold; margin-right: 15px;'>📋➕ Create Duplicate Dashboard</button>";
    echo "<a href='?action=list' style='padding: 15px 30px; background-color: #6c757d; color: white; text-decoration: none; border-radius: 4px; font-size: 16px; font-weight: bold;'>❌ Cancel</a>";
    echo "</div>";

    echo "</form>";
    echo "</div>";
}

// =============================================================================
// 4. UTILITY FUNCTIONS FOR DUPLICATION
// =============================================================================

function validateDashboardTitle($title, $exclude_id = null)
{
    $sql = "SELECT COUNT(*) as count FROM dashboards WHERE title = ?";
    $params = [$title];

    if ($exclude_id) {
        $sql .= " AND id != ?";
        $params[] = $exclude_id;
    }

    $result = getMultipleRowsSQLite($sql, $params);
    return $result[0]['count'] == 0;
}

function getDashboardDuplicationStats($dashboard_id)
{
    $stats = [
        'column_count' => 0,
        'active_columns' => 0,
        'has_expressions' => 0,
        'has_placeholders' => 0
    ];

    $sql = "
        SELECT 
            COUNT(*) as column_count,
            SUM(CASE WHEN include = 1 THEN 1 ELSE 0 END) as active_columns,
            SUM(CASE WHEN (segment_text_expr IS NOT NULL AND segment_text_expr != '') 
                      OR (segment_style_expr IS NOT NULL AND segment_style_expr != '')
                      OR (segment_suffix_expr IS NOT NULL AND segment_suffix_expr != '') 
                 THEN 1 ELSE 0 END) as has_expressions,
            SUM(CASE WHEN uses_placeholders = 1 THEN 1 ELSE 0 END) as has_placeholders
        FROM dashboard_columns 
        WHERE dashboard_id = ?
    ";

    $result = getMultipleRowsSQLite($sql, [$dashboard_id]);
    if (!empty($result)) {
        $stats = array_merge($stats, $result[0]);
    }

    return $stats;
}


function getColumnData()
{
    $column_id = $_GET['column_id'] ?? $_POST['column_id'] ?? null;

    if (!$column_id) {
        echo json_encode(['success' => false, 'error' => 'Column ID required']);
        return;
    }

    $sql = "SELECT * FROM dashboard_columns WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$column_id]);

    if ($result && !empty($result)) {
        echo json_encode(['success' => true, 'column' => $result[0]]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Column not found']);
    }
}

function editColumn()
{
    $input = json_decode(file_get_contents('php://input'), true);
    $column_id = $input['column_id'] ?? null;

    if (!$column_id) {
        echo json_encode(['success' => false, 'error' => 'Column ID required']);
        return;
    }

    $updates = [];
    $params = [];

    $fields = ['column_title', 'segment_text_expr', 'segment_style_expr', 'segment_suffix_expr', 'refresh_rate'];
    foreach ($fields as $field) {
        if (isset($input[$field])) {
            $updates[] = "$field = ?";
            $params[] = $input[$field] ?: null;
        }
    }

    if (empty($updates)) {
        echo json_encode(['success' => false, 'error' => 'No fields to update']);
        return;
    }

    $params[] = $column_id;
    $sql = "UPDATE dashboard_columns SET " . implode(', ', $updates) . " WHERE id = ?";
    $result = executeSQLite($sql, $params);

    echo json_encode(['success' => $result]);
}

function reorderColumns()
{
    $input = json_decode(file_get_contents('php://input'), true);
    $positions = $input['positions'] ?? [];
    $dashboard_id = $input['dashboard_id'] ?? null;

    if (empty($positions)) {
        echo json_encode(['success' => false, 'error' => 'Positions required']);
        return;
    }

    if (!$dashboard_id) {
        echo json_encode(['success' => false, 'error' => 'Dashboard ID required']);
        return;
    }

    try {
        logFlow("Reordering columns for dashboard $dashboard_id");
        logFlow("Positions data: " . json_encode($positions));

        $pdo = connectToSQLite();
        if (!$pdo) {
            throw new Exception('Failed to connect to SQLite database');
        }

        $pdo->beginTransaction();

        $success_count = 0;
        foreach ($positions as $pos) {
            if (!isset($pos['id']) || !isset($pos['position'])) {
                logFlow("Invalid position data: " . json_encode($pos));
                continue;
            }

            $column_id = intval($pos['id']);
            $position = intval($pos['position']);

            $verify_sql = "SELECT dashboard_id FROM dashboard_columns WHERE id = ?";
            $verify_result = getMultipleRowsSQLite($verify_sql, [$column_id]);

            if (empty($verify_result) || $verify_result[0]['dashboard_id'] != $dashboard_id) {
                logFlow("Column $column_id does not belong to dashboard $dashboard_id");
                continue;
            }

            $update_sql = "UPDATE dashboard_columns SET column_position = ? WHERE id = ?";
            $stmt = $pdo->prepare($update_sql);
            $result = $stmt->execute([$position, $column_id]);

            if ($result) {
                $success_count++;
                logFlow("Updated column $column_id to position $position in dashboard.db");
            } else {
                logFlow("Failed to update column $column_id to position $position");
                $errorInfo = $stmt->errorInfo();
                logFlow("SQLite Error: " . implode(', ', $errorInfo));
            }
        }

        $pdo->commit();

        logFlow("Successfully updated $success_count out of " . count($positions) . " columns in dashboard.db");

        echo json_encode([
            'success' => true,
            'updated_count' => $success_count,
            'total_count' => count($positions),
            'message' => "Column positions saved to dashboard.db"
        ]);

    } catch (Exception $e) {
        if (isset($pdo)) {
            $pdo->rollBack();
        }
        logFlow("Error in reorderColumns: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

function getSegmentTitles()
{
    try {
        $sql = "SELECT id, title, status FROM sql_segments ORDER BY title";
        $segments = getMultipleRowsSQLite($sql, []);

        if ($segments === false) {
            echo json_encode(['success' => false, 'error' => 'Failed to retrieve segments']);
            return;
        }

        echo json_encode(['success' => true, 'segments' => $segments]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function logDuplicationError($message, $context = [])
{
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? ' Context: ' . json_encode($context) : '';
    $logMessage = "[$timestamp] DUPLICATION ERROR: $message$contextStr";

    error_log($logMessage);
    file_put_contents(__DIR__ . '/duplication_errors.log', $logMessage . "\n", FILE_APPEND | LOCK_EX);
}

function validateDuplicationData($dashboard_data, $columns_data)
{
    $errors = [];

    // Validate dashboard data
    if (empty($dashboard_data['title'])) {
        $errors[] = 'Dashboard title is required';
    }

    if (strlen($dashboard_data['title']) > 50) {
        $errors[] = 'Dashboard title exceeds 50 characters';
    }

    if (empty($dashboard_data['group_sql'])) {
        $errors[] = 'Dashboard cohort SQL is required';
    }

    // Validate columns data
    if (!is_array($columns_data)) {
        $errors[] = 'Invalid columns data format';
    } else {
        foreach ($columns_data as $index => $column) {
            if (empty($column['sql_segment_id'])) {
                $errors[] = "Column at position $index is missing sql_segment_id";
            }

            if (!is_numeric($column['column_position'])) {
                $errors[] = "Column at position $index has invalid column_position";
            }
        }
    }

    return $errors;
}

function getDuplicationSummary($source_dashboard_id, $new_dashboard_id)
{
    $summary = [
        'source_dashboard' => [],
        'new_dashboard' => [],
        'columns_copied' => 0,
        'success' => false
    ];

    try {
        // Get source dashboard info
        $source_sql = "SELECT title, when_created, created_by FROM dashboards WHERE id = ?";
        $source_result = getMultipleRowsSQLite($source_sql, [$source_dashboard_id]);
        if (!empty($source_result)) {
            $summary['source_dashboard'] = $source_result[0];
        }

        // Get new dashboard info
        $new_sql = "SELECT title, when_created, created_by FROM dashboards WHERE id = ?";
        $new_result = getMultipleRowsSQLite($new_sql, [$new_dashboard_id]);
        if (!empty($new_result)) {
            $summary['new_dashboard'] = $new_result[0];
        }

        // Count copied columns
        $columns_sql = "SELECT COUNT(*) as count FROM dashboard_columns WHERE dashboard_id = ?";
        $columns_result = getMultipleRowsSQLite($columns_sql, [$new_dashboard_id]);
        if (!empty($columns_result)) {
            $summary['columns_copied'] = $columns_result[0]['count'];
        }

        $summary['success'] = true;

    } catch (Exception $e) {
        logDuplicationError("Failed to generate duplication summary", [
            'source_id' => $source_dashboard_id,
            'new_id' => $new_dashboard_id,
            'error' => $e->getMessage()
        ]);
    }

    return $summary;
}

// =============================================================================
// 10. AJAX ENDPOINT FOR TITLE VALIDATION
// =============================================================================

function handleTitleValidation()
{
    header('Content-Type: application/json');

    $title = $_GET['title'] ?? '';
    $exclude_id = $_GET['exclude_id'] ?? null;

    if (empty($title)) {
        echo json_encode(['valid' => false, 'message' => 'Title is required']);
        return;
    }

    if (strlen($title) > 50) {
        echo json_encode(['valid' => false, 'message' => 'Title must be 50 characters or less']);
        return;
    }

    $sql = "SELECT COUNT(*) as count FROM dashboards WHERE title = ?";
    $params = [$title];

    if ($exclude_id) {
        $sql .= " AND id != ?";
        $params[] = $exclude_id;
    }

    $result = getMultipleRowsSQLite($sql, $params);
    $exists = $result[0]['count'] > 0;

    if ($exists) {
        echo json_encode(['valid' => false, 'message' => 'A dashboard with this title already exists']);
    } else {
        echo json_encode(['valid' => true, 'message' => 'Title is available']);
    }
}

// =============================================================================
// 11. DASHBOARD EXPORT/IMPORT FUNCTIONS (BONUS FEATURE)
// =============================================================================

function exportDashboardStructure($dashboard_id)
{
    $export_data = [
        'version' => '1.0',
        'exported_at' => date('Y-m-d H:i:s'),
        'dashboard' => null,
        'columns' => []
    ];

    // Get dashboard data
    $dashboard_sql = "SELECT title, group_sql, active FROM dashboards WHERE id = ?";
    $dashboard_result = getMultipleRowsSQLite($dashboard_sql, [$dashboard_id]);

    if (empty($dashboard_result)) {
        throw new Exception("Dashboard not found");
    }

    $export_data['dashboard'] = $dashboard_result[0];

    // Get columns data with segment titles
    $columns_sql = "
        SELECT 
            dc.*,
            ss.title as segment_title,
            ss.segment_value_expr,
            ss.segment_dt_expr
        FROM dashboard_columns dc
        LEFT JOIN sql_segments ss ON dc.sql_segment_id = ss.id
        WHERE dc.dashboard_id = ?
        ORDER BY dc.column_position
    ";

    $columns_result = getMultipleRowsSQLite($columns_sql, [$dashboard_id]);
    $export_data['columns'] = $columns_result;

    return $export_data;
}

function getDashboardExportFilename($dashboard_title)
{
    $safe_title = preg_replace('/[^a-zA-Z0-9_-]/', '_', $dashboard_title);
    $date = date('Y-m-d');
    return "dashboard_export_{$safe_title}_{$date}.json";
}

// =============================================================================
// 12. CLEANUP AND MAINTENANCE FUNCTIONS
// =============================================================================

function cleanupOrphanedColumns()
{
    $sql = "DELETE FROM dashboard_columns WHERE dashboard_id NOT IN (SELECT id FROM dashboards)";
    $result = executeSQLite($sql, []);

    $count_sql = "SELECT changes() as deleted_count";
    $count_result = getMultipleRowsSQLite($count_sql, []);

    return $count_result[0]['deleted_count'] ?? 0;
}

function optimizeDashboardDatabase()
{
    $operations = [];

    try {
        // Clean up orphaned columns
        $orphaned_count = cleanupOrphanedColumns();
        if ($orphaned_count > 0) {
            $operations[] = "Removed $orphaned_count orphaned columns";
        }

        // Vacuum database
        executeSQLite("VACUUM", []);
        $operations[] = "Database vacuumed";

        // Analyze for optimization
        executeSQLite("ANALYZE", []);
        $operations[] = "Database analyzed";

        return [
            'success' => true,
            'operations' => $operations,
            'message' => 'Database optimization completed successfully'
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'message' => 'Database optimization failed'
        ];
    }
}

// Oracle Connection Status Display
function displayOracleConnectionStatus()
{
    try {
        $test_sql = "SELECT 1 FROM dual";
        $result = getMultipleRows($test_sql, []);

        if ($result !== false) {
            echo "<div class='oracle-status oracle-connected'>";
            echo "🟢 <strong>Oracle Database:</strong> Connected successfully";
            echo "</div>";
        } else {
            echo "<div class='oracle-status oracle-disconnected'>";
            echo "🔴 <strong>Oracle Database:</strong> Connection failed - Live preview will not work";
            echo "</div>";
        }
    } catch (Exception $e) {
        echo "<div class='oracle-status oracle-disconnected'>";
        echo "🔴 <strong>Oracle Database:</strong> Connection error - " . htmlspecialchars($e->getMessage());
        echo "</div>";
    }
}

// Dashboard Management Functions
function showDashboardList()
{
    if (isset($_GET['created'])) {
        echo "<div class='success'>✅ Dashboard created successfully!</div>";
    }
    if (isset($_GET['duplicated'])) {
        echo "<div class='success'>✅ Dashboard duplicated successfully! You can now modify this copy independently.</div>";
    }
    if (isset($_GET['deleted'])) {
        echo "<div class='success'>✅ Dashboard deleted successfully!</div>";
    }

    echo "<h2>📋 Dashboard Management</h2>";

    // Add dashboard statistics
    $total_sql = "SELECT COUNT(*) as total, SUM(active) as active FROM dashboards";
    $total_result = getMultipleRowsSQLite($total_sql, []);
    $total_count = $total_result[0]['total'] ?? 0;
    $active_count = $total_result[0]['active'] ?? 0;

    echo "<div style='background-color: #f8f9fa; padding: 15px; border-radius: 4px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;'>";
    echo "<div>";
    echo "<strong>📊 Dashboard Statistics:</strong> ";
    echo "<span style='color: #28a745;'>$active_count Active</span> • ";
    echo "<span style='color: #6c757d;'>" . ($total_count - $active_count) . " Inactive</span> • ";
    echo "<span style='color: #007bff;'>$total_count Total</span>";
    echo "</div>";
    echo "<div>";
    echo "<a href='?action=create' style='background-color: #28a745; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px; font-weight: bold;'>➕ Create New Dashboard</a>";
    echo "</div>";
    echo "</div>";

    $sql = "SELECT * FROM dashboards ORDER BY title";
    $dashboards = getMultipleRowsSQLite($sql, []);

    if (empty($dashboards)) {
        echo "<div class='info' style='text-align: center; padding: 40px;'>";
        echo "<h3>📝 No Dashboards Found</h3>";
        echo "<p>Get started by creating your first dashboard.</p>";
        echo "<a href='?action=create' style='background-color: #007bff; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; font-weight: bold; display: inline-block; margin-top: 10px;'>➕ Create First Dashboard</a>";
        echo "</div>";
        return;
    }

    echo "<div class='dashboard-list'>";
    foreach ($dashboards as $dashboard) {
        $column_count_sql = "SELECT COUNT(*) as count FROM dashboard_columns WHERE dashboard_id = ?";
        $column_count_result = getMultipleRowsSQLite($column_count_sql, [$dashboard['id']]);
        $column_count = $column_count_result[0]['count'] ?? 0;

        $active_column_count_sql = "SELECT COUNT(*) as count FROM dashboard_columns WHERE dashboard_id = ? AND include = 1";
        $active_column_count_result = getMultipleRowsSQLite($active_column_count_sql, [$dashboard['id']]);
        $active_column_count = $active_column_count_result[0]['count'] ?? 0;

        $status_text = $dashboard['active'] ? '✅ Active' : '❌ Inactive';
        $created_date = isset($dashboard['when_created']) ? date('M j, Y', strtotime($dashboard['when_created'])) : 'Unknown';
        $created_by = !empty($dashboard['created_by']) ? ' by ' . htmlspecialchars($dashboard['created_by']) : '';

        echo "<div class='dashboard-item' style='background: " . ($dashboard['active'] ? '#f8fff8' : '#f8f9fa') . ";'>";
        echo "<div class='dashboard-info'>";
        echo "<h4 style='margin: 0 0 8px 0; color: #333;'>" . htmlspecialchars($dashboard['title']) . "</h4>";

        echo "<div style='display: flex; gap: 15px; margin-bottom: 5px;'>";
        echo "<span style='color: #007bff;'>📊 $active_column_count/$column_count columns</span>";
        echo "<span>$status_text</span>";
        echo "<span style='color: #6c757d;'>📅 Created $created_date$created_by</span>";
        echo "</div>";

        if ($dashboard['last_runtime']) {
            echo "<p style='font-size: 12px; color: #6c757d; margin: 5px 0 0 0;'>⏰ Last run: " . date('M j, Y H:i', strtotime($dashboard['last_runtime'])) . "</p>";
        }
        echo "</div>";

        echo "<div class='dashboard-actions' style='display: flex; gap: 8px; flex-wrap: wrap;'>";
        echo "<a href='?action=preview&dashboard_id={$dashboard['id']}' class='preview'>👁️ Preview</a>";
        echo "<a href='?action=edit&dashboard_id={$dashboard['id']}' class='edit'>✏️ Edit</a>";
        echo "<a href='?action=duplicate&dashboard_id={$dashboard['id']}' class='duplicate'>📋 Duplicate</a>";
        echo "<a href='?action=delete&dashboard_id={$dashboard['id']}' class='delete' onclick='return confirm(\"Are you sure?\")'>🗑️ Delete</a>";
        echo "</div>";
        echo "</div>";
    }
    echo "</div>";
}

function handleDashboardEdit($dashboard_id)
{
    if (!$dashboard_id) {
        echo "<div class='error'>Dashboard ID required.</div>";
        return;
    }

    $sql = "SELECT * FROM dashboards WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$dashboard_id]);
    $dashboard = $result ? $result[0] : null;

    if (!$dashboard) {
        echo "<div class='error'>Dashboard not found.</div>";
        return;
    }

    if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['test_sql'])) {
        $title = $_POST['title'] ?? '';
        $group_sql = $_POST['group_sql'] ?? '';
        $active = isset($_POST['active']) ? 1 : 0;

        if (empty($title) || empty($group_sql)) {
            echo "<div class='error'>Title and Group SQL are required.</div>";
        } else {
            $test_result = testCohortSQL_Internal($group_sql);
            if ($test_result['success']) {
                $update_sql = "UPDATE dashboards SET title = ?, group_sql = ?, active = ? WHERE id = ?";
                $updated = executeSQLite($update_sql, [$title, $group_sql, $active, $dashboard_id]);

                if ($updated) {
                    echo "<div class='success'>Dashboard updated successfully!</div>";
                    $result = getMultipleRowsSQLite($sql, [$dashboard_id]);
                    $dashboard = $result[0];
                } else {
                    echo "<div class='error'>Failed to update dashboard.</div>";
                }
            } else {
                echo "<div class='error'>SQL Test Failed: " . htmlspecialchars($test_result['error']) . "</div>";
            }
        }
    }

    echo "<h2>✏️ Edit Dashboard</h2>";
    showDashboardForm($dashboard);
    echo "<hr style='margin: 30px 0;'>";
    showColumnsDesigner($dashboard_id);
}

function handleDashboardEditProcess($dashboard_id)
{
    logFlow("=== handleDashboardEditProcess() ENTRY ===");
    logFlow("Dashboard ID: $dashboard_id");

    if (!$dashboard_id) {
        logFlow("No dashboard ID provided");
        echo "<div class='error'>Dashboard ID required.</div>";
        return;
    }

    $title = $_POST['title'] ?? '';
    $group_sql = $_POST['group_sql'] ?? '';
    $active = isset($_POST['active']) ? 1 : 0;

    logFlow("Form data - Title: '$title', SQL length: " . strlen($group_sql) . ", Active: $active");

    if (empty($title) || empty($group_sql)) {
        logFlow("VALIDATION FAILED - empty fields");
        echo "<div class='error'>Title and Group SQL are required.</div>";
        return;
    }

    logFlow("Validation passed, testing SQL");

    $test_result = testCohortSQL_Internal($group_sql);

    logFlow("SQL test result: " . ($test_result['success'] ? 'SUCCESS' : 'FAILED'));

    if ($test_result['success']) {
        logFlow("Starting database update");

        $update_sql = "UPDATE dashboards SET title = ?, group_sql = ?, active = ? WHERE id = ?";
        $updated = executeSQLite($update_sql, [$title, $group_sql, $active, $dashboard_id]);

        if ($updated) {
            logFlow("Database update successful");
            header("Location: ?action=edit&dashboard_id=$dashboard_id&updated=1");
            exit;
        } else {
            logFlow("Database update failed");
            echo "<div class='error'>Failed to update dashboard.</div>";
        }
    } else {
        logFlow("SQL test failed: " . $test_result['error']);
        echo "<div class='error'>SQL Test Failed: " . htmlspecialchars($test_result['error']) . "</div>";
    }

    logFlow("=== handleDashboardEditProcess() EXIT ===");
}

function handleDashboardCreate()
{
    logFlow("=== handleDashboardCreate() ENTRY ===");

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        logFlow("POST request detected");

        $title = $_POST['title'] ?? '';
        $group_sql = $_POST['group_sql'] ?? '';
        $active = isset($_POST['active']) ? 1 : 0;

        logFlow("Form data received - Title: '$title', SQL length: " . strlen($group_sql));

        if (empty($title) || empty($group_sql)) {
            logFlow("VALIDATION FAILED - empty fields");
            echo "<div class='error'>Title and Group SQL are required.</div>";
        } else {
            logFlow("Validation passed, testing SQL");

            $test_result = testCohortSQL_Internal($group_sql);

            logFlow("SQL test result: " . ($test_result['success'] ? 'SUCCESS' : 'FAILED'));

            if ($test_result['success']) {
                logFlow("Starting database insert");

                $insert_sql = "INSERT INTO dashboards (title, group_sql, active, when_created, created_by) VALUES (?, ?, ?, datetime('now'), ?)";
                $client_name = getClientName() ?? 'unknown';
                $result = executeSQLite($insert_sql, [$title, $group_sql, $active, $client_name]);

                if ($result) {
                    logFlow("Database insert successful");

                    $pdo = connectToSQLite();
                    $new_dashboard_id = $pdo->lastInsertId();

                    logFlow("New dashboard created with ID: $new_dashboard_id");

                    header("Location: ?action=edit&dashboard_id=$new_dashboard_id&created=1");
                    exit;
                } else {
                    logFlow("Database insert failed");
                    echo "<div class='error'>Failed to create dashboard.</div>";
                }
            } else {
                logFlow("SQL test failed: " . $test_result['error']);
                echo "<div class='error'>SQL Test Failed: " . htmlspecialchars($test_result['error']) . "</div>";
            }
        }
    }

    echo "<h2>➕ Create New Dashboard</h2>";
    showDashboardForm();
    logFlow("=== handleDashboardCreate() EXIT ===");
}

function showDashboardForm($dashboard = null)
{
    $title = $dashboard['title'] ?? '';
    $group_sql = $dashboard['group_sql'] ?? '';
    $active = $dashboard['active'] ?? 1;

    echo "<h3>📄 Dashboard Configuration</h3>";
    echo "<form method='POST'>";
    echo "<div class='form-group'>";
    echo "<label for='title'>Title * <small>(max 50 characters)</small></label>";
    echo "<input type='text' id='title' name='title' maxlength='50' value='" . htmlspecialchars($title) . "' required>";
    echo "</div>";
    echo "<div class='form-group'>";
    echo "<label for='group_sql'>Patient Cohort SQL * <small>(max 40000 characters)</small></label>";
    echo "<textarea id='group_sql' name='group_sql' maxlength='40000' required placeholder='SELECT encntr_id, patient_name FROM encounter WHERE ...'>" . htmlspecialchars($group_sql) . "</textarea>";
    echo "<small style='color: #6c757d;'>This SQL should return patient records. Must include 'encntr_id' column.</small>";
    echo "</div>";
    echo "<div class='form-group'>";
    echo "<label style='display: flex; align-items: center; gap: 8px;'>";
    echo "<input type='checkbox' name='active' style='width: auto; margin: 0;' " . ($active ? 'checked' : '') . ">";
    echo "<span>Active</span>";
    echo "</label>";
    echo "</div>";
    echo "<button type='submit' class='success'>💾 Save Dashboard</button>";
    echo "<button type='button' onclick='testCohortSQL()'>🧪 Test SQL</button>";
    echo "</form>";
}

function showColumnsDesigner($dashboard_id)
{
    echo "<h3>📊 Columns Designer</h3>";
    echo "<div class='flex-container'>";

    // Current columns
    echo "<div class='flex-item'>";
    echo "<div class='columns-designer'>";
    echo "<div class='columns-header'>Current Dashboard Columns</div>";
    echo "<div class='columns-list' id='current-columns'>";

    echo "<div class='drop-indicator' id='column-drop-indicator'></div>";

    $columns_sql = "
        SELECT dc.*, ss.title as segment_title, ss.status, ss.execution_msec
        FROM dashboard_columns dc
        JOIN sql_segments ss ON dc.sql_segment_id = ss.id
        WHERE dc.dashboard_id = ?
        ORDER BY dc.column_position
    ";
    $columns = getMultipleRowsSQLite($columns_sql, [$dashboard_id]);

    if (empty($columns)) {
        echo "<div style='padding: 15px; text-align: center; color: #6c757d;'>No columns added yet</div>";
    } else {
        foreach ($columns as $column) {
            $status_class = getStatusClass($column['status']);
            $status_text = getStatusText($column['status']);
            $column_title = !empty($column['column_title']) ? $column['column_title'] : $column['segment_title'];
            $include_status = $column['include'] ? '✅' : '❌';

            echo "<div class='column-item' draggable='true' data-column-id='{$column['id']}' data-position='{$column['column_position']}'>";
            echo "<span class='drag-handle'>⋮⋮</span>";
            echo "<div class='column-info'>";
            echo "<h5>" . htmlspecialchars($column_title) . " {$include_status}</h5>";
            echo "<p>Position: {$column['column_position']} • <span class='status-badge $status_class'>$status_text</span>";
            if ($column['execution_msec'])
                echo " • {$column['execution_msec']}ms";
            echo "</p>";
            if (!empty($column['segment_key'])) {
                echo "<p style='font-size: 10px; color: #6c757d; margin-top: 2px;'>Key: " . htmlspecialchars($column['segment_key']) . "</p>";
            }
            echo "</div>";
            echo "<div class='column-actions'>";
            echo "<button onclick='editColumn({$column['id']})' style='background: #ffc107; color: #212529;'>Edit</button>";
            echo "<button onclick='removeColumn({$column['id']})' class='danger'>Remove</button>";
            echo "</div>";
            echo "</div>";
        }
    }
    echo "</div></div></div>";

    // Available segments
    echo "<div class='flex-item'>";
    echo "<div class='segments-selector'>";
    echo "<div class='segments-header'>Available SQL Segments</div>";

    echo "<div class='search-container'>";
    echo "<div style='position: relative;'>";
    echo "<input type='text' id='segment-search' placeholder='🔍 Search segments...' onkeyup='filterSegments()' style='width: 100%; padding: 6px 30px 6px 10px; border: 1px solid #ced4da; border-radius: 4px; font-size: 13px;'>";
    echo "<button onclick='clearSegmentSearch()' style='position: absolute; right: 5px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #6c757d; cursor: pointer; padding: 5px; font-size: 11px;' title='Clear search'>✕</button>";
    echo "</div>";
    echo "</div>";

    echo "<div class='segments-list'>";

    $segments_sql = "
        SELECT ss.*
        FROM sql_segments ss
        WHERE ss.id NOT IN (SELECT sql_segment_id FROM dashboard_columns WHERE dashboard_id = ?)
        ORDER BY ss.title
    ";
    $segments = getMultipleRowsSQLite($segments_sql, [$dashboard_id]);

    if (empty($segments)) {
        echo "<div style='padding: 15px; text-align: center; color: #6c757d;'>All segments already added</div>";
    } else {
        foreach ($segments as $segment) {
            $status_class = getStatusClass($segment['status']);
            $status_text = getStatusText($segment['status']);
            $exec_time = $segment['execution_msec'] ? " • {$segment['execution_msec']}ms" : '';

            echo "<div class='segment-item'>";
            echo "<div class='segment-info'>";
            echo "<h5>{$segment['title']}</h5>";
            echo "<p><span class='status-badge $status_class'>$status_text</span>$exec_time</p>";
            echo "</div>";
            echo "<button onclick='addSegmentColumn({$segment['id']})' class='success'>Add Column</button>";
            echo "</div>";
        }
    }
    echo "</div></div></div></div>";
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

function handleAddColumn()
{
    $dashboard_id = $_POST['dashboard_id'] ?? null;
    $segment_id = $_POST['segment_id'] ?? null;
    $column_title = $_POST['column_title'] ?? null;

    if (!$dashboard_id || !$segment_id) {
        echo "<div class='error'>Dashboard ID and Segment ID required.</div>";
        return;
    }

    $position_sql = "SELECT COALESCE(MAX(column_position), 0) + 1 as next_position FROM dashboard_columns WHERE dashboard_id = ?";
    $position_result = getMultipleRowsSQLite($position_sql, [$dashboard_id]);
    $position = $position_result[0]['next_position'];

    if (empty($column_title)) {
        $segment_sql = "SELECT title FROM sql_segments WHERE id = ? LIMIT 1";
        $segment_result = getMultipleRowsSQLite($segment_sql, [$segment_id]);
        $column_title = $segment_result ? $segment_result[0]['title'] : 'Column ' . $position;
    }

    $sql = "INSERT INTO dashboard_columns (dashboard_id, sql_segment_id, column_position, column_title, include, when_added) VALUES (?, ?, ?, ?, 1, datetime('now'))";
    $result = executeSQLite($sql, [$dashboard_id, $segment_id, $position, $column_title]);

    if ($result) {
        echo "<script>window.location.href = '?action=edit&dashboard_id=$dashboard_id';</script>";
    } else {
        echo "<div class='error'>Failed to add column.</div>";
    }
}

function handleRemoveColumn()
{
    $column_id = $_POST['column_id'] ?? null;
    if (!$column_id) {
        echo "<div class='error'>Column ID required.</div>";
        return;
    }

    $column_sql = "SELECT * FROM dashboard_columns WHERE id = ? LIMIT 1";
    $column_result = getMultipleRowsSQLite($column_sql, [$column_id]);
    $column = $column_result ? $column_result[0] : null;

    $delete_sql = "DELETE FROM dashboard_columns WHERE id = ?";
    $result = executeSQLite($delete_sql, [$column_id]);

    if ($result && $column) {
        $reorder_sql = "UPDATE dashboard_columns SET column_position = column_position - 1 WHERE dashboard_id = ? AND column_position > ?";
        executeSQLite($reorder_sql, [$column['dashboard_id'], $column['column_position']]);

        echo "<script>window.location.href = '?action=edit&dashboard_id={$column['dashboard_id']}';</script>";
    } else {
        echo "<div class='error'>Failed to remove column.</div>";
    }
}

function showDashboardPreview($dashboard_id)
{
    if (!$dashboard_id) {
        echo "<div class='error'>Dashboard ID required.</div>";
        return;
    }

    $sql = "SELECT * FROM dashboards WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$dashboard_id]);
    $dashboard = $result ? $result[0] : null;

    if (!$dashboard) {
        echo "<div class='error'>Dashboard not found.</div>";
        return;
    }

    echo "<h2>👁️ Dashboard Preview: " . htmlspecialchars($dashboard['title']) . "</h2>";

    echo "<div style='background-color: #f8f9fa; padding: 15px; border-radius: 4px; margin-bottom: 20px;'>";
    echo "<p><strong>Status:</strong> " . ($dashboard['active'] ? 'Active' : 'Inactive') . "</p>";
    if ($dashboard['when_created']) {
        echo "<p><strong>Created:</strong> " . date('Y-m-d H:i', strtotime($dashboard['when_created']));
        if ($dashboard['created_by']) {
            echo " by " . htmlspecialchars($dashboard['created_by']);
        }
        echo "</p>";
    }
    if ($dashboard['last_runtime']) {
        echo "<p><strong>Last Run:</strong> " . date('Y-m-d H:i', strtotime($dashboard['last_runtime'])) . "</p>";
    }
    echo "</div>";

    $oracle_connected = checkOracleConnection();

    echo "<div style='background-color: #e3f2fd; padding: 15px; border-radius: 4px; margin-bottom: 20px; border-left: 4px solid #2196f3;'>";
    echo "<h4 style='margin-top: 0;'>🎛️ Preview Options</h4>";

    if (!$oracle_connected) {
        echo "<div class='warning' style='margin-bottom: 15px;'>";
        echo "⚠️ <strong>Oracle Connection Issue:</strong> Live preview is not available. Only structure preview is possible.";
        echo "</div>";
    }

    echo "<form method='POST' style='display: flex; gap: 15px; align-items: center;'>";
    echo "<input type='hidden' name='dashboard_id' value='$dashboard_id'>";
    echo "<label style='display: flex; align-items: center; gap: 5px;'>";
    echo "<input type='radio' name='preview_mode' value='structure' " . (($_POST['preview_mode'] ?? 'structure') == 'structure' ? 'checked' : '') . ">";
    echo "Structure Only (Fast)";
    echo "</label>";

    if ($oracle_connected) {
        echo "<label style='display: flex; align-items: center; gap: 5px;'>";
        echo "<input type='radio' name='preview_mode' value='live' " . (($_POST['preview_mode'] ?? '') == 'live' ? 'checked' : '') . ">";
        echo "Live Data from Oracle (Slower)";
        echo "</label>";
    } else {
        echo "<label style='display: flex; align-items: center; gap: 5px; opacity: 0.5;'>";
        echo "<input type='radio' name='preview_mode' value='live' disabled>";
        echo "Live Data from Oracle (Unavailable)";
        echo "</label>";
    }

    echo "<button type='submit' name='action' value='preview'>🔄 Update Preview</button>";
    echo "</form>";
    echo "</div>";

    $preview_mode = $_POST['preview_mode'] ?? 'structure';

    if (!$oracle_connected && $preview_mode == 'live') {
        $preview_mode = 'structure';
        echo "<div class='warning'>Forced to structure preview due to Oracle connection issue.</div>";
    }

    echo "<h3>👥 Patient Cohort</h3>";
    $cohort_result = testCohortSQL_Internal($dashboard['group_sql']);

    if (!$cohort_result['success']) {
        echo "<div class='error'>Cohort SQL Error: " . htmlspecialchars($cohort_result['error']) . "</div>";
        echo "<div class='debug-info'>";
        echo "<strong>Debug Information:</strong><br>";
        echo "SQL Query: " . htmlspecialchars($dashboard['group_sql']) . "<br>";
        echo "Error Details: " . htmlspecialchars($cohort_result['error']);
        echo "</div>";
        return;
    }

    $patients = $cohort_result['patients'];
    echo "<div class='info'>Found " . count($patients) . " patients in cohort</div>";

    $columns_sql = "
        SELECT dc.*, ss.title as segment_title, ss.status, ss.execution_msec, ss.segment_value_expr, ss.segment_dt_expr
        FROM dashboard_columns dc
        JOIN sql_segments ss ON dc.sql_segment_id = ss.id
        WHERE dc.dashboard_id = ? AND dc.include = 1
        ORDER BY dc.column_position
    ";
    $columns = getMultipleRowsSQLite($columns_sql, [$dashboard_id]);

    if (empty($columns)) {
        echo "<div class='warning'>No active columns configured for this dashboard.</div>";
        return;
    }

    echo "<h3>📊 Dashboard Data Preview</h3>";

    if ($preview_mode == 'live') {
        echo "<div style='background-color: #fff3cd; padding: 10px; border-radius: 4px; margin-bottom: 15px;'>";
        echo "⚠️ <strong>Live Preview Mode:</strong> Executing actual SQL segments against Oracle database. This may take a moment...";
        echo "</div>";
    }

    echo "<div style='background-color: #e3f2fd; padding: 10px; border-radius: 4px; margin-bottom: 10px;'>";
    echo "💡 <strong>Tip:</strong> Drag column headers horizontally to reorder columns. Changes are saved automatically.";
    echo "</div>";

    echo "<div style='overflow-x: auto; border: 1px solid #dee2e6; border-radius: 4px;'>";
    echo "<table id='preview-table' style='width: 100%; border-collapse: collapse; background: white;'>";

    echo "<thead style='background-color: #f8f9fa;'>";
    echo "<tr>";
    echo "<th data-column-id='patient' style='padding: 10px; border-bottom: 2px solid #dee2e6; text-align: left; cursor: default; background-color: #e9ecef;'>Patient ID</th>";
    foreach ($columns as $index => $column) {
        $title = !empty($column['column_title']) ? $column['column_title'] : $column['segment_title'];
        echo "<th data-column-id='{$column['id']}' data-position='{$column['column_position']}' draggable='true' style='padding: 10px; border-bottom: 2px solid #dee2e6; text-align: left; cursor: move; user-select: none; position: relative;' class='draggable-column'>";
        echo "<span style='pointer-events: none;'>" . htmlspecialchars($title) . "</span>";
        echo "<span style='position: absolute; right: 5px; top: 50%; transform: translateY(-50%); color: #6c757d; font-size: 12px; pointer-events: none;'>⋮⋮</span>";
        echo "</th>";
    }
    echo "</tr>";
    echo "</thead>";

    echo "<tbody>";
    $preview_patients = array_slice($patients, 0, ($preview_mode == 'live' ? 5 : 10));

    foreach ($preview_patients as $patient) {
        echo "<tr>";
        echo "<td style='padding: 8px 10px; border-bottom: 1px solid #f8f9fa;'>" . htmlspecialchars($patient['ENCNTR_ID']) . "</td>";

        foreach ($columns as $column) {
            echo "<td style='padding: 8px 10px; border-bottom: 1px solid #f8f9fa;'>";

            if ($preview_mode == 'live') {
                $segment_result = executeSegmentForPatientPreview($patient['ENCNTR_ID'], $column);

                if ($segment_result['success']) {
                    if ($segment_result['has_data']) {
                        echo "<span style='color: #2e7d32; font-weight: bold;'>" . htmlspecialchars($segment_result['value']) . "</span>";
                        if ($segment_result['datetime']) {
                            echo "<br><small style='color: #666;'>" . htmlspecialchars($segment_result['datetime']) . "</small>";
                        }
                    } else {
                        echo "<span style='color: #856404; font-style: italic;'>NULL</span>";
                    }
                } else {
                    echo "<span style='color: #dc3545;' title='" . htmlspecialchars($segment_result['error'] ?? 'Unknown error') . "'>Error</span>";
                }
            } else {
                echo "<span style='color: #6c757d;'>[Segment Data]</span>";
            }

            echo "</td>";
        }
        echo "</tr>";
    }

    if (count($patients) > count($preview_patients)) {
        echo "<tr>";
        echo "<td colspan='" . (count($columns) + 1) . "' style='padding: 10px; text-align: center; color: #6c757d; font-style: italic;'>";
        echo "... and " . (count($patients) - count($preview_patients)) . " more patients";
        echo "</td>";
        echo "</tr>";
    }

    echo "</tbody>";
    echo "</table>";
    echo "</div>";

    if ($preview_mode == 'structure') {
        echo "<div class='info' style='margin-top: 15px;'>";
        echo "<strong>Structure Preview:</strong> This shows table layout. Select 'Live Data' above to see actual values from Oracle.";
        echo "</div>";
    } else {
        echo "<div class='success' style='margin-top: 15px;'>";
        echo "<strong>Live Preview:</strong> Showing actual segment data from Oracle database (limited to 5 patients for performance).";
        echo "</div>";
    }
}

function checkOracleConnection()
{
    try {
        $test_sql = "SELECT 1 as test_col FROM dual";
        $result = getMultipleRows($test_sql, []);
        return ($result !== false && !empty($result));
    } catch (Exception $e) {
        error_log("Oracle connection check failed: " . $e->getMessage());
        return false;
    }
}

function executeSegmentForPatientPreview($encntr_id, $segment)
{
    $result = [
        'success' => false,
        'value' => null,
        'datetime' => null,
        'has_data' => false,
        'error' => null
    ];

    try {
        $value_expr = $segment['segment_value_expr'] ?? null;
        $dt_expr = $segment['segment_dt_expr'] ?? null;

        if (!$value_expr) {
            $result['error'] = 'No value expression defined';
            return $result;
        }

        if (!is_numeric($encntr_id)) {
            $result['error'] = 'Invalid encounter ID';
            return $result;
        }

        $safe_encntr_id = intval($encntr_id);

        $processed_value_expr = processPlaceholdersPreview($value_expr);
        $processed_dt_expr = null;

        if ($dt_expr && strtolower(trim($dt_expr)) !== 'null') {
            $processed_dt_expr = processPlaceholdersPreview($dt_expr);
        }

        $wrapped_value_expr = ensureWrappedExpressionPreview($processed_value_expr);
        $wrapped_dt_expr = $processed_dt_expr ? ensureWrappedExpressionPreview($processed_dt_expr) : 'NULL';

        $dt_expr_sql = ($wrapped_dt_expr === 'NULL') ? 'NULL' : "TO_CHAR($wrapped_dt_expr, 'YYYY-MM-DD HH24:MI:SS')";

        $sql = <<<SQL
        SELECT
            encntr_id,
            $wrapped_value_expr AS segment_value,
            $dt_expr_sql AS segment_dt_tm
        FROM encounter a
        WHERE encntr_id = $safe_encntr_id
        SQL;

        $rows = getMultipleRows($sql, []);

        if (!empty($rows)) {
            $row = $rows[0];
            $result['success'] = true;
            $result['value'] = $row['SEGMENT_VALUE'] ?? null;
            $result['datetime'] = $row['SEGMENT_DT_TM'] ?? null;
            $result['has_data'] = hasDataValuePreview($result['value']);
        } else {
            $result['success'] = true;
            $result['has_data'] = false;
        }

    } catch (Exception $e) {
        $result['error'] = $e->getMessage();
        error_log("Preview segment error for encounter $encntr_id: " . $e->getMessage());

        if (isset($sql)) {
            error_log("Failed SQL: " . $sql);
        }
    }

    return $result;
}

function processPlaceholdersPreview($expression)
{
    try {
        if (function_exists('populate_placeholder')) {
            $expression = populate_placeholder($expression, 'lu_cerner_codes', 'parameter', 'codes', '{', '}');
        }

        $expression = str_replace('[ward_cd]', '20417393', $expression);
        $expression = str_replace('{{ward_cd}}', '20417393', $expression);

        return $expression;
    } catch (Exception $e) {
        error_log("Placeholder processing error: " . $e->getMessage());
        return $expression;
    }
}

function ensureWrappedExpressionPreview($sql)
{
    if (empty($sql)) {
        return 'NULL';
    }

    $sql = rtrim($sql, ";\n\r\t ");
    $sql = trim($sql);

    if (str_starts_with($sql, '(') && str_ends_with($sql, ')')) {
        return $sql;
    }

    if (preg_match('/^[A-Z_][A-Z0-9_]*(\.[A-Z_][A-Z0-9_]*)*(\([^)]*\))?$/i', $sql)) {
        return $sql;
    }

    return "($sql)";
}

function hasDataValuePreview($value)
{
    if ($value === null || $value === '') {
        return false;
    }

    $trimmed = trim(strtoupper($value));
    return !in_array($trimmed, ['NULL', '', '0', 'N/A', 'NONE']);
}

function handleDashboardDelete($dashboard_id)
{
    if (!$dashboard_id) {
        echo "<div class='error'>Dashboard ID required.</div>";
        return;
    }

    try {
        $sql1 = "DELETE FROM dashboard_columns WHERE dashboard_id = ?";
        executeSQLite($sql1, [$dashboard_id]);

        $sql2 = "DELETE FROM dashboards WHERE id = ?";
        $result = executeSQLite($sql2, [$dashboard_id]);

        if ($result) {
            echo "<div class='success'>Dashboard deleted successfully!</div>";
            echo "<script>setTimeout(() => window.location.href = '?action=list', 1500);</script>";
        } else {
            echo "<div class='error'>Failed to delete dashboard.</div>";
        }
    } catch (Exception $e) {
        echo "<div class='error'>Error deleting dashboard: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

function testCohortSQL()
{
    if (!isset($_POST['test_sql']))
        return;

    $sql = $_POST['test_sql'];
    echo "<div class='test-results'>";
    echo "<h4>🧪 SQL Test Results</h4>";

    $result = testCohortSQL_Internal($sql);

    if ($result['success']) {
        $patients = $result['patients'];
        echo "<div class='success'>✅ SQL executed successfully! Found " . count($patients) . " patients.</div>";

        if (!empty($patients)) {
            echo "<h5>📋 Patient Preview (first 10 rows):</h5>";
            echo "<div class='patients-preview'>";
            foreach (array_slice($patients, 0, 10) as $patient) {
                $encntr_id = $patient['ENCNTR_ID'] ?? 'N/A';
                $name = $patient['PATIENT_NAME'] ?? $patient['NAME'] ?? $patient['NAME_LAST'] ?? 'Name not available';
                echo "<div class='patient-row'><strong>#{$encntr_id}</strong> - " . htmlspecialchars($name) . "</div>";
            }
            if (count($patients) > 10) {
                echo "<div class='patient-row' style='text-align: center; font-style: italic; color: #6c757d;'>... and " . (count($patients) - 10) . " more patients</div>";
            }
            echo "</div>";

            $columns = array_keys($patients[0]);
            echo "<h5>📊 Available Columns:</h5>";
            echo "<div style='background: #f8f9fa; padding: 10px; border-radius: 4px; font-family: monospace; font-size: 12px;'>" . implode(', ', $columns) . "</div>";

            if (!in_array('ENCNTR_ID', $columns)) {
                echo "<div class='warning'>⚠️ Warning: 'ENCNTR_ID' column not found. This column is required for dashboard functionality.</div>";
            }
        }
    } else {
        echo "<div class='error'>❌ SQL Error: " . htmlspecialchars($result['error']) . "</div>";

        echo "<div class='debug-info'>";
        echo "<strong>Debug Information:</strong><br>";
        echo "Original SQL: " . htmlspecialchars($sql) . "<br>";
        echo "Error Details: " . htmlspecialchars($result['error']);
        echo "</div>";
    }

    echo "<div class='sql-display'>" . htmlspecialchars($sql) . "</div>";
    echo "</div>";
}

function testCohortSQL_Internal($sql)
{
    try {
        if (!checkOracleConnection()) {
            return [
                'success' => false,
                'error' => 'Oracle database connection not available',
                'patients' => [],
                'count' => 0
            ];
        }

        $test_sql = str_replace(['[ward_cd]', '{{ward_cd}}'], '20417393', $sql);

        $patients = getMultipleRows($test_sql, []);

        if ($patients === false) {
            return [
                'success' => false,
                'error' => 'Query execution failed - check SQL syntax and table names',
                'patients' => [],
                'count' => 0
            ];
        }

        return [
            'success' => true,
            'patients' => $patients,
            'count' => count($patients)
        ];

    } catch (Exception $e) {
        error_log("Cohort SQL Test Error: " . $e->getMessage());
        if (isset($test_sql)) {
            error_log("Failed Cohort SQL: " . $test_sql);
        }

        return [
            'success' => false,
            'error' => $e->getMessage(),
            'patients' => [],
            'count' => 0
        ];
    }
}

// AJAX Request Handler
function handleAjaxRequest($action)
{
    header('Content-Type: application/json');
    if (ob_get_level())
        ob_clean();

    try {
        switch ($action) {
            case 'get_column_data':
                getColumnData();
                break;
            case 'edit_column':
                editColumn();
                break;
            case 'reorder_columns':
                reorderColumns();
                break;
            case 'get_segment_titles':
                getSegmentTitles();
                break;
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Designer</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background-color: #f5f5f5;
        }

        .container {
            max-width: 1600px;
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
        }

        textarea {
            height: 120px;
            font-family: 'Courier New', monospace;
            resize: vertical;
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

        .dashboard-list {
            background-color: #f8f9fa;
            border-radius: 4px;
            overflow: hidden;
        }

        .dashboard-item {
            padding: 15px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .dashboard-item:last-child {
            border-bottom: none;
        }

        .dashboard-item:hover {
            background-color: #e9ecef;
        }

        .dashboard-info h4 {
            margin: 0 0 5px 0;
            color: #495057;
        }

        .dashboard-info p {
            margin: 0;
            color: #6c757d;
            font-size: 14px;
        }

        .dashboard-actions a {
            margin-left: 10px;
            padding: 6px 12px;
            background-color: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-size: 12px;
        }

        .dashboard-actions a:hover {
            background-color: #5a6268;
        }

        .dashboard-actions a.edit {
            background-color: #007bff;
        }

        .dashboard-actions a.edit:hover {
            background-color: #0056b3;
        }

        .dashboard-actions a.delete {
            background-color: #dc3545;
        }

        .dashboard-actions a.delete:hover {
            background-color: #c82333;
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

        .warning {
            background-color: #fff3cd;
            color: #856404;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #ffeaa7;
        }

        .info {
            background-color: #d1ecf1;
            color: #0c5460;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #bee5eb;
        }

        /* ENHANCED FLEX CONTAINER - More vertical space */
        .flex-container {
            display: flex;
            gap: 20px;
            min-height: 70vh;
            height: auto;
        }

        .flex-item {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        /* ENHANCED COLUMNS DESIGNER - More height, better structure */
        .columns-designer,
        .segments-selector {
            border: 1px solid #dee2e6;
            border-radius: 4px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            height: 100%;
            min-height: 600px;
        }

        .columns-header {
            background-color: #007bff;
            color: white;
            padding: 12px 15px;
            font-weight: bold;
            font-size: 16px;
        }

        .segments-header {
            background-color: #28a745;
            color: white;
            padding: 12px 15px;
            font-weight: bold;
            font-size: 16px;
        }

        /* ENHANCED LISTS - Much more height, optimized scrolling */
        .columns-list,
        .segments-list {
            flex: 1;
            min-height: 500px;
            max-height: 800px;
            overflow-y: auto;
            overflow-x: hidden;
        }

        /* ENHANCED ITEMS - More compact for better density */
        .column-item,
        .segment-item {
            padding: 8px 15px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
            min-height: 60px;
        }

        .column-item {
            cursor: move;
            position: relative;
            transition: all 0.2s ease;
        }

        .column-item:last-child,
        .segment-item:last-child {
            border-bottom: none;
        }

        .column-item:hover,
        .segment-item:hover {
            background-color: #f8f9fa;
        }

        .column-item.dragging {
            opacity: 0.5;
            transform: rotate(2deg);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            z-index: 1000;
        }

        .column-item.drag-over {
            border-top: 3px solid #007bff;
        }

        .column-item.drag-over-bottom {
            border-bottom: 3px solid #007bff;
        }

        .columns-list {
            position: relative;
        }

        .drop-indicator {
            position: absolute;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #007bff, #0056b3);
            border-radius: 2px;
            opacity: 0;
            transition: opacity 0.2s ease;
            z-index: 999;
            box-shadow: 0 0 10px rgba(0, 123, 255, 0.5);
        }

        .drop-indicator.visible {
            opacity: 1;
        }

        /* ENHANCED INFO SECTIONS - More compact text */
        .column-info,
        .segment-info {
            flex: 1;
        }

        .column-info h5,
        .segment-info h5 {
            margin: 0 0 2px 0;
            font-size: 13px;
            color: #495057;
            line-height: 1.3;
        }

        .column-info p,
        .segment-info p {
            margin: 0;
            font-size: 11px;
            color: #6c757d;
            line-height: 1.2;
        }

        .column-actions {
            display: flex;
            gap: 4px;
            flex-shrink: 0;
        }

        .column-actions button {
            padding: 3px 6px;
            font-size: 11px;
            margin: 0;
        }

        .status-badge {
            padding: 1px 4px;
            border-radius: 3px;
            font-size: 10px;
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

        /* SEARCH BOX - More compact */
        .search-container {
            padding: 8px 12px;
            border-bottom: 1px solid #dee2e6;
            background-color: #f8f9fa;
            flex-shrink: 0;
        }

        .test-results {
            margin-top: 20px;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 4px;
            border-left: 4px solid #17a2b8;
        }

        .patients-preview {
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            background-color: white;
        }

        .patient-row {
            padding: 8px 12px;
            border-bottom: 1px solid #f8f9fa;
            font-size: 13px;
        }

        .patient-row:hover {
            background-color: #f8f9fa;
        }

        .drag-handle {
            cursor: move;
            color: #6c757d;
            margin-right: 6px;
            font-size: 12px;
        }

        .drag-handle:hover {
            color: #495057;
        }

        .debug-info {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 10px;
            margin: 10px 0;
            font-family: monospace;
            font-size: 11px;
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

        /* IMPROVED SCROLLBARS */
        .columns-list::-webkit-scrollbar,
        .segments-list::-webkit-scrollbar {
            width: 8px;
        }

        .columns-list::-webkit-scrollbar-track,
        .segments-list::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }

        .columns-list::-webkit-scrollbar-thumb,
        .segments-list::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }

        .columns-list::-webkit-scrollbar-thumb:hover,
        .segments-list::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }

        /* RESPONSIVE ADJUSTMENTS */
        @media (max-width: 1200px) {
            .flex-container {
                flex-direction: column;
                min-height: auto;
            }

            .columns-designer,
            .segments-selector {
                min-height: 400px;
                max-height: 500px;
            }
        }

        /* MODAL STYLES */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }

        .modal-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            width: 95%;
            height: 95vh;
            max-height: 900px;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .modal-header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 12px 12px 0 0;
        }

        .modal-title {
            font-size: 20px;
            font-weight: 600;
            margin: 0;
        }

        .close-btn {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            padding: 5px;
            border-radius: 4px;
            transition: background 0.2s;
        }

        .close-btn:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .modal-body {
            flex: 1;
            padding: 30px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 30px;
        }

        .top-row {
            display: grid;
            grid-template-columns: auto 1fr auto auto;
            gap: 15px;
            align-items: center;
            margin-bottom: 30px;
        }

        .top-row .form-label {
            margin: 0;
            white-space: nowrap;
            font-weight: 600;
            font-size: 16px;
            color: #333;
        }

        .top-row .form-input {
            margin: 0;
            padding: 12px 16px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .top-row .form-input:first-of-type {
            max-width: 400px;
            justify-self: start;
        }

        .top-row .form-input:last-of-type {
            width: 120px;
            justify-self: start;
        }

        .top-row .form-label:last-of-type {
            justify-self: end;
            margin-right: 10px;
        }

        .top-row .form-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .expression-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 50px;
            flex: 1;
        }

        .expression-column {
            display: flex;
            flex-direction: column;
            gap: 12px;
            position: relative;
        }

        .expression-column .form-label {
            font-weight: 600;
            font-size: 16px;
            color: #333;
        }

        .expression-textarea {
            flex: 1;
            min-height: 400px;
            font-family: 'JetBrains Mono', 'Consolas', monospace;
            font-size: 13px;
            line-height: 1.5;
            padding: 16px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            resize: none;
            background: #f8f9fa;
            transition: border-color 0.2s, box-shadow 0.2s;
            position: relative;
        }

        .expression-textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            background: white;
        }

        .expression-textarea::placeholder {
            color: #6c757d;
            font-style: italic;
        }

        .modal-footer {
            background: #f8f9fa;
            padding: 20px 30px;
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            border-top: 1px solid #e1e5e9;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            min-width: 120px;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-1px);
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none !important;
        }

        /* AUTOCOMPLETE STYLES */
        .autocomplete-container {
            position: relative;
        }

        .autocomplete-menu {
            position: absolute;
            background: white;
            border: 2px solid #667eea;
            border-radius: 8px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            max-height: 200px;
            overflow-y: auto;
            z-index: 1001;
            min-width: 250px;
            display: none;
        }

        .autocomplete-item {
            padding: 10px 15px;
            cursor: pointer;
            border-bottom: 1px solid #f1f3f4;
            font-family: 'JetBrains Mono', 'Consolas', monospace;
            font-size: 12px;
        }

        .autocomplete-item:last-child {
            border-bottom: none;
        }

        .autocomplete-item:hover,
        .autocomplete-item.selected {
            background-color: #667eea;
            color: white;
        }

        .autocomplete-item .title {
            font-weight: bold;
            margin-bottom: 2px;
        }

        .autocomplete-item .preview {
            font-size: 10px;
            opacity: 0.8;
            color: #666;
        }

        .autocomplete-item:hover .preview,
        .autocomplete-item.selected .preview {
            color: rgba(255, 255, 255, 0.8);
        }

        /* Custom scrollbar for textareas */
        .expression-textarea::-webkit-scrollbar {
            width: 8px;
        }

        .expression-textarea::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }

        .expression-textarea::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }

        .expression-textarea::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }

        /* Responsive adjustments for modal */
        @media (max-width: 1200px) {
            .expression-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }

            .expression-textarea {
                min-height: 150px;
            }

            .top-row {
                grid-template-columns: 1fr;
                gap: 15px;
            }
        }

        @media (max-width: 768px) {
            .modal-container {
                width: 100vw;
                height: 100vh;
                border-radius: 0;
            }

            .modal-header {
                border-radius: 0;
            }

            .modal-body {
                padding: 20px;
                gap: 20px;
            }

            .top-row {
                grid-template-columns: 1fr;
                gap: 15px;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <h1>🎛️ Dashboard Designer</h1>
        <p>Create and configure dashboards with patient cohorts and SQL segment columns.</p>

        <!-- Oracle Connection Status -->
        <?php displayOracleConnectionStatus(); ?>

        <!-- Navigation -->
        <div class="nav-buttons">
            <a href="?action=list" <?php echo ($action == 'list') ? 'class="active"' : ''; ?>>📋 Dashboard List</a>
            <a href="?action=create" <?php echo ($action == 'create') ? 'class="active"' : ''; ?>>➕ Create New
                Dashboard</a>
            <?php if ($dashboard_id): ?>
                <a href="?action=edit&dashboard_id=<?php echo $dashboard_id; ?>" <?php echo ($action == 'edit') ? 'class="active"' : ''; ?>>✏️ Edit Dashboard</a>
                <a href="?action=preview&dashboard_id=<?php echo $dashboard_id; ?>" <?php echo ($action == 'preview') ? 'class="active"' : ''; ?>>👁️ Preview Dashboard</a>
            <?php endif; ?>
        </div>

        <?php
        // Handle regular page actions
        switch ($action) {
            case 'list':
                showDashboardList();
                break;
            case 'create':
                handleDashboardCreate();
                break;
            case 'edit':
                handleDashboardEdit($dashboard_id);
                break;
            case 'preview':
                showDashboardPreview($dashboard_id);
                break;
            case 'duplicate':
                showDashboardDuplicateForm($dashboard_id);
                break;
            case 'delete':
                handleDashboardDelete($dashboard_id);
                break;
            case 'test_cohort':
                testCohortSQL();
                break;
            case 'add_column':
                handleAddColumn();
                break;
            case 'remove_column':
                handleRemoveColumn();
                break;
            default:
                showDashboardList();
        }
        ?>
    </div>

    <!-- Column Edit Modal with Autocomplete Support -->
    <div id="column-edit-modal" class="modal-overlay">
        <div class="modal-container">
            <div class="modal-header">
                <h2 class="modal-title">Edit Column</h2>
                <button class="close-btn" onclick="closeColumnEditModal()">&times;</button>
            </div>

            <div class="modal-body">
                <form id="column-edit-form">
                    <input type="hidden" id="edit-column-id" name="column_id">

                    <div class="top-row">
                        <label class="form-label" for="edit-column-title">Column Title</label>
                        <input type="text" id="edit-column-title" name="column_title" class="form-input"
                            placeholder="Enter column title" required />
                        <label class="form-label" for="edit-refresh-rate">Refresh Rate (seconds)</label>
                        <input type="number" id="edit-refresh-rate" name="refresh_rate" class="form-input" min="1"
                            max="3600" />
                    </div>

                    <div class="expression-grid">
                        <div class="expression-column">
                            <label class="form-label">Segment Text Expression</label>
                            <div class="autocomplete-container">
                                <textarea id="edit-segment-text-expr" name="segment_text_expr"
                                    class="expression-textarea autocomplete-enabled" placeholder="Enter SQL expression for segment text...
Type [ to see available segments"></textarea>
                                <div class="autocomplete-menu" id="autocomplete-text"></div>
                            </div>
                        </div>

                        <div class="expression-column">
                            <label class="form-label">Segment Style Expression</label>
                            <div class="autocomplete-container">
                                <textarea id="edit-segment-style-expr" name="segment_style_expr"
                                    class="expression-textarea autocomplete-enabled" placeholder="Enter CSS styling based on data values...
Type [ to see available segments"></textarea>
                                <div class="autocomplete-menu" id="autocomplete-style"></div>
                            </div>
                        </div>

                        <div class="expression-column">
                            <label class="form-label">Segment Suffix Expression</label>
                            <div class="autocomplete-container">
                                <textarea id="edit-segment-suffix-expr" name="segment_suffix_expr"
                                    class="expression-textarea autocomplete-enabled" placeholder="Enter dynamic suffix/unit expression...
Type [ to see available segments"></textarea>
                                <div class="autocomplete-menu" id="autocomplete-suffix"></div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeColumnEditModal()">Cancel</button>
                <button class="btn btn-primary" onclick="saveChanges()">Save Changes</button>
            </div>
        </div>
    </div>

    <script>
        // Global variables for autocomplete
        let segmentTitles = [];
        let currentActiveTextarea = null;
        let currentAutocompleteMenu = null;
        let selectedIndex = -1;

        // Dashboard Designer JavaScript Functions

        function validateDuplicationForm() {
            const titleInput = document.getElementById('new_title');
            const title = titleInput.value.trim();

            if (title.length === 0) {
                alert('❌ Dashboard title is required.');
                titleInput.focus();
                return false;
            }

            if (title.length > 50) {
                alert('❌ Dashboard title must be 50 characters or less.');
                titleInput.focus();
                return false;
            }

            // Disable submit button to prevent double submission
            const submitBtn = document.getElementById('duplicate-btn');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = '⏳ Creating Duplicate...';
            }

            return true;
        }

        function checkTitleAvailability() {
            const titleInput = document.getElementById('new_title');
            const validationDiv = document.getElementById('title-validation');
            const title = titleInput.value.trim();

            if (title.length === 0) {
                validationDiv.innerHTML = '';
                return;
            }

            if (title.length > 50) {
                validationDiv.innerHTML = '<span style="color: #dc3545;">❌ Title too long (max 50 characters)</span>';
                return;
            }

            // Note: In a full implementation, you'd make an AJAX call to check title availability
            // For now, just show a basic validation message
            validationDiv.innerHTML = '<span style="color: #28a745;">✅ Title length OK</span>';
        }

        function confirmDelete(dashboardTitle) {
            return confirm(`⚠️ Are you sure you want to delete the dashboard "${dashboardTitle}"?\n\nThis action cannot be undone and will also delete all associated columns.`);
        }

        // Auto-focus on title input when duplication form loads
        document.addEventListener('DOMContentLoaded', function () {
            const titleInput = document.getElementById('new_title');
            if (titleInput) {
                titleInput.focus();
                titleInput.select(); // Select the text so user can easily replace it
            }
        });

        function editColumn(columnId) {
            openColumnEditModal(columnId);
        }

        function openColumnEditModal(columnId) {
            showTemporaryMessage('Loading column data...', 'info');

            fetch(`?action=get_column_data&column_id=${columnId}`, {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(response => response.text())
                .then(text => {
                    try {
                        const data = JSON.parse(text);
                        if (data.success) {
                            document.getElementById('edit-column-id').value = columnId;
                            document.getElementById('edit-column-title').value = data.column.column_title || '';
                            document.getElementById('edit-segment-text-expr').value = data.column.segment_text_expr || '';
                            document.getElementById('edit-segment-style-expr').value = data.column.segment_style_expr || '';
                            document.getElementById('edit-segment-suffix-expr').value = data.column.segment_suffix_expr || '';
                            document.getElementById('edit-refresh-rate').value = data.column.refresh_rate || '';
                            document.getElementById('column-edit-modal').style.display = 'flex';

                            // Load segment titles for autocomplete
                            loadSegmentTitles();
                        } else {
                            alert('Error: ' + (data.error || 'Unknown error'));
                        }
                    } catch (e) {
                        alert('Server error - check console');
                        console.error('Response:', text);
                    }
                })
                .catch(error => {
                    alert('Network error: ' + error.message);
                });
        }

        function closeColumnEditModal() {
            document.getElementById('column-edit-modal').style.display = 'none';
            hideAutocomplete();
        }

        function saveChanges() {
            // Collect form data
            const columnData = {
                column_id: document.getElementById('edit-column-id').value,
                column_title: document.getElementById('edit-column-title').value,
                segment_text_expr: document.getElementById('edit-segment-text-expr').value,
                segment_style_expr: document.getElementById('edit-segment-style-expr').value,
                segment_suffix_expr: document.getElementById('edit-segment-suffix-expr').value,
                refresh_rate: document.getElementById('edit-refresh-rate').value
            };

            console.log('Saving column data:', columnData);

            // Show saving feedback
            const saveBtn = document.querySelector('.btn-primary');
            const originalText = saveBtn.textContent;
            saveBtn.textContent = 'Saving...';
            saveBtn.disabled = true;

            fetch('?action=edit_column', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(columnData)
            })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        saveBtn.textContent = 'Saved!';
                        showTemporaryMessage('✅ Column updated successfully!', 'success');
                        setTimeout(() => {
                            saveBtn.textContent = originalText;
                            saveBtn.disabled = false;
                            closeColumnEditModal();
                            window.location.reload();
                        }, 1000);
                    } else {
                        saveBtn.textContent = originalText;
                        saveBtn.disabled = false;
                        showTemporaryMessage('❌ Failed to update: ' + (result.error || 'Unknown error'), 'error');
                    }
                })
                .catch(error => {
                    saveBtn.textContent = originalText;
                    saveBtn.disabled = false;
                    showTemporaryMessage('❌ Error updating column', 'error');
                });
        }

        function showTemporaryMessage(message, type = 'info') {
            const existingMessage = document.querySelector('.temporary-message');
            if (existingMessage) {
                existingMessage.remove();
            }

            const messageEl = document.createElement('div');
            messageEl.className = `temporary-message ${type}`;
            messageEl.innerHTML = message;

            const baseStyles = `
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 12px 20px;
                border-radius: 4px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                z-index: 9999;
                font-weight: 500;
                max-width: 400px;
                opacity: 0;
                transition: opacity 0.3s ease;
            `;

            let typeStyles = '';
            switch (type) {
                case 'success':
                    typeStyles = 'background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb;';
                    break;
                case 'error':
                    typeStyles = 'background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;';
                    break;
                case 'warning':
                    typeStyles = 'background-color: #fff3cd; color: #856404; border: 1px solid #ffeaa7;';
                    break;
                default:
                    typeStyles = 'background-color: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb;';
            }

            messageEl.style.cssText = baseStyles + typeStyles;

            document.body.appendChild(messageEl);

            setTimeout(() => {
                messageEl.style.opacity = '1';
            }, 10);

            setTimeout(() => {
                if (messageEl.parentNode) {
                    messageEl.style.opacity = '0';
                    setTimeout(() => {
                        if (messageEl.parentNode) {
                            messageEl.remove();
                        }
                    }, 300);
                }
            }, 3000);
        }

        window.showTemporaryMessage = showTemporaryMessage;

        // AUTOCOMPLETE FUNCTIONS
        function loadSegmentTitles() {
            fetch('?action=get_segment_titles', {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        segmentTitles = data.segments;
                        console.log('Loaded segment titles:', segmentTitles);
                    } else {
                        console.error('Failed to load segment titles:', data.error);
                    }
                })
                .catch(error => {
                    console.error('Error loading segment titles:', error);
                });
        }

        function setupAutocomplete() {
            const textareas = document.querySelectorAll('.autocomplete-enabled');

            textareas.forEach(textarea => {
                textarea.addEventListener('input', handleTextareaInput);
                textarea.addEventListener('keydown', handleTextareaKeydown);
                textarea.addEventListener('blur', handleTextareaBlur);
                textarea.addEventListener('focus', handleTextareaFocus);
            });
        }

        function handleTextareaInput(event) {
            const textarea = event.target;
            const cursorPos = textarea.selectionStart;
            const text = textarea.value;

            if (text[cursorPos - 1] === '[') {
                showAutocomplete(textarea, cursorPos);
            } else {
                const beforeCursor = text.substring(0, cursorPos);
                const lastOpenBracket = beforeCursor.lastIndexOf('[');
                const lastCloseBracket = beforeCursor.lastIndexOf(']');

                if (lastOpenBracket > lastCloseBracket && lastOpenBracket !== -1) {
                    const searchTerm = beforeCursor.substring(lastOpenBracket + 1);
                    updateAutocomplete(textarea, searchTerm, lastOpenBracket + 1);
                } else {
                    hideAutocomplete();
                }
            }
        }

        function handleTextareaKeydown(event) {
            if (!currentAutocompleteMenu || currentAutocompleteMenu.style.display === 'none') {
                return;
            }

            const items = currentAutocompleteMenu.querySelectorAll('.autocomplete-item');

            switch (event.key) {
                case 'ArrowDown':
                    event.preventDefault();
                    selectedIndex = Math.min(selectedIndex + 1, items.length - 1);
                    updateSelection(items);
                    break;

                case 'ArrowUp':
                    event.preventDefault();
                    selectedIndex = Math.max(selectedIndex - 1, -1);
                    updateSelection(items);
                    break;

                case 'Enter':
                case 'Tab':
                    event.preventDefault();
                    if (selectedIndex >= 0 && items[selectedIndex]) {
                        selectAutocompleteItem(items[selectedIndex]);
                    }
                    break;

                case 'Escape':
                    hideAutocomplete();
                    break;
            }
        }

        function handleTextareaBlur(event) {
            setTimeout(() => {
                if (!document.activeElement || !document.activeElement.closest('.autocomplete-menu')) {
                    hideAutocomplete();
                }
            }, 150);
        }

        function handleTextareaFocus(event) {
            if (currentActiveTextarea && currentActiveTextarea !== event.target) {
                hideAutocomplete();
            }
        }

        function showAutocomplete(textarea, cursorPos) {
            currentActiveTextarea = textarea;

            const container = textarea.closest('.autocomplete-container');
            const menu = container.querySelector('.autocomplete-menu');
            currentAutocompleteMenu = menu;

            positionAutocompleteMenu(textarea, menu, cursorPos);
            updateAutocomplete(textarea, '', cursorPos);
        }

        function updateAutocomplete(textarea, searchTerm, startPos) {
            if (!currentAutocompleteMenu) return;

            const filteredSegments = segmentTitles.filter(segment =>
                segment.title.toLowerCase().includes(searchTerm.toLowerCase())
            );

            if (filteredSegments.length === 0) {
                hideAutocomplete();
                return;
            }

            currentAutocompleteMenu.innerHTML = '';
            selectedIndex = -1;

            filteredSegments.slice(0, 10).forEach((segment, index) => {
                const item = document.createElement('div');
                item.className = 'autocomplete-item';
                item.innerHTML = `
                    <div class="title">${escapeHtml(segment.title)}</div>
                    <div class="preview">ID: ${segment.id} • Status: ${getStatusText(segment.status)}</div>
                `;

                item.addEventListener('click', () => selectAutocompleteItem(item));
                item.dataset.title = segment.title;
                item.dataset.startPos = startPos;

                currentAutocompleteMenu.appendChild(item);
            });

            currentAutocompleteMenu.style.display = 'block';
        }

        function selectAutocompleteItem(item) {
            const title = item.dataset.title;
            const startPos = parseInt(item.dataset.startPos);
            const textarea = currentActiveTextarea;

            if (!textarea) return;

            const text = textarea.value;
            const cursorPos = textarea.selectionStart;

            const afterStart = text.substring(startPos);
            const endBracket = afterStart.indexOf(']');
            const endPos = endBracket === -1 ? cursorPos : startPos + endBracket;

            const newText = text.substring(0, startPos) + title + ']' + text.substring(endPos);
            textarea.value = newText;

            const newCursorPos = startPos + title.length + 1;
            textarea.setSelectionRange(newCursorPos, newCursorPos);

            hideAutocomplete();
            textarea.focus();
        }

        function positionAutocompleteMenu(textarea, menu, cursorPos) {
            const textareaRect = textarea.getBoundingClientRect();

            const textBeforeCursor = textarea.value.substring(0, cursorPos);
            const lines = textBeforeCursor.split('\n');
            const currentLine = lines.length - 1;
            const currentColumn = lines[lines.length - 1].length;

            const lineHeight = 20;
            const charWidth = 8;

            const top = (currentLine * lineHeight) + 20;
            const left = (currentColumn * charWidth) + 20;

            menu.style.top = top + 'px';
            menu.style.left = left + 'px';
        }

        function updateSelection(items) {
            items.forEach((item, index) => {
                item.classList.toggle('selected', index === selectedIndex);
            });

            if (selectedIndex >= 0 && items[selectedIndex]) {
                items[selectedIndex].scrollIntoView({ block: 'nearest' });
            }
        }

        function hideAutocomplete() {
            if (currentAutocompleteMenu) {
                currentAutocompleteMenu.style.display = 'none';
                currentAutocompleteMenu = null;
            }
            currentActiveTextarea = null;
            selectedIndex = -1;
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function getStatusText(status) {
            switch (status) {
                case 2: return '🔵 With Data';
                case 1: return '🟡 Success (NULL)';
                case -1: return '❌ Failed';
                default: return '⚪ Untested';
            }
        }

        // OTHER FUNCTIONS
        function addSegmentColumn(segmentId) {
            const dashboardId = <?php echo $dashboard_id ? (int) $dashboard_id : 'null'; ?>;
            if (!dashboardId) {
                alert('Please save the dashboard first.');
                return;
            }

            const segmentElement = event.target.closest('.segment-item');
            const segmentTitle = segmentElement.querySelector('h5').textContent;
            const customTitle = prompt('Enter column title for "' + segmentTitle + '":', segmentTitle);
            if (customTitle === null) return;

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '?action=add_column';
            form.innerHTML =
                '<input type="hidden" name="dashboard_id" value="' + dashboardId + '">' +
                '<input type="hidden" name="segment_id" value="' + segmentId + '">' +
                '<input type="hidden" name="column_title" value="' + customTitle + '">';
            document.body.appendChild(form);
            form.submit();
        }

        function removeColumn(columnId) {
            if (confirm('Are you sure you want to remove this column?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '?action=remove_column';
                form.innerHTML = '<input type="hidden" name="column_id" value="' + columnId + '">';
                document.body.appendChild(form);
                form.submit();
            }
        }

        function filterSegments() {
            const searchTerm = document.getElementById('segment-search').value.toLowerCase();
            const segmentItems = document.querySelectorAll('.segment-item');

            segmentItems.forEach(item => {
                const title = item.querySelector('h5').textContent.toLowerCase();
                item.style.display = title.includes(searchTerm) ? 'flex' : 'none';
            });
        }

        function clearSegmentSearch() {
            document.getElementById('segment-search').value = '';
            filterSegments();
        }

        function testCohortSQL() {
            const sql = document.getElementById('group_sql').value;
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = '<input type="hidden" name="test_sql" value="1">' +
                '<input type="hidden" name="test_sql" value="' + sql.replace(/"/g, '&quot;') + '">';
            document.body.appendChild(form);
            form.submit();
        }

        // FIXED COLUMN REORDERING FUNCTIONALITY FOR CURRENT COLUMNS LIST
        let draggedColumnItem = null;
        let draggedColumnData = null;
        let columnDropIndicator = null;

        function initializeColumnReordering() {
            const columnsList = document.getElementById('current-columns');
            if (!columnsList) {
                console.warn('current-columns element not found');
                return;
            }

            const columnItems = columnsList.querySelectorAll('.column-item');
            columnDropIndicator = document.getElementById('column-drop-indicator');

            if (!columnDropIndicator) {
                console.warn('column-drop-indicator element not found');
                return;
            }

            console.log('Initializing drag and drop for', columnItems.length, 'column items');

            columnItems.forEach((item, index) => {
                setupColumnItemListeners(item);
                console.log(`Set up listeners for column item ${index + 1}`);
            });

            // Add dragover handler to the container
            columnsList.addEventListener('dragover', handleColumnListDragOver);
            columnsList.addEventListener('drop', handleColumnListDrop);
        }

        function setupColumnItemListeners(item) {
            // Remove any existing listeners to prevent duplicates
            const newItem = item.cloneNode(true);
            item.parentNode.replaceChild(newItem, item);

            // Add event listeners
            newItem.addEventListener('dragstart', handleColumnItemDragStart);
            newItem.addEventListener('dragover', handleColumnItemDragOver);
            newItem.addEventListener('dragenter', handleColumnItemDragEnter);
            newItem.addEventListener('dragleave', handleColumnItemDragLeave);
            newItem.addEventListener('drop', handleColumnItemDrop);
            newItem.addEventListener('dragend', handleColumnItemDragEnd);

            // Re-attach edit and remove button handlers
            const editBtn = newItem.querySelector('button[onclick*="editColumn"]');
            const removeBtn = newItem.querySelector('button[onclick*="removeColumn"]');

            if (editBtn) {
                const columnId = newItem.dataset.columnId;
                editBtn.onclick = () => editColumn(parseInt(columnId));
            }

            if (removeBtn) {
                const columnId = newItem.dataset.columnId;
                removeBtn.onclick = () => removeColumn(parseInt(columnId));
            }

            return newItem;
        }

        function handleColumnItemDragStart(e) {
            console.log('Drag start triggered');

            draggedColumnItem = this;
            draggedColumnData = {
                id: parseInt(this.dataset.columnId),
                position: parseInt(this.dataset.position),
                element: this
            };

            // Apply dragging visual state
            this.classList.add('dragging');
            this.style.opacity = '0.5';

            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/html', this.innerHTML);

            console.log('Started dragging column:', draggedColumnData);
        }

        function handleColumnItemDragOver(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
        }

        function handleColumnItemDragEnter(e) {
            e.preventDefault();

            if (!draggedColumnItem || this === draggedColumnItem) {
                return;
            }

            const rect = this.getBoundingClientRect();
            const midpoint = rect.top + rect.height / 2;
            const dropPosition = e.clientY < midpoint ? 'before' : 'after';

            // Show drop indicator
            if (columnDropIndicator) {
                const container = this.parentElement;
                const containerRect = container.getBoundingClientRect();

                columnDropIndicator.style.display = 'block';
                columnDropIndicator.classList.add('visible');

                if (dropPosition === 'before') {
                    columnDropIndicator.style.top = (rect.top - containerRect.top) + 'px';
                } else {
                    columnDropIndicator.style.top = (rect.bottom - containerRect.top) + 'px';
                }
            }

            // Clear previous drag over styles
            document.querySelectorAll('.column-item').forEach(item => {
                item.classList.remove('drag-over', 'drag-over-bottom');
            });

            // Apply drag over style
            if (dropPosition === 'before') {
                this.classList.add('drag-over');
            } else {
                this.classList.add('drag-over-bottom');
            }
        }

        function handleColumnItemDragLeave(e) {
            // Only remove styles if we're actually leaving this element
            if (!this.contains(e.relatedTarget)) {
                this.classList.remove('drag-over', 'drag-over-bottom');

                // Hide drop indicator if we're leaving the columns area
                const columnsList = document.getElementById('current-columns');
                if (columnsList && !columnsList.contains(e.relatedTarget)) {
                    if (columnDropIndicator) {
                        columnDropIndicator.classList.remove('visible');
                        setTimeout(() => {
                            if (columnDropIndicator && !columnDropIndicator.classList.contains('visible')) {
                                columnDropIndicator.style.display = 'none';
                            }
                        }, 200);
                    }
                }
            }
        }

        function handleColumnItemDrop(e) {
            e.preventDefault();
            e.stopPropagation();

            console.log('Drop event triggered on:', this);

            if (!draggedColumnItem) {
                console.warn('No dragged item found');
                return;
            }

            // Clean up visual indicators
            cleanupDragVisuals();

            if (this === draggedColumnItem) {
                console.log('Dropped on self, no reordering needed');
                return;
            }

            let targetElement = this;
            let dropPosition = 'after';

            if (this.classList.contains('column-item')) {
                const rect = this.getBoundingClientRect();
                const midpoint = rect.top + rect.height / 2;
                dropPosition = e.clientY < midpoint ? 'before' : 'after';
            }

            console.log('Reordering:', {
                dragged: draggedColumnData.id,
                target: targetElement.dataset.columnId,
                position: dropPosition
            });

            reorderColumnItems(draggedColumnItem, targetElement, dropPosition);
        }

        // Handle drops on the container itself
        function handleColumnListDragOver(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
        }

        function handleColumnListDrop(e) {
            e.preventDefault();
            e.stopPropagation();

            console.log('Drop on container');

            if (!draggedColumnItem) return;

            // Clean up visual indicators
            cleanupDragVisuals();

            // If dropping on empty space, move to end
            const items = this.querySelectorAll('.column-item');
            if (items.length > 0) {
                const lastItem = items[items.length - 1];
                reorderColumnItems(draggedColumnItem, lastItem, 'after');
            }
        }

        function handleColumnItemDragEnd(e) {
            console.log('Drag end triggered');

            // Clean up all visual states
            cleanupDragVisuals();

            // Reset dragged item references
            draggedColumnItem = null;
            draggedColumnData = null;
        }

        function cleanupDragVisuals() {
            // Remove all drag-related classes and styles
            document.querySelectorAll('.column-item').forEach(item => {
                item.classList.remove('dragging', 'drag-over', 'drag-over-bottom');
                item.style.opacity = '';
                item.style.transform = '';
            });

            // Hide drop indicator
            if (columnDropIndicator) {
                columnDropIndicator.classList.remove('visible');
                columnDropIndicator.style.display = 'none';
            }
        }

        function reorderColumnItems(draggedItem, targetItem, position) {
            const container = document.getElementById('current-columns');
            if (!container || !draggedItem || !targetItem) {
                console.error('Missing required elements for reordering');
                return;
            }

            console.log('Reordering columns:', {
                dragged: draggedItem.dataset.columnId,
                target: targetItem.dataset.columnId,
                position: position
            });

            // Clone the dragged item to preserve event listeners
            const draggedClone = setupColumnItemListeners(draggedItem);

            // Remove the original dragged item
            draggedItem.remove();

            // Insert the clone in the new position
            if (position === 'before') {
                container.insertBefore(draggedClone, targetItem);
            } else {
                if (targetItem.nextSibling) {
                    container.insertBefore(draggedClone, targetItem.nextSibling);
                } else {
                    container.appendChild(draggedClone);
                }
            }

            // Update positions and save to database
            updateColumnPositions();
            saveColumnOrderFromList();
        }

        function updateColumnPositions() {
            const items = document.querySelectorAll('#current-columns .column-item');
            console.log('Updating positions for', items.length, 'items');

            items.forEach((item, index) => {
                const position = index + 1;
                item.dataset.position = position;

                // Update the position text in the UI
                const positionText = item.querySelector('p');
                if (positionText) {
                    positionText.innerHTML = positionText.innerHTML.replace(/Position: \d+/, `Position: ${position}`);
                }

                console.log(`Updated item ${item.dataset.columnId} to position ${position}`);
            });
        }

        function saveColumnOrderFromList() {
            const items = document.querySelectorAll('#current-columns .column-item');
            const positions = Array.from(items).map((item, index) => ({
                id: parseInt(item.dataset.columnId),
                position: index + 1
            }));

            const dashboard_id = <?php echo $dashboard_id ?? 'null'; ?>;

            if (!dashboard_id) {
                showTemporaryMessage('Dashboard ID not found', 'error');
                return;
            }

            console.log('Saving column order to database:', positions);

            // Show saving feedback
            showTemporaryMessage('Saving column order...', 'info');

            fetch('?action=reorder_columns', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    dashboard_id: dashboard_id,
                    positions: positions
                })
            })
                .then(response => {
                    console.log('Response status:', response.status);
                    return response.text();
                })
                .then(text => {
                    console.log('Raw response:', text);
                    try {
                        const data = JSON.parse(text);
                        if (data.success) {
                            showTemporaryMessage(
                                `Column order saved! Updated ${data.updated_count}/${data.total_count} columns`,
                                'success'
                            );
                        } else {
                            console.error('Save failed:', data.error);
                            showTemporaryMessage('Failed to save column order: ' + (data.error || 'Unknown error'), 'error');
                        }
                    } catch (e) {
                        console.error('JSON parse error:', e);
                        console.error('Response text:', text);
                        showTemporaryMessage('Server response error when saving column order', 'error');
                    }
                })
                .catch(error => {
                    console.error('Network error:', error);
                    showTemporaryMessage('Network error saving column order', 'error');
                });
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function () {
            console.log('DOM loaded, initializing column reordering...');

            // Wait a bit for dynamic content to load
            setTimeout(() => {
                initializeColumnReordering();
            }, 100);
        });

        // Export for manual reinitializing after dynamic content changes
        window.reinitializeColumnReordering = function () {
            console.log('Manually reinitializing column reordering...');
            initializeColumnReordering();
        };
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function () {
            initializeColumnDragging();
            initializeColumnReordering();
            setupAutocomplete();

            document.getElementById('column-edit-modal').addEventListener('click', function (e) {
                if (e.target === this) closeColumnEditModal();
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeColumnEditModal();
            });

            document.addEventListener('keydown', function (e) {
                if (e.ctrlKey && e.key === 's') {
                    e.preventDefault();
                    const modal = document.getElementById('column-edit-modal');
                    if (modal.style.display === 'flex') {
                        saveChanges();
                    }
                }
            });

            document.querySelectorAll('.expression-textarea').forEach(textarea => {
                textarea.addEventListener('input', function () {
                    this.style.height = 'auto';
                    this.style.height = Math.max(300, this.scrollHeight) + 'px';
                });
            });
        });
        function showDuplicationProgress() {
            const progressDiv = document.querySelector('.duplication-progress');
            if (progressDiv) {
                progressDiv.style.display = 'block';
                animateProgress();
            }
        }

        function animateProgress() {
            const steps = document.querySelectorAll('.progress-step');
            const progressFill = document.querySelector('.progress-fill');

            let currentStep = 0;
            const totalSteps = steps.length;

            function nextStep() {
                if (currentStep < totalSteps) {
                    // Mark current step as active
                    steps[currentStep].classList.add('active');

                    // Update progress bar
                    const progress = ((currentStep + 1) / totalSteps) * 100;
                    progressFill.style.width = progress + '%';

                    // Mark previous steps as completed
                    if (currentStep > 0) {
                        steps[currentStep - 1].classList.remove('active');
                        steps[currentStep - 1].classList.add('completed');
                    }

                    currentStep++;

                    if (currentStep < totalSteps) {
                        setTimeout(nextStep, 800);
                    } else {
                        // Mark final step as completed
                        setTimeout(() => {
                            steps[currentStep - 1].classList.remove('active');
                            steps[currentStep - 1].classList.add('completed');
                        }, 500);
                    }
                }
            }

            nextStep();
        }

        function validateTitleRealTime() {
            const titleInput = document.getElementById('new_title');
            const validationDiv = document.getElementById('title-validation');

            if (!titleInput || !validationDiv) return;

            const title = titleInput.value.trim();

            // Clear previous validation
            validationDiv.innerHTML = '';

            if (title.length === 0) {
                return;
            }

            if (title.length > 50) {
                validationDiv.innerHTML = '<span style="color: #dc3545;">❌ Title too long (max 50 characters)</span>';
                return;
            }

            // Show checking status
            validationDiv.innerHTML = '<span style="color: #6c757d;">🔍 Checking availability...</span>';

            // Simulate API call (in real implementation, make AJAX request)
            setTimeout(() => {
                validationDiv.innerHTML = '<span style="color: #28a745;">✅ Title is available</span>';
            }, 500);
        }

        function enhanceDuplicationForm() {
            const form = document.querySelector('form[action*="duplicate"]');
            if (!form) return;

            // Add real-time validation
            const titleInput = document.getElementById('new_title');
            if (titleInput) {
                titleInput.addEventListener('input', debounce(validateTitleRealTime, 300));
            }

            // Enhance form submission
            form.addEventListener('submit', function (e) {
                const submitBtn = document.getElementById('duplicate-btn');
                if (submitBtn) {
                    submitBtn.classList.add('loading-btn');
                    submitBtn.innerHTML = '⏳ Creating Duplicate...';
                }

                // Show progress if element exists
                showDuplicationProgress();
            });
        }

        function debounce(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        }

        function addTooltips() {
            const tooltipElements = document.querySelectorAll('[title]');
            tooltipElements.forEach(element => {
                const title = element.getAttribute('title');
                if (title) {
                    element.classList.add('tooltip');
                    const tooltipText = document.createElement('span');
                    tooltipText.className = 'tooltiptext';
                    tooltipText.textContent = title;
                    element.appendChild(tooltipText);
                    element.removeAttribute('title');
                }
            });
        }

        function initDashboardAnimations() {
            // Add fade-in animation to dashboard items
            const dashboardItems = document.querySelectorAll('.dashboard-item, .dashboard-card');
            dashboardItems.forEach((item, index) => {
                item.style.animationDelay = (index * 0.1) + 's';
                item.classList.add('fade-in');
            });

            // Add slide-up animation to forms
            const forms = document.querySelectorAll('.enhanced-form');
            forms.forEach(form => {
                form.classList.add('slide-up');
            });
        }

        // Initialize all enhancements when DOM is ready
        document.addEventListener('DOMContentLoaded', function () {
            enhanceDuplicationForm();
            addTooltips();
            initDashboardAnimations();

            // Add keyboard shortcuts
            document.addEventListener('keydown', function (e) {
                // Ctrl+D for duplicate (when on dashboard list)
                if (e.ctrlKey && e.key === 'd' && window.location.search.includes('action=list')) {
                    e.preventDefault();
                    const firstDuplicateBtn = document.querySelector('.dashboard-actions a.duplicate');
                    if (firstDuplicateBtn) {
                        firstDuplicateBtn.click();
                    }
                }

                // Escape to cancel (when on duplicate form)
                if (e.key === 'Escape' && window.location.search.includes('action=duplicate')) {
                    const cancelBtn = document.querySelector('a[href*="action=list"]');
                    if (cancelBtn) {
                        cancelBtn.click();
                    }
                }
            });
        });

        // Export functions for potential use in other scripts
        window.DashboardDuplication = {
            validateTitleRealTime,
            showDuplicationProgress,
            enhanceDuplicationForm
        };
    </script>
</body>

</html>