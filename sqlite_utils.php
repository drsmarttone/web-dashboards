<?php
// sqlite_utils.php - Enhanced SQLite database utilities with generic CRUD operations

/**
 * Connect to SQLite database
 */
function connectToSQLite($dbPath = null)
{

    // __DIR__ is the directory of sqlite_utils.php; adjust to point at ../sqlite
    $dbDir = realpath(__DIR__ . '/../sqlite');
    if ($dbDir === false) {
        throw new Exception("SQLite directory not found at " . __DIR__ . '/../sqlite');
    }
    $dbPath = $dbDir . '/dashboard.db';

    try {
        // Create database file if it doesn't exist
        if (!file_exists($dbPath)) {
            error_log("Creating new SQLite database: $dbPath");
            touch($dbPath);
        }

        $pdo = new PDO("sqlite:$dbPath", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]);

        // Enable foreign keys
        $pdo->exec("PRAGMA foreign_keys = ON");

        error_log("Connected to SQLite database successfully: $dbPath");
        return $pdo;

    } catch (PDOException $e) {
        error_log("SQLite connection failed: " . $e->getMessage());
        throw new Exception("Database connection failed: " . $e->getMessage());
    }
}

/**
 * Execute SQL statement (INSERT, UPDATE, DELETE)
 */
function executeSQLite($sql, $params = [])
{
    try {
        $pdo = connectToSQLite();

        error_log("Executing SQLite SQL: " . $sql);
        if (!empty($params)) {
            error_log("SQLite Parameters: " . print_r($params, true));
        }

        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute($params);

        error_log("SQLite execution successful");
        return $result;

    } catch (PDOException $e) {
        error_log("SQLite execution failed: " . $e->getMessage());
        error_log("SQL: " . $sql);
        return false;
    }
}

/**
 * Get single scalar value (equivalent to getScalarValue)
 */
function getScalarValueSQLite(string $sql, array $params = []): ?string
{
    try {
        $pdo = connectToSQLite();

        error_log("SQLite scalar query: $sql");
        foreach ($params as $key => $value) {
            error_log("param $key = $value");
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $row = $stmt->fetch(PDO::FETCH_NUM);

        if ($row === false || !isset($row[0])) {
            error_log("SQLite scalar result: No rows found");
            return null;
        }

        $result = $row[0];
        error_log("SQLite scalar result: " . var_export($result, true));
        return $result;

    } catch (PDOException $e) {
        error_log("SQLite scalar query failed: " . $e->getMessage());
        return null;
    }
}

/**
 * Get multiple rows (equivalent to getMultipleRows)
 */
function getMultipleRowsSQLite($sql, $params = [])
{
    try {
        $pdo = connectToSQLite();

        error_log("SQLite multiple rows query: " . $sql);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $rows = $stmt->fetchAll();

        error_log("SQLite returned " . count($rows) . " rows");
        return $rows;

    } catch (PDOException $e) {
        error_log("SQLite multiple rows query failed: " . $e->getMessage());
        return [];
    }
}

/**
 * Get JSON from SQL (equivalent to getJSONfromSQL)
 */
function getJSONfromSQLite($sql, $params = [])
{
    $rows = getMultipleRowsSQLite($sql, $params);

    if ($rows === false) {
        error_log('Error: SQLite query failed for SQL: ' . $sql);
        return json_encode(['error' => 'Query execution failed']);
    }

    if (empty($rows)) {
        error_log('Warning: No rows returned for SQLite SQL: ' . $sql);
        return json_encode([]);
    }

    return json_encode($rows, JSON_PRETTY_PRINT);
}

/**
 * Get last inserted ID
 */
function getLastInsertIdSQLite()
{
    try {
        $pdo = connectToSQLite();
        return $pdo->lastInsertId();
    } catch (PDOException $e) {
        error_log("Failed to get last insert ID: " . $e->getMessage());
        return null;
    }
}

// =================================================================
// GENERIC CRUD OPERATIONS
// =================================================================

/**
 * Generic function to get all records from a table with optional conditions
 * 
 * @param string $tableName The table name
 * @param array $conditions Associative array of WHERE conditions
 * @param string $orderBy Optional ORDER BY clause
 * @param int $limit Optional LIMIT
 * @return array Array of records
 */
function getRecordsSQLite($tableName, $conditions = [], $orderBy = '', $limit = 0)
{
    try {
        $sql = "SELECT * FROM " . $tableName;
        $params = [];

        if (!empty($conditions)) {
            $whereClause = [];
            foreach ($conditions as $column => $value) {
                $whereClause[] = $column . " = ?";
                $params[] = $value;
            }
            $sql .= " WHERE " . implode(" AND ", $whereClause);
        }

        if (!empty($orderBy)) {
            $sql .= " ORDER BY " . $orderBy;
        }

        if ($limit > 0) {
            $sql .= " LIMIT " . $limit;
        }

        return getMultipleRowsSQLite($sql, $params);

    } catch (Exception $e) {
        error_log("getRecordsSQLite failed: " . $e->getMessage());
        return [];
    }
}

/**
 * Generic function to get a single record from a table
 * 
 * @param string $tableName The table name
 * @param array $conditions Associative array of WHERE conditions
 * @return array|null Single record or null if not found
 */
function getRecordSQLite($tableName, $conditions = [])
{
    $records = getRecordsSQLite($tableName, $conditions, '', 1);
    return !empty($records) ? $records[0] : null;
}

/**
 * Generic function to get a single field value from a table
 * 
 * @param string $tableName The table name
 * @param string $fieldName The field to retrieve
 * @param array $conditions Associative array of WHERE conditions
 * @return string|null Field value or null if not found
 */
function getFieldValueSQLite($tableName, $fieldName, $conditions = [])
{
    try {
        $sql = "SELECT " . $fieldName . " FROM " . $tableName;
        $params = [];

        if (!empty($conditions)) {
            $whereClause = [];
            foreach ($conditions as $column => $value) {
                $whereClause[] = $column . " = ?";
                $params[] = $value;
            }
            $sql .= " WHERE " . implode(" AND ", $whereClause);
        }

        $sql .= " LIMIT 1";

        return getScalarValueSQLite($sql, $params);

    } catch (Exception $e) {
        error_log("getFieldValueSQLite failed: " . $e->getMessage());
        return null;
    }
}

/**
 * Generic function to insert a record into a table
 * 
 * @param string $tableName The table name
 * @param array $data Associative array of column => value pairs
 * @return bool|int Returns last insert ID on success, false on failure
 */
function insertRecordSQLite($tableName, $data)
{
    try {
        if (empty($data)) {
            throw new Exception("No data provided for insert");
        }

        $columns = array_keys($data);
        $placeholders = array_fill(0, count($columns), '?');

        $sql = "INSERT INTO " . $tableName . " (" . implode(", ", $columns) . ") VALUES (" . implode(", ", $placeholders) . ")";
        $params = array_values($data);

        $success = executeSQLite($sql, $params);

        if ($success) {
            return getLastInsertIdSQLite();
        }

        return false;

    } catch (Exception $e) {
        error_log("insertRecordSQLite failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Generic function to update records in a table
 * 
 * @param string $tableName The table name
 * @param array $data Associative array of column => value pairs to update
 * @param array $conditions Associative array of WHERE conditions
 * @return bool Success status
 */
function updateRecordsSQLite($tableName, $data, $conditions = [])
{
    try {
        if (empty($data)) {
            throw new Exception("No data provided for update");
        }

        $setClause = [];
        $params = [];

        foreach ($data as $column => $value) {
            $setClause[] = $column . " = ?";
            $params[] = $value;
        }

        $sql = "UPDATE " . $tableName . " SET " . implode(", ", $setClause);

        if (!empty($conditions)) {
            $whereClause = [];
            foreach ($conditions as $column => $value) {
                $whereClause[] = $column . " = ?";
                $params[] = $value;
            }
            $sql .= " WHERE " . implode(" AND ", $whereClause);
        }

        return executeSQLite($sql, $params);

    } catch (Exception $e) {
        error_log("updateRecordsSQLite failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Generic function to delete records from a table
 * 
 * @param string $tableName The table name
 * @param array $conditions Associative array of WHERE conditions
 * @return bool Success status
 */
function deleteRecordsSQLite($tableName, $conditions = [])
{
    try {
        $sql = "DELETE FROM " . $tableName;
        $params = [];

        if (!empty($conditions)) {
            $whereClause = [];
            foreach ($conditions as $column => $value) {
                $whereClause[] = $column . " = ?";
                $params[] = $value;
            }
            $sql .= " WHERE " . implode(" AND ", $whereClause);
        } else {
            throw new Exception("DELETE without WHERE clause not allowed for safety");
        }

        return executeSQLite($sql, $params);

    } catch (Exception $e) {
        error_log("deleteRecordsSQLite failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Generic function to check if a record exists
 * 
 * @param string $tableName The table name
 * @param array $conditions Associative array of WHERE conditions
 * @return bool True if record exists, false otherwise
 */
function recordExistsSQLite($tableName, $conditions = [])
{
    try {
        $sql = "SELECT COUNT(*) FROM " . $tableName;
        $params = [];

        if (!empty($conditions)) {
            $whereClause = [];
            foreach ($conditions as $column => $value) {
                $whereClause[] = $column . " = ?";
                $params[] = $value;
            }
            $sql .= " WHERE " . implode(" AND ", $whereClause);
        }

        $count = getScalarValueSQLite($sql, $params);
        return intval($count) > 0;

    } catch (Exception $e) {
        error_log("recordExistsSQLite failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Generic function to get record count
 * 
 * @param string $tableName The table name
 * @param array $conditions Associative array of WHERE conditions
 * @return int Record count
 */
function getRecordCountSQLite($tableName, $conditions = [])
{
    try {
        $sql = "SELECT COUNT(*) FROM " . $tableName;
        $params = [];

        if (!empty($conditions)) {
            $whereClause = [];
            foreach ($conditions as $column => $value) {
                $whereClause[] = $column . " = ?";
                $params[] = $value;
            }
            $sql .= " WHERE " . implode(" AND ", $whereClause);
        }

        $count = getScalarValueSQLite($sql, $params);
        return intval($count);

    } catch (Exception $e) {
        error_log("getRecordCountSQLite failed: " . $e->getMessage());
        return 0;
    }
}

/**
 * Generic function to create a table
 * 
 * @param string $tableName The table name
 * @param array $columns Array of column definitions
 * @param array $indexes Optional array of index definitions
 * @return bool Success status
 */
function createTableSQLite($tableName, $columns, $indexes = [])
{
    try {
        $sql = "CREATE TABLE IF NOT EXISTS " . $tableName . " (" . implode(", ", $columns) . ")";
        $success = executeSQLite($sql, []);

        if ($success && !empty($indexes)) {
            foreach ($indexes as $indexName => $indexDef) {
                $indexSql = "CREATE INDEX IF NOT EXISTS " . $indexName . " ON " . $tableName . " (" . $indexDef . ")";
                executeSQLite($indexSql, []);
            }
        }

        return $success;

    } catch (Exception $e) {
        error_log("createTableSQLite failed: " . $e->getMessage());
        return false;
    }
}

// =================================================================
// SPECIALIZED FUNCTIONS FOR CODE MANAGEMENT
// =================================================================

/**
 * Get all parameters from lu_cerner_codes table
 * 
 * @return array Array of parameters with their codes
 */
function getLuCernerParametersSQLite()
{
    return getRecordsSQLite('lu_cerner_codes', [], 'parameter ASC');
}

/**
 * Get codes for a specific parameter
 * 
 * @param string $parameter The parameter name
 * @return string|null Comma-separated codes or null if not found
 */
function getLuCernerCodesSQLite($parameter)
{
    return getFieldValueSQLite('lu_cerner_codes', 'codes', ['parameter' => $parameter]);
}

/**
 * Add codes to an existing parameter (avoiding duplicates)
 * 
 * @param string $parameter The parameter name
 * @param array $newCodes Array of new codes to add
 * @return array Result array with success status and details
 */
function addCodesToParameterSQLite($parameter, $newCodes)
{
    try {
        // Get existing codes
        $existingCodes = getLuCernerCodesSQLite($parameter);

        if ($existingCodes === null) {
            return ['success' => false, 'message' => 'Parameter not found: ' . $parameter];
        }

        // Parse existing codes
        $existingCodesArray = [];
        if (!empty($existingCodes)) {
            $existingCodesArray = array_map('trim', explode(',', $existingCodes));
        }

        // Add new codes (avoiding duplicates)
        $addedCodes = [];
        foreach ($newCodes as $code) {
            $code = trim($code);
            if (!empty($code) && !in_array($code, $existingCodesArray)) {
                $existingCodesArray[] = $code;
                $addedCodes[] = $code;
            }
        }

        if (empty($addedCodes)) {
            return ['success' => false, 'message' => 'All codes already exist in parameter: ' . $parameter];
        }

        // Sort codes for consistency
        sort($existingCodesArray);
        $updatedCodes = implode(',', $existingCodesArray);

        // Update the parameter
        $success = updateRecordsSQLite(
            'lu_cerner_codes',
            ['codes' => $updatedCodes],
            ['parameter' => $parameter]
        );

        if ($success) {
            return [
                'success' => true,
                'message' => 'Added ' . count($addedCodes) . ' new codes to parameter "' . $parameter . '"',
                'added_codes' => $addedCodes,
                'total_codes' => count($existingCodesArray)
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to update parameter'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error adding codes: ' . $e->getMessage()];
    }
}

/**
 * Create a new parameter with codes
 * 
 * @param string $parameter The parameter name
 * @param array $codes Array of codes
 * @return array Result array with success status and details
 */
function createLuCernerParameterSQLite($parameter, $codes)
{
    try {
        // Check if parameter already exists
        if (recordExistsSQLite('lu_cerner_codes', ['parameter' => $parameter])) {
            return ['success' => false, 'message' => 'Parameter already exists: ' . $parameter];
        }

        // Clean and sort codes
        $cleanCodes = [];
        foreach ($codes as $code) {
            $code = trim($code);
            if (!empty($code) && !in_array($code, $cleanCodes)) {
                $cleanCodes[] = $code;
            }
        }

        if (empty($cleanCodes)) {
            return ['success' => false, 'message' => 'No valid codes provided'];
        }

        sort($cleanCodes);
        $codesString = implode(',', $cleanCodes);

        // Insert new parameter
        $insertId = insertRecordSQLite('lu_cerner_codes', [
            'parameter' => $parameter,
            'codes' => $codesString
        ]);

        if ($insertId !== false) {
            return [
                'success' => true,
                'message' => 'Created new parameter "' . $parameter . '" with ' . count($cleanCodes) . ' codes',
                'parameter' => $parameter,
                'codes' => $cleanCodes,
                'total_codes' => count($cleanCodes),
                'id' => $insertId
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to create new parameter'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error creating parameter: ' . $e->getMessage()];
    }
}

/**
 * Initialize lu_cerner_codes table
 */
function initializeLuCernerCodesTableSQLite()
{
    $columns = [
        'id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT',
        'parameter TEXT NOT NULL UNIQUE',
        'codes TEXT'
    ];

    $indexes = [
        'lu_cerner_codes_parameter_IDX' => 'parameter'
    ];

    return createTableSQLite('lu_cerner_codes', $columns, $indexes);
}

// =================================================================
// LEGACY COMPATIBILITY FUNCTIONS
// =================================================================

/**
 * SQLite equivalent of getClientDashboardType
 */
function getClientDashboardTypeSQLite($clientName)
{
    $sql = "SELECT dashboard_id FROM pc_functions WHERE pc_name = ? LIMIT 1";
    $params = [$clientName];
    return getScalarValueSQLite($sql, $params);
}

/**
 * SQLite equivalent of getClientLocation
 */
function getClientLocationSQLite($clientName)
{
    $sql = "SELECT location FROM pc_functions WHERE pc_name = ? LIMIT 1";
    $params = [$clientName];
    return getScalarValueSQLite($sql, $params);
}

/**
 * SQLite equivalent of getClientLocationCode
 */
function getClientLocationCodeSQLite($clientName)
{
    $sql = "SELECT location_cd FROM pc_functions WHERE pc_name = ? LIMIT 1";
    $params = [$clientName];
    return getScalarValueSQLite($sql, $params);
}

/**
 * SQLite equivalent of getDashboardSQL
 */
function getDashboardSQLSQLite($dashboardType)
{
    $sql = "SELECT sql FROM dashboards WHERE dashboard = ? AND active = 1 LIMIT 1";
    $params = [$dashboardType];
    return getScalarValueSQLite($sql, $params);
}

/**
 * Get available dashboards
 */
function getAvailableDashboardsSQLite()
{
    $sql = "SELECT title FROM dashboards WHERE active = 1 ORDER BY title";
    return getMultipleRowsSQLite($sql, []);
}

/**
 * Get ward list
 */
function getWardListSQLite(): array
{
    return [
        ['location_cd' => 20417393, 'location' => 'BA-Beech'],
        ['location_cd' => 20417637, 'location' => 'BA-Cedar'],
        ['location_cd' => 20418325, 'location' => 'BA-Damson Ward'],
        ['location_cd' => 20419145, 'location' => 'BA-Larch'],
        ['location_cd' => 20421737, 'location' => 'BA-ED'],
        ['location_cd' => 121625495, 'location' => 'BA-Rainbow Ward'],
    ];
}

/**
 * Get ward code by name
 */
function getWardCodeSQLite($wardName)
{
    $sql = "SELECT location_cd FROM pc_functions WHERE location = ? LIMIT 1";
    $params = [$wardName];
    return getScalarValueSQLite($sql, $params);
}

/**
 * Validate ward exists
 */
function validateWardExistsSQLite($wardName)
{
    $sql = "SELECT COUNT(*) FROM pc_functions WHERE location = ?";
    $params = [$wardName];
    $count = getScalarValueSQLite($sql, $params);
    return ($count > 0);
}

/**
 * Insert or update client function
 */
function insertClientFunctionSQLite($client, $dashboardType, $wardCode = null, $wardName = null)
{
    try {
        $pdo = connectToSQLite();

        // Use REPLACE for SQLite upsert functionality
        if ($wardCode && $wardName) {
            $sql = "REPLACE INTO pc_functions (pc_name, dashboard_type, location_cd, location, location_type, addtime, usage) 
                    VALUES (?, ?, ?, ?, 'WARD', datetime('now'), 'SIMPLE')";
            $params = [$client, $dashboardType, $wardCode, $wardName];
        } else {
            $sql = "REPLACE INTO pc_functions (pc_name, dashboard_type, addtime, usage) 
                    VALUES (?, ?, datetime('now'), 'SIMPLE')";
            $params = [$client, $dashboardType];
        }

        return executeSQLite($sql, $params);

    } catch (Exception $e) {
        error_log("Error inserting client function: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if dashboard requires ward
 */
function checkWardRequirementSQLite($dashboardId)
{
    $sql = "SELECT COUNT(*) FROM DASHBOARDS
        WHERE id = ?
        AND (group_sql LIKE '%[ward_cd]%'
        OR group_sql LIKE '%{{ward_cd}}%'
        )";
    $params = [$dashboardId];
    $count = getScalarValueSQLite($sql, $params);
    return ($count > 0);
}

/**
 * Get predefined styles
 */
function getPredefinedStylesSQLite()
{
    $sql = "SELECT style_name, background_color, color, highlight_color, css_class, priority
            FROM dashboard_predefined_styles 
            WHERE is_active = 1
            ORDER BY priority DESC";
    return getMultipleRowsSQLite($sql, []);
}

/**
 * Get SQL segment by parameter ID
 */
function getSQLSegmentSQLite($parameterId)
{
    $sql = "SELECT id, title, sql_template FROM sql_segments WHERE id = ? LIMIT 1";
    $params = [$parameterId];
    return getMultipleRowsSQLite($sql, $params);
}

/**
 * Initialize SQLite database with required tables
 */
function initializeSQLiteDatabase()
{
    try {
        $pdo = connectToSQLite();

        // Create pc_function table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS pc_function (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                pc_name TEXT NOT NULL UNIQUE,
                dashboard_type TEXT,
                location_cd TEXT,
                location TEXT,
                location_type TEXT,
                addtime TEXT DEFAULT (datetime('now')),
                usage TEXT DEFAULT 'SIMPLE'
            )
        ");

        // Create dashboard_defs table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS dashboard_defs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                dashboard TEXT NOT NULL,
                sql TEXT,
                active INTEGER DEFAULT 1,
                description TEXT,
                created_date TEXT DEFAULT (datetime('now'))
            )
        ");

        // Create dashboard_columns table (for new system)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS dashboard_columns (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                dashboard_id INTEGER NOT NULL,
                column_position INTEGER NOT NULL,
                parameter_id INTEGER,
                styling_id INTEGER,
                column_title TEXT,
                style_definition TEXT,
                refresh_rate INTEGER DEFAULT 300,
                when_added TEXT DEFAULT (datetime('now'))
            )
        ");

        // Create sql_segments table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sql_segments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL,
                sql_template TEXT,
                description TEXT,
                created_date TEXT DEFAULT (datetime('now'))
            )
        ");

        // Create dashboard_predefined_styles table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS dashboard_predefined_styles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                style_name TEXT NOT NULL UNIQUE,
                background_color TEXT,
                color TEXT,
                highlight_color TEXT,
                css_class TEXT,
                priority INTEGER DEFAULT 1,
                is_active INTEGER DEFAULT 1,
                description TEXT,
                created_date TEXT DEFAULT (datetime('now'))
            )
        ");

        // Initialize lu_cerner_codes table
        initializeLuCernerCodesTableSQLite();

        error_log("SQLite database tables initialized successfully");
        return true;

    } catch (PDOException $e) {
        error_log("Failed to initialize SQLite database: " . $e->getMessage());
        return false;
    }
}

/**
 * Populate SQLite database with sample data
 */
function populateSampleDataSQLite()
{
    try {
        // Initialize tables first
        if (!initializeSQLiteDatabase()) {
            throw new Exception("Failed to initialize database");
        }

        $pdo = connectToSQLite();

        // Sample PC Function data
        $pdo->exec("
            INSERT OR REPLACE INTO pc_function (pc_name, dashboard_type, location_cd, location) VALUES
            ('BA6_PC_001', 'Patient Safety Dashboard', 'BA6', 'Bay 6 Medical Ward'),
            ('BA7_PC_002', 'Patient Safety Dashboard', 'BA7', 'Bay 7 Surgical Ward'),
            ('ICU_PC_001', 'ICU Dashboard', 'ICU', 'Intensive Care Unit'),
            ('TEST_PC', 'Patient Safety Dashboard', 'BA6', 'Bay 6 Medical Ward')
        ");

        // Sample Dashboard Definitions
        $pdo->exec("
            INSERT OR REPLACE INTO dashboard_defs (dashboard, sql, active) VALUES
            ('Patient Safety Dashboard', 'SELECT patient_name, age, bed_label, cfs_score, weight FROM patient_view WHERE ward_cd = [ward_cd]', 1),
            ('ICU Dashboard', 'SELECT patient_name, age, bed_label, ventilator_status, sedation_score FROM icu_view WHERE ward_cd = [ward_cd]', 1)
        ");

        // Sample Predefined Styles
        $pdo->exec("
            INSERT OR REPLACE INTO dashboard_predefined_styles (style_name, background_color, color, css_class, priority) VALUES
            ('normal', '#d4edda', '#155724', 'status-normal', 1),
            ('medium_risk', '#ffc107', '#856404', 'status-medium-risk', 2),
            ('high_risk', '#dc3545', '#ffffff', 'status-high-risk', 3),
            ('overdue', NULL, NULL, 'status-overdue', 10)
        ");

        // Sample Dashboard Columns (for new system)
        $pdo->exec("
            INSERT OR REPLACE INTO dashboard_columns (id, dashboard_id, column_position, parameter_id, column_title, style_definition, refresh_rate) VALUES
            (1, 1, 1, 1, 'Patient', NULL, 600),
            (2, 1, 2, 2, 'Age', NULL, 3600),
            (3, 1, 3, 3, 'Bed', NULL, 3600),
            (4, 1, 4, 4, 'CFS', 'base: if value = 4 then ''medium_risk'' else if value > 6 then ''high_risk'' else ''normal''; overlay: if dt < sysdate-7 then ''overdue'';', 600),
            (5, 1, 5, 5, 'Weight', 'base: ''normal''; overlay: if dt < sysdate-7 then ''overdue''; text: if dt < sysdate-7 then {text: value||'' kg (''||trunc(sysdate-dt)||'' days)''} else {text: value||'' kg''};', 300)
        ");

        // Sample SQL Segments
        $pdo->exec("
            INSERT OR REPLACE INTO sql_segments (id, title, sql_template) VALUES
            (1, 'Patient Name', 'SELECT patient_name as value, NULL as dt FROM patients WHERE encntr_id = {encntr_id}'),
            (2, 'Age', 'SELECT age as value, NULL as dt FROM patients WHERE encntr_id = {encntr_id}'),
            (3, 'Bed', 'SELECT bed_label as value, NULL as dt FROM patients WHERE encntr_id = {encntr_id}'),
            (4, 'CFS Score', 'SELECT cfs_score as value, cfs_date as dt FROM clinical_scores WHERE encntr_id = {encntr_id} AND score_type = ''CFS'' ORDER BY cfs_date DESC LIMIT 1'),
            (5, 'Weight', 'SELECT weight_kg as value, weight_date as dt FROM vital_signs WHERE encntr_id = {encntr_id} AND weight_kg IS NOT NULL ORDER BY weight_date DESC LIMIT 1')
        ");

        // Sample lu_cerner_codes data
        $pdo->exec("
            INSERT OR REPLACE INTO lu_cerner_codes (parameter, codes) VALUES
            ('SODIUM_CODES', '112233,445566,778899'),
            ('POTASSIUM_CODES', '111222,333444,555666'),
            ('PAIN_SCORES', '887766,998877,112244'),
            ('VITAL_SIGNS', '556677,889900,223344')
        ");

        error_log("SQLite sample data populated successfully");
        return true;

    } catch (Exception $e) {
        error_log("Failed to populate SQLite sample data: " . $e->getMessage());
        return false;
    }
}

/**
 * Test SQLite connection and functionality
 */
function testSQLiteConnection()
{
    try {
        error_log("Testing SQLite connection...");

        // Test connection
        $pdo = connectToSQLite();

        // Test query
        $result = getScalarValueSQLite("SELECT COUNT(*) FROM sqlite_master WHERE type='table'");
        error_log("SQLite test: Found $result tables");

        // Test client lookup
        $client = 'TEST_PC';
        $dashboardType = getClientDashboardTypeSQLite($client);
        error_log("SQLite test: Client $client has dashboard type: " . ($dashboardType ?: 'NULL'));

        // Test lu_cerner_codes functions
        $parameters = getLuCernerParametersSQLite();
        error_log("SQLite test: Found " . count($parameters) . " lu_cerner_codes parameters");

        return true;

    } catch (Exception $e) {
        error_log("SQLite test failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Switch between Oracle and SQLite (for testing)
 */
function useSQLiteForTesting()
{
    // Initialize and populate test database
    if (!file_exists('dashboard.db')) {
        error_log("Creating test SQLite database...");
        populateSampleDataSQLite();
    }

    // Test the connection
    return testSQLiteConnection();
}

// Auto-initialize if database doesn't exist
if (!file_exists('dashboard.db')) {
    error_log("SQLite database not found, initializing...");
    initializeSQLiteDatabase();
}

?>