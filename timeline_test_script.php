<?php
/**
 * Timeline API Test Script
 * Test the patient timeline functionality with sample encounter IDs
 */

header('Content-Type: text/html; charset=utf-8');

echo "<h2>Patient Timeline API Test</h2>\n";

// Load required files
require_once 'oracle_utils.php';

// Test encounter ID - replace with a real encounter ID from your system
$testEncntrId = 167348206; // Change this to a real encounter ID

echo "<p><strong>Testing with Encounter ID:</strong> $testEncntrId</p>\n";

try {
    echo "<h3>1. Testing Oracle Connection</h3>\n";
    $testSql = "SELECT COUNT(*) as count FROM clinical_event WHERE ROWNUM <= 1";
    $testResult = getScalarValue($testSql, []);
    echo "<p>Oracle Connection: " . ($testResult !== null ? "✅ Connected" : "❌ Failed") . "</p>\n";

    echo "<h3>2. Testing Clinical Events Query</h3>\n";
    $clinicalSql = "
        SELECT 
            c.clinical_event_id,
            c.event_cd,
            cv.display as event_display,
            c.result_val,
            TO_CHAR(FROM_TZ(CAST(c.event_end_dt_tm AS TIMESTAMP), 'GMT') 
            AT TIME ZONE 'Europe/London', 'YYYY-MM-DD HH24:MI:SS') as event_time
        FROM clinical_event c
        JOIN code_value cv ON c.event_cd = cv.code_value
        WHERE c.encntr_id = :encntr_id
        AND c.valid_from_dt_tm <= SYSDATE
        AND c.event_end_dt_tm IS NOT NULL
        AND ROWNUM <= 5
        ORDER BY c.event_end_dt_tm ASC
    ";

    echo "<p><strong>Clinical Events SQL:</strong></p>\n";
    echo "<pre>$clinicalSql</pre>\n";

    $clinicalResults = getMultipleRows($clinicalSql, [':encntr_id' => $testEncntrId]);
    echo "<p><strong>Clinical Events Found:</strong> " . count($clinicalResults) . "</p>\n";

    if (!empty($clinicalResults)) {
        echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>\n";
        echo "<tr><th>Event ID</th><th>Event Code</th><th>Event Display</th><th>Result</th><th>Time</th></tr>\n";
        foreach ($clinicalResults as $row) {
            $eventId = $row['CLINICAL_EVENT_ID'] ?? $row['clinical_event_id'];
            $eventCd = $row['EVENT_CD'] ?? $row['event_cd'];
            $eventDisplay = $row['EVENT_DISPLAY'] ?? $row['event_display'];
            $resultVal = $row['RESULT_VAL'] ?? $row['result_val'];
            $eventTime = $row['EVENT_TIME'] ?? $row['event_time'];
            echo "<tr><td>$eventId</td><td>$eventCd</td><td>$eventDisplay</td><td>$resultVal</td><td>$eventTime</td></tr>\n";
        }
        echo "</table>\n";
    }

    echo "<h3>3. Testing Orders Query</h3>\n";
    $ordersSql = "
        SELECT 
            o.order_id,
            o.order_mnemonic,
            o.order_detail_display_line as order_detail,
            TO_CHAR(FROM_TZ(CAST(o.orig_order_dt_tm AS TIMESTAMP), 'GMT') 
            AT TIME ZONE 'Europe/London', 'YYYY-MM-DD HH24:MI:SS') as order_time
        FROM orders o
        WHERE o.encntr_id = :encntr_id
        AND o.valid_from_dt_tm <= SYSDATE
        AND o.orig_order_dt_tm IS NOT NULL
        AND ROWNUM <= 5
        ORDER BY o.orig_order_dt_tm ASC
    ";

    echo "<p><strong>Orders SQL:</strong></p>\n";
    echo "<pre>$ordersSql</pre>\n";

    $ordersResults = getMultipleRows($ordersSql, [':encntr_id' => $testEncntrId]);
    echo "<p><strong>Orders Found:</strong> " . count($ordersResults) . "</p>\n";

    if (!empty($ordersResults)) {
        echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>\n";
        echo "<tr><th>Order ID</th><th>Mnemonic</th><th>Detail</th><th>Time</th></tr>\n";
        foreach ($ordersResults as $row) {
            $orderId = $row['ORDER_ID'] ?? $row['order_id'];
            $mnemonic = $row['ORDER_MNEMONIC'] ?? $row['order_mnemonic'];
            $detail = $row['ORDER_DETAIL'] ?? $row['order_detail'];
            $orderTime = $row['ORDER_TIME'] ?? $row['order_time'];
            echo "<tr><td>$orderId</td><td>$mnemonic</td><td>$detail</td><td>$orderTime</td></tr>\n";
        }
        echo "</table>\n";
    }

    echo "<h3>4. Testing API Call</h3>\n";
    $apiData = json_encode([
        'action' => 'get_timeline_data',
        'encntr_id' => $testEncntrId
    ]);

    echo "<p><strong>API Call Data:</strong></p>\n";
    echo "<pre>$apiData</pre>\n";

    // Test the API directly
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . '/patient_timeline_api.php');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $apiData);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        echo "<p>❌ <strong>cURL Error:</strong> $error</p>\n";
    } else {
        echo "<p>✅ <strong>HTTP Response Code:</strong> $httpCode</p>\n";
        echo "<p><strong>API Response:</strong></p>\n";
        echo "<pre style='background: #f5f5f5; padding: 10px; border-radius: 5px;'>" . htmlspecialchars($response) . "</pre>\n";

        $jsonData = json_decode($response, true);
        if ($jsonData !== null) {
            echo "<p>✅ <strong>Valid JSON response</strong></p>\n";
            if (isset($jsonData['success']) && $jsonData['success']) {
                echo "<p>✅ <strong>API Success</strong></p>\n";
                echo "<p><strong>Clinical Events:</strong> " . ($jsonData['clinical_events_count'] ?? 0) . "</p>\n";
                echo "<p><strong>Orders:</strong> " . ($jsonData['orders_count'] ?? 0) . "</p>\n";
            } else {
                echo "<p>❌ <strong>API Failed:</strong> " . ($jsonData['message'] ?? 'Unknown error') . "</p>\n";
            }
        } else {
            echo "<p>❌ <strong>Invalid JSON response</strong></p>\n";
        }
    }

    echo "<h3>5. Data Structure Test</h3>\n";

    // Test encounter existence
    $encounterTestSql = "
        SELECT 
            e.encntr_id,
            e.person_id,
            COUNT(c.clinical_event_id) as clinical_events_count,
            COUNT(o.order_id) as orders_count
        FROM encounter e
        LEFT JOIN clinical_event c ON e.encntr_id = c.encntr_id AND c.valid_from_dt_tm <= SYSDATE
        LEFT JOIN orders o ON e.encntr_id = o.encntr_id AND o.valid_from_dt_tm <= SYSDATE
        WHERE e.encntr_id = :encntr_id
        GROUP BY e.encntr_id, e.person_id
    ";

    $encounterTest = getMultipleRows($encounterTestSql, [':encntr_id' => $testEncntrId]);

    if (!empty($encounterTest)) {
        $encounter = $encounterTest[0];
        echo "<p><strong>Encounter Test Results:</strong></p>\n";
        echo "<ul>\n";
        echo "<li>Encounter ID: " . ($encounter['ENCNTR_ID'] ?? $encounter['encntr_id']) . "</li>\n";
        echo "<li>Person ID: " . ($encounter['PERSON_ID'] ?? $encounter['person_id']) . "</li>\n";
        echo "<li>Clinical Events: " . ($encounter['CLINICAL_EVENTS_COUNT'] ?? $encounter['clinical_events_count']) . "</li>\n";
        echo "<li>Orders: " . ($encounter['ORDERS_COUNT'] ?? $encounter['orders_count']) . "</li>\n";
        echo "</ul>\n";
    } else {
        echo "<p>❌ <strong>Encounter not found:</strong> $testEncntrId</p>\n";
        echo "<p>Please update the \$testEncntrId variable with a valid encounter ID from your system.</p>\n";
    }

} catch (Exception $e) {
    echo "<p style='color: red;'>❌ <strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>\n";
    echo "<p><strong>File:</strong> " . $e->getFile() . " (Line: " . $e->getLine() . ")</p>\n";
}

echo "<h3>6. Next Steps</h3>\n";
echo "<ul>\n";
echo "<li>Update \$testEncntrId with a real encounter ID from your Millennium system</li>\n";
echo "<li>Verify that clinical_event and orders tables have the expected column names</li>\n";
echo "<li>Check timezone conversion is working correctly for your environment</li>\n";
echo "<li>Test with different encounter IDs to ensure consistent results</li>\n";
echo "<li>Open the Patient Timeline Analyzer tool once API is working</li>\n";
echo "</ul>\n";

echo "<p><a href='patient_timeline_analyzer.html'>🔍 Open Patient Timeline Analyzer</a></p>\n";

echo "<style>
body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
h2, h3 { color: #2c3e50; }
p { background: white; padding: 10px; border-radius: 5px; margin: 5px 0; }
pre { background: #f5f5f5; padding: 10px; border-radius: 5px; overflow-x: auto; white-space: pre-wrap; }
table { border-collapse: collapse; background: white; }
th, td { padding: 8px; text-align: left; border: 1px solid #ddd; }
th { background-color: #f2f2f2; }
ul { background: white; padding: 20px; border-radius: 5px; }
a { color: #3498db; text-decoration: none; font-weight: bold; }
a:hover { text-decoration: underline; }
</style>";
?>