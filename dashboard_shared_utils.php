<?php
// dashboard_shared_utils.php

function getClientName()
{
    $client_ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $host = gethostbyaddr($client_ip);
    $clientName = ($host !== $client_ip) ? explode('.', $host)[0] : $client_ip;

    return str_replace('-', '_', $clientName);
}

function normalize($value)
{
    return is_string($value)
        ? strtolower(trim(preg_replace('/\s+/', ' ', $value)))
        : $value;
}


function ensureWrappedExpression(string $sql): string
{
    // Step 1: Trim leading/trailing whitespace and semicolons
    $sql = trim($sql, " \n\r\t;");

    // Step 2: Fail early if empty after trimming
    if ($sql === '') {
        throw new InvalidArgumentException("SQL expression cannot be empty.");
    }

    // Step 3: Remove redundant outer parentheses
    while (
        str_starts_with($sql, '(') &&
        str_ends_with($sql, ')') &&
        substr_count($sql, '(') === substr_count($sql, ')') &&
        ($inner = trim(substr($sql, 1, -1))) !== ''
    ) {
        $sql = $inner;
    }

    // Step 4: Wrap in exactly one matching set of parentheses
    return '(' . $sql . ')';
}



function populate_placeholder(
    $original_text,
    $lookup_table,
    $source_field,
    $replacement_field,
    $start_delim = '{',
    $end_delim = '}'
) {
    $original_text = (string) $original_text; // ✅ ensures it's always a string
    error_log("Populating placeholders in: $original_text");
    static $cache = [];
    $cache_key = "$lookup_table|$source_field|$replacement_field";

    // Build cache once
    if (!isset($cache[$cache_key])) {
        $cache[$cache_key] = [];
        $rows = getLocalRows("SELECT $source_field, $replacement_field FROM $lookup_table");
        foreach ($rows as $row) {
            $cache[$cache_key][$row[$source_field]] = trim($row[$replacement_field]);
        }
    }

    // Match: optional '(' before, [placeholder], optional ')' after
    $pattern = '/\(?'
        . preg_quote($start_delim, '/')
        . '(.+?)'
        . preg_quote($end_delim, '/')
        . '\)?/';


    return preg_replace_callback(
        $pattern,
        function ($matches) use ($cache, $cache_key) {
            $placeholder = trim($matches[1]);
            if (isset($cache[$cache_key][$placeholder])) {
                error_log("Mapping placeholder '$placeholder' to value '" . $cache[$cache_key][$placeholder] . "'");
                error_log("Returning mapped value with parentheses: (" . $cache[$cache_key][$placeholder] . ")");
                return '(' . $cache[$cache_key][$placeholder] . ')';
            }
            return $placeholder; // unmapped — return without delimiters
        },
        $original_text
    );
}






/**
 * Dumping ground for orphaned functions that might be in use somewhere and we need to tidy them up
 */




// function getJSONfromSQLite($sql, $params = []) {
//     $rows = getMultipleRowsSQLite($sql, $params);

//     if ($rows === false) {
//         error_log('Error: SQLite query failed for SQL: ' . $sql);
//         return json_encode(['error' => 'Query execution failed']);
//     }

//     if (empty($rows)) {
//         error_log('Warning: No rows returned for SQLite SQL: ' . $sql);
//         return json_encode([]);
//     }

//     return json_encode($rows, JSON_PRETTY_PRINT);
// }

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
// function getWardListSQLite() {
//     $sql = "SELECT DISTINCT location_cd, location FROM pc_functions WHERE location_cd IS NOT NULL ORDER BY location";
//     return getMultipleRowsSQLite($sql, []);
// }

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


// Oracle wrapper functions for common queries 
function getClientDashboardType($clientName)
{
    $sql = "SELECT DASHBOARD_TYPE FROM PC_FUNCTION WHERE PC_NAME = :client";
    $params = [':client' => $clientName];
    return getScalarValue($sql, $params);
}

function getClientLocation($clientName)
{
    $sql = "SELECT LOCATION FROM PC_FUNCTION WHERE PC_NAME = :client";
    $params = [':client' => $clientName];
    return getScalarValue($sql, $params);
}

function getClientLocationCode($clientName)
{
    $sql = "SELECT LOCATION_CD FROM PC_FUNCTION WHERE PC_NAME = :client";
    $params = [':client' => $clientName];
    return getScalarValue($sql, $params);
}

function getDashboardSQL($dashboardType)
{
    $sql = "SELECT sql FROM dashboard_defs WHERE dashboard = :dashboard_type";
    $params = [':dashboard_type' => $dashboardType];
    return getScalarValue($sql, $params);
}

function getWardList()
{
    $sql = "SELECT label FROM backend.cerner_lookup WHERE domain = :domain ORDER BY label";
    $params = [':domain' => 'Ward'];
    return getMultipleRows($sql, $params);
}

function getWardCode($wardName)
{
    $sql = "SELECT code FROM backend.cerner_lookup WHERE domain = :domain AND label = :ward_name";
    $params = [':domain' => 'Ward', ':ward_name' => $wardName];
    return getviasql($sql, $params);
}

function validateWardExists($wardName)
{
    $sql = "SELECT COUNT(*) FROM backend.cerner_lookup WHERE domain = :domain AND label = :ward_name";
    $params = [':domain' => 'Ward', ':ward_name' => $wardName];
    $count = getviasql($sql, $params);
    return ($count == 1);
}


function insertClientFunction($client, $dashboardType, $wardCode = null, $wardName = null)
{
    if ($wardCode && $wardName) {
        // Ward dashboard
        $sql = "INSERT INTO PC_FUNCTION (ADDTIME, USAGE, PC_NAME, DASHBOARD_TYPE, LOCATION_CD, LOCATION, LOCATION_TYPE) 
                VALUES (SYSDATE, :usage, :client, :dashboard_type, :ward_code, :ward_name, :location_type)";
        $params = [
            ':usage' => 'SIMPLE',
            ':client' => $client,
            ':dashboard_type' => $dashboardType,
            ':ward_code' => $wardCode,
            ':ward_name' => $wardName,
            ':location_type' => 'WARD'
        ];
    } else {
        // Non-ward dashboard
        $sql = "INSERT INTO PC_FUNCTION (ADDTIME, USAGE, PC_NAME, DASHBOARD_TYPE) 
                VALUES (SYSDATE, :usage, :client, :dashboard_type)";
        $params = [
            ':usage' => 'SIMPLE',
            ':client' => $client,
            ':dashboard_type' => $dashboardType
        ];
    }

    return executeSQL($sql, $params);
}


