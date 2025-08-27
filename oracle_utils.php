<?php

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/dashboard_test.log');

// Maximum time in milliseconds before cancelling an Oracle query
define('ORACLE_QUERY_TIMEOUT_MS', 3000);


function connectToOracle(string $schema = 'dashboard') {
    // Note that $schema isn't used, but kept for compatibility with legacy code

    if (!file_exists('config.php')) {
        throw new RuntimeException("Missing config.php (copy config.example.php -> config.php and fill credentials).");
    }
    $config = include 'config.php';

    // --- Check for missing config info ---
    foreach (['DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD'] as $k) {
        if (!isset($config[$k]) || $config[$k] === '') {
            throw new RuntimeException("config.php missing key: $k");
        }
    }

    // --- Build EZConnect string & connect ---
    $connStr = "//{$config['DB_HOST']}:{$config['DB_PORT']}/{$config['DB_DATABASE']}";
    error_log('Oracle connect: user=' . $config['DB_USERNAME'] . ' conn=' . $connStr);
    $conn = oci_connect($config['DB_USERNAME'], $config['DB_PASSWORD'], $connStr, 'AL32UTF8');
    if (!$conn) {
        $e = oci_error();
        throw new RuntimeException("Oracle connection failed [{$e['code']}]: {$e['message']}");
    }

    // --- Set client identifiers ---
    @oci_set_client_identifier($conn, $config['DB_USERNAME']);
    // @oci_set_client_info($conn, 'PSD');
    // @oci_set_module_name($conn, 'connectToOracle');

    // --- Session normalisation. Need this so that dates behave properly. ---
    $stmts = [
        // Deterministic date/timestamp strings from OCI
        "ALTER SESSION SET NLS_DATE_FORMAT='YYYY-MM-DD HH24:MI:SS'",
        "ALTER SESSION SET NLS_TIMESTAMP_FORMAT='YYYY-MM-DD HH24:MI:SS.FF3'",
        "ALTER SESSION SET NLS_NUMERIC_CHARACTERS='.,'",     // Decimal point and thousands separator
        "ALTER SESSION SET NLS_DATE_LANGUAGE=ENGLISH",       // Ensure English month/day names if ever formatted implicitly
        // Optional but useful if you use TIMESTAMP WITH LOCAL TIME ZONE anywhere
        // "ALTER SESSION SET TIME_ZONE='UTC'",
    ];
    foreach ($stmts as $sql) {
        $s = oci_parse($conn, $sql);
        if (!@oci_execute($s)) {
            $e = oci_error($s) ?: oci_error($conn);
            throw new RuntimeException("Failed session init: {$sql} :: {$e['message']}");
        }
    }

    error_log("Connected to Oracle successfully");
    return $conn;
}


// Free the statement and close the connection
function disconnect($stid, $conn)
{
    if ($stid) {
        oci_free_statement($stid);
    }
    if ($conn) {
        oci_close($conn);
    }
}

/// NEW FUNCTIONS START

class OracleQueryException extends Exception {
    public string $offset = '';
    public string $sqltext = '';
    public string $function = '';
    public array $ociPayload = [];
    public array $params = [];
    public ?string $log_label = null;

    public function __construct(array $oci_error, string $sql, array $params = [], ?string $log_label = null) {
        parent::__construct($oci_error['message'] ?? 'Unknown error', $oci_error['code'] ?? 0);
        $this->offset     = $oci_error['offset'] ?? '';
        $this->sqltext    = $oci_error['sqltext'] ?? $sql;
        $this->function   = $oci_error['function'] ?? '';
        $this->ociPayload = $oci_error;
        $this->params     = $params;
        $this->log_label  = $log_label;
    }

    public function toArray(): array {
        return [
            'type'     => get_class($this),
            'message'  => $this->getMessage(),
            'code'     => $this->getCode(),
            'file'     => $this->getFile(),
            'line'     => $this->getLine(),
            'offset'   => $this->offset,
            'sqltext'  => $this->sqltext,
            'function' => $this->function,
            'params'   => $this->params,
            'log_label'=> $this->log_label,
        ];
    }
}

set_exception_handler(function (Throwable $e) {
    echo "=== Exception Caught ===\n";
    print_r([
        'type'      => get_class($e),
        'message'   => $e->getMessage(),
        'code'      => $e->getCode(),
        'file'      => $e->getFile(),
        'line'      => $e->getLine(),
    ]);

    if ($e instanceof OracleQueryException) {
        echo "\n=== Extended Oracle Info ===\n";
        print_r($e->toArray());
    }

});

function executeOracle(
    string $sql,
    array $params = [],
    ?string $log_label = null,
    $conn = null,
    ?int $timeout_ms = null
    ): bool {
    $log_label = $log_label ?? 'oracle_exec';

    if (empty(trim($sql))) {
        throw new OracleQueryException(['message' => 'Empty SQL query', 'code' => 0], $sql, $params, $log_label);
    }

    $should_close_conn = false;
    if (!is_resource($conn)) {
        if ($conn !== null) {
            throw new OracleQueryException([
                'message' => 'Invalid Oracle connection object',
                'code' => 0,
                'function' => 'executeOracle',
            ], $sql, $params, $log_label);
        }
        $conn = connectToOracle('dashboard');
        if (!$conn) {
            throw new OracleQueryException([
                'message' => 'Failed to connect to Oracle database',
                'code' => 0,
                'function' => 'connectToOracle',
            ], $sql, $params, $log_label);
        }
        $should_close_conn = true;
    }

    if ($timeout_ms !== null && function_exists('oci_set_call_timeout')) {
        oci_set_call_timeout($conn, (int)$timeout_ms);
    }

    $stid = oci_parse($conn, $sql);
    if (!$stid) {
        throw new OracleQueryException(oci_error($conn), $sql, $params, $log_label);
    }

    foreach ($params as $key => $val) {
        $param_name = (strpos($key, ':') === 0) ? $key : ':' . $key;
        if (!@oci_bind_by_name($stid, $param_name, $params[$key])) {
            throw new OracleQueryException(oci_error($stid), $sql, $params, $log_label);
        }
    }

    $start = microtime(true);
    $success = @oci_execute($stid);
    $duration_ms = (microtime(true) - $start) * 1000;

    if (!$success) {
        throw new OracleQueryException(oci_error($stid), $sql, $params, $log_label);
    }

    if ($timeout_ms !== null && $duration_ms > $timeout_ms) {
        @oci_cancel($stid);
        throw new OracleQueryException([
            'message' => "Query exceeded timeout of {$timeout_ms} ms",
            'code' => 0,
            'function' => 'oci_execute',
        ], $sql, $params, $log_label);
    }

    if ($should_close_conn) {
        disconnect($stid, $conn);
    }

    return true;
}

function getOracleRows(
    string $sql,
    array $params = [],
    ?string $log_label = null,
    $conn = null,
    ?int $timeout_ms = null
    ): array {
    $log_label = $log_label ?? 'oracle_query';

    if (empty(trim($sql))) {
        throw new OracleQueryException(['message' => 'Empty SQL query', 'code' => 0], $sql, $params, $log_label);
    }

    $should_close_conn = false;
    if (!is_resource($conn)) {
        if ($conn !== null) {
            throw new OracleQueryException([
                'message' => 'Invalid Oracle connection object',
                'code' => 0,
                'function' => 'getOracleRows',
            ], $sql, $params, $log_label);
        }
        $conn = connectToOracle('dashboard');
        if (!$conn) {
            throw new OracleQueryException([
                'message' => 'Failed to connect to Oracle database',
                'code' => 0,
                'function' => 'connectToOracle',
            ], $sql, $params, $log_label);
        }
        $should_close_conn = true;
    }

    if ($timeout_ms !== null && function_exists('oci_set_call_timeout')) {
        oci_set_call_timeout($conn, (int)$timeout_ms);
    }

    $stid = oci_parse($conn, $sql);
    if (!$stid) {
        throw new OracleQueryException(oci_error($conn), $sql, $params, $log_label);
    }

    foreach ($params as $key => $val) {
        $param_name = (strpos($key, ':') === 0) ? $key : ':' . $key;
        if (!@oci_bind_by_name($stid, $param_name, $params[$key])) {
            throw new OracleQueryException(oci_error($stid), $sql, $params, $log_label);
        }
    }

    $start = microtime(true);
    $success = @oci_execute($stid);
    $duration_ms = (microtime(true) - $start) * 1000;

    if (!$success) {
        throw new OracleQueryException(oci_error($stid), $sql, $params, $log_label);
    }

    if ($timeout_ms !== null && $duration_ms > $timeout_ms) {
        @oci_cancel($stid);
        throw new OracleQueryException([
            'message' => "Query exceeded timeout of {$timeout_ms} ms",
            'code' => 0,
            'function' => 'oci_execute',
        ], $sql, $params, $log_label);
    }

    $results = [];
    while ($row = oci_fetch_assoc($stid)) {
        foreach ($row as $k => $v) {
            if ($v instanceof OCILob) {
                $row[$k] = $v->load();
            }
        }
        $results[] = $row;
    }

    if ($should_close_conn) {
        disconnect($stid, $conn);
    }

    return $results;
}

function getOracleValue(string $sql, array $params = []){
    $rows = getOracleRows($sql, $params, 'getOracleValue');
    
    if (empty($rows)) {
        return null;
    }

    return reset($rows[0]);
}

//  logSql($sql, $params, $label);
function logSql(string $sql, array $params = [], ?string $label = null, $conn = null, ?int $timeout_ms = null): void {

    $label = $label ?? 'logSql called with no label';

    error_log("--------- logSql ---------");

    error_log("[$label] SQL: $sql");

    if (!empty($params)) {
        error_log("[$label] Params: " . print_r($params, true));
    }

    if (!is_null($conn)) {
        error_log("[$label] Conn: " . (is_resource($conn) ? 'valid resource' : var_export($conn, true)));
    }

    if (!is_null($timeout_ms)) {
        error_log("[$label] Timeout (ms): $timeout_ms");
    }

    error_log("------------------");
}



/// NEW FUNCTIONS END

// SHIM FUNCTIONS START

function executeSQL($sql, $params = [], $log = false): bool
{
    if ($log) {
        logSql($sql, $params, 'executeSQL DEPRECATED PLEASE USE executeOracle');
    }

    return executeOracle($sql, $params, 'executeSQL');
}


// function getConn($schema = 'dashboard')
// {
//     // Connect to Oracle database
//     $conn = oci_connect($schema, $schema, 'rfl-ora1-scan:1521/anaprod.royalfree.nhs.uk');
//     if (!$conn) {
//         $e = oci_error();
//         error_log("Connection failed: " . $e['message']);
//         return false;
//     }
//     return $conn;
// }

function getviasql(string $sql, array $params = [], bool $log = false)
{
    if ($log) {
        logSql($sql, $params, 'getviasql DEPRECATED PLEASE USE');
    }

    $rows = getOracleRows($sql, $params, 'getviasql');
    
    if (empty($rows)) {
        error_log("No rows returned for SQL: " . $sql);
        return null;
    }

    return reset($rows[0]);
}

function getScalarValue($sql, $params = [])
{
    return getviasql($sql, $params, false);
}


function getMultipleRows($sql, $params = [], $log = false): array
{
    if ($log) {
        logSql($sql, $params, 'getMultipleRows DEPRECATED PLEASE USE getOracleRows');
    }
    return getOracleRows($sql, $params, 'getMultipleRows');
}


function getMultipleRowsWithDebug($sql, $params = [], $log = false): array
{
    if ($log) {
        logSql($sql, $params, 'getMultipleRows DEPRECATED PLEASE USE getOracleRows');
    }
    return getOracleRows($sql, $params, 'getMultipleRows');
}


function getOracleRowsWithErrors(
    string $sql,
    array $params = [],
    string $log_label = '',
    $conn = null,
    ?int $timeout_ms = null
    ) : array {
    $log_label = $log_label ?: 'oracle_query';

    $result = [
        'rows' => [],
        'error' => null,
        'details' => null,
        'meta' => [
            'sql' => $sql,
            'params' => $params,
            'duration_ms' => 0,
            'row_count' => 0,
            'timeout_ms' => $timeout_ms,
        ]
    ];

    $start = microtime(true);
    try {
        $rows = getOracleRows($sql, $params, $log_label, $conn, $timeout_ms);
        $duration = (microtime(true) - $start) * 1000;
        $result['rows'] = $rows;
        $result['meta']['duration_ms'] = $duration;
        $result['meta']['row_count'] = count($rows);
    } catch (OracleQueryException $e) {
        $result['error'] = $e->getMessage();
        $result['details'] = $e->toArray();
        $result['meta']['duration_ms'] = (microtime(true) - $start) * 1000;
    }

    return $result;
}


function getJSONfromSQL($sql, $params = [])
{
    logSql($sql, $params, 'getJSONfromSQL');

    try {
        $rows = getOracleRows($sql, $params, 'getJSONfromSQL');
    } catch (OracleQueryException $e) {
        error_log('getJSONfromSQL - Error: ' . $e->getMessage());
        return json_encode([
            'error' => 'Query execution failed',
            'details' => $e->toArray()
        ]);
    }

    if (empty($rows)) {
        error_log("----------------"); 
        error_log('getJSONfromSQL - Warning: No rows returned for SQL: ' . $sql);
        error_log("----------------"); 
        return json_encode([]);
    }

    return json_encode($rows, JSON_PRETTY_PRINT);
}
