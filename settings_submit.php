<?php

// settings_submit.php

include_once 'oracle_utils.php';
include_once 'settings_utils.php';
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/dashboard.log');
error_log("SUBMIT TEST");

// Set debug flags as cookies (12 hour expiry)
$debug_cookie = !empty($_POST['develop_mode']) ? '1' : '';
$nocache_cookie = !empty($_POST['disable_cache']) ? '1' : '';
    
setcookie('develop_mode', $debug_cookie, time() + 3600 *12, '/');
setcookie('disable_cache', $nocache_cookie, time() + 3600 *12, '/');

error_log("SUBMIT: Cookies set — develop_mode=$debug_cookie, disable_cache=$nocache_cookie");



// === Helper ===
function respondWithError($message, $httpCode = 400): void {
    error_log("ERROR: $message");
    http_response_code($httpCode);
    echo json_encode(['error' => $message]);
    exit;
}

try {
    error_log("DEBUG: settings_submit.php called");

    if (!file_exists('general_utils.php')) {
        respondWithError('Required files not found', 500);
    }
    include_once 'general_utils.php';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respondWithError('Only POST requests allowed', 405);
    }

    $client = $_POST['client'] ?? null;
    if (!$client) respondWithError('Client not provided');

    $dashboard_type = $_POST['dashboard_type'] ?? null;
    $ward_cd = ($_POST['ward'] ?? '') !== '' ? $_POST['ward'] : null;
    $ward_name = ($_POST['ward_name'] ?? '') !== '' ? $_POST['ward_name'] : null;

    if (!function_exists('executeSQL')) {
        respondWithError('Database function not available', 500);
    }

    // === Update dashboard type if provided ===
    if ($dashboard_type !== null && $dashboard_type !== '') {
        $sql = <<<SQL
MERGE INTO pc_function tgt
USING (SELECT :client AS PC_NAME, :dashboard AS DASHBOARD_TYPE FROM dual) src
ON (tgt.PC_NAME = src.PC_NAME)
WHEN MATCHED THEN
    UPDATE SET tgt.DASHBOARD_TYPE = src.DASHBOARD_TYPE
WHEN NOT MATCHED THEN
    INSERT (PC_NAME, DASHBOARD_TYPE) VALUES (src.PC_NAME, src.DASHBOARD_TYPE)
SQL;
        $params = [
            ':client' => $client,
            ':dashboard' => $dashboard_type
        ];
        error_log("DEBUG: Updating dashboard_type for $client");
        executeSQL($sql, $params);
    } else {
        error_log("DEBUG: No dashboard_type provided — skipping dashboard update");
    }

    // === Update ward info if present or fallback possible ===
    if ($ward_cd === null || $ward_name === null) {
        $ward_cd = getWardCodeForClient($client);
        $ward_name = getClientWardName($client);
        error_log("DEBUG: Fetched fallback ward: $ward_cd ($ward_name)");
    }

    if ($ward_cd !== null && $ward_name !== null) {
        $sql = <<<SQL
MERGE INTO pc_function tgt
USING (SELECT :client AS PC_NAME, :ward AS LOCATION_CD, :ward_name AS LOCATION FROM dual) src
ON (tgt.PC_NAME = src.PC_NAME)
WHEN MATCHED THEN
    UPDATE SET tgt.LOCATION_CD = src.LOCATION_CD, tgt.LOCATION = src.LOCATION
WHEN NOT MATCHED THEN
    INSERT (PC_NAME, LOCATION_CD, LOCATION) VALUES (src.PC_NAME, src.LOCATION_CD, src.LOCATION)
SQL;
        $params = [
            ':client' => $client,
            ':ward' => $ward_cd,
            ':ward_name' => $ward_name
        ];
        error_log("DEBUG: Updating ward for $client");
        executeSQL($sql, $params);
    } else {
        error_log("DEBUG: Ward update skipped — no ward_cd or ward_name available");
    }

    error_log("SUCCESS: Settings updated for $client");
    // header("Location: index.php");
    header("Location: " . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;

} catch (Throwable $e) {
    error_log("FATAL: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    respondWithError('Server error: ' . $e->getMessage(), 500);
}