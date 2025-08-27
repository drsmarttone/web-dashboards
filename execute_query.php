<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors in output
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/sql_interface_errors.log');

// Include your existing utilities
require_once 'oracle_utils.php';
require_once 'SQL_utils.php';

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// Check if this is an explain plan request
$explainMode = $input['explain_mode'] ?? false;

if ($explainMode) {
    handleExplainPlan($input);
    exit;
}

// Handle regular query execution
handleRegularQuery($input);

function handleExplainPlan($input) {
    $sql = $input['sql'] ?? '';
    
    if (empty(trim($sql))) {
        echo json_encode([
            'success' => false,
            'error' => 'Empty SQL query provided',
            'suggestions' => ['Please enter a valid SQL query to explain']
        ]);
        return;
    }
    
    // Clean the SQL
    $sql = trim($sql);
    $sql = rtrim($sql, ';'); // Remove trailing semicolon
    
    try {
        // Pre-process SQL (handle placeholders)
        $processedSql = pre_process_sql($sql);
        
        // Connect to Oracle
        $conn = connectToOracle('dashboard');
        if (!$conn) {
            throw new Exception('Failed to connect to Oracle database');
        }
        
        // Step 1: Run EXPLAIN PLAN
        $explainSql = "EXPLAIN PLAN FOR " . $processedSql;
        
        error_log("Executing explain plan: " . $explainSql);
        
        $explainResult = getOracleRowsWithErrors($explainSql, [], 'explain_plan', $conn);
        
        if ($explainResult['error']) {
            throw new Exception($explainResult['error']);
        }
        
        // Step 2: Get the plan using DBMS_XPLAN
        $planSql = "SELECT * FROM TABLE(DBMS_XPLAN.DISPLAY())";
        
        error_log("Getting plan output: " . $planSql);
        
        $planResult = getOracleRowsWithErrors($planSql, [], 'get_plan', $conn);
        
        if ($planResult['error']) {
            throw new Exception('Failed to retrieve execution plan: ' . $planResult['error']);
        }
        
        // Disconnect
        disconnect(null, $conn);
        
        echo json_encode([
            'success' => true,
            'plan' => $planResult['rows'],
            'format' => 'text',
            'summary' => [
                'total_cost' => 'See plan details',
                'cardinality' => count($planResult['rows']) . ' plan lines'
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Explain plan error: " . $e->getMessage());
        
        // Try to provide helpful suggestions based on the error
        $suggestions = [];
        $errorMsg = $e->getMessage();
        
        if (strpos($errorMsg, 'ORA-00942') !== false) {
            $suggestions = [
                'Check that the table or view name is correct',
                'Verify you have permissions to access this table',
                'Try prefixing the table with its schema name'
            ];
        } elseif (strpos($errorMsg, 'ORA-00904') !== false) {
            $suggestions = [
                'Check column names for typos',
                'Verify the column exists in the table',
                'Use DESCRIBE table_name to see available columns'
            ];
        } elseif (strpos($errorMsg, 'plan_table') !== false || strpos($errorMsg, 'PLAN_TABLE') !== false) {
            $suggestions = [
                'PLAN_TABLE may not exist or be accessible',
                'Contact your DBA to ensure PLAN_TABLE is available',
                'You may not have permissions to use EXPLAIN PLAN'
            ];
        } else {
            $suggestions = [
                'Check SQL syntax and spelling',
                'Verify table and column names',
                'Ensure you have proper database permissions'
            ];
        }
        
        echo json_encode([
            'success' => false,
            'error' => $errorMsg,
            'suggestions' => $suggestions
        ]);
    }
}

function handleRegularQuery($input) {
    $sql = $input['sql'] ?? '';
    $rowLimit = $input['rowLimit'] ?? 100;
    $timeout = $input['timeout'] ?? 120;

    // Convert timeout to milliseconds
    $timeoutMs = $timeout * 1000;

    // Validate input
    if (empty(trim($sql))) {
        echo json_encode([
            'success' => false,
            'error' => 'Empty SQL query provided',
            'suggestions' => ['Please enter a valid SQL query'],
            'details' => null
        ]);
        return;
    }

    // Clean and process the SQL
    $originalSql = $sql;
    $sql = trim($sql);

    // Remove any existing ROWNUM or FETCH FIRST clauses to apply our own limit
    $sql = preg_replace('/\s+WHERE\s+ROWNUM\s*<=?\s*\d+/i', '', $sql);
    $sql = preg_replace('/\s+FETCH\s+FIRST\s+\d+\s+ROWS?\s+ONLY/i', '', $sql);

    // Apply row limit for SELECT queries
    if (stripos($sql, 'SELECT') === 0) {
        // Check if it already has WHERE clause
        if (stripos($sql, 'WHERE') !== false) {
            // Add ROWNUM condition to existing WHERE
            $sql = preg_replace('/(WHERE\s+)/i', '$1ROWNUM <= ' . $rowLimit . ' AND ', $sql, 1);
        } else {
            // Add WHERE clause with ROWNUM
            // Find the position after FROM clause
            if (preg_match('/FROM\s+[^\s]+(\s+[A-Za-z]+)?/i', $sql, $matches, PREG_OFFSET_CAPTURE)) {
                $insertPos = $matches[0][1] + strlen($matches[0][0]);
                $sql = substr($sql, 0, $insertPos) . ' WHERE ROWNUM <= ' . $rowLimit . ' ' . substr($sql, $insertPos);
            }
        }
    }

    // Pre-process SQL (handles placeholders and segments)
    try {
        $processedSql = pre_process_sql($sql);
    } catch (Exception $e) {
        $processedSql = $sql; // Use original if processing fails
        error_log("SQL preprocessing failed: " . $e->getMessage());
    }

    // Execute query with timeout and detailed error handling
    $result = getOracleRowsWithErrors(
        $processedSql,
        [],
        'web_query',
        null,
        $timeoutMs
    );

    // Analyze errors and provide suggestions
    $suggestions = [];
    $errorDetails = null;

    if ($result['error']) {
        $errorMsg = $result['error'];
        $suggestions = analyzeError($errorMsg, $originalSql);
        
        // Extract detailed error information if available
        if (isset($result['details']) && is_array($result['details'])) {
            $errorDetails = $result['details'];
            
            // Add SQL snippet context if we have offset information
            if (isset($errorDetails['offset']) && is_numeric($errorDetails['offset'])) {
                $offset = (int)$errorDetails['offset'];
                $contextLength = 100; // Characters before and after error
                $start = max(0, $offset - $contextLength);
                $length = min(strlen($processedSql), $contextLength * 2);
                $snippet = substr($processedSql, $start, $length);
                
                // Add error position marker
                $markerPos = $offset - $start;
                if ($markerPos >= 0 && $markerPos < strlen($snippet)) {
                    $snippet = substr($snippet, 0, $markerPos) . ' <<<ERROR>>> ' . substr($snippet, $markerPos);
                }
                
                $errorDetails['snippet'] = $snippet;
                $errorDetails['original_sql'] = $originalSql;
                $errorDetails['processed_sql'] = $processedSql;
            }
        }
    }

    // Prepare response with enhanced error information
    $response = [
        'success' => empty($result['error']),
        'rows' => $result['rows'],
        'rowCount' => count($result['rows']),
        'error' => $result['error'],
        'details' => $errorDetails,
        'suggestions' => $suggestions,
        'executedSql' => $processedSql, // For debugging
        'originalSql' => $originalSql    // For debugging
    ];

    echo json_encode($response);
}

/**
 * Enhanced error analysis with more detailed Oracle error handling
 */
function analyzeError($error, $sql) {
    $suggestions = [];
    
    // ORA-00942: table or view does not exist
    if (strpos($error, 'ORA-00942') !== false) {
        $suggestions[] = '🔍 Check that the table or view name is correct and properly spelled';
        $suggestions[] = '🔒 Verify you have permissions to access this table';
        $suggestions[] = '📋 Try prefixing the table with its schema name (e.g., SCHEMA.TABLE)';
        $suggestions[] = '💡 Use "DESCRIBE table_name" to verify the table exists';
        
        // Try to extract table names and suggest checking them
        if (preg_match_all('/FROM\s+([A-Za-z0-9_\.]+)/i', $sql, $matches)) {
            foreach ($matches[1] as $table) {
                $suggestions[] = "📊 Verify table exists: $table";
            }
        }
    }
    
    // ORA-00904: invalid identifier
    elseif (strpos($error, 'ORA-00904') !== false) {
        $suggestions[] = '🔤 Check column names for typos';
        $suggestions[] = '📝 Column names are case-sensitive if quoted';
        $suggestions[] = '✅ Verify the column exists in the table';
        $suggestions[] = '📋 Use "DESCRIBE table_name" to see available columns';
        
        // Extract the invalid identifier if possible
        if (preg_match('/"([^"]+)"/', $error, $matches)) {
            $suggestions[] = "❌ Invalid column or identifier: {$matches[1]}";
        }
    }
    
    // ORA-00936: missing expression
    elseif (strpos($error, 'ORA-00936') !== false) {
        $suggestions[] = '🔍 Check for incomplete WHERE, SELECT, or JOIN clauses';
        $suggestions[] = '📝 Verify all commas are in the right places';
        $suggestions[] = '👀 Look for empty parentheses or missing values';
        $suggestions[] = '⚠️ Check for trailing commas in SELECT lists';
    }
    
    // ORA-00933: SQL command not properly ended
    elseif (strpos($error, 'ORA-00933') !== false) {
        $suggestions[] = '🚫 Remove any semicolon at the end of the query';
        $suggestions[] = '🔍 Check for invalid keywords or syntax';
        $suggestions[] = '📋 Ensure proper use of ORDER BY, GROUP BY clauses';
        $suggestions[] = '⚠️ Look for misplaced parentheses';
    }
    
    // ORA-01722: invalid number
    elseif (strpos($error, 'ORA-01722') !== false) {
        $suggestions[] = '🔢 Check that numeric comparisons use numeric values';
        $suggestions[] = '📅 Verify date formats if comparing dates';
        $suggestions[] = '🔧 Use TO_NUMBER() for string to number conversions';
        $suggestions[] = '📝 Use single quotes for string literals, not for numbers';
        $suggestions[] = '⚠️ Check for non-numeric characters in numeric fields';
    }
    
    // ORA-00918: column ambiguously defined
    elseif (strpos($error, 'ORA-00918') !== false) {
        $suggestions[] = '🏷️ Use table aliases to qualify column names in joins';
        $suggestions[] = '📋 Example: SELECT t1.column FROM table1 t1 JOIN table2 t2';
        $suggestions[] = '✅ Ensure unique column names or use aliases';
        $suggestions[] = '🔍 Check for duplicate column names in SELECT list';
    }
    
    // ORA-01843: not a valid month
    elseif (strpos($error, 'ORA-01843') !== false) {
        $suggestions[] = '📅 Use TO_DATE() function with proper format';
        $suggestions[] = "📋 Example: TO_DATE('2024-01-15', 'YYYY-MM-DD')";
        $suggestions[] = '✅ Check date format matches the actual data';
        $suggestions[] = '📝 Verify month values are between 01-12';
    }
    
    // ORA-00907: missing right parenthesis
    elseif (strpos($error, 'ORA-00907') !== false) {
        $suggestions[] = '🔍 Count opening and closing parentheses';
        $suggestions[] = '📝 Check for missing commas in column lists';
        $suggestions[] = '✅ Verify proper syntax in subqueries';
        $suggestions[] = '⚠️ Look for unmatched parentheses in expressions';
    }
    
    // ORA-01795: maximum number of expressions in a list is 1000
    elseif (strpos($error, 'ORA-01795') !== false) {
        $suggestions[] = '📊 Break up IN clause into multiple smaller sets';
        $suggestions[] = '💾 Consider using a temporary table or subquery';
        $suggestions[] = '🔄 Use OR conditions for multiple IN clauses';
        $suggestions[] = '⚡ Use EXISTS instead of large IN lists for better performance';
    }
    
    // ORA-00001: unique constraint violated
    elseif (strpos($error, 'ORA-00001') !== false) {
        $suggestions[] = '🔒 Check for duplicate values in unique/primary key columns';
        $suggestions[] = '🔄 Use MERGE statement for insert/update operations';
        $suggestions[] = '✅ Verify the data you are trying to insert';
        $suggestions[] = '🔍 Check existing data for conflicts';
    }
    
    // ORA-02291: integrity constraint violated - parent key not found
    elseif (strpos($error, 'ORA-02291') !== false) {
        $suggestions[] = '🔗 Ensure parent record exists before inserting child record';
        $suggestions[] = '🔍 Check foreign key relationships';
        $suggestions[] = '✅ Verify referenced values exist in parent table';
        $suggestions[] = '📋 Check referential integrity constraints';
    }
    
    // ORA-12154: TNS:could not resolve the connect identifier
    elseif (strpos($error, 'ORA-12154') !== false) {
        $suggestions[] = '🌐 Database connection issue - contact administrator';
        $suggestions[] = '⚙️ Check database service name configuration';
        $suggestions[] = '🔧 Verify TNS configuration';
    }
    
    // Timeout error
    elseif (strpos($error, 'timeout') !== false || strpos($error, 'Timeout') !== false) {
        $suggestions[] = '⏱️ Query took too long to execute';
        $suggestions[] = '🔍 Try adding more specific WHERE conditions';
        $suggestions[] = '📊 Consider adding indexes on filtered columns';
        $suggestions[] = '📉 Reduce the number of rows being processed';
        $suggestions[] = '⚙️ Increase the timeout value if needed';
        $suggestions[] = '⚡ Optimize query performance with better joins';
    }
    
    // Generic syntax error suggestions
    else {
        $suggestions[] = '🔍 Check SQL syntax near the error location';
        $suggestions[] = '✅ Verify table and column names are correct';
        $suggestions[] = '📝 Ensure all keywords are spelled correctly';
        $suggestions[] = '🚫 Remove any trailing semicolons';
        
        // Check for common typos
        if (stripos($sql, 'FORM ') !== false) {
            $suggestions[] = '⚠️ Possible typo: "FORM" should be "FROM"';
        }
        if (stripos($sql, 'WEHRE') !== false) {
            $suggestions[] = '⚠️ Possible typo: "WEHRE" should be "WHERE"';
        }
        if (stripos($sql, 'SELCT') !== false || stripos($sql, 'SLECT') !== false) {
            $suggestions[] = '⚠️ Possible typo in "SELECT" keyword';
        }
        if (stripos($sql, 'GROPU BY') !== false) {
            $suggestions[] = '⚠️ Possible typo: "GROPU BY" should be "GROUP BY"';
        }
        if (stripos($sql, 'OERDER BY') !== false) {
            $suggestions[] = '⚠️ Possible typo: "OERDER BY" should be "ORDER BY"';
        }
    }
    
    return $suggestions;
}
?>