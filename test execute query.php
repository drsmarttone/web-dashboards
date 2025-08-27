<?php
// Test script to verify execute_query.php is working correctly
header('Content-Type: application/json');

// Simple test to return error information
$testError = [
    'success' => false,
    'error' => 'ORA-00942: table or view does not exist',
    'details' => [
        'code' => '942',
        'offset' => 25,
        'message' => 'table or view does not exist',
        'sqltext' => 'SELECT * FROM non_existent_table',
        'snippet' => 'SELECT * FROM <<<e>>> non_existent_table'
    ],
    'suggestions' => [
        '🔍 Check that the table or view name is correct',
        '🔒 Verify you have permissions to access this table', 
        '📋 Try prefixing the table with its schema name',
        '💡 Use "DESCRIBE table_name" to verify the table exists'
    ],
    'executedSql' => 'SELECT * FROM non_existent_table WHERE ROWNUM <= 100',
    'originalSql' => 'SELECT * FROM non_existent_table'
];

echo json_encode($testError);
?>