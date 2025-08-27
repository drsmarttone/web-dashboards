<?php
// Test script to verify explain plan functionality
require_once 'oracle_utils.php';

echo "<h2>Testing Explain Plan Setup</h2>";

// Test 1: Check if PLAN_TABLE exists
echo "<h3>1. Checking PLAN_TABLE existence:</h3>";
try {
    $checkSql = "SELECT COUNT(*) as CNT FROM USER_TABLES WHERE TABLE_NAME = 'PLAN_TABLE'";
    $result = getOracleRowsWithErrors($checkSql, [], 'check_plan_table');
    
    if ($result['error']) {
        echo "<div style='color: red;'>❌ Error checking PLAN_TABLE: " . $result['error'] . "</div>";
    } else {
        $count = $result['rows'][0]['CNT'] ?? 0;
        if ($count > 0) {
            echo "<div style='color: green;'>✅ PLAN_TABLE exists</div>";
        } else {
            echo "<div style='color: orange;'>⚠️ PLAN_TABLE not found in user schema</div>";
        }
    }
} catch (Exception $e) {
    echo "<div style='color: red;'>❌ Exception: " . $e->getMessage() . "</div>";
}

// Test 2: Try a simple EXPLAIN PLAN
echo "<h3>2. Testing simple EXPLAIN PLAN:</h3>";
try {
    $testId = 'TEST_' . uniqid();
    $explainSql = "EXPLAIN PLAN SET STATEMENT_ID = '$testId' FOR SELECT * FROM DUAL";
    $result = getOracleRowsWithErrors($explainSql, [], 'test_explain');
    
    if ($result['error']) {
        echo "<div style='color: red;'>❌ Error running EXPLAIN PLAN: " . $result['error'] . "</div>";
    } else {
        echo "<div style='color: green;'>✅ EXPLAIN PLAN executed successfully</div>";
        
        // Try to retrieve the plan
        $planSql = "SELECT OPERATION, OPTIONS, OBJECT_NAME FROM PLAN_TABLE WHERE STATEMENT_ID = '$testId'";
        $planResult = getOracleRowsWithErrors($planSql, [], 'test_plan_retrieval');
        
        if ($planResult['error']) {
            echo "<div style='color: red;'>❌ Error retrieving plan: " . $planResult['error'] . "</div>";
        } else {
            echo "<div style='color: green;'>✅ Plan retrieval successful</div>";
            echo "<pre>" . print_r($planResult['rows'], true) . "</pre>";
        }
        
        // Clean up
        $cleanupSql = "DELETE FROM PLAN_TABLE WHERE STATEMENT_ID = '$testId'";
        getOracleRowsWithErrors($cleanupSql, [], 'cleanup');
    }
} catch (Exception $e) {
    echo "<div style='color: red;'>❌ Exception: " . $e->getMessage() . "</div>";
}

// Test 3: Check DBMS_XPLAN access
echo "<h3>3. Testing DBMS_XPLAN access:</h3>";
try {
    $testId = 'XPLAN_TEST_' . uniqid();
    
    // First create a plan
    $explainSql = "EXPLAIN PLAN SET STATEMENT_ID = '$testId' FOR SELECT * FROM DUAL";
    $explainResult = getOracleRowsWithErrors($explainSql, [], 'xplan_test_explain');
    
    if (!$explainResult['error']) {
        // Try DBMS_XPLAN
        $xplanSql = "SELECT * FROM TABLE(DBMS_XPLAN.DISPLAY('PLAN_TABLE', '$testId', 'BASIC'))";
        $xplanResult = getOracleRowsWithErrors($xplanSql, [], 'xplan_test');
        
        if ($xplanResult['error']) {
            echo "<div style='color: orange;'>⚠️ DBMS_XPLAN not accessible: " . $xplanResult['error'] . "</div>";
            echo "<div>Will fall back to direct PLAN_TABLE queries</div>";
        } else {
            echo "<div style='color: green;'>✅ DBMS_XPLAN works!</div>";
            echo "<pre>";
            foreach ($xplanResult['rows'] as $row) {
                echo htmlspecialchars($row['PLAN_TABLE_OUTPUT'] ?? print_r($row, true)) . "\n";
            }
            echo "</pre>";
        }
        
        // Clean up
        $cleanupSql = "DELETE FROM PLAN_TABLE WHERE STATEMENT_ID = '$testId'";
        getOracleRowsWithErrors($cleanupSql, [], 'cleanup');
    }
} catch (Exception $e) {
    echo "<div style='color: red;'>❌ Exception: " . $e->getMessage() . "</div>";
}

echo "<h3>Summary:</h3>";
echo "<p>If all tests pass, the explain plan functionality should work in the SQL interface.</p>";
echo "<p>If PLAN_TABLE is missing, contact your DBA to install it.</p>";
echo "<p>If DBMS_XPLAN fails, the system will fall back to basic plan table queries.</p>";
?>