<?php
/**
 * Clinical Event Debug Test - Debug clinical event lookups
 * Save this as: clinical_event_debug.php and run it in your browser with ?code=XXXXX
 */

require_once 'oracle_utils.php';

header('Content-Type: text/html; charset=utf-8');

$eventCode = $_GET['code'] ?? '';

if (empty($eventCode)) {
    echo "<h2>Clinical Event Debug Test</h2>";
    echo "<p>Add ?code=XXXXX to the URL to test a specific event code</p>";
    echo "<p>Example: clinical_event_debug.php?code=18505281</p>";
    exit;
}

echo "<h2>Clinical Event Debug Test for Code: $eventCode</h2>";

// Step 1: Check if the code exists in code_value table
echo "<h3>Step 1: Check if code exists in code_value table</h3>";
try {
    $codeDisplaySql = "SELECT display FROM code_value WHERE code_value = :event_code";
    $codeDisplay = getScalarValue($codeDisplaySql, [':event_code' => $eventCode]);
    
    if ($codeDisplay) {
        echo "✅ <strong>Code found:</strong> $eventCode = " . htmlspecialchars($codeDisplay) . "<br>";
    } else {
        echo "❌ <strong>Code NOT found in code_value table</strong><br>";
        echo "This code does not exist in the system.<br>";
        exit;
    }
} catch (Exception $e) {
    echo "❌ <strong>Error checking code:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
    exit;
}

// Step 2: Check if there are ANY clinical events for this code
echo "<h3>Step 2: Check for clinical events (all time)</h3>";
try {
    $allTimeSql = "SELECT COUNT(*) FROM clinical_event WHERE event_cd = :event_code";
    $allTimeCount = getScalarValue($allTimeSql, [':event_code' => $eventCode]);
    
    echo "<strong>Total clinical events for this code (all time):</strong> " . number_format($allTimeCount) . "<br>";
    
    if ($allTimeCount == 0) {
        echo "❌ <strong>No clinical events found for this code</strong><br>";
        echo "This code exists in code_value but has no associated clinical events.<br>";
    }
} catch (Exception $e) {
    echo "❌ <strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
}

// Step 3: Check clinical events with result values
echo "<h3>Step 3: Check clinical events with result values (all time)</h3>";
try {
    $withResultsSql = "SELECT COUNT(*) FROM clinical_event WHERE event_cd = :event_code AND result_val IS NOT NULL AND TRIM(result_val) != ''";
    $withResultsCount = getScalarValue($withResultsSql, [':event_code' => $eventCode]);
    
    echo "<strong>Clinical events with result values (all time):</strong> " . number_format($withResultsCount) . "<br>";
    
    if ($withResultsCount == 0) {
        echo "❌ <strong>No result values found for this code</strong><br>";
        echo "This code has clinical events but no result_val data.<br>";
    }
} catch (Exception $e) {
    echo "❌ <strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
}

// Step 4: Check recent clinical events (last 7 days)
echo "<h3>Step 4: Check recent clinical events (last 7 days)</h3>";
try {
    $recentSql = "SELECT COUNT(*) FROM clinical_event WHERE event_cd = :event_code AND result_val IS NOT NULL AND TRIM(result_val) != '' AND event_end_dt_tm > SYSDATE - 7";
    $recentCount = getScalarValue($recentSql, [':event_code' => $eventCode]);
    
    echo "<strong>Recent clinical events with result values (last 7 days):</strong> " . number_format($recentCount) . "<br>";
    
    if ($recentCount == 0) {
        echo "⚠️ <strong>No recent result values found</strong><br>";
        echo "This code has result values but none in the last 7 days.<br>";
    }
} catch (Exception $e) {
    echo "❌ <strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
}

// Step 5: Show sample result values if they exist
if (isset($withResultsCount) && $withResultsCount > 0) {
    echo "<h3>Step 5: Sample result values (all time, top 10)</h3>";
    try {
        $sampleSql = "
            SELECT * FROM (
                SELECT 
                    result_val,
                    COUNT(*) as frequency,
                    MAX(event_end_dt_tm) as latest_event
                FROM clinical_event 
                WHERE event_cd = :event_code
                AND result_val IS NOT NULL 
                AND TRIM(result_val) != ''
                GROUP BY result_val 
                ORDER BY COUNT(*) DESC
            ) WHERE ROWNUM <= 10
        ";
        
        $sampleResults = getMultipleRows($sampleSql, [':event_code' => $eventCode]);
        
        if (!empty($sampleResults)) {
            echo "<table border='1' cellpadding='5'>";
            echo "<tr><th>Result Value</th><th>Frequency</th><th>Latest Event</th></tr>";
            
            foreach ($sampleResults as $row) {
                $resultVal = $row['RESULT_VAL'] ?? $row['result_val'] ?? '';
                $frequency = $row['FREQUENCY'] ?? $row['frequency'] ?? 0;
                $latestEvent = $row['LATEST_EVENT'] ?? $row['latest_event'] ?? '';
                
                echo "<tr>";
                echo "<td>" . htmlspecialchars($resultVal) . "</td>";
                echo "<td>" . number_format($frequency) . "</td>";
                echo "<td>$latestEvent</td>";
                echo "</tr>";
            }
            echo "</table>";
            
            echo "<p>✅ <strong>Result values found and should work in the analysis!</strong></p>";
        }
    } catch (Exception $e) {
        echo "❌ <strong>Error getting samples:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
    }
}

// Step 6: Check date range of data
echo "<h3>Step 6: Date range of data for this code</h3>";
try {
    $dateRangeSql = "
        SELECT 
            MIN(event_end_dt_tm) as earliest_event,
            MAX(event_end_dt_tm) as latest_event,
            COUNT(*) as total_events
        FROM clinical_event 
        WHERE event_cd = :event_code
        AND result_val IS NOT NULL 
        AND TRIM(result_val) != ''
    ";
    
    $dateRange = getMultipleRows($dateRangeSql, [':event_code' => $eventCode]);
    
    if (!empty($dateRange)) {
        $range = $dateRange[0];
        $earliest = $range['EARLIEST_EVENT'] ?? $range['earliest_event'] ?? 'N/A';
        $latest = $range['LATEST_EVENT'] ?? $range['latest_event'] ?? 'N/A';
        $total = $range['TOTAL_EVENTS'] ?? $range['total_events'] ?? 0;
        
        echo "<strong>Earliest event:</strong> $earliest<br>";
        echo "<strong>Latest event:</strong> $latest<br>";
        echo "<strong>Total events:</strong> " . number_format($total) . "<br>";
        
        if (!empty($latest)) {
            $latestTime = strtotime($latest);
            $daysSince = round((time() - $latestTime) / (24 * 60 * 60));
            echo "<strong>Days since latest event:</strong> $daysSince days ago<br>";
            
            if ($daysSince > 7) {
                echo "⚠️ <strong>Latest event is more than 7 days old</strong> - that's why no recent results are found.<br>";
            }
        }
    }
} catch (Exception $e) {
    echo "❌ <strong>Error getting date range:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
}

echo "<hr>";
echo "<h3>Summary</h3>";
echo "<p>Use this information to understand why the code analysis might be returning no results.</p>";
echo "<p>The most common issues are:</p>";
echo "<ul>";
echo "<li>Code exists but has no clinical events</li>";
echo "<li>Code has clinical events but no result_val data</li>";
echo "<li>Code has result values but none in the recent time period (7 days)</li>";
echo "</ul>";

echo "<p><a href='clinical_event_debug.php'>← Test another code</a></p>";
?>