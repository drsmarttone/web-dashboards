<?php
/**
 * Debug CSV API Handlers - Catches PHP errors and outputs
 */

// Capture ALL output and errors
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Set headers immediately
header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

try {
    // Include required files with error checking
    if (!file_exists('sqlite_utils.php')) {
        throw new Exception('sqlite_utils.php not found');
    }
    require_once 'sqlite_utils.php';

    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    if (empty($action)) {
        throw new Exception('No action specified');
    }

    error_log("DEBUG: Processing action '$action'");

    $response = ['success' => false, 'error' => 'Unknown action'];

    switch ($action) {
        case 'get_templates':
            error_log("DEBUG: Getting templates");

            // Simple database test first
            try {
                $pdo = connectToSQLite();
                $stmt = $pdo->query("SELECT COUNT(*) FROM csv_templates");
                $count = $stmt->fetchColumn();
                error_log("DEBUG: Found $count templates in database");

                $stmt = $pdo->query("SELECT * FROM csv_templates ORDER BY when_created DESC");
                $templates = $stmt->fetchAll(PDO::FETCH_ASSOC);

                error_log("DEBUG: Successfully fetched templates: " . json_encode($templates));

                $response = ['success' => true, 'data' => $templates];

            } catch (Exception $e) {
                error_log("DEBUG: Database error: " . $e->getMessage());
                $response = ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
            }
            break;

        case 'get_segments':
            error_log("DEBUG: Getting segments");

            try {
                $pdo = connectToSQLite();

                // Check if table exists
                $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='sql_segments'");
                $tableExists = $stmt->fetch();

                if (!$tableExists) {
                    error_log("DEBUG: sql_segments table does not exist, creating it");

                    $pdo->exec("
                        CREATE TABLE sql_segments (
                            id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                            title TEXT(100) NOT NULL,
                            segment_value_expr TEXT(1000),
                            segment_dt_expr TEXT(1000),
                            status INTEGER,
                            execution_msec INTEGER,
                            required_parameters TEXT,
                            DESCRIPTION TEXT,
                            created_by TEXT(50),
                            when_created DATETIME DEFAULT (CURRENT_TIMESTAMP)
                        )
                    ");

                    // Add sample data
                    $pdo->exec("
                        INSERT INTO sql_segments (title, segment_value_expr, status, created_by) VALUES
                        ('Patient Name', '''Sample Patient''', 2, 'admin'),
                        ('Patient Age', '45', 2, 'admin'),
                        ('Hospital Number', '''H123456''', 2, 'admin')
                    ");
                }

                $stmt = $pdo->query("SELECT * FROM sql_segments ORDER BY title");
                $segments = $stmt->fetchAll(PDO::FETCH_ASSOC);

                error_log("DEBUG: Found " . count($segments) . " segments");

                $response = ['success' => true, 'data' => $segments];

            } catch (Exception $e) {
                error_log("DEBUG: Segments error: " . $e->getMessage());
                $response = ['success' => false, 'error' => 'Segments error: ' . $e->getMessage()];
            }
            break;

        case 'create_template':
            error_log("DEBUG: Creating template");

            $title = trim($_POST['title'] ?? '');
            $group_sql = trim($_POST['group_sql'] ?? '');
            $created_by = $_SESSION['username'] ?? 'demo_user';

            if (empty($title) || empty($group_sql)) {
                $response = ['success' => false, 'error' => 'Title and SQL are required'];
                break;
            }

            try {
                $pdo = connectToSQLite();

                // Check for duplicate title
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM csv_templates WHERE title = ?");
                $stmt->execute([$title]);
                if ($stmt->fetchColumn() > 0) {
                    $response = ['success' => false, 'error' => 'Template title already exists'];
                    break;
                }

                $stmt = $pdo->prepare("INSERT INTO csv_templates (title, group_sql, created_by) VALUES (?, ?, ?)");
                $result = $stmt->execute([$title, $group_sql, $created_by]);

                if ($result) {
                    $template_id = $pdo->lastInsertId();
                    error_log("DEBUG: Created template with ID: $template_id");
                    $response = ['success' => true, 'template_id' => $template_id];
                } else {
                    $response = ['success' => false, 'error' => 'Failed to create template'];
                }

            } catch (Exception $e) {
                error_log("DEBUG: Create template error: " . $e->getMessage());
                $response = ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
            }
            break;

        case 'get_template':
            $template_id = (int) ($_GET['template_id'] ?? $_POST['template_id'] ?? 0);

            if (!$template_id) {
                $response = ['success' => false, 'error' => 'Template ID required'];
                break;
            }

            try {
                $pdo = connectToSQLite();

                $stmt = $pdo->prepare("SELECT * FROM csv_templates WHERE id = ?");
                $stmt->execute([$template_id]);
                $template = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$template) {
                    $response = ['success' => false, 'error' => 'Template not found'];
                    break;
                }

                // Get columns
                $stmt = $pdo->prepare("
                    SELECT cc.*, ss.title as segment_title 
                    FROM csv_columns cc
                    LEFT JOIN sql_segments ss ON cc.sql_segment_id = ss.id
                    WHERE cc.csv_template_id = ? 
                    ORDER BY cc.column_position
                ");
                $stmt->execute([$template_id]);
                $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $response = [
                    'success' => true,
                    'template' => $template,
                    'columns' => $columns
                ];

            } catch (Exception $e) {
                error_log("DEBUG: Get template error: " . $e->getMessage());
                $response = ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
            }
            break;

        case 'add_column':
            $template_id = (int) ($_POST['template_id'] ?? 0);
            $segment_id = (int) ($_POST['segment_id'] ?? 0);
            $column_title = trim($_POST['column_title'] ?? '');

            if (!$template_id || !$segment_id) {
                $response = ['success' => false, 'error' => 'Template ID and Segment ID required'];
                break;
            }

            try {
                $pdo = connectToSQLite();

                // Get next position
                $stmt = $pdo->prepare("SELECT COALESCE(MAX(column_position), 0) + 1 FROM csv_columns WHERE csv_template_id = ?");
                $stmt->execute([$template_id]);
                $position = $stmt->fetchColumn();

                // Get segment title if not provided
                if (empty($column_title)) {
                    $stmt = $pdo->prepare("SELECT title FROM sql_segments WHERE id = ?");
                    $stmt->execute([$segment_id]);
                    $column_title = $stmt->fetchColumn() ?: 'Untitled';
                }

                $stmt = $pdo->prepare("INSERT INTO csv_columns (csv_template_id, column_position, sql_segment_id, column_title) VALUES (?, ?, ?, ?)");
                $result = $stmt->execute([$template_id, $position, $segment_id, $column_title]);

                if ($result) {
                    $response = ['success' => true, 'message' => 'Column added successfully'];
                } else {
                    $response = ['success' => false, 'error' => 'Failed to add column'];
                }

            } catch (Exception $e) {
                error_log("DEBUG: Add column error: " . $e->getMessage());
                $response = ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
            }
            break;

        case 'test_cohort':
            $sql = trim($_POST['sql'] ?? '');
            $limit = (int) ($_POST['limit'] ?? 5);

            if (empty($sql)) {
                $response = ['success' => false, 'error' => 'SQL is required'];
                break;
            }

            try {
                // For testing purposes, return dummy data
                $dummy_data = [];
                for ($i = 1; $i <= $limit; $i++) {
                    $dummy_data[] = [
                        'ENCNTR_ID' => $i,
                        'PERSON_ID' => $i + 100,
                        'PATIENT_NAME' => "Test Patient $i"
                    ];
                }

                $response = [
                    'success' => true,
                    'data' => $dummy_data,
                    'record_count' => count($dummy_data),
                    'sql' => $sql
                ];

            } catch (Exception $e) {
                error_log("DEBUG: Test cohort error: " . $e->getMessage());
                $response = ['success' => false, 'error' => 'Test error: ' . $e->getMessage()];
            }
            break;

        case 'generate_csv':
            $template_id = (int) ($_POST['template_id'] ?? 0);

            if (!$template_id) {
                $response = ['success' => false, 'error' => 'Template ID required'];
                break;
            }

            try {
                // Simple CSV generation for testing
                $pdo = connectToSQLite();

                // Get template
                $stmt = $pdo->prepare("SELECT * FROM csv_templates WHERE id = ?");
                $stmt->execute([$template_id]);
                $template = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$template) {
                    $response = ['success' => false, 'error' => 'Template not found'];
                    break;
                }

                // Get columns
                $stmt = $pdo->prepare("SELECT * FROM csv_columns WHERE csv_template_id = ? ORDER BY column_position");
                $stmt->execute([$template_id]);
                $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($columns)) {
                    $response = ['success' => false, 'error' => 'No columns defined'];
                    break;
                }

                // Generate test CSV data
                $csv_data = [];

                // Headers
                $headers = array_column($columns, 'column_title');
                $csv_data[] = $headers;

                // Test data rows
                for ($i = 1; $i <= 10; $i++) {
                    $row = [];
                    foreach ($columns as $column) {
                        $row[] = "Test " . $column['column_title'] . " $i";
                    }
                    $csv_data[] = $row;
                }

                // Save to file
                $filename = 'test_export_' . date('Y-m-d_H-i-s') . '.csv';
                $csv_dir = __DIR__ . '/generated_csv/';

                if (!is_dir($csv_dir)) {
                    mkdir($csv_dir, 0755, true);
                }

                $filepath = $csv_dir . $filename;
                $handle = fopen($filepath, 'w');

                if (!$handle) {
                    $response = ['success' => false, 'error' => 'Cannot create file'];
                    break;
                }

                foreach ($csv_data as $row) {
                    fputcsv($handle, $row);
                }
                fclose($handle);

                $filesize = filesize($filepath);

                $response = [
                    'success' => true,
                    'filename' => $filename,
                    'download_url' => 'csv_download.php?file=' . urlencode($filename),
                    'record_count' => count($csv_data) - 1, // Subtract header
                    'column_count' => count($headers),
                    'filesize' => formatBytes($filesize),
                    'filesize_bytes' => $filesize,
                    'template_title' => $template['title']
                ];

            } catch (Exception $e) {
                error_log("DEBUG: Generate CSV error: " . $e->getMessage());
                $response = ['success' => false, 'error' => 'Generation error: ' . $e->getMessage()];
            }
            break;

        case 'preview_csv':
            $template_id = (int) ($_POST['template_id'] ?? 0);
            $limit = (int) ($_POST['limit'] ?? 5);

            if (!$template_id) {
                $response = ['success' => false, 'error' => 'Template ID required'];
                break;
            }

            try {
                $pdo = connectToSQLite();

                // Get template
                $stmt = $pdo->prepare("SELECT * FROM csv_templates WHERE id = ?");
                $stmt->execute([$template_id]);
                $template = $stmt->fetch(PDO::FETCH_ASSOC);

                // Get columns
                $stmt = $pdo->prepare("SELECT * FROM csv_columns WHERE csv_template_id = ? ORDER BY column_position");
                $stmt->execute([$template_id]);
                $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $preview_data = [];

                // Headers
                $headers = array_column($columns, 'column_title');
                $preview_data[] = $headers;

                // Sample data
                for ($i = 1; $i <= $limit; $i++) {
                    $row = [];
                    foreach ($columns as $column) {
                        $row[] = "Preview " . $column['column_title'] . " $i";
                    }
                    $preview_data[] = $row;
                }

                $response = [
                    'success' => true,
                    'preview_data' => $preview_data,
                    'record_count' => $limit,
                    'column_count' => count($headers),
                    'template_title' => $template['title']
                ];

            } catch (Exception $e) {
                error_log("DEBUG: Preview error: " . $e->getMessage());
                $response = ['success' => false, 'error' => 'Preview error: ' . $e->getMessage()];
            }
            break;

        default:
            $response = ['success' => false, 'error' => "Unknown action: $action"];
    }

} catch (Exception $e) {
    error_log("DEBUG: Main exception: " . $e->getMessage());
    $response = ['success' => false, 'error' => 'Server error: ' . $e->getMessage()];
} catch (ParseError $e) {
    error_log("DEBUG: Parse error: " . $e->getMessage());
    $response = ['success' => false, 'error' => 'Parse error occurred'];
} catch (Error $e) {
    error_log("DEBUG: Fatal error: " . $e->getMessage());
    $response = ['success' => false, 'error' => 'Fatal error occurred'];
}

// Clear any captured output
$captured_output = ob_get_contents();
if (!empty($captured_output)) {
    error_log("DEBUG: Captured unexpected output: " . substr($captured_output, 0, 200));
}
ob_clean();

// Output clean JSON
echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
exit;

function formatBytes($size, $precision = 2)
{
    if ($size <= 0)
        return '0 B';
    $units = ['B', 'KB', 'MB', 'GB'];
    $base = log($size, 1024);
    return round(pow(1024, $base - floor($base)), $precision) . ' ' . $units[floor($base)];
}
?>