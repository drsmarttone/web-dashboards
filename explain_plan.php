<?php
header('Content-Type: application/json');
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Enable error logging
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/explain_plan.log');
error_reporting(E_ALL);

// Include your existing utilities
require_once 'oracle_utils.php';
require_once 'SQL_utils.php';

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
$sql = $input['sql'] ?? '';

// Validate input
if (empty(trim($sql))) {
    echo json_encode([
        'success' => false,
        'error' => 'Empty SQL query provided',
        'suggestions' => ['Please enter a valid SQL query to explain']
    ]);
    exit;
}

// Clean the SQL
$originalSql = $sql;
$sql = trim($sql);

// Remove any trailing semicolons
$sql = rtrim($sql, ';');

// Pre-process SQL (handles placeholders and segments)
try {
    $processedSql = pre_process_sql($sql);
} catch (Exception $e) {
    $processedSql = $sql; // Use original if processing fails
    error_log("SQL preprocessing failed for explain: " . $e->getMessage());
}

try {
    // Generate execution plan using existing Oracle utilities
    $planResult = generateExecutionPlan($processedSql);
    
    if ($planResult['success']) {
        echo json_encode([
            'success' => true,
            'plan' => $planResult['plan'],
            'summary' => $planResult['summary'],
            'format' => $planResult['format'],
            'originalSql' => $originalSql,
            'processedSql' => $processedSql
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => $planResult['error'],
            'suggestions' => analyzeExplainError($planResult['error'], $originalSql),
            'details' => $planResult['details'] ?? null
        ]);
    }
    
} catch (Exception $e) {
    error_log("Explain plan generation failed: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Failed to generate execution plan: ' . $e->getMessage(),
        'suggestions' => ['Check SQL syntax', 'Verify table names exist', 'Ensure you have necessary permissions']
    ]);
}

/**
 * Generate Oracle execution plan using existing Oracle utilities
 */
function generateExecutionPlan($sql) {
    try {
        // Create a unique statement ID for this explain plan
        $statementId = 'EXPLAIN_' . uniqid();
        
        // Step 1: Clean up any existing explain plan data
        $cleanupSql = "DELETE FROM PLAN_TABLE WHERE STATEMENT_ID = '$statementId'";
        $cleanupResult = getOracleRowsWithErrors($cleanupSql, [], 'cleanup_plan');
        
        // Step 2: Generate the explain plan
        $explainSql = "EXPLAIN PLAN SET STATEMENT_ID = '$statementId' FOR " . $sql;
        $explainResult = getOracleRowsWithErrors($explainSql, [], 'explain_plan');
        
        if ($explainResult['error']) {
            return [
                'success' => false,
                'error' => $explainResult['error'],
                'details' => $explainResult['details'] ?? null
            ];
        }
        
        // Step 3: Try to get formatted plan using DBMS_XPLAN
        $formatted_plan = getFormattedPlan($statementId);
        
        if ($formatted_plan['success']) {
            // Clean up the explain plan data
            getOracleRowsWithErrors($cleanupSql, [], 'cleanup_plan');
            return $formatted_plan;
        }
        
        // Step 4: Fallback - get structured plan data from PLAN_TABLE
        $planSql = "
            SELECT 
                ID,
                PARENT_ID,
                LEVEL - 1 as DEPTH,
                OPERATION,
                OPTIONS,
                OBJECT_NAME,
                OBJECT_TYPE,
                COST,
                CARDINALITY,
                BYTES,
                CPU_COST,
                IO_COST,
                TIME,
                PARTITION_START,
                PARTITION_STOP,
                ACCESS_PREDICATES,
                FILTER_PREDICATES
            FROM PLAN_TABLE
            WHERE STATEMENT_ID = '$statementId'
            START WITH ID = 0
            CONNECT BY PRIOR ID = PARENT_ID
            ORDER SIBLINGS BY ID
        ";
        
        $planResult = getOracleRowsWithErrors($planSql, [], 'get_plan_data');
        
        if ($planResult['error']) {
            return [
                'success' => false,
                'error' => "Failed to retrieve execution plan: " . $planResult['error'],
                'details' => $planResult['details'] ?? null
            ];
        }
        
        // Generate summary statistics
        $summary = generatePlanSummary($planResult['rows']);
        
        // Clean up the explain plan data
        getOracleRowsWithErrors($cleanupSql, [], 'cleanup_plan');
        
        return [
            'success' => true,
            'plan' => $planResult['rows'],
            'summary' => $summary,
            'format' => 'structured'
        ];
        
    } catch (Exception $e) {
        error_log("Exception in generateExecutionPlan: " . $e->getMessage());
        return [
            'success' => false,
            'error' => 'Exception occurred: ' . $e->getMessage()
        ];
    }
}

/**
 * Try to get formatted execution plan using DBMS_XPLAN
 */
function getFormattedPlan($statementId) {
    try {
        // Try DBMS_XPLAN.DISPLAY with BASIC format first (most compatible)
        $planSql = "SELECT PLAN_TABLE_OUTPUT FROM TABLE(DBMS_XPLAN.DISPLAY('PLAN_TABLE', '$statementId', 'BASIC'))";
        
        $result = getOracleRowsWithErrors($planSql, [], 'dbms_xplan_basic');
        
        if (!$result['error'] && !empty($result['rows'])) {
            return [
                'success' => true,
                'plan' => $result['rows'],
                'summary' => ['format' => 'BASIC', 'lines' => count($result['rows'])],
                'format' => 'text'
            ];
        }
        
        // If BASIC doesn't work, fall back to simple EXPLAIN output
        error_log("DBMS_XPLAN failed, falling back to PLAN_TABLE: " . ($result['error'] ?? 'Unknown error'));
        return ['success' => false, 'error' => 'DBMS_XPLAN not accessible'];
        
    } catch (Exception $e) {
        error_log("getFormattedPlan exception: " . $e->getMessage());
        return ['success' => false, 'error' => 'DBMS_XPLAN error: ' . $e->getMessage()];
    }
}

/**
 * Generate summary statistics from execution plan data
 */
function generatePlanSummary($planData) {
    if (empty($planData)) {
        return [
            'total_cost' => 0,
            'max_cost' => 0,
            'cardinality' => 0,
            'bytes' => 0,
            'expensive_operations' => [],
            'step_count' => 0
        ];
    }
    
    $totalCost = 0;
    $totalCardinality = 0;
    $totalBytes = 0;
    $maxCost = 0;
    $expensiveOperations = [];
    
    foreach ($planData as $step) {
        $cost = floatval($step['COST'] ?? 0);
        $cardinality = intval($step['CARDINALITY'] ?? 0);
        $bytes = intval($step['BYTES'] ?? 0);
        
        if ($cost > $totalCost) {
            $totalCost = $cost;
        }
        
        if ($cost > $maxCost) {
            $maxCost = $cost;
        }
        
        // Track expensive operations (cost > 100)
        if ($cost > 100) {
            $expensiveOperations[] = [
                'operation' => ($step['OPERATION'] ?? '') . ' ' . ($step['OPTIONS'] ?? ''),
                'object' => $step['OBJECT_NAME'] ?? '',
                'cost' => $cost
            ];
        }
        
        $totalCardinality += $cardinality;
        $totalBytes += $bytes;
    }
    
    return [
        'total_cost' => $totalCost,
        'max_cost' => $maxCost,
        'cardinality' => $totalCardinality,
        'bytes' => $totalBytes,
        'expensive_operations' => $expensiveOperations,
        'step_count' => count($planData)
    ];
}

/**
 * Analyze explain plan errors and provide suggestions
 */
function analyzeExplainError($error, $sql) {
    $suggestions = [];
    
    // ORA-00942: table or view does not exist
    if (strpos($error, 'ORA-00942') !== false) {
        $suggestions[] = '🔍 Check that all table and view names exist';
        $suggestions[] = '🔒 Verify you have permissions to access all tables';
        $suggestions[] = '📋 Ensure table names are spelled correctly';
        $suggestions[] = '🏢 Try prefixing tables with schema names';
    }
    
    // ORA-00904: invalid identifier
    elseif (strpos($error, 'ORA-00904') !== false) {
        $suggestions[] = '🔤 Check all column names for typos';
        $suggestions[] = '📝 Verify column names exist in the referenced tables';
        $suggestions[] = '📋 Use DESCRIBE table_name to check available columns';
    }
    
    // ORA-00936: missing expression
    elseif (strpos($error, 'ORA-00936') !== false) {
        $suggestions[] = '🔍 Check for incomplete SELECT, WHERE, or JOIN clauses';
        $suggestions[] = '📝 Verify all expressions are complete';
        $suggestions[] = '⚠️ Look for missing column names or values';
    }
    
    // ORA-00933: SQL command not properly ended
    elseif (strpos($error, 'ORA-00933') !== false) {
        $suggestions[] = '🚫 Remove any semicolon from the end of the query';
        $suggestions[] = '📝 Check for proper SQL syntax';
        $suggestions[] = '⚠️ Verify all clauses are correctly formatted';
    }
    
    // Permission errors
    elseif (strpos($error, 'insufficient privileges') !== false || strpos($error, 'ORA-01031') !== false) {
        $suggestions[] = '🔒 You may not have permissions to explain this query';
        $suggestions[] = '👤 Contact your DBA for PLAN_TABLE access';
        $suggestions[] = '📋 Verify you can access all referenced tables';
        $suggestions[] = '⚙️ Check if PLAN_TABLE exists in your schema';
    }
    
    // PLAN_TABLE issues
    elseif (strpos($error, 'PLAN_TABLE') !== false) {
        $suggestions[] = '📋 PLAN_TABLE may not exist or be accessible';
        $suggestions[] = '⚙️ Ask DBA to create PLAN_TABLE: @?/rdbms/admin/utlxplan.sql';
        $suggestions[] = '🔒 Verify you have INSERT/SELECT privileges on PLAN_TABLE';
    }
    
    // DBMS_XPLAN issues
    elseif (strpos($error, 'DBMS_XPLAN') !== false) {
        $suggestions[] = '⚙️ DBMS_XPLAN package may not be available';
        $suggestions[] = '🔒 Check privileges on DBMS_XPLAN package';
        $suggestions[] = '👤 Contact DBA for package access';
    }
    
    // Generic suggestions
    else {
        $suggestions[] = '🔍 Check SQL syntax and spelling';
        $suggestions[] = '✅ Verify all table and column names exist';
        $suggestions[] = '🔒 Ensure you have necessary permissions';
        $suggestions[] = '📋 Try explaining a simpler query first';
        
        // Check for common issues
        if (stripos($sql, ';') !== false) {
            $suggestions[] = '⚠️ Remove semicolon from the end of the query';
        }
    }
    
    return $suggestions;
}

/**
 * Check if PLAN_TABLE exists and is accessible
 */
function checkPlanTableAccess() {
    try {
        $checkSql = "SELECT COUNT(*) FROM USER_TABLES WHERE TABLE_NAME = 'PLAN_TABLE'";
        $result = getOracleRowsWithErrors($checkSql, [], 'check_plan_table');
        
        if ($result['error']) {
            return false;
        }
        
        return !empty($result['rows']) && intval($result['rows'][0]['COUNT(*)']) > 0;
    } catch (Exception $e) {
        return false;
    }
}

?>