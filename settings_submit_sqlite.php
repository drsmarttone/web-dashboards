<?php
// settings_submit_sqlite.php

include_once 'sqlite_utils.php';
include_once 'settings_utils.php';
include_once 'settings_context_sqlite.php';

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/dashboard.log');
error_log("SUBMIT TEST");

// Set debug flags as cookies (12 hour expiry)
$debug_cookie   = !empty($_POST['develop_mode'])   ? '1' : '';
$nocache_cookie = !empty($_POST['disable_cache'])  ? '1' : '';
setcookie('develop_mode',  $debug_cookie,   time() + 3600 * 12, '/');
setcookie('disable_cache', $nocache_cookie, time() + 3600 * 12, '/');

error_log("SUBMIT: POST DATA: " . print_r($_POST, true));

// === Helper ===
function respondWithError($message, $httpCode = 400): void {
    error_log("ERROR: $message");
    http_response_code($httpCode);
    echo json_encode(['error' => $message]);
    exit;
}

try {
    error_log("DEBUG: settings_submit_sqlite.php called");

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respondWithError('Only POST requests allowed', 405);
    }

    if (!function_exists('executeSQLite')) {
        respondWithError('SQLite function not available', 500);
    }

    $client = $_POST['client'] ?? null;
    if (!$client) respondWithError('Client not provided');

    $dashboard_type = $_POST['dashboard_type'] ?? null;
    $ward_cd        = ($_POST['ward'] ?? '') !== '' ? $_POST['ward'] : null; // optional

    // === Save dashboard/ward selection if a dashboard was provided ===
    if ($dashboard_type !== null && $dashboard_type !== '') {
        $sql = <<<SQL
        INSERT INTO pc_function (pc_name, dashboard_id, location_cd)
        VALUES (:client, :dashboard_id, :ward_cd)
        ON CONFLICT(pc_name) DO UPDATE SET
            dashboard_id = excluded.dashboard_id,
            location_cd  = excluded.location_cd
        SQL;
        $params = [
            ':client'        => $client,
            ':dashboard_id'  => $dashboard_type,
            ':ward_cd'       => $ward_cd,
        ];
        error_log("DEBUG: Writing to SQLite for $client");
        executeSQLite($sql, $params);
        error_log("SUCCESS: SQLite settings updated for $client");
    } else {
        error_log("INFO: No dashboard_type provided; skipping pc_function update");
    }

    // --- Persist dynamic context inputs (ctx[...]) ---
    if (isset($_POST['ctx']) && is_array($_POST['ctx'])) {
        foreach ($_POST['ctx'] as $name => $rawVal) {
            $name = strtolower(trim((string)$name));
            if ($name === '') continue;

            try {
                $v = validateContextValue($name, $rawVal);
                if (empty($v['ok'])) {
                    error_log("[settings_submit] context '$name' rejected: " . ($v['error'] ?? 'invalid'));
                    continue; // skip invalid, do not fail whole submit
                }
                $val = $v['value'] ?? null; // may be null to clear
                saveClientContextValueSQLite($client, $name, $val);
                error_log("[settings_submit] saved ctx '$name' = " . var_export($val, true));
            } catch (Throwable $e) {
                error_log("[settings_submit] error saving ctx '$name': " . $e->getMessage());
            }
        }
    }

    // Refresh config to ensure it has been committed (optional)
    $updated = getDashboardContextSQLite($client);
    error_log("Post-update context: " . json_encode($updated));

    // Redirect back
    header("Location: " . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;

} catch (Throwable $e) {
    error_log("FATAL: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    respondWithError('Server error: ' . $e->getMessage(), 500);
}