<?php
// settings_utils.php

include_once 'oracle_utils.php';
include_once 'sqlite_utils.php';




function getAllDashboardTypesSQLite (): array {
    $sql = "SELECT id, title FROM dashboards ORDER BY title";
    return getMultipleRowsSQLite($sql);
}


function getWardCodeForClient(string $client): ?string {
    $sql = "SELECT location_cd FROM PC_FUNCTION WHERE PC_NAME = :client_name AND LOCATION_CD IS NOT NULL FETCH FIRST 1 ROWS ONLY";
    $conn = connectToOracle();
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':client_name', $client);
    oci_execute($stmt);

    $row = oci_fetch_assoc($stmt);
    $ward_cd = $row ? $row['LOCATION_CD'] : null;

    oci_free_statement($stmt);
    oci_close($conn);

    return $ward_cd;
}


function getClientWardName(string $client): ?string {
    $sql = "SELECT location FROM PC_FUNCTION WHERE PC_NAME = :client_name AND LOCATION IS NOT NULL FETCH FIRST 1 ROWS ONLY";
    $conn = connectToOracle();
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':client_name', $client);
    oci_execute($stmt);

    $row = oci_fetch_assoc($stmt);
    $ward_name = $row ? $row['LOCATION'] : null;

    oci_free_statement($stmt);
    oci_close($conn);

    return $ward_name;
}

function getDashboardContext(string $client): array {
    $sql = "SELECT dashboard_type AS dashboard_id, location_cd, location FROM PC_FUNCTION WHERE pc_name = :client";
    $params = [':client' => $client];

    $conn = connectToOracle();
    $stmt = oci_parse($conn, $sql);
    foreach ($params as $key => $val) {
        oci_bind_by_name($stmt, $key, $params[$key]);
    }

    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    oci_close($conn);

    if (!$row) {
        return [
            'dashboard_id' => null,
            'ward_cd' => null,
            'ward_name' => null,
            'missing_config' => true,
            'client' => $client
        ];
    }

    return [
        'dashboard_id' => isset($row['DASHBOARD_ID']) ? (int) $row['DASHBOARD_ID'] : null,
        'ward_cd' => isset($row['LOCATION_CD']) ? (int) $row['LOCATION_CD'] : null,
        'ward_name' => $row['LOCATION'] ?? null,
        'missing_config' => false,
        'client' => $client
    ];
}



function getDashboardContextSQLite(string $client): array {
    $sql = <<<SQL
    SELECT dashboard_id, location_cd AS ward_cd
    FROM pc_function
    WHERE pc_name = :client
    SQL;

    $rowset = getMultipleRowsSQLite($sql, [':client' => $client]);
    $isMissing = empty($rowset);

    if ($isMissing) {
        error_log("DEBUG: getDashboardContextSQLite — no config found for client '$client'");
    }

    // First‐row values (or null)
    $wardCd      = $rowset[0]['ward_cd'] ?? null;
    $dashboardId = $rowset[0]['dashboard_id'] ?? null;

    // Lookups 
    $wardName      = getWardNameFromWardCdSQLite((int)$wardCd);
    $dashboardName = getDashboardTitleFromIdSQLite($dashboardId);
    $requiresWard  = checkWardRequirementSqlite($dashboardId ?: '0');

    return [
        'client'          => $client,
        'dashboard_id'    => $dashboardId,
        'dashboard_name'  => $dashboardName,
        'requires_ward'   => $requiresWard,
        'ward_cd'         => $wardCd,
        'ward_name'       => $wardName,
        'missing_config'  => $isMissing,
    ];
}

/**
 * Check if dashboard requires ward
 */
function checkWardRequirementSQLite($dashboardId) {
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
 * Get ward name (location_display) by ward code
 */
function getWardNameFromWardCdSQLite(int $wardCode) {
    $sql = "SELECT location_display FROM locations WHERE location_cd = ? LIMIT 1";
    $params = [$wardCode];
    return getScalarValueSQLite($sql, $params);
}


/**
 * Get dashboard title by ID
 */
function getDashboardTitleFromIdSQLite($dashboardId) {
    $sql = "SELECT title FROM dashboards WHERE id = ? LIMIT 1";
    $params = [$dashboardId];
    return getScalarValueSQLite($sql, $params);
}



// Deprecated functions from here onwards

// old function, deprecated
function getWardNameFromWardCd(int $ward_cd): ?string {
    // foreach (getWardListSQLite() as $ward) {
    //     if ((int)$ward['location_cd'] === $ward_cd) {
    //         return $ward['location'];
    //     }
    // }
    return ('Do not use this function, use getWardNameFromWardCdSQLite instead');
}

function getAllWards(): array {
    return (["Do not use this function"]);
    $sql = "SELECT DISTINCT location, location_cd FROM PC_FUNCTION WHERE location LIKE 'BA%' AND location_cd IS NOT NULL ORDER BY location";
    $conn = connectToOracle();
    $stmt = oci_parse($conn, $sql);
    oci_execute($stmt);

    $result = [];
    while ($row = oci_fetch_assoc($stmt)) {
        $result[] = [
            'location' => $row['LOCATION'],
            'location_cd' => $row['LOCATION_CD']
        ];
    }

    oci_free_statement($stmt);
    oci_close($conn);

    return $result;
}



function getAllDashboardTypes(): array {
        /**
     * TEMPORARY BACKWARD-COMPATIBILITY FUNCTION
     * 
     * Used only for supporting legacy Oracle dashboards that do not use the new SQLite-backed layout system.
     * 
     * Returns an array of dashboard options using simulated numeric IDs (row numbers) to match the structure
     * expected by the settings modal. These IDs are not tied to real dashboard records and should NOT be 
     * used for loading a dashboard layout.
     */
    return (["Do not use this function, use getAllDashboardTypesSQLite instead"]);
    $sql = "SELECT DISTINCT DASHBOARD FROM DASHBOARD_DEFS WHERE ACTIVE = 1 ORDER BY DASHBOARD";
    $conn = connectToOracle();
    $stmt = oci_parse($conn, $sql);
    oci_execute($stmt);

    $result = [];
    $i = 1;
    while ($row = oci_fetch_assoc($stmt)) {
        $result[] = [
            'id' => $i++,                          // simulated rownum as ID
            'title' => $row['DASHBOARD']          // legacy dashboard string
        ];
    }

    oci_free_statement($stmt);
    oci_close($conn);

    return $result;
}