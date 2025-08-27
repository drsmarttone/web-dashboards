<?php
// sqlite_utils.php - SQLite database utilities mirroring oracle_utils.php functionality

//composer require --dev php-stubs/oci8-stubs

/**
 * Connect to SQLite database
 */
function connectToSQLite($dbName = 'dashboard.db', $dbPath = null)
{

    // __DIR__ is the directory of sqlite_utils.php; adjust to point at ../sqlite
    $dbDir = realpath(__DIR__ . '/../sqlite');
    if ($dbDir === false) {
        throw new Exception("SQLite directory not found at " . __DIR__ . '/../sqlite');
    }
    $dbPath = $dbDir . '/' . $dbName;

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

function executeLocal(
    string $sql,
    array $params = [],
    ?string $db = null
) {
    try {
        $db = $db ?: 'dashboard.db';
        $pdo = connectToSQLite(dbName: $db);

        error_log("Executing local db SQL: " . $sql);
        if (!empty($params)) {
            error_log("Local db Parameters: " . print_r($params, true));
        }

        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute($params);

        error_log("Local db execution successful");
        return $result;

    } catch (PDOException $e) {
        error_log("Local db execution failed: " . $e->getMessage());
        error_log("SQL: " . $sql);
        return false;
    }
}


// =================================================================
// LU_CERNER_CODES SPECIALIZED FUNCTIONS
// =================================================================

/**
 * Get all parameters from lu_cerner_codes table
 * 
 * @return array Array of parameters with their codes
 */
function getLuCernerParametersSQLite()
{
    try {
        $sql = "SELECT * FROM lu_cerner_codes ORDER BY parameter ASC";
        return getMultipleRowsSQLite($sql, []);
    } catch (Exception $e) {
        error_log("getLuCernerParametersSQLite failed: " . $e->getMessage());
        return [];
    }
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
        $existingCodes = getFieldValueSQLite('lu_cerner_codes', 'codes', ['parameter' => $parameter]);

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
                'total_codes' => count($existingCodesArray),
                'parameter' => $parameter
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

        if ($insertId !== false && $insertId > 0) {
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
 * Initialize lu_cerner_codes table with proper structure
 * 
 * @return bool Success status
 */
function initializeLuCernerCodesTableSQLite()
{
    try {
        // Define table columns
        $columns = [
            'id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT',
            'parameter TEXT NOT NULL UNIQUE',
            'codes TEXT'
        ];

        // Define indexes for better performance
        $indexes = [
            'lu_cerner_codes_parameter_IDX' => 'parameter'
        ];

        // Create the table
        $success = createTableSQLite('lu_cerner_codes', $columns, $indexes);

        if ($success) {
            error_log("lu_cerner_codes table initialized successfully");

            // Check if table is empty and add sample data if needed
            $count = getScalarValueSQLite("SELECT COUNT(*) FROM lu_cerner_codes");
            if ($count == 0) {
                populateSampleLuCernerCodes();
            }
        } else {
            error_log("Failed to initialize lu_cerner_codes table");
        }

        return $success;

    } catch (Exception $e) {
        error_log("initializeLuCernerCodesTableSQLite failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Populate sample data for lu_cerner_codes table (optional)
 * 
 * @return bool Success status
 */
function populateSampleLuCernerCodes()
{
    try {
        $sampleData = [
            ['parameter' => 'SODIUM_CODES', 'codes' => '112233,445566,778899'],
            ['parameter' => 'POTASSIUM_CODES', 'codes' => '111222,333444,555666'],
            ['parameter' => 'PAIN_SCORES', 'codes' => '887766,998877,112244'],
            ['parameter' => 'VITAL_SIGNS', 'codes' => '556677,889900,223344'],
            ['parameter' => 'CREATININE_CODES', 'codes' => '123456,654321,987654'],
            ['parameter' => 'HEMOGLOBIN_CODES', 'codes' => '111111,222222,333333']
        ];

        $success = true;
        foreach ($sampleData as $data) {
            $insertId = insertRecordSQLite('lu_cerner_codes', $data);
            if ($insertId === false) {
                $success = false;
                error_log("Failed to insert sample data: " . $data['parameter']);
            }
        }

        if ($success) {
            error_log("Sample lu_cerner_codes data populated successfully");
        }

        return $success;

    } catch (Exception $e) {
        error_log("Failed to populate sample lu_cerner_codes data: " . $e->getMessage());
        return false;
    }
}

/**
 * Get codes for a specific parameter (helper function)
 * 
 * @param string $parameter The parameter name
 * @return string|null Comma-separated codes or null if not found
 */
function getLuCernerCodesSQLite($parameter)
{
    try {
        return getFieldValueSQLite('lu_cerner_codes', 'codes', ['parameter' => $parameter]);
    } catch (Exception $e) {
        error_log("getLuCernerCodesSQLite failed for parameter '$parameter': " . $e->getMessage());
        return null;
    }
}

/**
 * Delete a parameter and all its codes
 * 
 * @param string $parameter The parameter name to delete
 * @return array Result array with success status and details
 */
function deleteLuCernerParameterSQLite($parameter)
{
    try {
        // Check if parameter exists
        if (!recordExistsSQLite('lu_cerner_codes', ['parameter' => $parameter])) {
            return ['success' => false, 'message' => 'Parameter not found: ' . $parameter];
        }

        // Delete the parameter
        $success = deleteRecordsSQLite('lu_cerner_codes', ['parameter' => $parameter]);

        if ($success) {
            return [
                'success' => true,
                'message' => 'Parameter "' . $parameter . '" deleted successfully'
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to delete parameter'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error deleting parameter: ' . $e->getMessage()];
    }
}

// =================================================================
// LU_CERNER_CODES SPECIALIZED FUNCTIONS
// =================================================================

/**
 * Get all parameters from lu_cerner_codes table
 * 
 * @return array Array of parameters with their codes
 */


/**
 * Add codes to an existing parameter (avoiding duplicates)
 * 
 * @param string $parameter The parameter name
 * @param array $newCodes Array of new codes to add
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

        if ($insertId !== false && $insertId > 0) {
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
 * Initialize lu_cerner_codes table with proper structure
 * 
 * @return bool Success status
 */
function initializeLuCernerCodesTableSQLite()
{
    try {
        // Define table columns
        $columns = [
            'id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT',
            'parameter TEXT NOT NULL UNIQUE',
            'codes TEXT'
        ];

        // Define indexes for better performance
        $indexes = [
            'lu_cerner_codes_parameter_IDX' => 'parameter'
        ];

        // Create the table
        $success = createTableSQLite('lu_cerner_codes', $columns, $indexes);

        if ($success) {
            error_log("lu_cerner_codes table initialized successfully");

            // Check if table is empty and add sample data if needed
            $count = getScalarValueSQLite("SELECT COUNT(*) FROM lu_cerner_codes");
            if ($count == 0) {
                populateSampleLuCernerCodes();
            }
        } else {
            error_log("Failed to initialize lu_cerner_codes table");
        }

        return $success;

    } catch (Exception $e) {
        error_log("initializeLuCernerCodesTableSQLite failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Populate sample data for lu_cerner_codes table (optional)
 * 
 * @return bool Success status
 */
function populateSampleLuCernerCodes()
{
    try {
        $sampleData = [
            ['parameter' => 'SODIUM_CODES', 'codes' => '112233,445566,778899'],
            ['parameter' => 'POTASSIUM_CODES', 'codes' => '111222,333444,555666'],
            ['parameter' => 'PAIN_SCORES', 'codes' => '887766,998877,112244'],
            ['parameter' => 'VITAL_SIGNS', 'codes' => '556677,889900,223344'],
            ['parameter' => 'CREATININE_CODES', 'codes' => '123456,654321,987654'],
            ['parameter' => 'HEMOGLOBIN_CODES', 'codes' => '111111,222222,333333']
        ];

        $success = true;
        foreach ($sampleData as $data) {
            $insertId = insertRecordSQLite('lu_cerner_codes', $data);
            if ($insertId === false) {
                $success = false;
                error_log("Failed to insert sample data: " . $data['parameter']);
            }
        }

        if ($success) {
            error_log("Sample lu_cerner_codes data populated successfully");
        }

        return $success;

    } catch (Exception $e) {
        error_log("Failed to populate sample lu_cerner_codes data: " . $e->getMessage());
        return false;
    }
}

/**
 * Get codes for a specific parameter (helper function)
 * 
 * @param string $parameter The parameter name
 * @return string|null Comma-separated codes or null if not found
 */
function getLuCernerCodesSQLite($parameter)
{
    try {
        return getFieldValueSQLite('lu_cerner_codes', 'codes', ['parameter' => $parameter]);
    } catch (Exception $e) {
        error_log("getLuCernerCodesSQLite failed for parameter '$parameter': " . $e->getMessage());
        return null;
    }
}

/**
 * Delete a parameter and all its codes
 * 
 * @param string $parameter The parameter name to delete
 * @return array Result array with success status and details
 */
function deleteLuCernerParameterSQLite($parameter)
{
    try {
        // Check if parameter exists
        if (!recordExistsSQLite('lu_cerner_codes', ['parameter' => $parameter])) {
            return ['success' => false, 'message' => 'Parameter not found: ' . $parameter];
        }

        // Delete the parameter
        $success = deleteRecordsSQLite('lu_cerner_codes', ['parameter' => $parameter]);

        if ($success) {
            return [
                'success' => true,
                'message' => 'Parameter "' . $parameter . '" deleted successfully'
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to delete parameter'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error deleting parameter: ' . $e->getMessage()];
    }
}

/**
 * Update codes for an existing parameter (replaces all existing codes)
 * 
 * @param string $parameter The parameter name
 * @param array $codes Array of codes to replace existing codes
 * @return array Result array with success status and details
 */
function updateLuCernerParameterSQLite($parameter, $codes)
{
    try {
        // Check if parameter exists
        if (!recordExistsSQLite('lu_cerner_codes', ['parameter' => $parameter])) {
            return ['success' => false, 'message' => 'Parameter not found: ' . $parameter];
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

        // Update the parameter
        $success = updateRecordsSQLite(
            'lu_cerner_codes',
            ['codes' => $codesString],
            ['parameter' => $parameter]
        );

        if ($success) {
            return [
                'success' => true,
                'message' => 'Updated parameter "' . $parameter . '" with ' . count($cleanCodes) . ' codes',
                'parameter' => $parameter,
                'codes' => $cleanCodes,
                'total_codes' => count($cleanCodes)
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to update parameter'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error updating parameter: ' . $e->getMessage()];
    }
}

/**
 * Remove specific codes from an existing parameter
 * 
 * @param string $parameter The parameter name
 * @param array $codesToRemove Array of codes to remove
 * @return array Result array with success status and details
 */
function removeCodesToParameterSQLite($parameter, $codesToRemove)
{
    try {
        // Get existing codes
        $existingCodes = getFieldValueSQLite('lu_cerner_codes', 'codes', ['parameter' => $parameter]);

        if ($existingCodes === null) {
            return ['success' => false, 'message' => 'Parameter not found: ' . $parameter];
        }

        // Parse existing codes
        $existingCodesArray = [];
        if (!empty($existingCodes)) {
            $existingCodesArray = array_map('trim', explode(',', $existingCodes));
        }

        // Remove specified codes
        $removedCodes = [];
        foreach ($codesToRemove as $code) {
            $code = trim($code);
            $key = array_search($code, $existingCodesArray);
            if ($key !== false) {
                unset($existingCodesArray[$key]);
                $removedCodes[] = $code;
            }
        }

        if (empty($removedCodes)) {
            return ['success' => false, 'message' => 'None of the specified codes were found in parameter: ' . $parameter];
        }

        // Re-index and sort the remaining codes
        $existingCodesArray = array_values($existingCodesArray);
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
                'message' => 'Removed ' . count($removedCodes) . ' codes from parameter "' . $parameter . '"',
                'removed_codes' => $removedCodes,
                'remaining_codes' => count($existingCodesArray),
                'parameter' => $parameter
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to update parameter'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error removing codes: ' . $e->getMessage()];
    }
}

/**
 * Update codes for an existing parameter (replaces all existing codes)
 * 
 * @param string $parameter The parameter name
 * @param array $codes Array of codes to replace existing codes
 * @return array Result array with success status and details
 */
function updateLuCernerParameterSQLite($parameter, $codes)
{
    try {
        // Check if parameter exists
        if (!recordExistsSQLite('lu_cerner_codes', ['parameter' => $parameter])) {
            return ['success' => false, 'message' => 'Parameter not found: ' . $parameter];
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

        // Update the parameter
        $success = updateRecordsSQLite(
            'lu_cerner_codes',
            ['codes' => $codesString],
            ['parameter' => $parameter]
        );

        if ($success) {
            return [
                'success' => true,
                'message' => 'Updated parameter "' . $parameter . '" with ' . count($cleanCodes) . ' codes',
                'parameter' => $parameter,
                'codes' => $cleanCodes,
                'total_codes' => count($cleanCodes)
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to update parameter'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error updating parameter: ' . $e->getMessage()];
    }
}

/**
 * Remove specific codes from an existing parameter
 * 
 * @param string $parameter The parameter name
 * @param array $codesToRemove Array of codes to remove
 * @return array Result array with success status and details
 */
function removeCodesToParameterSQLite($parameter, $codesToRemove)
{
    try {
        // Get existing codes
        $existingCodes = getFieldValueSQLite('lu_cerner_codes', 'codes', ['parameter' => $parameter]);

        if ($existingCodes === null) {
            return ['success' => false, 'message' => 'Parameter not found: ' . $parameter];
        }

        // Parse existing codes
        $existingCodesArray = [];
        if (!empty($existingCodes)) {
            $existingCodesArray = array_map('trim', explode(',', $existingCodes));
        }

        // Remove specified codes
        $removedCodes = [];
        foreach ($codesToRemove as $code) {
            $code = trim($code);
            $key = array_search($code, $existingCodesArray);
            if ($key !== false) {
                unset($existingCodesArray[$key]);
                $removedCodes[] = $code;
            }
        }

        if (empty($removedCodes)) {
            return ['success' => false, 'message' => 'None of the specified codes were found in parameter: ' . $parameter];
        }

        // Re-index and sort the remaining codes
        $existingCodesArray = array_values($existingCodesArray);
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
                'message' => 'Removed ' . count($removedCodes) . ' codes from parameter "' . $parameter . '"',
                'removed_codes' => $removedCodes,
                'remaining_codes' => count($existingCodesArray),
                'parameter' => $parameter
            ];
        } else {
            return ['success' => false, 'message' => 'Failed to update parameter'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error removing codes: ' . $e->getMessage()];
    }
}

?>

function getLocalRows(
string $sql,
array $params = [],
?string $db = null
) {
try {
$db = $db ?: 'dashboard.db';
$pdo = connectToSQLite(dbName: $db);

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


// pluck a single value from first row, previously 'getScalarValue'

function getLocalValue(string $sql, array $params = []): ?string {
$rows = getLocalRows($sql, $params);
return isset($rows[0]) ? reset($rows[0]) : null;
}


// Don't use this unless you specifically need it (i.e. you are Jamie)
function getLocalRowsWithErrors(
string $sql,
array $params = [],
string $log_label = 'sqlite_query',
?int $timeout_ms = null
): array {
$result = [
'rows' => [],
'error' => null,
'details'=> null,
'meta' => [
'sql' => $sql,
'params' => $params,
'duration_ms' => 0,
'row_count' => 0,
'timeout_ms' => $timeout_ms ?? 0,
],
];

if (empty(trim($sql))) {
$result['error'] = 'Empty SQL query';
$result['details'] = ['message' => 'No SQL provided'];
error_log("[$log_label] Empty SQL passed");
return $result;
}

try {
$start = microtime(true);
$rows = getLocalRows($sql, $params, $timeout_ms);
$duration = (microtime(true) - $start) * 1000;
$result['meta']['duration_ms'] = $duration;

if (!is_array($rows)) {
$result['error'] = 'Non-array result returned';
$result['details'] = [
'message' => 'getLocalRows returned a non-array result',
'sql' => $sql,
'params' => $params
];
error_log("[$log_label] Unexpected result format from getLocalRows");
return $result;
}

$result['rows'] = $rows;
$result['meta']['row_count'] = count($rows);

if (empty($rows)) {
error_log("[$log_label] Query returned zero rows.");
}

} catch (Throwable $e) {
$result['error'] = $e->getMessage();
$result['details'] = [
'sqlstate' => $e->getCode(),
'driver_message' => $e->getMessage(),
'sql' => $sql,
'params' => $params
];
error_log("[$log_label] SQLite exception: " . $e->getMessage());
}

return $result;
}


// Shim functions
// executeSQLite -> executeLocal
// getScalarValueSQLite -> getLocalValue
// getMultipleRowsSQLite -> getLocalRows

function executeSQLite($sql, $params = []){
return executeLocal($sql, $params);
}

function getScalarValueSQLite(string $sql, array $params = []): ?string {
return getLocalValue($sql,$params);
}

function getMultipleRowsSQLite($sql, $params = []) {
return getLocalRows($sql, $params);
}