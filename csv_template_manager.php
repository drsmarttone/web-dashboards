<?php
/**
 * Enhanced CSV Template Manager with SQL Segment Search
 * 
 * This enhanced version adds search functionality to the Available SQL Segments panel
 * for better usability when working with many segments.
 */

// Include required files
require_once 'sqlite_utils.php';
require_once 'csv_utils.php';

// Initialize session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Set demo user if no authentication
if (!isset($_SESSION['username'])) {
    $_SESSION['username'] = 'demo_user';
}

// CSRF token generation
function generateCSRFToken()
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Handle API requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');

    $action = $_POST['action'];
    $response = ['success' => false, 'error' => 'Unknown action'];

    // CSRF validation for state-changing operations
    $safe_actions = ['get_templates', 'get_segments', 'test_cohort', 'search_segments'];
    if (!in_array($action, $safe_actions)) {
        if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
            echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
            exit;
        }
    }

    try {
        switch ($action) {
            case 'debug_cohort_data':
                $ward_cd = trim($_POST['ward_cd'] ?? '20417393');

                try {
                    // Test the exact cohort query
                    $cohort_sql = "select encntr_id,person_id from encounter where arrive_dt_tm between sysdate-21 and sysdate-14 and depart_dt_tm>sysdate-1";

                    // First, test without ward_cd filtering
                    $conn = connectToOracle('dashboard');
                    $result1 = getOracleRowsWithErrors($cohort_sql, [], '_cohort_test', $conn);

                    // Check if encounter table exists and has data
                    $table_check = getOracleRowsWithErrors("SELECT COUNT(*) as cnt FROM encounter WHERE ROWNUM <= 10", [], '_table_check', $conn);

                    // Check recent encounters
                    $recent_check = getOracleRowsWithErrors("SELECT COUNT(*) as cnt FROM encounter WHERE arrive_dt_tm >= SYSDATE-30", [], '_recent_check', $conn);

                    // Check date range specifically
                    $date_check = getOracleRowsWithErrors("SELECT COUNT(*) as cnt FROM encounter WHERE arrive_dt_tm between sysdate-21 and sysdate-14", [], '_date_check', $conn);

                    // Check departures
                    $depart_check = getOracleRowsWithErrors("SELECT COUNT(*) as cnt FROM encounter WHERE depart_dt_tm>sysdate-1", [], '_depart_check', $conn);

                    $response = [
                        'success' => true,
                        'cohort_sql' => $cohort_sql,
                        'cohort_result' => $result1,
                        'table_exists' => $table_check,
                        'recent_encounters' => $recent_check,
                        'date_range_matches' => $date_check,
                        'depart_matches' => $depart_check
                    ];

                } catch (Exception $e) {
                    $response = ['success' => false, 'error' => $e->getMessage()];
                }
                break;
            case 'test_template_sql':
                // Enable error logging
                error_reporting(E_ALL);
                ini_set('display_errors', 0); // Don't display errors in output

                $template_id = (int) ($_POST['template_id'] ?? 0);
                $ward_cd = trim($_POST['ward_cd'] ?? '20417393');
                $limit = (int) ($_POST['limit'] ?? 3);

                if (!$template_id) {
                    $response = ['success' => false, 'error' => 'Template ID required'];
                    break;
                }

                try {
                    $template = getCSVTemplate($template_id);
                    if (!$template) {
                        $response = ['success' => false, 'error' => 'Template not found'];
                        break;
                    }

                    error_log("Testing template SQL for template ID: $template_id, Ward: $ward_cd");

                    $result = testCohortSQL($template['group_sql'], $ward_cd, $limit);

                    error_log("SQL test result: " . json_encode($result));

                    $response = $result;

                    logCSVOperation('template_sql_tested', $template_id, [
                        'ward_cd' => $ward_cd,
                        'success' => $result['success']
                    ]);
                } catch (Exception $e) {
                    error_log("SQL test exception: " . $e->getMessage());
                    $response = [
                        'success' => false,
                        'error' => 'SQL test error: ' . $e->getMessage(),
                        'debug_info' => [
                            'template_id' => $template_id,
                            'ward_cd' => $ward_cd,
                            'exception_trace' => $e->getTraceAsString()
                        ]
                    ];
                }
                break;

            case 'validate_ward':
                error_reporting(E_ALL);
                ini_set('display_errors', 0);

                $ward_cd = trim($_POST['ward_cd'] ?? '');

                if (!$ward_cd) {
                    $response = ['success' => false, 'error' => 'Ward code required'];
                    break;
                }

                try {
                    error_log("Validating ward code: $ward_cd");

                    // Simple validation first - check if it's numeric and proper length
                    if (!preg_match('/^\d{8}$/', $ward_cd)) {
                        $response = [
                            'success' => false,
                            'error' => 'Ward code must be 8 digits',
                            'ward_code' => $ward_cd
                        ];
                        break;
                    }

                    // For now, let's do a basic Oracle connection test instead of complex validation
                    $conn = connectToOracle('dashboard');
                    if (!$conn) {
                        $response = [
                            'success' => false,
                            'error' => 'Cannot connect to Oracle database',
                            'ward_code' => $ward_cd
                        ];
                        break;
                    }

                    // Simple test query instead of complex ward validation
                    $test_sql = "SELECT '$ward_cd' as ward_code, SYSDATE as test_time FROM dual";
                    $result = getOracleRowsWithErrors($test_sql, [], '_ward_test', $conn);

                    if ($result['error']) {
                        $response = [
                            'success' => false,
                            'error' => 'Database query failed: ' . $result['error'],
                            'ward_code' => $ward_cd
                        ];
                    } else {
                        // For now, assume ward is valid if we can connect and query
                        $response = [
                            'success' => true,
                            'ward_name' => 'Ward ' . $ward_cd,
                            'patient_count' => 'Unknown (validation simplified)',
                            'message' => 'Ward code format is valid and database is accessible',
                            'ward_code' => $ward_cd
                        ];
                    }

                    logCSVOperation('ward_validated', null, [
                        'ward_cd' => $ward_cd,
                        'valid' => $response['success']
                    ]);

                } catch (Exception $e) {
                    error_log("Ward validation exception: " . $e->getMessage());
                    $response = [
                        'success' => false,
                        'error' => 'Ward validation error: ' . $e->getMessage(),
                        'ward_code' => $ward_cd,
                        'debug_info' => [
                            'exception_trace' => $e->getTraceAsString()
                        ]
                    ];
                }
                break;

            case 'test_connection':
                error_reporting(E_ALL);
                ini_set('display_errors', 0);

                try {
                    error_log("Testing Oracle database connection");

                    $conn = connectToOracle('dashboard');
                    if (!$conn) {
                        $response = [
                            'success' => false,
                            'error' => 'Failed to establish Oracle connection'
                        ];
                        break;
                    }

                    // Test with simple query
                    $test_sql = "SELECT SYSDATE as current_time, USER as current_user FROM dual";
                    $result = getOracleRowsWithErrors($test_sql, [], '_connection_test', $conn);

                    if ($result['error']) {
                        $response = [
                            'success' => false,
                            'error' => 'Database query failed: ' . $result['error']
                        ];
                    } else if (empty($result['rows'])) {
                        $response = [
                            'success' => false,
                            'error' => 'No response from database'
                        ];
                    } else {
                        $row = $result['rows'][0];
                        $response = [
                            'success' => true,
                            'connection_time' => $row['CURRENT_TIME'] ?? 'Unknown',
                            'database_user' => $row['CURRENT_USER'] ?? 'Unknown',
                            'message' => 'Oracle database connection successful'
                        ];
                    }

                    logCSVOperation('connection_tested', null, [
                        'success' => $response['success']
                    ]);

                } catch (Exception $e) {
                    error_log("Connection test exception: " . $e->getMessage());
                    $response = [
                        'success' => false,
                        'error' => 'Connection test failed: ' . $e->getMessage(),
                        'debug_info' => [
                            'exception_trace' => $e->getTraceAsString()
                        ]
                    ];
                }
                break;


            // Add or update this case in your switch statement in csv_template_manager.php

            case 'preview_csv':
                error_reporting(E_ALL);
                ini_set('display_errors', 0);

                $template_id = (int) ($_POST['template_id'] ?? 0);
                $limit = (int) ($_POST['limit'] ?? 5);

                if (!$template_id) {
                    $response = ['success' => false, 'error' => 'Template ID required'];
                    break;
                }


                try {
                    $start_time = microtime(true);


                    // Get template
                    $template = getCSVTemplate($template_id);
                    if (!$template) {
                        $response = ['success' => false, 'error' => 'Template not found'];
                        break;
                    }

                    error_log("Template found: " . $template['title']);

                    // Get columns
                    $columns = getCSVColumns($template_id);
                    if (empty($columns)) {
                        $response = ['success' => false, 'error' => 'No columns defined for template'];
                        break;
                    }

                    error_log("Found " . count($columns) . " columns for template");

                    // Test cohort SQL and get real patient data
                    error_log("Testing cohort SQL: " . substr($template['group_sql'], 0, 100) . "...");

                    $cohort_result = testCohortSQL($template['group_sql'], $ward_cd, $limit);
                    if (!$cohort_result['success']) {
                        $response = [
                            'success' => false,
                            'error' => 'Cohort query failed: ' . $cohort_result['error'],
                            'debug_info' => [
                                'template_id' => $template_id,
                                'ward_cd' => $ward_cd,
                                'cohort_sql' => $template['group_sql'],
                                'sql_used' => $cohort_result['sql'] ?? null
                            ]
                        ];
                        break;
                    }

                    $cohort_rows = $cohort_result['data'];
                    error_log("Cohort test successful, found " . count($cohort_rows) . " patient records");

                    if (empty($cohort_rows)) {
                        $response = [
                            'success' => false,
                            'error' => 'No patients found for ward code: ' . $ward_cd,
                            'debug_info' => [
                                'template_id' => $template_id,
                                'ward_cd' => $ward_cd,
                                'sql_used' => $cohort_result['sql'] ?? null
                            ]
                        ];
                        break;
                    }

                    // Build CSV structure with real data
                    $preview_data = [];
                    $headers = [];
                    $processing_errors = [];
                    $successful_rows = 0;

                    // Add headers
                    foreach ($columns as $column) {
                        $headers[] = $column['column_title'];
                    }
                    $preview_data[] = $headers;

                    error_log("Starting segment execution for " . count($cohort_rows) . " patients");

                    // Process each patient row with real segment execution
                    foreach ($cohort_rows as $index => $patient) {
                        if ($index >= $limit) {
                            break; // Limit preview rows
                        }

                        $row = [];
                        $patient_errors = [];
                        $patient_identifier = $patient['ENCNTR_ID'] ?? $patient['encntr_id'] ?? 'Unknown';

                        error_log("Processing patient " . ($index + 1) . " (ENCNTR_ID: $patient_identifier)");

                        foreach ($columns as $column_index => $column) {
                            try {
                                error_log("Executing segment '{$column['column_title']}' for patient $patient_identifier");

                                // Execute the actual segment for this patient
                                $segment_value = executeSegmentForPatient($patient, $column, $template['group_sql'], $ward_cd);

                                // Handle different types of returned values
                                if ($segment_value === null || $segment_value === '') {
                                    $row[] = null; // Will be displayed as NULL in frontend
                                } elseif (is_string($segment_value) && strtoupper(trim($segment_value)) === 'NULL') {
                                    $row[] = null;
                                } else {
                                    $row[] = $segment_value;
                                }

                                error_log("Segment result for '{$column['column_title']}': " . var_export($segment_value, true));

                            } catch (Exception $e) {
                                $error_msg = $e->getMessage();
                                error_log("Preview segment execution error for patient $patient_identifier, column '{$column['column_title']}': $error_msg");

                                $patient_errors[] = [
                                    'column' => $column['column_title'],
                                    'error' => $error_msg
                                ];

                                $row[] = 'ERROR: ' . substr($error_msg, 0, 50); // Truncate error message
                            }
                        }

                        $preview_data[] = $row;

                        if (empty($patient_errors)) {
                            $successful_rows++;
                        } else {
                            $processing_errors[] = [
                                'patient_id' => $patient_identifier,
                                'row_number' => $index + 1,
                                'errors' => $patient_errors
                            ];
                        }

                        error_log("Completed processing patient " . ($index + 1));
                    }

                    $end_time = microtime(true);
                    $duration_ms = round(($end_time - $start_time) * 1000);

                    error_log("Preview completed in {$duration_ms}ms. Successful rows: $successful_rows, Errors: " . count($processing_errors));

                    $response = [
                        'success' => true,
                        'preview_data' => $preview_data,
                        'record_count' => count($cohort_rows),
                        'total_records' => count($cohort_rows),
                        'preview_rows_processed' => count($preview_data) - 1, // Subtract header row
                        'successful_rows' => $successful_rows,
                        'column_count' => count($columns),
                        'duration_ms' => $duration_ms,
                        'template_title' => $template['title'],
                        'ward_cd' => $ward_cd,
                        'note' => 'Preview with real data from Oracle database',
                        'has_errors' => !empty($processing_errors),
                        'processing_errors' => $processing_errors,
                        'performance_info' => [
                            'avg_time_per_row' => count($cohort_rows) > 0 ? round($duration_ms / count($cohort_rows), 2) : 0,
                            'total_segments_executed' => count($cohort_rows) * count($columns),
                            'success_rate' => count($cohort_rows) > 0 ? round(($successful_rows / count($cohort_rows)) * 100, 1) : 0
                        ]
                    ];

                    logCSVOperation('csv_previewed', $template_id, [
                        'ward_cd' => $ward_cd,
                        'record_count' => $response['record_count'],
                        'duration_ms' => $duration_ms,
                        'success_rate' => $response['performance_info']['success_rate'],
                        'has_errors' => $response['has_errors']
                    ]);

                } catch (Exception $e) {
                    $end_time = microtime(true);
                    $duration_ms = round(($end_time - $start_time) * 1000);

                    error_log("CSV preview exception: " . $e->getMessage());
                    error_log("Exception trace: " . $e->getTraceAsString());

                    $response = [
                        'success' => false,
                        'error' => 'Preview error: ' . $e->getMessage(),
                        'debug_info' => [
                            'template_id' => $template_id,
                            'ward_cd' => $ward_cd,
                            'duration_ms' => $duration_ms,
                            'exception_file' => $e->getFile(),
                            'exception_line' => $e->getLine(),
                            'exception_trace' => $e->getTraceAsString()
                        ]
                    ];

                    logCSVOperation('preview_error', $template_id, [
                        'error' => $e->getMessage(),
                        'ward_cd' => $ward_cd,
                        'duration_ms' => $duration_ms
                    ]);
                }
                break;
            // ADD THIS DEBUG CASE TO HELP IDENTIFY ISSUES
            case 'debug_info':
                $response = [
                    'success' => true,
                    'debug_info' => [
                        'php_version' => PHP_VERSION,
                        'extensions' => get_loaded_extensions(),
                        'session_status' => session_status(),
                        'session_id' => session_id(),
                        'current_user' => $_SESSION['username'] ?? 'Not set',
                        'csrf_token' => $_SESSION['csrf_token'] ?? 'Not set',
                        'post_data' => $_POST,
                        'server_info' => [
                            'REQUEST_METHOD' => $_SERVER['REQUEST_METHOD'] ?? 'Unknown',
                            'CONTENT_TYPE' => $_SERVER['CONTENT_TYPE'] ?? 'Unknown',
                            'HTTP_USER_AGENT' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
                        ]
                    ]
                ];
                break;


            case 'create_template':
                error_log("Creating CSV template via API");

                $data = [
                    'title' => trim($_POST['title'] ?? ''),
                    'group_sql' => trim($_POST['group_sql'] ?? ''),
                    'created_by' => $_SESSION['username']
                ];

                error_log("Template data: " . json_encode($data));

                if (empty($data['title']) || empty($data['group_sql'])) {
                    $response = ['success' => false, 'error' => 'Title and SQL are required'];
                    break;
                }

                // Check for duplicate title
                if (templateTitleExists($data['title'])) {
                    $response = ['success' => false, 'error' => 'Template title already exists'];
                    break;
                }

                $result = createCSVTemplate($data);
                error_log("Create result: " . json_encode($result));
                $response = $result;

                if ($result['success']) {
                    logCSVOperation('template_created', $result['template_id'], $data);
                }
                break;

            case 'update_template':
                error_log("Updating CSV template via API");

                $template_id = (int) $_POST['template_id'];
                if (!$template_id) {
                    $response = ['success' => false, 'error' => 'Template ID required'];
                    break;
                }

                $data = [
                    'title' => trim($_POST['title'] ?? ''),
                    'group_sql' => trim($_POST['group_sql'] ?? '')
                ];

                if (empty($data['title']) || empty($data['group_sql'])) {
                    $response = ['success' => false, 'error' => 'Title and SQL are required'];
                    break;
                }

                $result = updateCSVTemplate($template_id, $data);
                $response = $result;

                if ($result['success']) {
                    logCSVOperation('template_updated', $template_id, $data);
                }
                break;

            case 'delete_template':
                $template_id = (int) $_POST['template_id'];
                if (!$template_id) {
                    $response = ['success' => false, 'error' => 'Template ID required'];
                    break;
                }

                $template = getCSVTemplate($template_id);
                if (!$template) {
                    $response = ['success' => false, 'error' => 'Template not found'];
                    break;
                }

                $result = deleteCSVTemplate($template_id);
                $response = $result;

                if ($result['success']) {
                    logCSVOperation('template_deleted', $template_id, ['title' => $template['title']]);
                }
                break;
            case 'generate_csv':
                $template_id = (int) $_POST['template_id'];
                $ward_cd = trim($_POST['ward_cd'] ?? '');
                $format = trim($_POST['format'] ?? 'csv');

                if (!$template_id) {
                    $response = ['success' => false, 'error' => 'Template ID required'];
                    break;
                }

                if (!$ward_cd) {
                    $response = ['success' => false, 'error' => 'Ward code required'];
                    break;
                }

                try {
                    logCSVOperation('generate_start', $template_id, ['ward_cd' => $ward_cd]);

                    $result = generateFullCSVFile($template_id, $ward_cd, $format);

                    if ($result['success']) {
                        logCSVOperation('generate_success', $template_id, [
                            'filename' => $result['filename'],
                            'record_count' => $result['record_count'],
                            'duration_ms' => $result['duration_ms']
                        ]);
                    } else {
                        logCSVOperation('generate_failed', $template_id, ['error' => $result['error']]);
                    }

                    $response = $result;
                } catch (Exception $e) {
                    $response = ['success' => false, 'error' => 'Generation error: ' . $e->getMessage()];
                    logCSVOperation('generate_error', $template_id, ['error' => $e->getMessage()]);
                }
                break;

            case 'test_template_sql':
                $template_id = (int) $_POST['template_id'];
                $ward_cd = trim($_POST['ward_cd'] ?? '20417393');
                $limit = (int) ($_POST['limit'] ?? 3);

                if (!$template_id) {
                    $response = ['success' => false, 'error' => 'Template ID required'];
                    break;
                }

                try {
                    $template = getCSVTemplate($template_id);
                    if (!$template) {
                        $response = ['success' => false, 'error' => 'Template not found'];
                        break;
                    }

                    $result = testCohortSQL($template['group_sql'], $ward_cd, $limit);
                    $response = $result;

                    logCSVOperation('template_sql_tested', $template_id, [
                        'ward_cd' => $ward_cd,
                        'success' => $result['success']
                    ]);
                } catch (Exception $e) {
                    $response = ['success' => false, 'error' => 'SQL test error: ' . $e->getMessage()];
                }
                break;

            case 'validate_ward':
                $ward_cd = trim($_POST['ward_cd'] ?? '');

                if (!$ward_cd) {
                    $response = ['success' => false, 'error' => 'Ward code required'];
                    break;
                }

                try {
                    $validation_result = validateWardCode($ward_cd);
                    $response = $validation_result;

                    logCSVOperation('ward_validated', null, [
                        'ward_cd' => $ward_cd,
                        'valid' => $validation_result['success']
                    ]);
                } catch (Exception $e) {
                    $response = ['success' => false, 'error' => 'Ward validation error: ' . $e->getMessage()];
                }
                break;

            case 'test_connection':
                try {
                    $connection_result = testOracleConnection();
                    $response = $connection_result;

                    logCSVOperation('connection_tested', null, [
                        'success' => $connection_result['success']
                    ]);
                } catch (Exception $e) {
                    $response = ['success' => false, 'error' => 'Connection test error: ' . $e->getMessage()];
                }
                break;


            case 'get_templates':
                $templates = getAllCSVTemplates();
                $response = ['success' => true, 'data' => $templates];
                break;

            case 'get_template':
                $template_id = (int) ($_GET['template_id'] ?? $_POST['template_id'] ?? 0);
                if (!$template_id) {
                    $response = ['success' => false, 'error' => 'Template ID required'];
                    break;
                }

                $template = getCSVTemplate($template_id);
                if (!$template) {
                    $response = ['success' => false, 'error' => 'Template not found'];
                    break;
                }

                $columns = getCSVColumns($template_id);
                $response = [
                    'success' => true,
                    'template' => $template,
                    'columns' => $columns
                ];
                break;

            case 'get_segments':
                $segments = getAvailableSegments();
                $response = ['success' => true, 'data' => $segments];
                break;

            case 'search_segments':
                $search_term = trim($_POST['search_term'] ?? '');
                $segments = searchAvailableSegments($search_term);
                $response = ['success' => true, 'data' => $segments, 'search_term' => $search_term];
                break;

            case 'add_column':
                $template_id = (int) $_POST['template_id'];
                $segment_id = (int) $_POST['segment_id'];
                $column_title = trim($_POST['column_title'] ?? '');

                if (!$template_id || !$segment_id) {
                    $response = ['success' => false, 'error' => 'Template ID and Segment ID required'];
                    break;
                }

                $result = addCSVColumn($template_id, $segment_id, $column_title);
                $response = $result;

                if ($result['success']) {
                    logCSVOperation('column_added', $template_id, [
                        'segment_id' => $segment_id,
                        'column_title' => $column_title
                    ]);
                }
                break;

            case 'get_columns':
                $template_id = (int) ($_GET['template_id'] ?? $_POST['template_id'] ?? 0);
                if (!$template_id) {
                    $response = ['success' => false, 'error' => 'Template ID required'];
                    break;
                }

                $columns = getCSVColumns($template_id);
                $response = ['success' => true, 'data' => $columns, 'count' => count($columns)];
                break;

            case 'test_cohort':
                $sql = trim($_POST['sql'] ?? '');
                $ward_cd = trim($_POST['ward_cd'] ?? '20417393');
                $limit = (int) ($_POST['limit'] ?? 5);

                if (empty($sql)) {
                    $response = ['success' => false, 'error' => 'SQL is required'];
                    break;
                }

                $result = testCohortSQL($sql, $ward_cd, $limit);
                $response = $result;

                logCSVOperation('cohort_tested', null, [
                    'ward_cd' => $ward_cd,
                    'success' => $result['success']
                ]);
                break;
        }
    } catch (Exception $e) {
        error_log("CSV API Error: " . $e->getMessage());
        $response = ['success' => false, 'error' => 'Server error: ' . $e->getMessage()];
    }

    echo json_encode($response);
    exit;
}

// Enhanced function to search available segments

// Create CSV tables if they don't exist
try {
    // Check if tables exist and create if needed
    $pdo = connectToSQLite();

    // Create csv_templates table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS csv_templates (
            id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
            title TEXT(50) NOT NULL,
            group_sql TEXT(40000) NOT NULL,
            when_created DATETIME DEFAULT (CURRENT_TIMESTAMP) NOT NULL,
            created_by TEXT(50),
            last_run_duration INTEGER,
            active INTEGER DEFAULT 1
        )
    ");

    // Create unique index
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS csv_title_IDX ON csv_templates (title)");

    // Create csv_columns table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS csv_columns (
            id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
            csv_template_id INTEGER,
            column_position NUMERIC,
            sql_segment_id INTEGER,
            column_title TEXT,
            include INTEGER DEFAULT 1,
            FOREIGN KEY (sql_segment_id) REFERENCES sql_segments(id),
            FOREIGN KEY (csv_template_id) REFERENCES csv_templates(id)
        )
    ");

    error_log("CSV tables initialized successfully");

} catch (Exception $e) {
    error_log("Failed to initialize CSV tables: " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CSV Template Framework Manager</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }

        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .nav-tabs {
            display: flex;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .nav-tab {
            flex: 1;
            padding: 1rem 2rem;
            background: #f8f9fa;
            border: none;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            transition: all 0.3s ease;
            border-right: 1px solid #dee2e6;
        }

        .nav-tab:last-child {
            border-right: none;
        }

        .nav-tab.active {
            background: #007bff;
            color: white;
        }

        .nav-tab:hover:not(.active) {
            background: #e9ecef;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .card-header {
            background: #f8f9fa;
            padding: 1.5rem;
            border-bottom: 1px solid #dee2e6;
        }

        .card-header h3 {
            color: #495057;
            font-size: 1.3rem;
        }

        .card-body {
            padding: 2rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #495057;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
        }

        .form-control.large {
            min-height: 200px;
            font-family: 'Courier New', monospace;
            font-size: 0.9rem;
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-primary {
            background: #007bff;
            color: white;
        }

        .btn-primary:hover {
            background: #0056b3;
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #545b62;
        }

        .btn-success {
            background: #28a745;
            color: white;
        }

        .btn-success:hover {
            background: #1e7e34;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-small {
            padding: 0.5rem 1rem;
            font-size: 0.9rem;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .table th,
        .table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }

        .table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #495057;
        }

        .table tr:hover {
            background: #f8f9fa;
        }

        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .status-active {
            background: #d4edda;
            color: #155724;
        }

        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
        }

        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            max-width: 800px;
            max-height: 80vh;
            overflow-y: auto;
            width: 90%;
        }

        .cohort-preview {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin-top: 1rem;
            max-height: 300px;
            overflow-y: auto;
        }

        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #007bff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        .flex {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .flex-between {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .text-muted {
            color: #6c757d;
        }

        .mt-2 {
            margin-top: 1rem;
        }

        .mb-2 {
            margin-bottom: 1rem;
        }

        .column-designer {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-top: 2rem;
        }

        .segment-list {
            max-height: 400px;
            overflow-y: auto;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        .segment-item {
            padding: 1rem;
            border-bottom: 1px solid #e9ecef;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .segment-item:hover {
            background: #f8f9fa;
        }

        .segment-item.selected {
            background: #e3f2fd;
            border-left: 4px solid #007bff;
        }

        .segment-item.hidden {
            display: none;
        }

        .column-list {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            min-height: 400px;
            padding: 1rem;
        }

        /* Enhanced search styling */
        .search-container {
            margin-bottom: 1rem;
            position: relative;
        }

        .search-input {
            width: 100%;
            padding: 0.75rem 2.5rem 0.75rem 1rem;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            background: white;
        }

        .search-input:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
        }

        .search-icon {
            position: absolute;
            right: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            pointer-events: none;
        }

        .search-results-info {
            font-size: 0.85rem;
            color: #6c757d;
            margin-top: 0.5rem;
            padding-left: 0.5rem;
        }

        .clear-search {
            position: absolute;
            right: 2.5rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            padding: 0;
            width: 20px;
            height: 20px;
            display: none;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: all 0.2s ease;
        }

        .clear-search:hover {
            background: #f8f9fa;
            color: #495057;
        }

        .clear-search.visible {
            display: flex;
        }

        .search-filters {
            display: flex;
            gap: 0.5rem;
            margin-top: 0.5rem;
            flex-wrap: wrap;
        }

        .filter-tag {
            background: #e9ecef;
            color: #495057;
            padding: 0.25rem 0.75rem;
            border-radius: 15px;
            font-size: 0.8rem;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .filter-tag.active {
            background: #007bff;
            color: white;
        }

        .filter-tag:hover {
            background: #007bff;
            color: white;
        }

        .segment-meta {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 0.25rem;
        }

        .segment-status {
            display: inline-block;
            padding: 0.2rem 0.5rem;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 500;
        }

        .status-2 {
            background: #d1ecf1;
            color: #0c5460;
        }

        .status-1 {
            background: #fff3cd;
            color: #856404;
        }

        .status--1 {
            background: #f8d7da;
            color: #721c24;
        }

        .status-null {
            background: #e2e3e5;
            color: #495057;
        }

        .no-results {
            text-align: center;
            padding: 2rem;
            color: #6c757d;
            font-style: italic;
        }

        .highlight {
            background: #fff3cd;
            padding: 0.1em 0.2em;
            border-radius: 3px;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>CSV Template Framework Manager</h1>
            <p>Create and manage CSV templates with dynamic cohorts and SQL segment columns</p>
        </div>

        <div class="nav-tabs">
            <button class="nav-tab active" onclick="switchTab('manager')">Template Manager</button>
            <button class="nav-tab" onclick="switchTab('designer')">Template Designer</button>
            <button class="nav-tab" onclick="switchTab('generate')">Generate CSV</button>
        </div>

        <!-- Template Manager Tab -->
        <div id="manager-tab" class="tab-content active">
            <div class="card">
                <div class="card-header">
                    <div class="flex-between">
                        <h3>CSV Templates</h3>
                        <button class="btn btn-primary" onclick="showCreateTemplate()">New Template</button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="templates-list">
                        <div class="loading"></div> Loading templates...
                    </div>
                </div>
            </div>
        </div>

        <!-- Template Designer Tab -->
        <div id="designer-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3>Template Designer</h3>
                </div>
                <div class="card-body">
                    <div class="alert alert-info">
                        <strong>Designer Instructions:</strong>
                        <ol>
                            <li>Define your cohort SQL to determine which records to include</li>
                            <li>Add columns by selecting SQL segments from your library</li>
                            <li>Configure column titles and ordering</li>
                            <li>Test and preview your CSV output</li>
                        </ol>
                    </div>

                    <form id="template-form">
                        <input type="hidden" id="template-id" name="template_id">

                        <div class="form-group">
                            <label for="template-title">Template Title *</label>
                            <input type="text" id="template-title" name="title" class="form-control" required
                                placeholder="e.g., Patient Lab Results Export">
                        </div>

                        <div class="form-group">
                            <label for="group-sql">Cohort SQL Query *</label>
                            <textarea id="group-sql" name="group_sql" class="form-control large" required
                                placeholder="SELECT encntr_id, person_id, patient_name FROM encounters WHERE ward_cd = [ward_cd] AND discharge_dt_tm IS NULL"></textarea>
                            <small class="text-muted">Define the cohort (group) of records to include in your CSV. Use
                                [ward_cd] as placeholder.</small>
                        </div>

                        <div class="flex">
                            <button type="button" class="btn btn-secondary" onclick="testCohort()">Test Cohort</button>
                            <button type="button" class="btn btn-primary" onclick="saveTemplate()">Save
                                Template</button>
                        </div>

                        <div id="cohort-preview" class="cohort-preview" style="display: none;">
                            <!-- Cohort preview will appear here -->
                        </div>
                    </form>

                    <div class="column-designer" id="column-designer" style="display: none;">
                        <div>
                            <h4>Available SQL Segments</h4>

                            <!-- Enhanced search container -->
                            <div class="search-container">
                                <input type="text" id="segment-search" class="search-input"
                                    placeholder="🔍 Search segments by title, description, or SQL..."
                                    autocomplete="off">
                                <button type="button" class="clear-search" id="clear-search"
                                    onclick="clearSegmentSearch()">
                                    ✕
                                </button>
                                <span class="search-icon">🔍</span>
                                <div class="search-results-info" id="search-results-info"></div>
                            </div>

                            <!-- Search filters -->
                            <div class="search-filters">
                                <button type="button" class="filter-tag" data-status="all"
                                    onclick="filterByStatus('all')">All</button>
                                <button type="button" class="filter-tag" data-status="2"
                                    onclick="filterByStatus(2)">With Data</button>
                                <button type="button" class="filter-tag" data-status="1"
                                    onclick="filterByStatus(1)">Success (NULL)</button>
                                <button type="button" class="filter-tag" data-status="-1"
                                    onclick="filterByStatus(-1)">Failed</button>
                                <button type="button" class="filter-tag" data-status="null"
                                    onclick="filterByStatus(null)">Untested</button>
                            </div>

                            <div class="segment-list" id="segments-list">
                                <div class="loading"></div> Loading segments...
                            </div>
                        </div>

                        <div>
                            <h4>CSV Columns</h4>
                            <div class="column-list" id="columns-list">
                                <div class="text-muted">No columns added yet. Select segments from the left panel.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Generate CSV Tab -->
        <div id="generate-tab" class="tab-content">
            <div class="card">
                <div class="card-header">
                    <h3>Generate CSV Files</h3>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label for="select-template">Select Template</label>
                        <select id="select-template" class="form-control">
                            <option value="">Choose a template...</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="ward-code">Ward Code</label>
                        <input type="text" id="ward-code" name="ward_code" class="form-control"
                            placeholder="e.g., 20417393" value="20417393">
                        <small class="text-muted">The ward code to filter data for this CSV generation.</small>
                    </div>

                    <div class="flex">
                        <button type="button" class="btn btn-primary" onclick="generateCSV()">Generate CSV</button>
                        <button type="button" class="btn btn-secondary" onclick="previewGeneration()">Preview
                            Data</button>
                        <button type="button" class="btn btn-secondary" onclick="showFileManager()">📁 File
                            Manager</button>
                        <button type="button" class="btn btn-secondary" onclick="debugCohortData()">Debug
                            Cohort</button>
                    </div>

                    <div id="generation-results" class="mt-2" style="display: none;">
                        <!-- Generation results will appear here -->
                    </div>
                </div>
            </div>
            <!-- File Management Section -->
            <div class="card" id="file-management-section" style="display: none;">
                <div class="card-header">
                    <div class="flex-between">
                        <h3>📁 File Management</h3>
                        <div class="flex">
                            <button class="btn btn-secondary btn-small" onclick="refreshFileList()">🔄 Refresh</button>
                            <button class="btn btn-secondary btn-small" onclick="cleanupOldFiles()">🗑️ Cleanup</button>
                            <button class="btn btn-secondary btn-small" onclick="hideFileManager()">✕ Close</button>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div id="file-list-container">
                        <div class="loading"></div> Loading files...
                    </div>
                </div>
            </div>

            <!-- Statistics Section -->
            <div class="card" id="statistics-section" style="display: none;">
                <div class="card-header">
                    <div class="flex-between">
                        <h3>📊 Generation Statistics</h3>
                        <div class="flex">
                            <select id="stats-period" class="form-control" style="width: auto; margin-right: 10px;">
                                <option value="7">Last 7 days</option>
                                <option value="30" selected>Last 30 days</option>
                                <option value="90">Last 90 days</option>
                            </select>
                            <button class="btn btn-secondary btn-small" onclick="refreshStats()">🔄 Refresh</button>
                            <button class="btn btn-secondary btn-small" onclick="hideStatistics()">✕ Close</button>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div id="stats-container">
                        <div class="loading"></div> Loading statistics...
                    </div>
                </div>
            </div>
        </div>



    </div>
    </div>

    <!-- Modals -->
    <div id="create-template-modal" class="modal">
        <div class="modal-content">
            <h3>Create New CSV Template</h3>
            <form id="create-template-form">
                <div class="form-group">
                    <label for="new-template-title">Template Title *</label>
                    <input type="text" id="new-template-title" name="title" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="new-group-sql">Initial Cohort SQL *</label>
                    <textarea id="new-group-sql" name="group_sql" class="form-control large" required
                        placeholder="SELECT encntr_id, person_id FROM encounters WHERE active = 1"></textarea>
                </div>
                <div class="flex">
                    <button type="button" class="btn btn-secondary"
                        onclick="closeModal('create-template-modal')">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="createTemplate()">Create Template</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Configuration
        const CSV_CONFIG = {
            apiUrl: window.location.href,
            currentUser: '<?php echo $_SESSION["username"]; ?>',
            csrfToken: '<?php echo generateCSRFToken(); ?>',
            debug: true
        };

        // Global state
        let currentTemplate = null;
        let availableSegments = [];
        let filteredSegments = [];
        let templateColumns = [];
        let allTemplates = [];
        let currentSearchTerm = '';
        let currentStatusFilter = 'all';


        // API communication
        async function apiCall(action, data = {}) {
            try {
                const formData = new FormData();
                formData.append('action', action);
                formData.append('csrf_token', CSV_CONFIG.csrfToken);

                for (const [key, value] of Object.entries(data)) {
                    formData.append(key, value);
                }

                console.log(`API Call: ${action}`, data);

                const response = await fetch(CSV_CONFIG.apiUrl, {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const result = await response.json();
                console.log(`API Response for ${action}:`, result);

                return result;

            } catch (error) {
                console.error(`API call failed for ${action}:`, error);
                return {
                    success: false,
                    error: error.message || 'Network error occurred'
                };
            }
        }

        // Enhanced segment search functionality
        async function searchSegments(searchTerm = '', statusFilter = 'all') {
            currentSearchTerm = searchTerm;
            currentStatusFilter = statusFilter;

            try {
                const result = await apiCall('search_segments', {
                    search_term: searchTerm
                });

                if (result.success) {
                    let segments = result.data;

                    // Apply status filter
                    if (statusFilter !== 'all') {
                        if (statusFilter === 'null') {
                            segments = segments.filter(s => s.status === null || s.status === undefined);
                        } else {
                            segments = segments.filter(s => s.status == statusFilter);
                        }
                    }

                    filteredSegments = segments;
                    renderSegments(segments);
                    updateSearchResultsInfo(segments.length, searchTerm, statusFilter);
                } else {
                    console.error('Search failed:', result.error);
                    showNotification('Search failed: ' + result.error, 'error');
                }
            } catch (error) {
                console.error('Search error:', error);
                showNotification('Search error occurred', 'error');
            }
        }

        function updateSearchResultsInfo(count, searchTerm, statusFilter) {
            const infoElement = document.getElementById('search-results-info');
            const clearButton = document.getElementById('clear-search');

            let message = '';
            if (searchTerm || statusFilter !== 'all') {
                message = `Showing ${count} segment${count !== 1 ? 's' : ''}`;

                if (searchTerm) {
                    message += ` matching "${searchTerm}"`;
                }

                if (statusFilter !== 'all') {
                    const statusText = getStatusFilterText(statusFilter);
                    message += ` with status "${statusText}"`;
                }

                clearButton.classList.add('visible');
            } else {
                message = `${count} segment${count !== 1 ? 's' : ''} available`;
                clearButton.classList.remove('visible');
            }

            infoElement.textContent = message;
        }

        function getStatusFilterText(status) {
            switch (status) {
                case '2': return 'With Data';
                case '1': return 'Success (NULL)';
                case '-1': return 'Failed';
                case 'null': return 'Untested';
                default: return 'All';
            }
        }

        function clearSegmentSearch() {
            document.getElementById('segment-search').value = '';

            // Reset filter buttons
            document.querySelectorAll('.filter-tag').forEach(tag => {
                tag.classList.remove('active');
            });
            document.querySelector('.filter-tag[data-status="all"]').classList.add('active');

            searchSegments('', 'all');
        }

        function filterByStatus(status) {
            // Update filter button states
            document.querySelectorAll('.filter-tag').forEach(tag => {
                tag.classList.remove('active');
            });
            document.querySelector(`[data-status="${status}"]`).classList.add('active');

            searchSegments(currentSearchTerm, status);
        }

        // Debounced search handler
        let searchTimeout;
        function handleSearchInput() {
            const searchTerm = document.getElementById('segment-search').value.trim();

            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                searchSegments(searchTerm, currentStatusFilter);
            }, 300);
        }

        // Template operations
        async function saveTemplate() {
            console.log('=== SAVE TEMPLATE START ===');

            const templateId = document.getElementById('template-id').value;
            const title = document.getElementById('template-title').value?.trim();
            const groupSql = document.getElementById('group-sql').value?.trim();

            console.log('Template ID:', templateId);
            console.log('Title:', title);
            console.log('SQL length:', groupSql?.length);

            if (!title || !groupSql) {
                showNotification('Please fill in all required fields.', 'warning');
                return;
            }

            try {
                let result;

                if (templateId && templateId !== '') {
                    console.log('Updating existing template');
                    result = await apiCall('update_template', {
                        template_id: templateId,
                        title: title,
                        group_sql: groupSql
                    });
                } else {
                    console.log('Creating new template');
                    result = await apiCall('create_template', {
                        title: title,
                        group_sql: groupSql
                    });
                }

                if (result.success) {
                    if (templateId && templateId !== '') {
                        showNotification('Template updated successfully!', 'success');
                    } else {
                        const newTemplateId = result.template_id;
                        document.getElementById('template-id').value = newTemplateId;

                        currentTemplate = {
                            id: newTemplateId,
                            title: title,
                            group_sql: groupSql,
                            active: 1,
                            when_created: new Date().toISOString(),
                            created_by: CSV_CONFIG.currentUser
                        };

                        showNotification('Template created successfully!', 'success');
                    }

                    document.getElementById('column-designer').style.display = 'grid';
                    loadSegments();
                } else {
                    showNotification(result.error || 'Failed to save template', 'error');
                    console.error('Save failed:', result);
                }

            } catch (error) {
                console.error('Save error:', error);
                showNotification('Network error occurred', 'error');
            }
        }

        async function loadTemplates() {
            try {
                const result = await apiCall('get_templates');

                if (result.success) {
                    allTemplates = result.data;
                    renderTemplates(result.data);
                } else {
                    document.getElementById('templates-list').innerHTML = '<div class="alert alert-danger">Failed to load templates: ' + result.error + '</div>';
                }
            } catch (error) {
                console.error('Error loading templates:', error);
                document.getElementById('templates-list').innerHTML = '<div class="alert alert-danger">Error loading templates</div>';
            }
        }

        function renderTemplates(templates) {
            const templatesList = document.getElementById('templates-list');

            if (!templates || templates.length === 0) {
                templatesList.innerHTML = '<div class="alert alert-info">No CSV templates found. Create your first template to get started.</div>';
                return;
            }

            const tableHTML = `
                <table class="table">
                    <thead>
                        <tr>
                            <th>Template Title</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Last Run</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${templates.map(template => `
                            <tr>
                                <td><strong>${template.title}</strong></td>
                                <td>
                                    <span class="status-badge ${template.active ? 'status-active' : 'status-inactive'}">
                                        ${template.active ? 'Active' : 'Inactive'}
                                    </span>
                                </td>
                                <td>
                                    ${new Date(template.when_created).toLocaleDateString()}<br>
                                    <small class="text-muted">by ${template.created_by || 'Unknown'}</small>
                                </td>
                                <td>
                                    ${template.last_run_duration ? `${(template.last_run_duration / 1000).toFixed(1)}s` : 'Never'}
                                </td>
                                <td>
                                    <div class="flex">
                                        <button class="btn btn-primary btn-small" onclick="editTemplate(${template.id})">Edit</button>
                                        <button class="btn btn-success btn-small" onclick="generateFromTemplate(${template.id})">Generate</button>
                                        <button class="btn btn-danger btn-small" onclick="deleteTemplate(${template.id})">Delete</button>
                                    </div>
                                </td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;

            templatesList.innerHTML = tableHTML;
        }

        async function editTemplate(templateId) {
            try {
                const result = await apiCall('get_template', { template_id: templateId });

                if (result.success) {
                    currentTemplate = result.template;
                    templateColumns = result.columns || [];

                    switchTab('designer');

                    document.getElementById('template-id').value = result.template.id;
                    document.getElementById('template-title').value = result.template.title;
                    document.getElementById('group-sql').value = result.template.group_sql;

                    document.getElementById('column-designer').style.display = 'grid';
                    loadSegments();
                    renderColumns();
                } else {
                    showNotification('Failed to load template: ' + result.error, 'error');
                }
            } catch (error) {
                console.error('Error loading template:', error);
                showNotification('Error loading template', 'error');
            }
        }

        async function deleteTemplate(templateId) {
            if (!confirm('Are you sure you want to delete this template?')) return;

            try {
                const result = await apiCall('delete_template', { template_id: templateId });

                if (result.success) {
                    showNotification('Template deleted successfully', 'success');
                    loadTemplates();
                } else {
                    showNotification('Failed to delete template: ' + result.error, 'error');
                }
            } catch (error) {
                console.error('Error deleting template:', error);
                showNotification('Error deleting template', 'error');
            }
        }

        async function loadSegments() {
            try {
                const result = await apiCall('get_segments');

                if (result.success) {
                    availableSegments = result.data;
                    filteredSegments = result.data;
                    renderSegments(result.data);
                    updateSearchResultsInfo(result.data.length, '', 'all');

                    // Initialize filter buttons
                    document.querySelector('.filter-tag[data-status="all"]').classList.add('active');
                } else {
                    document.getElementById('segments-list').innerHTML = '<div class="alert alert-danger">Failed to load segments</div>';
                }
            } catch (error) {
                console.error('Error loading segments:', error);
                document.getElementById('segments-list').innerHTML = '<div class="alert alert-danger">Error loading segments</div>';
            }
        }

        function renderSegments(segments) {
            const segmentsList = document.getElementById('segments-list');

            if (!segments || segments.length === 0) {
                segmentsList.innerHTML = '<div class="no-results">No segments match your search criteria.</div>';
                return;
            }

            const segmentsHTML = segments.map(segment => {
                const statusClass = getStatusClass(segment.status);
                const statusText = getStatusText(segment.status);
                const executionTime = segment.execution_msec ? `${segment.execution_msec}ms` : '';

                // Highlight search terms in title and description
                const highlightedTitle = highlightSearchTerms(segment.title, currentSearchTerm);
                const highlightedDescription = segment.DESCRIPTION ?
                    highlightSearchTerms(segment.DESCRIPTION, currentSearchTerm) : '';

                return `
                    <div class="segment-item" onclick="selectSegment(${segment.id})" data-segment-id="${segment.id}">
                        <div class="flex-between">
                            <div style="flex: 1;">
                                <strong>${highlightedTitle}</strong>
                                <div class="segment-meta">
                                    <span class="segment-status ${statusClass}">${statusText}</span>
                                    ${executionTime ? `• ${executionTime}` : ''}
                                    ${segment.created_by ? `• by ${segment.created_by}` : ''}
                                </div>
                                ${highlightedDescription ? `<div class="text-muted" style="font-size: 0.85rem; margin-top: 0.25rem;">${highlightedDescription}</div>` : ''}
                            </div>
                        </div>
                    </div>
                `;
            }).join('');

            segmentsList.innerHTML = segmentsHTML;
        }

        async function debugCohortData() {
            const wardCode = document.getElementById('ward-code').value;

            try {
                const result = await apiCall('debug_cohort_data', {
                    ward_cd: wardCode
                });

                console.log('=== COHORT DEBUG ===');
                console.log('Cohort SQL:', result.cohort_sql);
                console.log('Cohort result:', result.cohort_result);
                console.log('Table exists check:', result.table_exists);
                console.log('Recent encounters:', result.recent_encounters);
                console.log('Date range matches:', result.date_range_matches);
                console.log('Depart matches:', result.depart_matches);

                if (result.cohort_result && result.cohort_result.rows) {
                    console.log('Found', result.cohort_result.rows.length, 'patients in cohort');
                }

                showNotification('Cohort debug logged to console', 'info');
            } catch (error) {
                console.error('Debug failed:', error);
            }
        }



        function highlightSearchTerms(text, searchTerm) {
            if (!searchTerm || !text) return text;

            const regex = new RegExp(`(${escapeRegex(searchTerm)})`, 'gi');
            return text.replace(regex, '<span class="highlight">$1</span>');
        }

        function escapeRegex(string) {
            return string.replace(/[.*+?^${}()|[\]\\]/g, '\\                        <select id="select-');
        }

        async function selectSegment(segmentId) {
            const segment = availableSegments.find(s => s.id === segmentId);
            if (!segment) return;

            document.querySelectorAll('.segment-item').forEach(item => item.classList.remove('selected'));
            document.querySelector(`[data-segment-id="${segmentId}"]`).classList.add('selected');

            await addColumnFromSegment(segment);
        }

        async function addColumnFromSegment(segment) {
            if (!currentTemplate) {
                showNotification('Please save the template first', 'warning');
                return;
            }

            if (templateColumns.some(col => col.sql_segment_id === segment.id)) {
                showNotification('This segment is already added to the CSV columns.', 'warning');
                return;
            }

            try {
                const result = await apiCall('add_column', {
                    template_id: currentTemplate.id,
                    segment_id: segment.id,
                    column_title: segment.title
                });

                if (result.success) {
                    showNotification('Column added successfully', 'success');

                    // Add to local array
                    templateColumns.push({
                        id: Date.now(),
                        csv_template_id: currentTemplate.id,
                        column_position: templateColumns.length + 1,
                        sql_segment_id: segment.id,
                        column_title: segment.title,
                        include: 1,
                        segment: segment
                    });

                    renderColumns();
                } else {
                    showNotification('Failed to add column: ' + result.error, 'error');
                }
            } catch (error) {
                console.error('Error adding column:', error);
                showNotification('Error adding column', 'error');
            }
        }

        function renderColumns() {
            const columnsList = document.getElementById('columns-list');

            if (templateColumns.length === 0) {
                columnsList.innerHTML = '<div class="text-muted">No columns added yet. Select segments from the left panel.</div>';
                return;
            }

            const columnsHTML = templateColumns
                .sort((a, b) => a.column_position - b.column_position)
                .map(column => `
                    <div class="column-item" data-column-id="${column.id}">
                        <div class="flex-between">
                            <div>
                                <strong>${column.column_title}</strong>
                                <div class="text-muted">${column.segment_title || column.segment?.title || 'Unknown segment'}</div>
                            </div>
                            <div class="flex">
                                <button class="btn btn-secondary btn-small" onclick="editColumn(${column.id})">Edit</button>
                                <button class="btn btn-danger btn-small" onclick="removeColumn(${column.id})">Remove</button>
                            </div>
                        </div>
                    </div>
                `).join('');

            columnsList.innerHTML = columnsHTML;
        }

        function editColumn(columnId) {
            const column = templateColumns.find(col => col.id === columnId);
            if (!column) return;

            const newTitle = prompt('Enter new column title:', column.column_title);
            if (newTitle !== null && newTitle.trim()) {
                column.column_title = newTitle.trim();
                renderColumns();
            }
        }

        function removeColumn(columnId) {
            const index = templateColumns.findIndex(col => col.id === columnId);
            if (index > -1) {
                templateColumns.splice(index, 1);
                templateColumns.forEach((col, idx) => col.column_position = idx + 1);
                renderColumns();
            }
        }// Add this function to your JavaScript in csv_template_manager.php

        function previewGeneration() {
            const templateId = document.getElementById('select-template').value;
            const wardCode = document.getElementById('ward-code').value;

            if (!templateId) {
                showNotification('Please select a template first.', 'warning');
                return;
            }

            if (!wardCode) {
                showNotification('Please enter a ward code.', 'warning');
                return;
            }

            // Show loading state
            const resultsDiv = document.getElementById('generation-results');
            resultsDiv.style.display = 'block';
            resultsDiv.innerHTML = `
        <div class="alert alert-info">
            <div class="loading"></div>
            <strong>Generating Preview...</strong><br>
            Loading first few rows of data with real segment execution...
        </div>
    `;

            // Make API call to preview CSV data
            apiCall('preview_csv', {
                template_id: templateId,
                ward_cd: wardCode,
                limit: 5  // Preview first 5 rows
            }).then(result => {
                console.log('Preview API result:', result);

                if (result.success) {
                    displayPreviewResults(result);
                } else {
                    displayGenerationError(result.error || 'Preview failed');
                }
            }).catch(error => {
                console.error('Preview error:', error);
                displayGenerationError('Network error occurred during preview: ' + error.message);
            });
        }

        function displayPreviewResults(result) {
            const resultsDiv = document.getElementById('generation-results');

            if (!result.preview_data || result.preview_data.length === 0) {
                resultsDiv.innerHTML = `
            <div class="alert alert-warning">
                <h4>⚠️ No Data Found</h4>
                <p>No records were found matching your criteria. Please check:</p>
                <ul>
                    <li>Ward code is correct</li>
                    <li>Template cohort SQL is properly configured</li>
                    <li>Data exists for the specified ward</li>
                </ul>
            </div>
        `;
                return;
            }

            // Extract headers (first row) and data rows
            const headers = result.preview_data[0];
            const dataRows = result.preview_data.slice(1);

            let previewHTML = `
        <div class="alert alert-success">
            <h4>👁️ CSV Preview</h4>
            <div class="preview-stats">
                <p><strong>Total Records:</strong> ${result.total_records ? result.total_records.toLocaleString() : 'Unknown'} 
                   • <strong>Columns:</strong> ${headers.length}
                   • <strong>Showing:</strong> First ${dataRows.length} rows</p>
                ${result.duration_ms ? `<p><strong>Generation Time:</strong> ${(result.duration_ms / 1000).toFixed(1)}s</p>` : ''}
            </div>
        </div>
        
        <div class="preview-table-container" style="max-height: 400px; overflow: auto; border: 1px solid #dee2e6; border-radius: 8px; margin-top: 1rem;">
            <table class="table" style="margin: 0;">
                <thead style="position: sticky; top: 0; background: #f8f9fa; z-index: 10;">
                    <tr>
                        ${headers.map(header => `<th style="white-space: nowrap; padding: 0.75rem;">${escapeHtml(header)}</th>`).join('')}
                    </tr>
                </thead>
                <tbody>
    `;

            // Add data rows
            dataRows.forEach((row, index) => {
                previewHTML += '<tr>';
                row.forEach(cell => {
                    const cellValue = cell === null || cell === undefined || cell === '' ?
                        '<span style="color: #6c757d; font-style: italic;">NULL</span>' :
                        escapeHtml(String(cell));
                    previewHTML += `<td style="padding: 0.5rem; border-top: 1px solid #dee2e6;">${cellValue}</td>`;
                });
                previewHTML += '</tr>';
            });

            previewHTML += `
                </tbody>
            </table>
        </div>
        
        <div style="margin-top: 1rem; padding: 1rem; background: #f8f9fa; border-radius: 8px;">
            <p><strong>Next Steps:</strong></p>
            <div class="flex" style="margin-top: 0.5rem;">
                <button type="button" class="btn btn-primary" onclick="generateFullCSV()">
                    📊 Generate Full CSV
                </button>
                <button type="button" class="btn btn-secondary" onclick="modifyTemplate()">
                    ✏️ Modify Template
                </button>
            </div>
        </div>
    `;

            // Show performance information if available
            if (result.performance_info) {
                previewHTML += `
            <div style="margin-top: 1rem; padding: 1rem; background: #e3f2fd; border-radius: 8px; border-left: 4px solid #2196f3;">
                <h5>Performance Information:</h5>
                <ul style="margin: 0.5rem 0; padding-left: 1.5rem;">
                    <li><strong>Success Rate:</strong> ${result.performance_info.success_rate}%</li>
                    <li><strong>Average Time per Row:</strong> ${result.performance_info.avg_time_per_row}ms</li>
                    <li><strong>Total Segments Executed:</strong> ${result.performance_info.total_segments_executed}</li>
                </ul>
            </div>
        `;
            }

            // Show errors if any
            if (result.has_errors && result.processing_errors) {
                previewHTML += `
            <div style="margin-top: 1rem; padding: 1rem; background: #fff3cd; border-radius: 8px; border-left: 4px solid #ffc107;">
                <h5>⚠️ Processing Warnings:</h5>
                <p><strong>${result.processing_errors.length}</strong> rows had issues during processing:</p>
                <ul style="margin: 0.5rem 0; padding-left: 1.5rem; max-height: 150px; overflow-y: auto;">
                    ${result.processing_errors.slice(0, 5).map(error =>
                    `<li>Row ${error.row_number} (Patient: ${error.patient_id}): ${error.errors.length} error(s)</li>`
                ).join('')}
                    ${result.processing_errors.length > 5 ? `<li>... and ${result.processing_errors.length - 5} more</li>` : ''}
                </ul>
            </div>
        `;
            }

            resultsDiv.innerHTML = previewHTML;
        }

        function generateFullCSV() {
            // Hide preview results and generate full CSV
            const resultsDiv = document.getElementById('generation-results');
            resultsDiv.innerHTML = '';
            generateCSV();
        }

        function modifyTemplate() {
            const templateId = document.getElementById('select-template').value;
            if (templateId) {
                editTemplate(templateId);
            } else {
                switchTab('designer');
            }
        }

        async function testCohort() {
            const groupSql = document.getElementById('group-sql').value?.trim();
            if (!groupSql) {
                showNotification('Please enter cohort SQL first.', 'warning');
                return;
            }

            const previewDiv = document.getElementById('cohort-preview');
            previewDiv.style.display = 'block';
            previewDiv.innerHTML = '<div class="loading"></div> Testing cohort SQL...';

            try {
                const result = await apiCall('test_cohort', {
                    sql: groupSql,
                    ward_cd: '20417393',
                    limit: 5
                });

                if (result.success) {
                    const tableHTML = `
                        <div class="alert alert-success mb-2">
                            <strong>Cohort Test Successful</strong><br>
                            Found ${result.record_count} records. Showing preview:
                        </div>
                        <table class="table">
                            <thead>
                                <tr>
                                    ${Object.keys(result.data[0] || {}).map(key => `<th>${key}</th>`).join('')}
                                </tr>
                            </thead>
                            <tbody>
                                ${result.data.slice(0, 5).map(row => `
                                    <tr>
                                        ${Object.values(row).map(value => `<td>${value || 'NULL'}</td>`).join('')}
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    `;
                    previewDiv.innerHTML = tableHTML;
                } else {
                    previewDiv.innerHTML = `
                        <div class="alert alert-danger">
                            <strong>Cohort Test Failed</strong><br>
                            ${result.error}
                        </div>
                    `;
                }
            } catch (error) {
                console.error('Cohort test error:', error);
                previewDiv.innerHTML = `
                    <div class="alert alert-danger">
                        <strong>Error Testing Cohort</strong><br>
                        ${error.message}
                    </div>
                `;
            }
        }

        // Tab switching
        function switchTab(tabName) {
            document.querySelectorAll('.nav-tab').forEach(tab => tab.classList.remove('active'));
            document.querySelector(`.nav-tab[onclick="switchTab('${tabName}')"]`).classList.add('active');

            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
            document.getElementById(`${tabName}-tab`).classList.add('active');

            if (tabName === 'manager') {
                loadTemplates();
            } else if (tabName === 'designer') {
                loadSegments();
            } else if (tabName === 'generate') {
                loadTemplateOptions();
            }
        }

        // Modal functions
        function showCreateTemplate() {
            document.getElementById('create-template-modal').classList.add('active');
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }

        function createTemplate() {
            const title = document.getElementById('new-template-title').value?.trim();
            const groupSql = document.getElementById('new-group-sql').value?.trim();

            if (!title || !groupSql) {
                showNotification('Please fill in all required fields.', 'warning');
                return;
            }

            closeModal('create-template-modal');
            switchTab('designer');

            // Reset form and populate with new data
            document.getElementById('template-id').value = '';
            document.getElementById('template-title').value = title;
            document.getElementById('group-sql').value = groupSql;

            // Clear modal
            document.getElementById('new-template-title').value = '';
            document.getElementById('new-group-sql').value = '';

            showNotification('Fill in any additional details and click "Save Template" to create.', 'info');
        }

        // Generate CSV functions
        function loadTemplateOptions() {
            const selectTemplate = document.getElementById('select-template');
            selectTemplate.innerHTML = '<option value="">Choose a template...</option>';

            allTemplates.forEach(template => {
                const option = document.createElement('option');
                option.value = template.id;
                option.textContent = template.title;
                selectTemplate.appendChild(option);
            });
        }

        function generateCSV() {
            const templateId = document.getElementById('select-template').value;
            const wardCode = document.getElementById('ward-code').value;

            if (!templateId) {
                showNotification('Please select a template first.', 'warning');
                return;
            }

            if (!wardCode) {
                showNotification('Please enter a ward code.', 'warning');
                return;
            }

            // Show loading state
            const resultsDiv = document.getElementById('generation-results');
            resultsDiv.style.display = 'block';
            resultsDiv.innerHTML = `
        <div class="alert alert-info">
            <div class="loading"></div>
            <strong>Generating CSV...</strong><br>
            This may take a few moments depending on the size of your data.
        </div>
    `;

            // Make API call to generate CSV
            apiCall('generate_csv', {
                template_id: templateId,
                ward_cd: wardCode,
                format: 'csv'
            }).then(result => {
                if (result.success) {
                    displayGenerationSuccess(result);
                } else {
                    displayGenerationError(result.error || 'Generation failed');
                }
            }).catch(error => {
                console.error('Generation error:', error);
                displayGenerationError('Network error occurred during generation');
            });
        }

        function displayGenerationSuccess(result) {
            const resultsDiv = document.getElementById('generation-results');

            const successHTML = `
        <div class="alert alert-success">
            <h4>✅ CSV Generated Successfully!</h4>
            <div class="generation-stats">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin: 1rem 0;">
                    <div class="stat-item">
                        <strong>Records:</strong> ${result.record_count.toLocaleString()}
                    </div>
                    <div class="stat-item">
                        <strong>Columns:</strong> ${result.column_count}
                    </div>
                    <div class="stat-item">
                        <strong>File Size:</strong> ${result.filesize}
                    </div>
                    <div class="stat-item">
                        <strong>Generation Time:</strong> ${(result.duration_ms / 1000).toFixed(1)}s
                    </div>
                </div>
            </div>
            <div style="margin-top: 1rem;">
                <a href="${result.download_url}" class="btn btn-primary" download>
                    📥 Download CSV File
                </a>
                <button type="button" class="btn btn-secondary" onclick="previewGeneratedFile('${result.filename}')">
                    👁️ Preview Data
                </button>
            </div>
        </div>
    `;

            resultsDiv.innerHTML = successHTML;
        }
        function displayPreviewResults(result) {
            const resultsDiv = document.getElementById('generation-results');

            if (!result.preview_data || result.preview_data.length === 0) {
                resultsDiv.innerHTML = `
            <div class="alert alert-warning">
                <h4>⚠️ No Data Found</h4>
                <p>No records were found matching your criteria. Please check:</p>
                <ul>
                    <li>Ward code is correct</li>
                    <li>Template cohort SQL is properly configured</li>
                    <li>Data exists for the specified ward</li>
                </ul>
            </div>
        `;
                return;
            }

            // Extract headers (first row) and data rows
            const headers = result.preview_data[0];
            const dataRows = result.preview_data.slice(1);

            let previewHTML = `
        <div class="alert alert-success">
            <h4>👁️ CSV Preview</h4>
            <div class="preview-stats">
                <p><strong>Total Records:</strong> ${result.total_records ? result.total_records.toLocaleString() : 'Unknown'} 
                   • <strong>Columns:</strong> ${headers.length}
                   • <strong>Showing:</strong> First ${dataRows.length} rows</p>
            </div>
        </div>
        
        <div class="preview-table-container" style="max-height: 400px; overflow: auto; border: 1px solid #dee2e6; border-radius: 8px; margin-top: 1rem;">
            <table class="table" style="margin: 0;">
                <thead style="position: sticky; top: 0; background: #f8f9fa; z-index: 10;">
                    <tr>
                        ${headers.map(header => `<th style="white-space: nowrap; padding: 0.75rem;">${escapeHtml(header)}</th>`).join('')}
                    </tr>
                </thead>
                <tbody>
    `;

            // Add data rows
            dataRows.forEach((row, index) => {
                previewHTML += '<tr>';
                row.forEach(cell => {
                    const cellValue = cell === null || cell === undefined || cell === '' ?
                        '<span style="color: #6c757d; font-style: italic;">NULL</span>' :
                        escapeHtml(String(cell));
                    previewHTML += `<td style="padding: 0.5rem; border-top: 1px solid #dee2e6;">${cellValue}</td>`;
                });
                previewHTML += '</tr>';
            });

            previewHTML += `
                </tbody>
            </table>
        </div>
        
        <div style="margin-top: 1rem; padding: 1rem; background: #f8f9fa; border-radius: 8px;">
            <p><strong>Next Steps:</strong></p>
            <div class="flex" style="margin-top: 0.5rem;">
                <button type="button" class="btn btn-primary" onclick="generateFullCSV()">
                    📊 Generate Full CSV
                </button>
                <button type="button" class="btn btn-secondary" onclick="modifyTemplate()">
                    ✏️ Modify Template
                </button>
            </div>
        </div>
    `;

            resultsDiv.innerHTML = previewHTML;
        }




        function displayGenerationError(error) {
            const resultsDiv = document.getElementById('generation-results');

            resultsDiv.innerHTML = `
        <div class="alert alert-danger">
            <h4>❌ Generation Failed</h4>
            <p><strong>Error:</strong> ${escapeHtml(error)}</p>
            <div style="margin-top: 1rem;">
                <button type="button" class="btn btn-secondary" onclick="troubleshootGeneration()">
                    🔧 Troubleshoot
                </button>
                <button type="button" class="btn btn-primary" onclick="retryGeneration()">
                    🔄 Retry
                </button>
            </div>
        </div>
    `;
        }

        function previewGeneratedFile(filename) {
            if (!filename) {
                showNotification('No filename provided for preview', 'error');
                return;
            }

            // Show loading state
            const resultsDiv = document.getElementById('generation-results');
            const previewContainer = document.createElement('div');
            previewContainer.id = 'file-preview-container';
            previewContainer.innerHTML = `
        <div class="alert alert-info" style="margin-top: 1rem;">
            <div class="loading"></div>
            <strong>Loading file preview...</strong><br>
            Reading first few rows of ${filename}
        </div>
    `;

            resultsDiv.appendChild(previewContainer);

            // Since we can't directly read the CSV file from JavaScript due to security restrictions,
            // we'll make an API call to get a preview
            apiCall('preview_generated_file', {
                filename: filename,
                limit: 10  // Preview first 10 rows
            }).then(result => {
                if (result.success) {
                    displayFilePreview(result, filename);
                } else {
                    // If preview API doesn't exist, show alternative options
                    previewContainer.innerHTML = `
                <div class="alert alert-warning" style="margin-top: 1rem;">
                    <h4>File Preview Not Available</h4>
                    <p>The file has been generated successfully, but preview functionality is limited.</p>
                    <div style="margin-top: 1rem;">
                        <a href="csv_download.php?file=${encodeURIComponent(filename)}" class="btn btn-primary" download>
                            Download ${filename}
                        </a>
                        <button type="button" class="btn btn-secondary" onclick="closeFilePreview()">
                            Close Preview
                        </button>
                    </div>
                </div>
            `;
                }
            }).catch(error => {
                console.error('Preview error:', error);
                previewContainer.innerHTML = `
            <div class="alert alert-warning" style="margin-top: 1rem;">
                <h4>Preview Unavailable</h4>
                <p>Unable to preview the file, but it has been generated successfully.</p>
                <div style="margin-top: 1rem;">
                    <a href="csv_download.php?file=${encodeURIComponent(filename)}" class="btn btn-primary" download>
                        Download ${filename}
                    </a>
                    <button type="button" class="btn btn-secondary" onclick="closeFilePreview()">
                        Close Preview
                    </button>
                </div>
            </div>
        `;
            });
        }

        function generateFullCSV() {
            // Hide preview results and generate full CSV
            const resultsDiv = document.getElementById('generation-results');
            resultsDiv.innerHTML = '';
            generateCSV();
        }

        function modifyTemplate() {
            const templateId = document.getElementById('select-template').value;
            if (templateId) {
                editTemplate(templateId);
            } else {
                switchTab('designer');
            }
        }

        function retryGeneration() {
            const resultsDiv = document.getElementById('generation-results');
            resultsDiv.style.display = 'none';

            // Small delay to show the interface reset
            setTimeout(() => {
                previewGeneration();
            }, 500);
        }

        function troubleshootGeneration() {
            const templateId = document.getElementById('select-template').value;
            const wardCode = document.getElementById('ward-code').value;

            showTroubleshootingModal(templateId, wardCode);
        }

        function showTroubleshootingModal(templateId, wardCode) {
            // Create and show troubleshooting modal
            const modal = document.createElement('div');
            modal.className = 'modal active';
            modal.innerHTML = `
        <div class="modal-content">
            <h3>🔧 Generation Troubleshooting</h3>
            
            <div class="troubleshoot-section">
                <h4>1. Check Template Configuration</h4>
                <button type="button" class="btn btn-secondary btn-small" onclick="editTemplate(${templateId})">
                    Edit Template
                </button>
                <p><small>Verify cohort SQL and column configurations</small></p>
            </div>
            
            <div class="troubleshoot-section" style="margin-top: 1.5rem;">
                <h4>2. Test Cohort Query</h4>
                <button type="button" class="btn btn-secondary btn-small" onclick="testTemplateSQL(${templateId}, '${wardCode}')">
                    Test SQL
                </button>
                <p><small>Verify the cohort query returns data for ward ${wardCode}</small></p>
            </div>
            
            <div class="troubleshoot-section" style="margin-top: 1.5rem;">
                <h4>3. Check Ward Code</h4>
                <input type="text" id="troubleshoot-ward" value="${wardCode}" class="form-control" style="margin: 0.5rem 0;">
                <button type="button" class="btn btn-secondary btn-small" onclick="validateWardCode()">
                    Validate Ward
                </button>
                <p><small>Ensure the ward code exists and has active patients</small></p>
            </div>
            
            <div class="troubleshoot-section" style="margin-top: 1.5rem;">
                <h4>4. Database Connection</h4>
                <button type="button" class="btn btn-secondary btn-small" onclick="testConnection()">
                    Test Connection
                </button>
                <p><small>Verify Oracle database connectivity</small></p>
            </div>
            
            <div id="troubleshoot-results" style="margin-top: 1.5rem;"></div>
            
            <div style="margin-top: 2rem; text-align: right;">
                <button type="button" class="btn btn-secondary" onclick="closeTroubleshootingModal()">
                    Close
                </button>
            </div>
        </div>
    `;

            document.body.appendChild(modal);

            // Store reference for cleanup
            window.currentTroubleshootModal = modal;
        }

        function closeTroubleshootingModal() {
            if (window.currentTroubleshootModal) {
                document.body.removeChild(window.currentTroubleshootModal);
                window.currentTroubleshootModal = null;
            }
        }

        function testTemplateSQL(templateId, wardCode) {
            const resultsDiv = document.getElementById('troubleshoot-results');
            resultsDiv.innerHTML = '<div class="loading"></div> Testing template SQL...';

            // Test the template's cohort SQL
            apiCall('test_template_sql', {
                template_id: templateId,
                ward_cd: wardCode,
                limit: 3
            }).then(result => {
                if (result.success) {
                    resultsDiv.innerHTML = `
                <div class="alert alert-success">
                    <strong>✅ SQL Test Passed</strong><br>
                    Found ${result.record_count} records for ward ${wardCode}
                </div>
            `;
                } else {
                    resultsDiv.innerHTML = `
                <div class="alert alert-danger">
                    <strong>❌ SQL Test Failed</strong><br>
                    ${result.error}
                </div>
            `;
                }
            }).catch(error => {
                resultsDiv.innerHTML = `
            <div class="alert alert-danger">
                <strong>❌ Test Error</strong><br>
                ${error.message}
            </div>
        `;
            });
        }

        function validateWardCode() {
            const wardCode = document.getElementById('troubleshoot-ward').value;
            const resultsDiv = document.getElementById('troubleshoot-results');

            if (!wardCode) {
                resultsDiv.innerHTML = '<div class="alert alert-warning">Please enter a ward code</div>';
                return;
            }

            resultsDiv.innerHTML = '<div class="loading"></div> Validating ward code...';

            apiCall('validate_ward', {
                ward_cd: wardCode
            }).then(result => {
                if (result.success) {
                    resultsDiv.innerHTML = `
                <div class="alert alert-success">
                    <strong>✅ Ward Code Valid</strong><br>
                    Ward: ${result.ward_name || wardCode}<br>
                    Active patients: ${result.patient_count || 'Unknown'}
                </div>
            `;
                } else {
                    resultsDiv.innerHTML = `
                <div class="alert alert-danger">
                    <strong>❌ Invalid Ward Code</strong><br>
                    ${result.error || 'Ward code not found or inactive'}
                </div>
            `;
                }
            }).catch(error => {
                resultsDiv.innerHTML = `
            <div class="alert alert-danger">
                <strong>❌ Validation Error</strong><br>
                ${error.message}
            </div>
        `;
            });
        }

        function testConnection() {
            const resultsDiv = document.getElementById('troubleshoot-results');
            resultsDiv.innerHTML = '<div class="loading"></div> Testing database connection...';

            apiCall('test_connection').then(result => {
                if (result.success) {
                    resultsDiv.innerHTML = `
                <div class="alert alert-success">
                    <strong>✅ Database Connected</strong><br>
                    Oracle connection is working properly
                </div>
            `;
                } else {
                    resultsDiv.innerHTML = `
                <div class="alert alert-danger">
                    <strong>❌ Connection Failed</strong><br>
                    ${result.error || 'Unable to connect to Oracle database'}
                </div>
            `;
                }
            }).catch(error => {
                resultsDiv.innerHTML = `
            <div class="alert alert-danger">
                <strong>❌ Connection Error</strong><br>
                ${error.message}
            </div>
        `;
            });
        }

        // Utility function to escape HTML
        function escapeHtml(text) {
            if (text === null || text === undefined) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Enhanced template selection with metadata
        function loadTemplateOptions() {
            const selectTemplate = document.getElementById('select-template');
            selectTemplate.innerHTML = '<option value="">Choose a template...</option>';

            allTemplates.forEach(template => {
                const option = document.createElement('option');
                option.value = template.id;

                // Add metadata to option text
                let optionText = template.title;
                if (template.last_run_duration) {
                    optionText += ` (Last run: ${(template.last_run_duration / 1000).toFixed(1)}s)`;
                }

                option.textContent = optionText;
                option.title = `Created: ${new Date(template.when_created).toLocaleDateString()} by ${template.created_by || 'Unknown'}`;

                selectTemplate.appendChild(option);
            });
        }


        function previewGeneration() {
            const templateId = document.getElementById('select-template').value;
            const wardCode = document.getElementById('ward-code').value;

            if (!templateId) {
                showNotification('Please select a template first.', 'warning');
                return;
            }

            if (!wardCode) {
                showNotification('Please enter a ward code.', 'warning');
                return;
            }

            // Show loading state
            const resultsDiv = document.getElementById('generation-results');
            resultsDiv.style.display = 'block';
            resultsDiv.innerHTML = `
        <div class="alert alert-info">
            <div class="loading"></div>
            <strong>Generating Preview...</strong><br>
            Loading first few rows of data...
        </div>
    `;

            // Make API call to preview CSV data
            apiCall('preview_csv', {
                template_id: templateId,
                ward_cd: wardCode,
                limit: 5  // Preview first 5 rows
            }).then(result => {
                if (result.success) {
                    displayPreviewResults(result);
                } else {
                    displayGenerationError(result.error || 'Preview failed');
                }
            }).catch(error => {
                console.error('Preview error:', error);
                displayGenerationError('Network error occurred during preview');
            });
        }


        function generateFromTemplate(templateId) {
            switchTab('generate');
            document.getElementById('select-template').value = templateId;
        }

        // Utility functions
        function getStatusClass(status) {
            switch (status) {
                case 2: return 'status-2';
                case 1: return 'status-1';
                case -1: return 'status--1';
                default: return 'status-null';
            }
        }

        function getStatusText(status) {
            switch (status) {
                case 2: return 'With Data';
                case 1: return 'Success (NULL)';
                case -1: return 'Failed';
                default: return 'Untested';
            }
        }

        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `alert alert-${type}`;
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 1001;
                min-width: 300px;
                padding: 15px;
                border-radius: 8px;
                box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            `;
            notification.textContent = message;

            document.body.appendChild(notification);

            setTimeout(() => {
                if (document.body.contains(notification)) {
                    document.body.removeChild(notification);
                }
            }, 5000);
        }

        // Event listeners
        document.addEventListener('click', function (event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
            }
        });

        // Initialize search functionality
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('segment-search');
            if (searchInput) {
                searchInput.addEventListener('input', handleSearchInput);
                searchInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') {
                        clearSegmentSearch();
                    }
                });
            }
        });

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function () {
            console.log('CSV Framework initializing...');
            console.log('Config:', CSV_CONFIG);

            loadTemplates();

            console.log('CSV Framework ready');
        });
    </script>
</body>

</html>