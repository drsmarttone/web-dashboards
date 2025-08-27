<?php
// simple_test.php - Basic test to isolate the issue

header('Content-Type: application/json');

// Show all errors for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

try {
    echo json_encode([
        'success' => true,
        'message' => 'PHP is working',
        'php_version' => phpversion(),
        'current_directory' => getcwd(),
        'files' => scandir('.'),
        'post_data' => $_POST
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>