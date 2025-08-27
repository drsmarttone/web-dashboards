<?php
/**
 * Enhanced CSV Framework Utility Functions with Search Capabilities
 * 
 * This enhanced version includes advanced search functionality for SQL segments
 * and improved filtering capabilities.
 */

// Include required files
require_once 'sqlite_utils.php';
require_once 'oracle_utils.php';
require_once 'general_utils.php';

/**
 * CSV TEMPLATE OPERATIONS
 */

function getCSVTemplate($template_id)
{
    $sql = "SELECT * FROM csv_templates WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$template_id]);
    return $result ? $result[0] : null;
}

function getAllCSVTemplates($active_only = false)
{
    $sql = "SELECT * FROM csv_templates";
    $params = [];

    if ($active_only) {
        $sql .= " WHERE active = 1";
    }

    $sql .= " ORDER BY when_created DESC";

    return getMultipleRowsSQLite($sql, $params);
}

function createCSVTemplate($data)
{
    $sql = "INSERT INTO csv_templates (title, group_sql, created_by, active) VALUES (?, ?, ?, 1)";
    $params = [
        $data['title'],
        $data['group_sql'],
        $data['created_by'] ?? 'System'
    ];

    $result = executeSQLite($sql, $params);

    if ($result) {
        // Get the inserted ID
        $lastId = getScalarValueSQLite("SELECT last_insert_rowid()", []);
        return ['success' => true, 'template_id' => $lastId];
    }

    return ['success' => false, 'error' => 'Failed to create template'];
}

function updateCSVTemplate($template_id, $data)
{
    $sql = "UPDATE csv_templates SET title = ?, group_sql = ? WHERE id = ?";
    $params = [$data['title'], $data['group_sql'], $template_id];

    $result = executeSQLite($sql, $params);
    return ['success' => $result, 'message' => $result ? 'Template updated' : 'Update failed'];
}

function deleteCSVTemplate($template_id)
{
    try {
        // First delete associated columns
        $delete_columns_sql = "DELETE FROM csv_columns WHERE csv_template_id = ?";
        executeSQLite($delete_columns_sql, [$template_id]);

        // Then delete the template
        $delete_template_sql = "DELETE FROM csv_templates WHERE id = ?";
        $result = executeSQLite($delete_template_sql, [$template_id]);

        return ['success' => $result, 'message' => $result ? 'Template deleted' : 'Delete failed'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function toggleTemplateStatus($template_id)
{
    $sql = "UPDATE csv_templates SET active = 1 - active WHERE id = ?";
    $result = executeSQLite($sql, [$template_id]);
    return ['success' => $result];
}

function updateTemplateLastRun($template_id, $duration_ms)
{
    $sql = "UPDATE csv_templates SET last_run_duration = ? WHERE id = ?";
    return executeSQLite($sql, [$duration_ms, $template_id]);
}

/**
 * Enhanced CSV generation without ward code dependency
 */
function executeSegmentForPatient($patient, $column, $cohort_sql)
{
    try {
        // Get segment details
        $segment = getSegmentById($column['sql_segment_id']);
        if (!$segment) {
            return '';
        }

        $value_expr = $segment['segment_value_expr'];
        $dt_expr = $segment['segment_dt_expr'] ?? 'NULL';

        if (!$value_expr) {
            return '';
        }

        // Build query using CTE structure
        $dt_expr_sql = ($dt_expr === 'NULL' || strtolower(trim($dt_expr)) === 'null')
            ? 'NULL'
            : "TO_CHAR($dt_expr, 'YYYY-MM-DD HH24:MI:SS')";

        $encntr_id = $patient['ENCNTR_ID'] ?? $patient['encntr_id'];

        $sql = <<<SQL
        WITH cohort AS (
            $cohort_sql
        )
        SELECT 
            $value_expr AS segment_value,
            $dt_expr_sql AS segment_dt_tm
        FROM cohort a
        WHERE a.encntr_id = $encntr_id
        SQL;

        $conn = connectToOracle('dashboard');
        $result = getOracleRowsWithErrors($sql, [], '_segment', $conn);

        if ($result['error'] || empty($result['rows'])) {
            error_log("Segment execution failed for encntr_id $encntr_id: " . ($result['error'] ?? 'No rows returned'));
            return '';
        }

        $segment_value = $result['rows'][0]['SEGMENT_VALUE'] ?? '';

        // Handle NULL values
        if ($segment_value === null || strtoupper(trim($segment_value)) === 'NULL') {
            return '';
        }

        return $segment_value;

    } catch (Exception $e) {
        error_log("Segment execution error: " . $e->getMessage());
        return '';
    }
}

/**
 * Test cohort SQL without ward code
 */
function testCohortSQL($group_sql, $limit = 5)
{
    try {
        // Add Oracle-compatible row limiting
        if (stripos($group_sql, 'FETCH FIRST') === false && stripos($group_sql, 'ROWNUM') === false) {
            $test_sql = "SELECT * FROM ($group_sql) WHERE ROWNUM <= $limit";
        } else {
            $test_sql = $group_sql;
        }

        error_log("Testing cohort SQL: " . $test_sql);

        $conn = connectToOracle('dashboard');
        $result = getOracleRowsWithErrors($test_sql, [], '_cohort_test', $conn);

        if ($result['error']) {
            return [
                'success' => false,
                'error' => $result['error'],
                'sql' => $test_sql
            ];
        }

        return [
            'success' => true,
            'data' => $result['rows'],
            'record_count' => count($result['rows']),
            'sql' => $test_sql
        ];

    } catch (Exception $e) {
        error_log("Cohort test error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'sql' => $test_sql ?? $group_sql
        ];
    }
}

/**
 * Generate CSV filename without ward code
 */
function generateCSVFilename($template_title)
{
    // Sanitize template title for filename
    $safe_title = preg_replace('/[^a-z0-9\-_]/i', '_', $template_title);
    $safe_title = preg_replace('/_+/', '_', $safe_title);
    $safe_title = trim($safe_title, '_');
    $safe_title = strtolower($safe_title);

    // Limit length to prevent filesystem issues
    if (strlen($safe_title) > 50) {
        $safe_title = substr($safe_title, 0, 50);
    }

    // Add timestamp
    $timestamp = date('Y-m-d_H-i-s');

    return "{$safe_title}_{$timestamp}.csv";
}

/**
 * CSV COLUMN OPERATIONS
 */

function getCSVColumns($template_id)
{
    $sql = "
        SELECT 
            cc.*,
            ss.title as segment_title,
            ss.segment_value_expr,
            ss.segment_dt_expr,
            ss.status as segment_status,
            ss.execution_msec
        FROM csv_columns cc
        JOIN sql_segments ss ON cc.sql_segment_id = ss.id
        WHERE cc.csv_template_id = ? AND cc.include = 1
        ORDER BY cc.column_position
    ";

    return getMultipleRowsSQLite($sql, [$template_id]);
}

function addCSVColumn($template_id, $sql_segment_id, $column_title = null, $position = null)
{
    // Get segment details if column_title not provided
    if (!$column_title) {
        $segment = getSegmentById($sql_segment_id);
        $column_title = $segment ? $segment['title'] : 'Untitled Column';
    }

    // Get next position if not provided
    if (!$position) {
        $max_pos_sql = "SELECT COALESCE(MAX(column_position), 0) + 1 FROM csv_columns WHERE csv_template_id = ?";
        $position = getScalarValueSQLite($max_pos_sql, [$template_id]);
    }

    $sql = "INSERT INTO csv_columns (csv_template_id, column_position, sql_segment_id, column_title, include) VALUES (?, ?, ?, ?, 1)";
    $params = [$template_id, $position, $sql_segment_id, $column_title];

    $result = executeSQLite($sql, $params);
    return ['success' => $result, 'message' => $result ? 'Column added' : 'Failed to add column'];
}

function updateCSVColumn($column_id, $data)
{
    $sql = "UPDATE csv_columns SET column_title = ?, column_position = ?, include = ? WHERE id = ?";
    $params = [
        $data['column_title'],
        $data['column_position'],
        $data['include'] ?? 1,
        $column_id
    ];

    $result = executeSQLite($sql, $params);
    return ['success' => $result];
}

function deleteCSVColumn($column_id)
{
    $sql = "DELETE FROM csv_columns WHERE id = ?";
    $result = executeSQLite($sql, [$column_id]);

    if ($result) {
        // Reorder remaining columns
        reorderCSVColumns();
    }

    return ['success' => $result];
}

function reorderCSVColumns($template_id = null)
{
    $where_clause = $template_id ? "WHERE csv_template_id = $template_id" : "";

    $sql = "
        UPDATE csv_columns 
        SET column_position = (
            SELECT COUNT(*) 
            FROM csv_columns c2 
            WHERE c2.csv_template_id = csv_columns.csv_template_id 
            AND c2.id <= csv_columns.id
        )
        $where_clause
    ";

    return executeSQLite($sql, []);
}

function bulkUpdateColumnPositions($column_positions)
{
    try {
        foreach ($column_positions as $column_id => $position) {
            $sql = "UPDATE csv_columns SET column_position = ? WHERE id = ?";
            executeSQLite($sql, [$position, $column_id]);
        }
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * ENHANCED SQL SEGMENT OPERATIONS WITH SEARCH
 */

function getSegmentById($segment_id)
{
    $sql = "SELECT * FROM sql_segments WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$segment_id]);
    return $result ? $result[0] : null;
}

function getAvailableSegments($status_filter = null)
{
    $sql = "
        SELECT 
            id, 
            title, 
            status, 
            segment_value_expr, 
            segment_dt_expr, 
            execution_msec, 
            required_parameters,
            DESCRIPTION,
            created_by,
            when_created
        FROM sql_segments
    ";
    $params = [];

    if ($status_filter !== null) {
        $sql .= " WHERE status = ?";
        $params[] = $status_filter;
    }

    $sql .= " ORDER BY title";

    return getMultipleRowsSQLite($sql, $params);
}

/**
 * Enhanced search function for SQL segments
 * 
 * @param string $search_term Search term to filter by
 * @param int|null $status_filter Optional status filter (2, 1, -1, null)
 * @param array $options Additional search options
 * @return array Array of matching segments
 */
function searchAvailableSegments($search_term = '', $status_filter = null, $options = [])
{
    $sql = "
        SELECT 
            id, 
            title, 
            status, 
            segment_value_expr, 
            segment_dt_expr, 
            execution_msec, 
            required_parameters,
            DESCRIPTION,
            created_by,
            when_created,
            -- Add relevance scoring for better search results
            CASE 
                WHEN LOWER(title) LIKE LOWER(?) THEN 4
                WHEN LOWER(title) LIKE LOWER(?) THEN 3
                WHEN LOWER(DESCRIPTION) LIKE LOWER(?) THEN 2
                WHEN LOWER(segment_value_expr) LIKE LOWER(?) THEN 1
                ELSE 0
            END as relevance_score
        FROM sql_segments
    ";

    $params = [];
    $where_conditions = [];

    // Add search condition if provided
    if (!empty($search_term)) {
        $exact_match = $search_term;
        $partial_match = '%' . $search_term . '%';

        // For relevance scoring
        $params = [$exact_match, $partial_match, $partial_match, $partial_match];

        $search_condition = "(
            LOWER(title) LIKE LOWER(?) 
            OR LOWER(segment_value_expr) LIKE LOWER(?) 
            OR LOWER(segment_dt_expr) LIKE LOWER(?)
            OR LOWER(DESCRIPTION) LIKE LOWER(?)
            OR LOWER(created_by) LIKE LOWER(?)
        )";
        $where_conditions[] = $search_condition;

        // Add search parameters
        $search_param = '%' . $search_term . '%';
        $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
    } else {
        // No search term, so no relevance scoring needed
        $params = ['', '', '', ''];
    }

    // Add status filter if provided
    if ($status_filter !== null) {
        if ($status_filter === 'null') {
            $where_conditions[] = "(status IS NULL)";
        } else {
            $where_conditions[] = "status = ?";
            $params[] = $status_filter;
        }
    }

    // Apply additional filters from options
    if (isset($options['created_by']) && !empty($options['created_by'])) {
        $where_conditions[] = "LOWER(created_by) LIKE LOWER(?)";
        $params[] = '%' . $options['created_by'] . '%';
    }

    if (isset($options['has_execution_time']) && $options['has_execution_time']) {
        $where_conditions[] = "execution_msec IS NOT NULL";
    }

    if (isset($options['min_execution_time']) && is_numeric($options['min_execution_time'])) {
        $where_conditions[] = "execution_msec >= ?";
        $params[] = $options['min_execution_time'];
    }

    if (isset($options['max_execution_time']) && is_numeric($options['max_execution_time'])) {
        $where_conditions[] = "execution_msec <= ?";
        $params[] = $options['max_execution_time'];
    }

    // Build WHERE clause
    if (!empty($where_conditions)) {
        $sql .= " WHERE " . implode(" AND ", $where_conditions);
    }

    // Order by relevance if searching, otherwise by title
    if (!empty($search_term)) {
        $sql .= " ORDER BY relevance_score DESC, title";
    } else {
        $sql .= " ORDER BY title";
    }

    // Apply limit if specified
    if (isset($options['limit']) && is_numeric($options['limit'])) {
        $sql .= " LIMIT " . intval($options['limit']);
    }

    $results = getMultipleRowsSQLite($sql, $params);

    // Log search for analytics
    logSegmentSearch($search_term, $status_filter, count($results), $options);

    return $results;
}

/**
 * Get search suggestions based on partial input
 * 
 * @param string $partial_term Partial search term
 * @param int $limit Maximum number of suggestions
 * @return array Array of search suggestions
 */
function getSegmentSearchSuggestions($partial_term, $limit = 10)
{
    $sql = "
        SELECT DISTINCT 
            title,
            CASE 
                WHEN LOWER(title) LIKE LOWER(?) THEN 3
                WHEN LOWER(title) LIKE LOWER(?) THEN 2
                ELSE 1
            END as relevance
        FROM sql_segments 
        WHERE LOWER(title) LIKE LOWER(?)
        ORDER BY relevance DESC, title
        LIMIT ?
    ";

    $exact_match = $partial_term;
    $starts_with = $partial_term . '%';
    $contains = '%' . $partial_term . '%';

    $params = [$exact_match, $starts_with, $contains, $limit];

    return getMultipleRowsSQLite($sql, $params);
}

/**
 * Get popular/frequently used segments
 * 
 * @param int $limit Number of segments to return
 * @return array Array of popular segments
 */
function getPopularSegments($limit = 10)
{
    $sql = "
        SELECT 
            ss.*,
            COUNT(cc.id) as usage_count
        FROM sql_segments ss
        LEFT JOIN csv_columns cc ON ss.id = cc.sql_segment_id
        GROUP BY ss.id
        ORDER BY usage_count DESC, ss.title
        LIMIT ?
    ";

    return getMultipleRowsSQLite($sql, [$limit]);
}

/**
 * Get recently created segments
 * 
 * @param int $limit Number of segments to return
 * @return array Array of recent segments
 */
function getRecentSegments($limit = 10)
{
    $sql = "
        SELECT * 
        FROM sql_segments 
        WHERE when_created IS NOT NULL
        ORDER BY when_created DESC
        LIMIT ?
    ";

    return getMultipleRowsSQLite($sql, [$limit]);
}

/**
 * Get segments by status with counts
 * 
 * @return array Array with status counts
 */
function getSegmentStatusCounts()
{
    $sql = "
        SELECT 
            status,
            COUNT(*) as count,
            CASE 
                WHEN status = 2 THEN 'With Data'
                WHEN status = 1 THEN 'Success (NULL)'
                WHEN status = -1 THEN 'Failed'
                ELSE 'Untested'
            END as status_text
        FROM sql_segments 
        GROUP BY status
        ORDER BY 
            CASE 
                WHEN status = 2 THEN 1
                WHEN status = 1 THEN 2
                WHEN status = -1 THEN 3
                ELSE 4
            END
    ";

    return getMultipleRowsSQLite($sql, []);
}

/**
 * COHORT TESTING FUNCTIONS
 */


function validateCohortSQL($sql)
{
    $errors = [];
    $warnings = [];

    // Basic validation
    if (empty(trim($sql))) {
        $errors[] = 'SQL cannot be empty';
        return ['errors' => $errors, 'warnings' => $warnings];
    }

    // Check for required SELECT
    if (!preg_match('/\bSELECT\b/i', $sql)) {
        $errors[] = 'SQL must contain a SELECT statement';
    }

    // Check for dangerous operations
    $dangerous_keywords = ['DROP', 'DELETE', 'UPDATE', 'INSERT', 'ALTER', 'CREATE', 'TRUNCATE'];
    foreach ($dangerous_keywords as $keyword) {
        if (preg_match('/\b' . $keyword . '\b/i', $sql)) {
            $errors[] = "Dangerous operation detected: $keyword";
        }
    }

    // Check for required fields
    if (!preg_match('/\bencntr_id\b/i', $sql)) {
        $warnings[] = 'Cohort SQL should include encntr_id field';
    }

    if (!preg_match('/\bperson_id\b/i', $sql)) {
        $warnings[] = 'Cohort SQL should include person_id field';
    }

    // Check placeholder syntax
    $placeholder_count = substr_count($sql, '[ward_cd]') + substr_count($sql, '{{ward_cd}}');
    if ($placeholder_count === 0) {
        $warnings[] = 'Consider using [ward_cd] placeholder for ward filtering';
    }

    // Check for unmatched brackets
    if (substr_count($sql, '[') !== substr_count($sql, ']')) {
        $errors[] = 'Unmatched square brackets in SQL';
    }

    return ['errors' => $errors, 'warnings' => $warnings];
}

/**
 * CSV GENERATION FUNCTIONS
 */

function generateCSVData($template_id, $ward_cd, $options = [])
{
    $start_time = microtime(true);

    try {
        // Get template
        $template = getCSVTemplate($template_id);
        if (!$template) {
            throw new Exception('Template not found');
        }

        // Get columns
        $columns = getCSVColumns($template_id);
        if (empty($columns)) {
            throw new Exception('No columns defined for template');
        }

        // Generate cohort
        $cohort_result = generateCohortData($template['group_sql'], $ward_cd);
        if (!$cohort_result['success']) {
            throw new Exception('Cohort generation failed: ' . $cohort_result['error']);
        }

        $cohort_rows = $cohort_result['data'];

        // Build CSV structure
        $csv_data = [];
        $headers = [];

        // Add headers
        foreach ($columns as $column) {
            $headers[] = $column['column_title'];
        }
        $csv_data[] = $headers;

        // Process each row
        $processed_count = 0;
        foreach ($cohort_rows as $patient) {
            $row = [];
            foreach ($columns as $column) {
                $segment_value = executeSegmentForPatient($patient, $column, $template['group_sql'], $ward_cd);
                $row[] = $segment_value;
            }
            $csv_data[] = $row;
            $processed_count++;

            // Optional: Add progress callback
            if (isset($options['progress_callback']) && $processed_count % 10 === 0) {
                call_user_func($options['progress_callback'], $processed_count, count($cohort_rows));
            }
        }

        $end_time = microtime(true);
        $duration_ms = round(($end_time - $start_time) * 1000);

        // Update template last run
        updateTemplateLastRun($template_id, $duration_ms);

        return [
            'success' => true,
            'data' => $csv_data,
            'record_count' => count($cohort_rows),
            'column_count' => count($columns),
            'duration_ms' => $duration_ms,
            'template_title' => $template['title']
        ];

    } catch (Exception $e) {
        error_log("CSV generation error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'duration_ms' => round((microtime(true) - $start_time) * 1000)
        ];
    }
}


/**
 * LOGGING AND ANALYTICS FUNCTIONS
 */

function logSegmentSearch($search_term, $status_filter, $result_count, $options = [])
{
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'action' => 'segment_search',
        'search_term' => $search_term,
        'status_filter' => $status_filter,
        'result_count' => $result_count,
        'options' => $options,
        'user' => $_SESSION['username'] ?? 'System',
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown'
    ];

    error_log("CSV Framework Search: " . json_encode($log_entry));

    // Optionally store in database for analytics
    try {
        $sql = "INSERT INTO search_log (timestamp, action, search_term, result_count, user_session) VALUES (?, ?, ?, ?, ?)";
        executeSQLite($sql, [
            $log_entry['timestamp'],
            'segment_search',
            $search_term,
            $result_count,
            session_id()
        ]);
    } catch (Exception $e) {
        // Silently fail if search_log table doesn't exist
        error_log("Search logging failed: " . $e->getMessage());
    }
}

function logCSVOperation($operation, $template_id, $details = [])
{
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'operation' => $operation,
        'template_id' => $template_id,
        'details' => $details,
        'user' => $_SESSION['username'] ?? 'System'
    ];

    error_log("CSV Framework: " . json_encode($log_entry));
}

function getCSVStats()
{
    $stats = [];

    // Template counts
    $stats['total_templates'] = getScalarValueSQLite("SELECT COUNT(*) FROM csv_templates", []);
    $stats['active_templates'] = getScalarValueSQLite("SELECT COUNT(*) FROM csv_templates WHERE active = 1", []);

    // Column counts
    $stats['total_columns'] = getScalarValueSQLite("SELECT COUNT(*) FROM csv_columns", []);
    $stats['active_columns'] = getScalarValueSQLite("SELECT COUNT(*) FROM csv_columns WHERE include = 1", []);

    // Segment statistics
    $stats['total_segments'] = getScalarValueSQLite("SELECT COUNT(*) FROM sql_segments", []);
    $stats['segment_status_counts'] = getSegmentStatusCounts();

    // Most used segments
    $most_used_sql = "
        SELECT ss.title, COUNT(*) as usage_count 
        FROM csv_columns cc 
        JOIN sql_segments ss ON cc.sql_segment_id = ss.id 
        GROUP BY ss.id, ss.title 
        ORDER BY usage_count DESC 
        LIMIT 5
    ";
    $stats['most_used_segments'] = getMultipleRowsSQLite($most_used_sql, []);

    return $stats;
}

/**
 * UTILITY FUNCTIONS
 */

function templateTitleExists($title)
{
    $sql = "SELECT COUNT(*) FROM csv_templates WHERE title = ?";
    $count = getScalarValueSQLite($sql, [$title]);
    return $count > 0;
}

function sanitizeInput($input, $type = 'string')
{
    switch ($type) {
        case 'int':
            return (int) $input;
        case 'float':
            return (float) $input;
        case 'sql':
            // Basic SQL sanitization - remove dangerous patterns
            $input = trim($input);
            $dangerous_patterns = [
                '/;\s*(DROP|DELETE|UPDATE|INSERT|ALTER|CREATE)\s+/i',
                '/UNION\s+(ALL\s+)?SELECT/i',
                '/--.*$/m',
                '/\/\*.*?\*\//s'
            ];
            foreach ($dangerous_patterns as $pattern) {
                $input = preg_replace($pattern, '', $input);
            }
            return $input;
        default:
            return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
}

function formatBytes($size, $precision = 2)
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $base = log($size, 1024);
    return round(pow(1024, $base - floor($base)), $precision) . ' ' . $units[floor($base)];
}

function isValidWardCode($ward_cd)
{
    // Basic validation for ward codes
    return preg_match('/^\d{8}$/', $ward_cd);
}

/**
 * SEARCH ANALYTICS FUNCTIONS
 */

function createSearchLogTable()
{
    $sql = "
        CREATE TABLE IF NOT EXISTS search_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
            action TEXT NOT NULL,
            search_term TEXT,
            result_count INTEGER,
            user_session TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ";

    try {
        executeSQLite($sql, []);

        // Create index for performance
        executeSQLite("CREATE INDEX IF NOT EXISTS idx_search_log_timestamp ON search_log(timestamp)", []);
        executeSQLite("CREATE INDEX IF NOT EXISTS idx_search_log_term ON search_log(search_term)", []);

        return true;
    } catch (Exception $e) {
        error_log("Failed to create search_log table: " . $e->getMessage());
        return false;
    }
}

function getSearchAnalytics($days = 30)
{
    $sql = "
        SELECT 
            DATE(timestamp) as search_date,
            COUNT(*) as search_count,
            COUNT(DISTINCT search_term) as unique_terms,
            AVG(result_count) as avg_results
        FROM search_log 
        WHERE timestamp >= datetime('now', '-{$days} days')
        GROUP BY DATE(timestamp)
        ORDER BY search_date DESC
    ";

    return getMultipleRowsSQLite($sql, []);
}
/**
 * Generate full CSV file without ward code
 */
function generateFullCSVFile($template_id, $format = 'csv')
{
    $start_time = microtime(true);

    try {
        // Get template
        $template = getCSVTemplate($template_id);
        if (!$template) {
            return ['success' => false, 'error' => 'Template not found'];
        }

        // Get columns
        $columns = getCSVColumns($template_id);
        if (empty($columns)) {
            return ['success' => false, 'error' => 'No columns defined for template'];
        }

        // Generate full cohort data
        $cohort_result = generateCohortData($template['group_sql']);
        if (!$cohort_result['success']) {
            return [
                'success' => false,
                'error' => 'Cohort generation failed: ' . $cohort_result['error']
            ];
        }

        $cohort_rows = $cohort_result['data'];
        if (empty($cohort_rows)) {
            return [
                'success' => false,
                'error' => 'No data found for the cohort query'
            ];
        }

        // Build CSV structure
        $csv_data = [];
        $headers = [];

        // Add headers
        foreach ($columns as $column) {
            $headers[] = $column['column_title'];
        }
        $csv_data[] = $headers;

        // Process all rows
        $processed_count = 0;
        $error_count = 0;

        foreach ($cohort_rows as $patient) {
            $row = [];
            $row_has_error = false;

            foreach ($columns as $column) {
                try {
                    $segment_value = executeSegmentForPatient($patient, $column, $template['group_sql']);
                    $row[] = $segment_value;
                } catch (Exception $e) {
                    error_log("Error processing segment for patient: " . $e->getMessage());
                    $row[] = 'ERROR';
                    $row_has_error = true;
                }
            }

            $csv_data[] = $row;
            $processed_count++;

            if ($row_has_error) {
                $error_count++;
            }

            // Progress logging every 100 rows
            if ($processed_count % 100 === 0) {
                error_log("CSV Generation Progress: $processed_count / " . count($cohort_rows) . " rows processed");
            }
        }

        // Save CSV to file
        $file_result = saveCSVToFile(
            $csv_data,
            $template['title']
        );

        if (!$file_result['success']) {
            return [
                'success' => false,
                'error' => 'Failed to save CSV file: ' . $file_result['error']
            ];
        }

        $end_time = microtime(true);
        $duration_ms = round(($end_time - $start_time) * 1000);

        // Update template last run
        updateTemplateLastRun($template_id, $duration_ms);

        return [
            'success' => true,
            'filename' => $file_result['filename'],
            'download_url' => 'csv_download.php?file=' . urlencode($file_result['filename']),
            'record_count' => $processed_count,
            'column_count' => count($columns),
            'duration_ms' => $duration_ms,
            'filesize' => formatBytes($file_result['filesize']),
            'filesize_bytes' => $file_result['filesize'],
            'template_title' => $template['title'],
            'error_count' => $error_count,
            'warnings' => $error_count > 0 ? ["$error_count rows had processing errors"] : []
        ];

    } catch (Exception $e) {
        error_log("CSV generation error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'duration_ms' => round((microtime(true) - $start_time) * 1000)
        ];
    }
}

/**
 * Generate cohort data without ward code
 */
function generateCohortData($group_sql)
{
    try {
        error_log("Generating cohort with SQL: " . $group_sql);

        $conn = connectToOracle('dashboard');
        $result = getOracleRowsWithErrors($group_sql, [], '_cohort', $conn);

        if ($result['error']) {
            return [
                'success' => false,
                'error' => $result['error']
            ];
        }

        return [
            'success' => true,
            'data' => $result['rows'],
            'count' => count($result['rows'])
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Save CSV to file without ward code in filename
 */

function getPopularSearchTerms($limit = 10, $days = 30)
{
    $sql = "
        SELECT 
            search_term,
            COUNT(*) as search_count,
            AVG(result_count) as avg_results,
            MAX(timestamp) as last_searched
        FROM search_log 
        WHERE search_term IS NOT NULL 
        AND search_term != ''
        AND timestamp >= datetime('now', '-{$days} days')
        GROUP BY search_term
        ORDER BY search_count DESC
        LIMIT ?
    ";

    return getMultipleRowsSQLite($sql, [$limit]);
}

function validateWardCode($ward_cd)
{
    try {
        // Test if ward exists and has patients
        $sql = "
            SELECT 
                COUNT(*) as patient_count,
                MIN(location_name) as ward_name
            FROM (
                SELECT DISTINCT encntr_id, location_name
                FROM encounters 
                WHERE location_cd = ? 
                AND discharge_dt_tm IS NULL
                AND ROWNUM <= 100
            )
        ";

        $conn = connectToOracle('dashboard');
        $result = getOracleRowsWithErrors($sql, [$ward_cd], '_ward_validation', $conn);

        if ($result['error']) {
            return [
                'success' => false,
                'error' => 'Database error: ' . $result['error']
            ];
        }

        if (empty($result['rows'])) {
            return [
                'success' => false,
                'error' => 'Ward code not found'
            ];
        }

        $row = $result['rows'][0];
        $patient_count = $row['PATIENT_COUNT'] ?? 0;
        $ward_name = $row['WARD_NAME'] ?? '';

        if ($patient_count == 0) {
            return [
                'success' => false,
                'error' => 'No active patients found for ward code: ' . $ward_cd,
                'ward_name' => $ward_name,
                'patient_count' => 0
            ];
        }

        return [
            'success' => true,
            'ward_name' => $ward_name,
            'patient_count' => $patient_count,
            'message' => "Ward '$ward_name' has $patient_count active patients"
        ];

    } catch (Exception $e) {
        error_log("Ward validation error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => 'Validation failed: ' . $e->getMessage()
        ];
    }
}

/**
 * Test Oracle Database Connection
 */
function testOracleConnection()
{
    try {
        $conn = connectToOracle('dashboard');
        if (!$conn) {
            return [
                'success' => false,
                'error' => 'Failed to establish Oracle connection'
            ];
        }

        // Test with simple query
        $test_sql = "SELECT SYSDATE as current_time, USER as current_user FROM dual";
        $result = getOracleRowsWithErrors($test_sql, [], '_connection_test', $conn);

        if ($result['error']) {
            return [
                'success' => false,
                'error' => 'Database query failed: ' . $result['error']
            ];
        }

        if (empty($result['rows'])) {
            return [
                'success' => false,
                'error' => 'No response from database'
            ];
        }

        $row = $result['rows'][0];
        return [
            'success' => true,
            'connection_time' => $row['CURRENT_TIME'] ?? 'Unknown',
            'database_user' => $row['CURRENT_USER'] ?? 'Unknown',
            'message' => 'Oracle database connection successful'
        ];

    } catch (Exception $e) {
        error_log("Connection test error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => 'Connection test failed: ' . $e->getMessage()
        ];
    }
}

/**
 * Enhanced CSV File Saving with Better Error Handling
 */
function saveCSVToFile($csv_data, $template_title, $ward_cd, $custom_filename = null)
{
    try {
        // Create directory if it doesn't exist
        $csv_dir = __DIR__ . '/generated_csv/';
        if (!is_dir($csv_dir)) {
            if (!mkdir($csv_dir, 0755, true)) {
                throw new Exception('Cannot create CSV directory: ' . $csv_dir);
            }
        }

        // Check directory permissions
        if (!is_writable($csv_dir)) {
            throw new Exception('CSV directory is not writable: ' . $csv_dir);
        }

        // Generate filename
        $filename = $custom_filename ?: generateCSVFilename($template_title, $ward_cd);
        $filepath = $csv_dir . $filename;

        // Check for file conflicts
        $counter = 1;
        $original_filepath = $filepath;
        while (file_exists($filepath)) {
            $pathinfo = pathinfo($original_filepath);
            $filepath = $pathinfo['dirname'] . '/' . $pathinfo['filename'] . "_$counter." . $pathinfo['extension'];
            $filename = basename($filepath);
            $counter++;

            // Prevent infinite loop
            if ($counter > 100) {
                throw new Exception('Too many file conflicts, cannot generate unique filename');
            }
        }

        // Write CSV file with proper error handling
        $handle = fopen($filepath, 'w');
        if (!$handle) {
            throw new Exception('Cannot create CSV file: ' . $filepath);
        }

        $rows_written = 0;
        foreach ($csv_data as $row) {
            if (fputcsv($handle, $row) === false) {
                fclose($handle);
                unlink($filepath); // Clean up partial file
                throw new Exception('Failed to write CSV row ' . ($rows_written + 1));
            }
            $rows_written++;
        }

        fclose($handle);

        // Verify file was created successfully
        if (!file_exists($filepath)) {
            throw new Exception('CSV file was not created successfully');
        }

        $filesize = filesize($filepath);
        if ($filesize === false || $filesize === 0) {
            unlink($filepath); // Clean up empty file
            throw new Exception('CSV file is empty or unreadable');
        }

        return [
            'success' => true,
            'filename' => $filename,
            'filepath' => $filepath,
            'filesize' => $filesize,
            'rows_written' => $rows_written,
            'created_at' => date('Y-m-d H:i:s')
        ];

    } catch (Exception $e) {
        error_log("CSV file save error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Enhanced CSV Filename Generation
 */

/**
 * Get CSV Generation Statistics
 */
function getCSVGenerationStats($template_id = null, $days = 30)
{
    try {
        $sql = "
            SELECT 
                COUNT(*) as total_generations,
                AVG(duration_ms) as avg_duration_ms,
                SUM(record_count) as total_records,
                MAX(record_count) as max_records,
                MIN(record_count) as min_records
            FROM csv_generation_log 
            WHERE created_at >= datetime('now', '-{$days} days')
        ";

        $params = [];
        if ($template_id) {
            $sql .= " AND template_id = ?";
            $params[] = $template_id;
        }

        $result = getMultipleRowsSQLite($sql, $params);
        return $result ? $result[0] : [];

    } catch (Exception $e) {
        error_log("Error getting CSV stats: " . $e->getMessage());
        return [];
    }
}

/**
 * Clean up old CSV files
 */
function cleanupOldCSVFiles($days_old = 7)
{
    try {
        $csv_dir = __DIR__ . '/generated_csv/';
        if (!is_dir($csv_dir)) {
            return ['cleaned' => 0, 'message' => 'CSV directory does not exist'];
        }

        $cutoff_time = time() - ($days_old * 24 * 60 * 60);
        $cleaned_count = 0;
        $total_size = 0;

        $files = glob($csv_dir . '*.csv');
        foreach ($files as $file) {
            if (is_file($file) && filemtime($file) < $cutoff_time) {
                $size = filesize($file);
                if (unlink($file)) {
                    $cleaned_count++;
                    $total_size += $size;
                }
            }
        }

        return [
            'cleaned' => $cleaned_count,
            'space_freed' => formatBytes($total_size),
            'message' => "Cleaned up $cleaned_count old CSV files, freed " . formatBytes($total_size)
        ];

    } catch (Exception $e) {
        error_log("CSV cleanup error: " . $e->getMessage());
        return [
            'cleaned' => 0,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Create CSV generation log table for analytics
 */
function createCSVGenerationLogTable()
{
    $sql = "
        CREATE TABLE IF NOT EXISTS csv_generation_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            template_id INTEGER,
            ward_cd TEXT,
            record_count INTEGER,
            duration_ms INTEGER,
            filesize INTEGER,
            filename TEXT,
            success INTEGER DEFAULT 1,
            error_message TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by TEXT,
            FOREIGN KEY (template_id) REFERENCES csv_templates(id)
        )
    ";

    try {
        executeSQLite($sql, []);

        // Create indexes for performance
        executeSQLite("CREATE INDEX IF NOT EXISTS idx_csv_log_template ON csv_generation_log(template_id)", []);
        executeSQLite("CREATE INDEX IF NOT EXISTS idx_csv_log_created ON csv_generation_log(created_at)", []);

        return true;
    } catch (Exception $e) {
        error_log("Failed to create csv_generation_log table: " . $e->getMessage());
        return false;
    }
}

/**
 * Log CSV generation attempt
 */
function logCSVGeneration($template_id, $ward_cd, $success = true, $details = [])
{
    try {
        $sql = "
            INSERT INTO csv_generation_log 
            (template_id, ward_cd, record_count, duration_ms, filesize, filename, success, error_message, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $params = [
            $template_id,
            $ward_cd,
            $details['record_count'] ?? null,
            $details['duration_ms'] ?? null,
            $details['filesize'] ?? null,
            $details['filename'] ?? null,
            $success ? 1 : 0,
            $success ? null : ($details['error'] ?? 'Unknown error'),
            $_SESSION['username'] ?? 'System'
        ];

        executeSQLite($sql, $params);

    } catch (Exception $e) {
        error_log("Failed to log CSV generation: " . $e->getMessage());
    }
}
