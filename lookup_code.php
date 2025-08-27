<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

require_once 'oracle_utils.php';

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
$code = $input['code'] ?? '';

if (empty($code)) {
    echo json_encode([
        'success' => false,
        'error' => 'No code provided'
    ]);
    exit;
}

try {
    // Look up the code in the code_value table
    // The table name is constructed as: {code}_value
    // For example, if code is "12345", we look in table "12345_value"
    
    // First, try to determine the table name by finding which code_value table contains this code
    // We'll check common code_value tables or use a pattern
    
    // Method 1: Try direct lookup if we know the pattern
    $sql = "SELECT display_value FROM code_value WHERE code_value = :code";
    
    $result = getMultipleRows($sql, [':code' => $code]);
    
    if (!empty($result)) {
        echo json_encode([
            'success' => true,
            'code' => $code,
            'display_value' => $result[0]['DISPLAY_VALUE']
        ]);
        exit;
    }
    
    // Method 2: If the above doesn't work, try alternative table structures
    // Some systems might have the table named differently
    $alternativeSqls = [
        "SELECT display FROM code_value WHERE code = :code",
        "SELECT description FROM code_value WHERE code_value = :code", 
        "SELECT display_value FROM codes WHERE code_value = :code",
        "SELECT meaning FROM code_value WHERE code_value = :code"
    ];
    
    foreach ($alternativeSqls as $altSql) {
        try {
            $result = getMultipleRows($altSql, [':code' => $code]);
            if (!empty($result)) {
                $displayValue = $result[0][array_keys($result[0])[0]]; // Get first column value
                echo json_encode([
                    'success' => true,
                    'code' => $code,
                    'display_value' => $displayValue
                ]);
                exit;
            }
        } catch (Exception $e) {
            // Continue to next alternative
            continue;
        }
    }
    
    // Method 3: Try dynamic table name based on code prefix
    // This assumes tables are named like "WARD_VALUE", "STATUS_VALUE" etc.
    // We would need more information about your specific table structure
    
    // If no match found
    echo json_encode([
        'success' => false,
        'error' => 'Code not found in lookup tables'
    ]);
    
} catch (Exception $e) {
    error_log("Code lookup error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
?>