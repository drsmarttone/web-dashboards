<?php
/**
 * Debug script to test the active codes query
 */

require_once 'oracle_utils.php';

$searchTerm = 'sodium'; // Test with sodium
$likePattern = '%' . $searchTerm . '%';

echo "<h2>Debug: Active Codes Query</h2>";

// First, let's check what tables exist and their structure
echo "<h3>1. Checking if tables exist:</h3>";

$tables = ['code_value', 'clinical_event', 'encounter'];
foreach ($tables as $table) {
    $sql = "SELECT COUNT(*) FROM $table WHERE ROWNUM <= 1";
    $result = getviasql($sql);
    echo "$table: " . ($result !== null ? "EXISTS" : "MISSING/NO ACCESS") . "<br>";
}

// Check sample data in code_value table
echo "<h3>2. Sample code_value records for '$searchTerm':</h3>";
$sql = "SELECT code_value, display, active_ind FROM code_value WHERE UPPER(display) LIKE UPPER(:search) AND ROWNUM <= 5";
$results = getMultipleRows($sql, [':search' => $likePattern]);
foreach ($results as $row) {
    echo "Code: {$row['CODE_VALUE']}, Display: {$row['DISPLAY']}, Active: {$row['ACTIVE_IND']}<br>";
}

// Check if clinical_event table has data
echo "<h3>3. Checking clinical_event table:</h3>";
$sql = "SELECT COUNT(*) as total_events FROM clinical_event WHERE ROWNUM <= 1000";
$result = getviasql($sql);
echo "Total events (sample): $result<br>";

// Check recent events (last 7 days)
$sql = "SELECT COUNT(*) as recent_events FROM clinical_event WHERE event_end_dt_tm > SYSDATE - 7";
$result = getviasql($sql);
echo "Events in last 7 days: $result<br>";

// Check encounter table
echo "<h3>4. Checking encounter table:</h3>";
$sql = "SELECT COUNT(*) as total_encounters FROM encounter WHERE ROWNUM <= 1000";
$result = getviasql($sql);
echo "Total encounters (sample): $result<br>";

// Check facility codes
$sql = "SELECT COUNT(*) as facility_encounters FROM encounter WHERE loc_facility_cd IN (20366637, 20366657, 20366777) AND ROWNUM <= 1000";
$result = getviasql($sql);
echo "Encounters with target facility codes: $result<br>";

// Check the JOIN between tables
echo "<h3>5. Testing the JOIN:</h3>";
$sql = "
    SELECT COUNT(*) as join_count
    FROM code_value cv
    JOIN clinical_event c ON cv.code_value = c.event_cd
    WHERE UPPER(cv.display) LIKE UPPER(:search)
    AND cv.active_ind = 1
    AND ROWNUM <= 100
";
$result = getviasql($sql, [':search' => $likePattern]);
echo "Records found when joining code_value + clinical_event: $result<br>";

// Test with a broader date range
echo "<h3>6. Testing broader date ranges:</h3>";
$dateRanges = [7, 30, 90, 365];
foreach ($dateRanges as $days) {
    $sql = "
        SELECT COUNT(*) as event_count
        FROM code_value cv
        JOIN clinical_event c ON cv.code_value = c.event_cd
        WHERE UPPER(cv.display) LIKE UPPER(:search)
        AND cv.active_ind = 1
        AND c.event_end_dt_tm > SYSDATE - $days
        AND ROWNUM <= 100
    ";
    $result = getviasql($sql, [':search' => $likePattern]);
    echo "Events in last $days days: $result<br>";
}

// Check what facility codes actually exist
echo "<h3>7. What facility codes exist?</h3>";
$sql = "SELECT DISTINCT loc_facility_cd, COUNT(*) as count FROM encounter GROUP BY loc_facility_cd ORDER BY count DESC";
$results = getMultipleRows($sql);
echo "Top facility codes:<br>";
foreach (array_slice($results, 0, 10) as $row) {
    echo "Facility: {$row['LOC_FACILITY_CD']}, Count: {$row['COUNT']}<br>";
}

// Test without facility restriction
echo "<h3>8. Test without facility restriction:</h3>";
$sql = "
    SELECT COUNT(*) as event_count
    FROM code_value cv
    JOIN clinical_event c ON cv.code_value = c.event_cd
    JOIN encounter e ON c.encntr_id = e.encntr_id
    WHERE UPPER(cv.display) LIKE UPPER(:search)
    AND cv.active_ind = 1
    AND c.event_end_dt_tm > SYSDATE - 7
    AND e.active_ind = 1
    AND ROWNUM <= 100
";
$result = getviasql($sql, [':search' => $likePattern]);
echo "Events without facility restriction: $result<br>";

echo "<h3>9. Check Oracle errors:</h3>";
if (isset($GLOBALS['oracle_query_error'])) {
    echo "Last Oracle error: " . $GLOBALS['oracle_query_error'] . "<br>";
    if (isset($GLOBALS['oracle_query_error_details'])) {
        echo "Error details: " . print_r($GLOBALS['oracle_query_error_details'], true) . "<br>";
    }
} else {
    echo "No Oracle errors detected.<br>";
}
?>