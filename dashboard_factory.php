/**
 * Create new dashboard
 */
function createDashboard($title, $group_sql, $active) {
    // Get current user from session or environment (adjust as needed)
    $created_by = $_SESSION['username'] ?? $_SERVER['USER'] ?? 'system';
    
    $sql = "INSERT INTO dashboards (title, group_sql, active, when_created, created_by) VALUES (?, ?, ?, datetime('now<?php
/**
 * Dashboard Designer Framework
 * Create and configure dashboards with patient cohorts and SQL segment columns
 */

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/dashboard_designer.log');
error_reporting(E_ALL);

// Include required files
include_once 'sqlite_utils.php';
include_once 'oracle_utils.php';
include_once 'general_utils.php';

// Get parameters
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$dashboard_id = $_GET['dashboard_id'] ?? $_POST['dashboard_id'] ?? null;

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
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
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
        input, textarea, select {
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
        .flex-container {
            display: flex;
            gap: 20px;
        }
        .flex-item {
            flex: 1;
        }
        .columns-designer {
            border: 1px solid #dee2e6;
            border-radius: 4px;
            overflow: hidden;
        }
        .columns-header {
            background-color: #007bff;
            color: white;
            padding: 10px 15px;
            font-weight: bold;
        }
        .columns-list {
            max-height: 400px;
            overflow-y: auto;
        }
        .column-item {
            padding: 10px 15px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: move;
        }
        .column-item:last-child {
            border-bottom: none;
        }
        .column-item:hover {
            background-color: #f8f9fa;
        }
        .column-item.dragging {
            opacity: 0.5;
        }
        .column-info {
            flex: 1;
        }
        .column-info h5 {
            margin: 0 0 3px 0;
            font-size: 14px;
            color: #495057;
        }
        .column-info p {
            margin: 0;
            font-size: 12px;
            color: #6c757d;
        }
        .column-actions {
            display: flex;
            gap: 5px;
        }
        .column-actions button {
            padding: 4px 8px;
            font-size: 12px;
            margin: 0;
        }
        .segments-selector {
            border: 1px solid #dee2e6;
            border-radius: 4px;
            overflow: hidden;
        }
        .segments-header {
            background-color: #28a745;
            color: white;
            padding: 10px 15px;
            font-weight: bold;
        }
        .segments-list {
            max-height: 400px;
            overflow-y: auto;
        }
        .segment-item {
            padding: 10px 15px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .segment-item:last-child {
            border-bottom: none;
        }
        .segment-item:hover {
            background-color: #f8f9fa;
        }
        .segment-info {
            flex: 1;
        }
        .segment-info h5 {
            margin: 0 0 3px 0;
            font-size: 14px;
            color: #495057;
        }
        .segment-info p {
            margin: 0;
            font-size: 12px;
            color: #6c757d;
        }
        .status-badge {
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
        }
        .status-2 { background-color: #d1ecf1; color: #0c5460; }
        .status-1 { background-color: #fff3cd; color: #856404; }
        .status--1 { background-color: #f8d7da; color: #721c24; }
        .status-null { background-color: #e2e3e5; color: #495057; }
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
            margin-right: 8px;
        }
        .drag-handle:hover {
            color: #495057;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🎛️ Dashboard Designer</h1>
        
        <!-- Navigation -->
        <div class="nav-buttons">
            <a href="?action=list" <?php echo ($action == 'list') ? 'class="active"' : ''; ?>>📋 Dashboard List</a>
            <a href="?action=create" <?php echo ($action == 'create') ? 'class="active"' : ''; ?>>➕ Create New Dashboard</a>
            <?php if ($dashboard_id): ?>
                <a href="?action=edit&dashboard_id=<?php echo $dashboard_id; ?>" <?php echo ($action == 'edit') ? 'class="active"' : ''; ?>>✏️ Edit Dashboard</a>
                <a href="?action=preview&dashboard_id=<?php echo $dashboard_id; ?>" <?php echo ($action == 'preview') ? 'class="active"' : ''; ?>>👁️ Preview Dashboard</a>
            <?php endif; ?>
        </div>

        <?php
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
            case 'reorder_columns':
                handleReorderColumns();
                break;
            default:
                showDashboardList();
        }
        ?>
    </div>

    <script>
        // Drag and drop functionality for column reordering
        let draggedElement = null;

        function initializeDragAndDrop() {
            const columnItems = document.querySelectorAll('.column-item');
            columnItems.forEach(item => {
                item.addEventListener('dragstart', handleDragStart);
                item.addEventListener('dragover', handleDragOver);
                item.addEventListener('drop', handleDrop);
                item.addEventListener('dragend', handleDragEnd);
            });
        }

        function handleDragStart(e) {
            draggedElement = this;
            this.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/html', this.outerHTML);
        }

        function handleDragOver(e) {
            if (e.preventDefault) e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            return false;
        }

        function handleDrop(e) {
            if (e.stopPropagation) e.stopPropagation();
            
            if (draggedElement !== this) {
                const draggedId = draggedElement.dataset.columnId;
                const targetId = this.dataset.columnId;
                
                // Swap positions in DOM
                const parent = this.parentNode;
                const draggedIndex = Array.from(parent.children).indexOf(draggedElement);
                const targetIndex = Array.from(parent.children).indexOf(this);
                
                if (draggedIndex < targetIndex) {
                    parent.insertBefore(draggedElement, this.nextSibling);
                } else {
                    parent.insertBefore(draggedElement, this);
                }
                
                // Update positions via AJAX
                updateColumnOrder();
            }
            
            return false;
        }

        function handleDragEnd(e) {
            this.classList.remove('dragging');
            draggedElement = null;
        }

        function updateColumnOrder() {
            const columns = document.querySelectorAll('.column-item');
            const positions = Array.from(columns).map((item, index) => ({
                id: item.dataset.columnId,
                position: index + 1
            }));
            
            fetch('?action=reorder_columns', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    dashboard_id: <?php echo $dashboard_id ?? 'null'; ?>,
                    positions: positions
                })
            });
        }

        // Initialize drag and drop when page loads
        document.addEventListener('DOMContentLoaded', initializeDragAndDrop);

        // Test cohort SQL
        function testCohortSQL() {
            const sql = document.getElementById('group_sql').value;
            if (!sql.trim()) {
                alert('Please enter a SQL query first.');
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '?action=test_cohort';
            
            const sqlInput = document.createElement('input');
            sqlInput.type = 'hidden';
            sqlInput.name = 'test_sql';
            sqlInput.value = sql;
            
            form.appendChild(sqlInput);
            document.body.appendChild(form);
            form.submit();
        }

        // Add segment as column
        function addSegmentColumn(segmentId) {
            const dashboardId = <?php echo $dashboard_id ?? 'null'; ?>;
            if (!dashboardId) {
                alert('Please save the dashboard first.');
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '?action=add_column';
            
            const dashInput = document.createElement('input');
            dashInput.type = 'hidden';
            dashInput.name = 'dashboard_id';
            dashInput.value = dashboardId;
            
            const segInput = document.createElement('input');
            segInput.type = 'hidden';
            segInput.name = 'segment_id';
            segInput.value = segmentId;
            
            form.appendChild(dashInput);
            form.appendChild(segInput);
            document.body.appendChild(form);
            form.submit();
        }

        // Remove column
        function removeColumn(columnId) {
            if (confirm('Are you sure you want to remove this column?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '?action=remove_column';
                
                const columnInput = document.createElement('input');
                columnInput.type = 'hidden';
                columnInput.name = 'column_id';
                columnInput.value = columnId;
                
                form.appendChild(columnInput);
                document.body.appendChild(form);
                form.submit();
            }
        }
    </script>
</body>
</html>

<?php

/**
 * Show dashboard list
 */
function showDashboardList() {
    echo "<h2>📋 Dashboard List</h2>";
    
    $dashboards = getAllDashboards();
    
    if (empty($dashboards)) {
        echo "<div class='info'>No dashboards found. <a href='?action=create'>Create your first dashboard</a>.</div>";
        return;
    }
    
    echo "<div class='dashboard-list'>";
    foreach ($dashboards as $dashboard) {
        $column_count = getDashboardColumnCount($dashboard['id']);
        $status_text = $dashboard['active'] ? 'Active' : 'Inactive';
        $created_date = isset($dashboard['when_created']) ? date('Y-m-d', strtotime($dashboard['when_created'])) : 'Unknown';
        $created_by = !empty($dashboard['created_by']) ? ' by ' . htmlspecialchars($dashboard['created_by']) : '';
        
        echo "<div class='dashboard-item'>";
        echo "<div class='dashboard-info'>";
        echo "<h4>{$dashboard['title']}</h4>";
        echo "<p>{$column_count} columns • {$status_text} • Created {$created_date}{$created_by}</p>";
        if ($dashboard['last_runtime']) {
            echo "<p style='font-size: 12px; color: #6c757d;'>Last run: " . date('Y-m-d H:i', strtotime($dashboard['last_runtime'])) . "</p>";
        }
        echo "</div>";
        echo "<div class='dashboard-actions'>";
        echo "<a href='?action=preview&dashboard_id={$dashboard['id']}' class='preview'>👁️ Preview</a>";
        echo "<a href='?action=edit&dashboard_id={$dashboard['id']}' class='edit'>✏️ Edit</a>";
        echo "<a href='?action=delete&dashboard_id={$dashboard['id']}' class='delete' onclick='return confirm(\"Are you sure?\")'>🗑️ Delete</a>";
        echo "</div>";
        echo "</div>";
    }
    echo "</div>";
}

/**
 * Handle dashboard creation
 */
function handleDashboardCreate() {
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $title = $_POST['title'] ?? '';
        $group_sql = $_POST['group_sql'] ?? '';
        $active = isset($_POST['active']) ? 1 : 0;
        
        if (empty($title) || empty($group_sql)) {
            echo "<div class='error'>Title and Group SQL are required.</div>";
        } else {
            // Test the SQL first
            $test_result = testPatientCohortSQL($group_sql);
            if ($test_result['success']) {
                $dashboard_id = createDashboard($title, $group_sql, $active);
                if ($dashboard_id) {
                    echo "<div class='success'>Dashboard created successfully!</div>";
                    echo "<script>setTimeout(() => window.location.href = '?action=edit&dashboard_id=$dashboard_id', 1500);</script>";
                } else {
                    echo "<div class='error'>Failed to create dashboard.</div>";
                }
            } else {
                echo "<div class='error'>SQL Test Failed: " . htmlspecialchars($test_result['error']) . "</div>";
            }
        }
    }
    
    showDashboardForm();
}

/**
 * Handle dashboard editing
 */
function handleDashboardEdit($dashboard_id) {
    if (!$dashboard_id) {
        echo "<div class='error'>Dashboard ID required.</div>";
        return;
    }
    
    $dashboard = getDashboardById($dashboard_id);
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
            // Test the SQL first
            $test_result = testPatientCohortSQL($group_sql);
            if ($test_result['success']) {
                $updated = updateDashboard($dashboard_id, $title, $group_sql, $active);
                if ($updated) {
                    echo "<div class='success'>Dashboard updated successfully!</div>";
                    $dashboard = getDashboardById($dashboard_id); // Refresh data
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
    
    // Show columns designer
    showColumnsDesigner($dashboard_id);
}

/**
 * Show dashboard form
 */
function showDashboardForm($dashboard = null) {
    $title = $dashboard['title'] ?? '';
    $group_sql = $dashboard['group_sql'] ?? '';
    $active = $dashboard['active'] ?? 1;
    
    echo "<h3>📝 Dashboard Configuration</h3>";
    echo "<form method='POST'>";
    
    echo "<div class='form-group'>";
    echo "<label for='title'>Title * <small>(max 50 characters)</small></label>";
    echo "<input type='text' id='title' name='title' maxlength='50' value='" . htmlspecialchars($title) . "' required>";
    echo "</div>";
    
    echo "<div class='form-group'>";
    echo "<label for='group_sql'>Patient Cohort SQL * <small>(max 4000 characters)</small></label>";
    echo "<textarea id='group_sql' name='group_sql' maxlength='4000' required placeholder='SELECT encntr_id, patient_name FROM encounter WHERE ...'>" . htmlspecialchars($group_sql) . "</textarea>";
    echo "<small style='color: #6c757d;'>This SQL should return patient records. Must include 'encntr_id' column.</small>";
    echo "</div>";
    
    echo "<div class='form-group'>";
    echo "<label>";
    echo "<input type='checkbox' name='active' " . ($active ? 'checked' : '') . "> Active";
    echo "</label>";
    echo "</div>";
    
    echo "<button type='submit' class='success'>💾 Save Dashboard</button>";
    echo "<button type='button' onclick='testCohortSQL()'>🧪 Test SQL</button>";
    echo "</form>";
}

/**
 * Show columns designer
 */
function showColumnsDesigner($dashboard_id) {
    echo "<h3>📊 Columns Designer</h3>";
    
    echo "<div class='flex-container'>";
    
    // Current columns
    echo "<div class='flex-item'>";
    echo "<div class='columns-designer'>";
    echo "<div class='columns-header'>Current Dashboard Columns</div>";
    echo "<div class='columns-list' id='current-columns'>";
    
    $columns = getDashboardColumns($dashboard_id);
    if (empty($columns)) {
        echo "<div style='padding: 15px; text-align: center; color: #6c757d;'>No columns added yet</div>";
    } else {
        foreach ($columns as $column) {
            $status_class = getStatusClass($column['status']);
            $status_text = getStatusText($column['status']);
            $column_title = !empty($column['column_title']) ? $column['column_title'] : $column['segment_title'];
            $include_status = $column['include'] ? '✅' : '❌';
            
            echo "<div class='column-item' draggable='true' data-column-id='{$column['id']}'>";
            echo "<span class='drag-handle'>⋮⋮</span>";
            echo "<div class='column-info'>";
            echo "<h5>" . htmlspecialchars($column_title) . " {$include_status}</h5>";
            echo "<p>Position: {$column['column_position']} • <span class='status-badge $status_class'>$status_text</span>";
            if ($column['execution_msec']) {
                echo " • {$column['execution_msec']}ms";
            }
            echo "</p>";
            if (!empty($column['segment_key'])) {
                echo "<p style='font-size: 11px; color: #6c757d;'>Key: " . htmlspecialchars($column['segment_key']) . "</p>";
            }
            echo "</div>";
            echo "<div class='column-actions'>";
            echo "<button onclick='editColumn({$column['id']})' style='background: #ffc107; color: #212529;'>Edit</button>";
            echo "<button onclick='removeColumn({$column['id']})' class='danger'>Remove</button>";
            echo "</div>";
            echo "</div>";
        }
    }
    
    echo "</div>";
    echo "</div>";
    echo "</div>";
    
    // Available segments
    echo "<div class='flex-item'>";
    echo "<div class='segments-selector'>";
    echo "<div class='segments-header'>Available SQL Segments</div>";
    echo "<div class='segments-list'>";
    
    $segments = getAvailableSegments($dashboard_id);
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
    
    echo "</div>";
    echo "</div>";
    echo "</div>";
    
    echo "</div>";
}

/**
 * Show dashboard preview
 */
function showDashboardPreview($dashboard_id) {
    if (!$dashboard_id) {
        echo "<div class='error'>Dashboard ID required.</div>";
        return;
    }
    
    $dashboard = getDashboardById($dashboard_id);
    if (!$dashboard) {
        echo "<div class='error'>Dashboard not found.</div>";
        return;
    }
    
    echo "<h2>👁️ Dashboard Preview: " . htmlspecialchars($dashboard['title']) . "</h2>";
    
    // Show dashboard metadata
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
    
    // Get patient cohort
    echo "<h3>👥 Patient Cohort</h3>";
    $cohort_result = testPatientCohortSQL($dashboard['group_sql']);
    
    if (!$cohort_result['success']) {
        echo "<div class='error'>Cohort SQL Error: " . htmlspecialchars($cohort_result['error']) . "</div>";
        return;
    }
    
    $patients = $cohort_result['patients'];
    echo "<div class='info'>Found " . count($patients) . " patients in cohort</div>";
    
    // Get dashboard columns
    $columns = getDashboardColumns($dashboard_id);
    if (empty($columns)) {
        echo "<div class='warning'>No columns configured for this dashboard.</div>";
        return;
    }
    
    // Show preview table
    echo "<h3>📊 Dashboard Data Preview</h3>";
    echo "<div style='overflow-x: auto; border: 1px solid #dee2e6; border-radius: 4px;'>";
    echo "<table style='width: 100%; border-collapse: collapse; background: white;'>";
    
    // Table header
    echo "<thead style='background-color: #f8f9fa;'>";
    echo "<tr>";
    echo "<th style='padding: 10px; border-bottom: 2px solid #dee2e6; text-align: left;'>Patient ID</th>";
    foreach ($columns as $column) {
        $title = !empty($column['column_title']) ? $column['column_title'] : $column['segment_title'];
        echo "<th style='padding: 10px; border-bottom: 2px solid #dee2e6; text-align: left;'>" . htmlspecialchars($title) . "</th>";
    }
    echo "</tr>";
    echo "</thead>";
    
    // Table body - show first 10 patients
    echo "<tbody>";
    $preview_patients = array_slice($patients, 0, 10);
    
    foreach ($preview_patients as $patient) {
        echo "<tr>";
        echo "<td style='padding: 8px 10px; border-bottom: 1px solid #f8f9fa;'>" . htmlspecialchars($patient['ENCNTR_ID']) . "</td>";
        
        foreach ($columns as $column) {
            // For preview, we'll show placeholder data
            echo "<td style='padding: 8px 10px; border-bottom: 1px solid #f8f9fa; color: #6c757d;'>[Segment Data]</td>";
        }
        echo "</tr>";
    }
    
    if (count($patients) > 10) {
        echo "<tr>";
        echo "<td colspan='" . (count($columns) + 1) . "' style='padding: 10px; text-align: center; color: #6c757d; font-style: italic;'>";
        echo "... and " . (count($patients) - 10) . " more patients";
        echo "</td>";
        echo "</tr>";
    }
    
    echo "</tbody>";
    echo "</table>";
    echo "</div>";
    
    echo "<div class='info' style='margin-top: 15px;'>";
    echo "<strong>Note:</strong> This is a preview showing table structure. ";
    echo "Actual segment data would be calculated when the dashboard is run.";
    echo "</div>";
}

/**
 * Handle dashboard deletion
 */
function handleDashboardDelete($dashboard_id) {
    if (!$dashboard_id) {
        echo "<div class='error'>Dashboard ID required.</div>";
        return;
    }
    
    $deleted = deleteDashboard($dashboard_id);
    if ($deleted) {
        echo "<div class='success'>Dashboard deleted successfully!</div>";
        echo "<script>setTimeout(() => window.location.href = '?action=list', 1500);</script>";
    } else {
        echo "<div class='error'>Failed to delete dashboard.</div>";
    }
}

/**
 * Test cohort SQL
 */
function testCohortSQL() {
    if (!isset($_POST['test_sql'])) {
        return;
    }
    
    $sql = $_POST['test_sql'];
    echo "<div class='test-results'>";
    echo "<h4>🧪 SQL Test Results</h4>";
    
    $result = testPatientCohortSQL($sql);
    
    if ($result['success']) {
        $patients = $result['patients'];
        echo "<div class='success'>✅ SQL executed successfully! Found " . count($patients) . " patients.</div>";
        
        if (!empty($patients)) {
            echo "<h5>📋 Patient Preview (first 10 rows):</h5>";
            echo "<div class='patients-preview'>";
            
            $preview_patients = array_slice($patients, 0, 10);
            foreach ($preview_patients as $index => $patient) {
                $encntr_id = $patient['ENCNTR_ID'] ?? 'N/A';
                $name = $patient['PATIENT_NAME'] ?? $patient['NAME'] ?? $patient['NAME_LAST'] ?? 'Name not available';
                
                echo "<div class='patient-row'>";
                echo "<strong>#{$encntr_id}</strong> - " . htmlspecialchars($name);
                
                // Show other available fields
                $other_fields = [];
                foreach ($patient as $key => $value) {
                    if (!in_array($key, ['ENCNTR_ID', 'PATIENT_NAME', 'NAME', 'NAME_LAST']) && $value !== null) {
                        $other_fields[] = $key . ': ' . $value;
                    }
                }
                if (!empty($other_fields)) {
                    echo " <small style='color: #6c757d;'>(" . implode(', ', array_slice($other_fields, 0, 3)) . ")</small>";
                }
                
                echo "</div>";
            }
            
            if (count($patients) > 10) {
                echo "<div class='patient-row' style='text-align: center; font-style: italic; color: #6c757d;'>";
                echo "... and " . (count($patients) - 10) . " more patients";
                echo "</div>";
            }
            
            echo "</div>";
        }
        
        // Show column information
        if (!empty($patients)) {
            $columns = array_keys($patients[0]);
            echo "<h5>📊 Available Columns:</h5>";
            echo "<div style='background: #f8f9fa; padding: 10px; border-radius: 4px; font-family: monospace; font-size: 12px;'>";
            echo implode(', ', $columns);
            echo "</div>";
            
            if (!in_array('ENCNTR_ID', $columns)) {
                echo "<div class='warning'>⚠️ Warning: 'ENCNTR_ID' column not found. This column is required for dashboard functionality.</div>";
            }
        }
        
    } else {
        echo "<div class='error'>❌ SQL Error: " . htmlspecialchars($result['error']) . "</div>";
    }
    
    echo "<div class='sql-display'>" . htmlspecialchars($sql) . "</div>";
    echo "</div>";
}

/**
 * Handle adding column
 */
function handleAddColumn() {
    $dashboard_id = $_POST['dashboard_id'] ?? null;
    $segment_id = $_POST['segment_id'] ?? null;
    
    if (!$dashboard_id || !$segment_id) {
        echo "<div class='error'>Dashboard ID and Segment ID required.</div>";
        return;
    }
    
    $added = addDashboardColumn($dashboard_id, $segment_id);
    if ($added) {
        echo "<script>window.location.href = '?action=edit&dashboard_id=$dashboard_id';</script>";
    } else {
        echo "<div class='error'>Failed to add column.</div>";
    }
}

/**
 * Handle removing column
 */
function handleRemoveColumn() {
    $column_id = $_POST['column_id'] ?? null;
    
    if (!$column_id) {
        echo "<div class='error'>Column ID required.</div>";
        return;
    }
    
    // Get dashboard_id before deletion for redirect
    $column = getDashboardColumnById($column_id);
    $dashboard_id = $column['dashboard_id'] ?? null;
    
    $removed = removeDashboardColumn($column_id);
    if ($removed && $dashboard_id) {
        echo "<script>window.location.href = '?action=edit&dashboard_id=$dashboard_id';</script>";
    } else {
        echo "<div class='error'>Failed to remove column.</div>";
    }
}

/**
 * Handle reordering columns
 */
function handleReorderColumns() {
    $input = json_decode(file_get_contents('php://input'), true);
    $dashboard_id = $input['dashboard_id'] ?? null;
    $positions = $input['positions'] ?? [];
    
    if (!$dashboard_id || empty($positions)) {
        http_response_code(400);
        return;
    }
    
    $updated = updateColumnPositions($positions);
    
    header('Content-Type: application/json');
    echo json_encode(['success' => $updated]);
}

// Database functions

/**
 * Get all dashboards
 */
function getAllDashboards() {
    $sql = "SELECT * FROM dashboards ORDER BY title";
    return getMultipleRowsSQLite($sql, []);
}

/**
 * Get dashboard by ID
 */
function getDashboardById($dashboard_id) {
    $sql = "SELECT * FROM dashboards WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$dashboard_id]);
    return $result ? $result[0] : null;
}

/**
 * Create new dashboard
 */
function createDashboard($title, $description, $group_sql, $active) {
    $sql = "INSERT INTO dashboards (title, description, group_sql, active, created_at) VALUES (?, ?, ?, ?, datetime('now'))";
    $params = [$title, $description, $group_sql, $active];
    
    $result = executeSQLite($sql, $params);
    if ($result) {
        return getLastInsertIdSQLite();
    }
    return false;
}

/**
 * Update dashboard
 */
function updateDashboard($dashboard_id, $title, $description, $group_sql, $active) {
    $sql = "UPDATE dashboards SET title = ?, description = ?, group_sql = ?, active = ?, updated_at = datetime('now') WHERE id = ?";
    $params = [$title, $description, $group_sql, $active, $dashboard_id];
    
    return executeSQLite($sql, $params);
}

/**
 * Delete dashboard and its columns
 */
function deleteDashboard($dashboard_id) {
    try {
        // Delete dashboard columns first
        $sql1 = "DELETE FROM dashboard_columns WHERE dashboard_id = ?";
        executeSQLite($sql1, [$dashboard_id]);
        
        // Delete dashboard
        $sql2 = "DELETE FROM dashboards WHERE id = ?";
        return executeSQLite($sql2, [$dashboard_id]);
    } catch (Exception $e) {
        error_log("Error deleting dashboard: " . $e->getMessage());
        return false;
    }
}

/**
 * Get dashboard column count
 */
function getDashboardColumnCount($dashboard_id) {
    $sql = "SELECT COUNT(*) as count FROM dashboard_columns WHERE dashboard_id = ?";
    $result = getMultipleRowsSQLite($sql, [$dashboard_id]);
    return $result ? $result[0]['count'] : 0;
}

/**
 * Get dashboard columns
 */
function getDashboardColumns($dashboard_id) {
    $sql = "
        SELECT dc.*, ss.title as segment_title, ss.status, ss.execution_msec
        FROM dashboard_columns dc
        JOIN sql_segments ss ON dc.segment_id = ss.id
        WHERE dc.dashboard_id = ?
        ORDER BY dc.position
    ";
    return getMultipleRowsSQLite($sql, [$dashboard_id]);
}

/**
 * Get dashboard column by ID
 */
function getDashboardColumnById($column_id) {
    $sql = "SELECT * FROM dashboard_columns WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$column_id]);
    return $result ? $result[0] : null;
}

/**
 * Get available segments (not already in dashboard)
 */
function getAvailableSegments($dashboard_id) {
    $sql = "
        SELECT ss.*
        FROM sql_segments ss
        WHERE ss.id NOT IN (
            SELECT segment_id 
            FROM dashboard_columns 
            WHERE dashboard_id = ?
        )
        ORDER BY ss.title
    ";
    return getMultipleRowsSQLite($sql, [$dashboard_id]);
}

/**
 * Add column to dashboard
 */
function addDashboardColumn($dashboard_id, $segment_id) {
    // Get next position
    $position_sql = "SELECT COALESCE(MAX(position), 0) + 1 as next_position FROM dashboard_columns WHERE dashboard_id = ?";
    $position_result = getMultipleRowsSQLite($position_sql, [$dashboard_id]);
    $position = $position_result[0]['next_position'];
    
    $sql = "INSERT INTO dashboard_columns (dashboard_id, segment_id, position, created_at) VALUES (?, ?, ?, datetime('now'))";
    $params = [$dashboard_id, $segment_id, $position];
    
    return executeSQLite($sql, $params);
}

/**
 * Remove column from dashboard
 */
function removeDashboardColumn($column_id) {
    // Get column info for reordering
    $column = getDashboardColumnById($column_id);
    
    // Delete the column
    $sql = "DELETE FROM dashboard_columns WHERE id = ?";
    $result = executeSQLite($sql, [$column_id]);
    
    if ($result && $column) {
        // Reorder remaining columns
        $reorder_sql = "UPDATE dashboard_columns SET position = position - 1 WHERE dashboard_id = ? AND position > ?";
        executeSQLite($reorder_sql, [$column['dashboard_id'], $column['position']]);
    }
    
    return $result;
}

/**
 * Update column positions
 */
function updateColumnPositions($positions) {
    try {
        foreach ($positions as $pos) {
            $sql = "UPDATE dashboard_columns SET position = ? WHERE id = ?";
            executeSQLite($sql, [$pos['position'], $pos['id']]);
        }
        return true;
    } catch (Exception $e) {
        error_log("Error updating column positions: " . $e->getMessage());
        return false;
    }
}

/**
 * Test patient cohort SQL
 */
function testPatientCohortSQL($sql) {
    try {
        // Replace any placeholders for testing
        $test_sql = str_replace('[ward_cd]', '20417393', $sql);
        $test_sql = str_replace('{{ward_cd}}', '20417393', $test_sql);
        
        error_log("Testing cohort SQL: " . $test_sql);
        
        $patients = getMultipleRows($test_sql, []);
        
        error_log("Cohort SQL returned " . count($patients) . " rows");
        
        return [
            'success' => true,
            'patients' => $patients,
            'count' => count($patients)
        ];
        
    } catch (Exception $e) {
        error_log("Error testing cohort SQL: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'patients' => [],
            'count' => 0
        ];
    }
}

/**
 * Get status CSS class
 */
function getStatusClass($status) {
    switch ($status) {
        case 2: return 'status-2';
        case 1: return 'status-1';
        case -1: return 'status--1';
        default: return 'status-null';
    }
}

/**
 * Get status text
 */
function getStatusText($status) {
    switch ($status) {
        case 2: return '🔵 With Data';
        case 1: return '🟡 Success (NULL)';
        case -1: return '❌ Failed';
        default: return '⚪ Untested';
    }
}

/**
 * Create new dashboard
 */
function createDashboard($title, $group_sql, $active) {
    // Get current user from session or environment (adjust as needed)
    $created_by = $_SESSION['username'] ?? $_SERVER['USER'] ?? 'system';
    
    $sql = "INSERT INTO dashboards (title, group_sql, active, when_created, created_by) VALUES (?, ?, ?, datetime('now'), ?)";
    $params = [$title, $group_sql, $active, $created_by];
    
    $result = executeSQLite($sql, $params);
    if ($result) {
        return getLastInsertIdSQLite();
    }
    return false;
}

/**
 * Update dashboard
 */
function updateDashboard($dashboard_id, $title, $group_sql, $active) {
    $sql = "UPDATE dashboards SET title = ?, group_sql = ?, active = ? WHERE id = ?";
    $params = [$title, $group_sql, $active, $dashboard_id];
    
    return executeSQLite($sql, $params);
}

/**
 * Delete dashboard and its columns
 */
function deleteDashboard($dashboard_id) {
    try {
        // Delete dashboard columns first
        $sql1 = "DELETE FROM dashboard_columns WHERE dashboard_id = ?";
        executeSQLite($sql1, [$dashboard_id]);
        
        // Delete dashboard
        $sql2 = "DELETE FROM dashboards WHERE id = ?";
        return executeSQLite($sql2, [$dashboard_id]);
    } catch (Exception $e) {
        error_log("Error deleting dashboard: " . $e->getMessage());
        return false;
    }
}

/**
 * Get dashboard column count
 */
function getDashboardColumnCount($dashboard_id) {
    $sql = "SELECT COUNT(*) as count FROM dashboard_columns WHERE dashboard_id = ?";
    $result = getMultipleRowsSQLite($sql, [$dashboard_id]);
    return $result ? $result[0]['count'] : 0;
}

/**
 * Get dashboard columns
 */
function getDashboardColumns($dashboard_id) {
    $sql = "
        SELECT dc.*, ss.title as segment_title, ss.status, ss.execution_msec
        FROM dashboard_columns dc
        JOIN sql_segments ss ON dc.sql_segment_id = ss.id
        WHERE dc.dashboard_id = ?
        ORDER BY dc.column_position
    ";
    return getMultipleRowsSQLite($sql, [$dashboard_id]);
}

/**
 * Get dashboard column by ID
 */
function getDashboardColumnById($column_id) {
    $sql = "SELECT * FROM dashboard_columns WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$column_id]);
    return $result ? $result[0] : null;
}

/**
 * Get available segments (not already in dashboard)
 */
function getAvailableSegments($dashboard_id) {
    $sql = "
        SELECT ss.*
        FROM sql_segments ss
        WHERE ss.id NOT IN (
            SELECT sql_segment_id 
            FROM dashboard_columns 
            WHERE dashboard_id = ?
        )
        ORDER BY ss.title
    ";
    return getMultipleRowsSQLite($sql, [$dashboard_id]);
}

/**
 * Add column to dashboard
 */
function addDashboardColumn($dashboard_id, $segment_id) {
    // Get next position
    $position_sql = "SELECT COALESCE(MAX(column_position), 0) + 1 as next_position FROM dashboard_columns WHERE dashboard_id = ?";
    $position_result = getMultipleRowsSQLite($position_sql, [$dashboard_id]);
    $position = $position_result[0]['next_position'];
    
    // Get segment info for default values
    $segment_sql = "SELECT title FROM sql_segments WHERE id = ? LIMIT 1";
    $segment_result = getMultipleRowsSQLite($segment_sql, [$segment_id]);
    $segment_title = $segment_result ? $segment_result[0]['title'] : 'Column ' . $position;
    
    $sql = "INSERT INTO dashboard_columns (dashboard_id, sql_segment_id, column_position, column_title, include, when_added) VALUES (?, ?, ?, ?, 1, datetime('now'))";
    $params = [$dashboard_id, $segment_id, $position, $segment_title];
    
    return executeSQLite($sql, $params);
}

/**
 * Remove column from dashboard
 */
function removeDashboardColumn($column_id) {
    // Get column info for reordering
    $column = getDashboardColumnById($column_id);
    
    // Delete the column
    $sql = "DELETE FROM dashboard_columns WHERE id = ?";
    $result = executeSQLite($sql, [$column_id]);
    
    if ($result && $column) {
        // Reorder remaining columns
        $reorder_sql = "UPDATE dashboard_columns SET column_position = column_position - 1 WHERE dashboard_id = ? AND column_position > ?";
        executeSQLite($reorder_sql, [$column['dashboard_id'], $column['column_position']]);
    }
    
    return $result;
}

/**
 * Update column positions
 */
function updateColumnPositions($positions) {
    try {
        foreach ($positions as $pos) {
            $sql = "UPDATE dashboard_columns SET column_position = ? WHERE id = ?";
            executeSQLite($sql, [$pos['position'], $pos['id']]);
        }
        return true;
    } catch (Exception $e) {
        error_log("Error updating column positions: " . $e->getMessage());
        return false;
    }
}

/**
 * Test patient cohort SQL
 */
function testPatientCohortSQL($sql) {
    try {
        // Replace any placeholders for testing
        $test_sql = str_replace('[ward_cd]', '20417393', $sql);
        $test_sql = str_replace('{{ward_cd}}', '20417393', $test_sql);
        
        error_log("Testing cohort SQL: " . $test_sql);
        
        $patients = getMultipleRows($test_sql, []);
        
        error_log("Cohort SQL returned " . count($patients) . " rows");
        
        return [
            'success' => true,
            'patients' => $patients,
            'count' => count($patients)
        ];
        
    } catch (Exception $e) {
        error_log("Error testing cohort SQL: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'patients' => [],
            'count' => 0
        ];
    }
}

/**
 * Get status CSS class
 */
function getStatusClass($status) {
    switch ($status) {
        case 2: return 'status-2';
        case 1: return 'status-1';
        case -1: return 'status--1';
        default: return 'status-null';
    }
}

/**
 * Get status text
 */
function getStatusText($status) {
    switch ($status) {
        case 2: return '🔵 With Data';
        case 1: return '🟡 Success (NULL)';
        case -1: return '❌ Failed';
        default: return '⚪ Untested';
    }
}

// Add JavaScript function for editing columns
?>

<script>
// Additional JavaScript functions

// Edit column functionality
function editColumn(columnId) {
    // For now, just show an alert - you can expand this to show a modal/form
    alert('Column editing feature coming soon!\nColumn ID: ' + columnId);
    
    // Future implementation could show a modal with:
    // - Column title editing
    // - Include/exclude toggle
    // - Custom segment expressions
    // - Display formatting options
}

// Enhanced drag and drop with better visual feedback
function enhanceDragAndDrop() {
    const columnItems = document.querySelectorAll('.column-item');
    
    columnItems.forEach(item => {
        item.addEventListener('dragstart', function(e) {
            this.classList.add('dragging');
            this.style.opacity = '0.5';
            e.dataTransfer.effectAllowed = 'move';
        });
        
        item.addEventListener('dragend', function(e) {
            this.classList.remove('dragging');
            this.style.opacity = '';
        });
        
        item.addEventListener('dragover', function(e) {
            e.preventDefault();
            this.style.borderTop = '2px solid #007bff';
        });
        
        item.addEventListener('dragleave', function(e) {
            this.style.borderTop = '';
        });
        
        item.addEventListener('drop', function(e) {
            e.preventDefault();
            this.style.borderTop = '';
            // Handle the drop logic here
        });
    });
}

// Initialize enhanced drag and drop when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    enhanceDragAndDrop();
});
</script>

<?php

?>

?>