<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Only POST requests allowed']);
    exit();
}

// Test 1: Can we get the input?
$rawInput = file_get_contents('php://input');
error_log("Raw input: " . $rawInput);

$input = json_decode($rawInput, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['error' => 'Invalid JSON: ' . json_last_error_msg()]);
    exit();
}

$searchTerm = $input['search_term'] ?? '';
error_log("Search term: " . $searchTerm);

// Test 2: Can we include the oracle utils?
try {
    require_once 'oracle_utils.php';
    error_log("Oracle utils loaded successfully");
} catch (Exception $e) {
    echo json_encode(['error' => 'Failed to load oracle_utils: ' . $e->getMessage()]);
    exit();
}

// Test 3: Can we connect to Oracle?
try {
    $testSql = "SELECT 'Connection OK' as status FROM dual";
    $result = getviasql($testSql);
    error_log("Oracle test result: " . $result);
} catch (Exception $e) {
    echo json_encode(['error' => 'Oracle connection failed: ' . $e->getMessage()]);
    exit();
}

// Test 4: Simple query
try {
    $sql = "SELECT COUNT(*) FROM code_value WHERE UPPER(display) LIKE UPPER(:search) AND ROWNUM <= 10";
    $count = getviasql($sql, [':search' => '%' . $searchTerm . '%']);
    error_log("Found $count records");
    
    echo json_encode([
        'success' => true,
        'search_term' => $searchTerm,
        'count' => $count,
        'message' => 'Basic test passed'
    ]);
    
} catch (Exception $e) {
    echo json_encode(['error' => 'Query failed: ' . $e->getMessage()]);
}
?>