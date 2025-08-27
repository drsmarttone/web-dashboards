<?php
/**
 * lu_cerner_codes API - Simplified backend using only SQLite utilities
 * Handles CRUD operations for the lu_cerner_codes table
 */

// Prevent any output before JSON
ini_set('display_errors', 0);
error_reporting(0);

// Clean any previous output
while (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    echo json_encode(['status' => 'options_ok']);
    exit;
}

// Load SQLite utilities only
try {
    require_once 'sqlite_utils.php';
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'SQLite utilities not available: ' . $e->getMessage()]);
    exit;
}

// Get and validate input
$rawInput = file_get_contents('php://input');
if (empty($rawInput)) {
    echo json_encode(['success' => false, 'message' => 'No input received']);
    exit;
}

$input = json_decode($rawInput, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON input']);
    exit;
}

$action = $input['action'] ?? '';

try {
    switch ($action) {
        case 'get_parameters':
            handleGetParameters();
            break;

        case 'add_to_existing':
            handleAddToExisting($input);
            break;

        case 'create_new':
            handleCreateNew($input);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action specified']);
            break;
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}

function handleGetParameters()
{
    try {
        $parameters = getLuCernerParametersSQLite();

        echo json_encode([
            'success' => true,
            'parameters' => $parameters,
            'count' => count($parameters)
        ]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Failed to retrieve parameters: ' . $e->getMessage()]);
    }
}

function handleAddToExisting($input)
{
    $parameter = trim($input['parameter'] ?? '');
    $newCodes = $input['codes'] ?? [];

    if (empty($parameter)) {
        echo json_encode(['success' => false, 'message' => 'Parameter name is required']);
        return;
    }

    if (empty($newCodes) || !is_array($newCodes)) {
        echo json_encode(['success' => false, 'message' => 'At least one code is required']);
        return;
    }

    try {
        $result = addCodesToParameterSQLite($parameter, $newCodes);
        echo json_encode($result);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error adding codes: ' . $e->getMessage()]);
    }
}

function handleCreateNew($input)
{
    $parameter = trim($input['parameter'] ?? '');
    $codes = $input['codes'] ?? [];

    if (empty($parameter)) {
        echo json_encode(['success' => false, 'message' => 'Parameter name is required']);
        return;
    }

    if (empty($codes) || !is_array($codes)) {
        echo json_encode(['success' => false, 'message' => 'At least one code is required']);
        return;
    }

    try {
        $result = createLuCernerParameterSQLite($parameter, $codes);
        echo json_encode($result);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error creating parameter: ' . $e->getMessage()]);
    }
}

// Initialize lu_cerner_codes table on first load
initializeLuCernerCodesTableSQLite();

?>