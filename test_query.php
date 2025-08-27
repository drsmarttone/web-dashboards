<?php
// test_query.php - Working version based on your debug output

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// Show errors for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

/**
 * Determine if a parameter is likely a lab parameter vs ward name
 */
function isLabParameter($parameter) {
    // Common lab parameters (case insensitive)
    $lab_parameters = [
        'sodium', 'potassium', 'chloride', 'urea', 'creatinine', 'glucose', 'albumin', 'protein',
        'bilirubin', 'alt', 'ast', 'alp', 'ggt', 'ldh', 'ck', 'troponin', 'bnp', 'ntprobnp',
        'hemoglobin', 'hematocrit', 'wbc', 'rbc', 'platelets', 'neutrophils', 'lymphocytes',
        'calcium', 'phosphate', 'magnesium', 'iron', 'ferritin', 'transferrin', 'b12', 'folate',
        'tsh', 'ft4', 'ft3', 'cortisol', 'insulin', 'hba1c', 'cholesterol', 'triglycerides',
        'hdl', 'ldl', 'aptt', 'pt', 'inr', 'fibrinogen', 'd-dimer', 'lactate', 'ph', 'pco2',
        'po2', 'bicarbonate', 'base_excess', 'oxygen_saturation', 'fio2', 'crp', 'esr',
        'procalcitonin', 'psa', 'cea', 'ca125', 'ca153', 'ca199', 'afp', 'beta_hcg',
        'vitamin_d', 'pth', 'renin', 'aldosterone', 'acth', 'gh', 'prolactin', 'testosterone',
        'estradiol', 'progesterone', 'dheas', 'igf1', 'amylase', 'lipase', 'cpk', 'myoglobin'
    ];
    
    // Common ward/location terms
    $ward_keywords = [
        'ward', 'unit', 'department', 'bay', 'room', 'bed', 'wing', 'floor', 'level',
        'icu', 'intensive', 'care', 'emergency', 'ed', 'a&e', 'theatre', 'recovery',
        'damson', 'beech', 'cedar', 'larch', 'rainbow', 'willow', 'oak', 'pine',
        'medical', 'surgical', 'cardiac', 'respiratory', 'renal', 'oncology', 'pediatric',
        'maternity', 'nicu', 'picu', 'hdu', 'ccu', 'coronary', 'stroke', 'trauma'
    ];
    
    $parameter_lower = strtolower($parameter);
    
    // Check if it's a known lab parameter
    if (in_array($parameter_lower, $lab_parameters)) {
        error_log("DETECTED LAB PARAMETER: $parameter");
        return true;
    }
    
    // Check if it contains ward-like keywords
    foreach ($ward_keywords as $keyword) {
        if (strpos($parameter_lower, $keyword) !== false) {
            error_log("DETECTED WARD PARAMETER: $parameter (contains '$keyword')");
            return false;
        }
    }
    
    // Default: if we're not sure, assume it's a lab parameter
    error_log("UNKNOWN PARAMETER: $parameter (defaulting to lab parameter)");
    return true;
}

/**
 * Get database connection (matching your working path)
 */
function getDatabaseConnection() {
    // Based on your debug output, use the working path
    $db_path = '../sqlite/dashboard.db';
    
    if (!file_exists($db_path)) {
        error_log("Database not found at: $db_path");
        throw new Exception("Database not found at: $db_path");
    }
    
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    return $db;
}

try {
    // Basic validation
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Only POST requests allowed');
    }

    if (!isset($_POST['action'])) {
        throw new Exception('No action specified');
    }

    $action = $_POST['action'];

    if (!isset($_POST['sql']) || empty(trim($_POST['sql']))) {
        throw new Exception('No SQL query provided');
    }

    // Include your existing files
    require_once 'oracle_utils.php';
    require_once 'SQL_utils.php';

    $raw_sql = trim($_POST['sql']);

    if ($action === 'resolve_placeholders') {
        // Just resolve placeholders and return the processed SQL
        $processed_sql = resolveCodePlaceholders($raw_sql);
        
        echo json_encode([
            'success' => true,
            'processed_sql' => $processed_sql,
            'original_sql' => $raw_sql
        ], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'test_query') {
        // Full query execution
        $processed_sql = resolveCodePlaceholders($raw_sql);
        
        // Only add row limit if the query doesn't already have proper filtering
        if (!stripos($processed_sql, 'ROWNUM') && 
            !stripos($processed_sql, 'WITH rawdata AS') && 
            !preg_match('/ORDER BY.*DESC/i', $processed_sql)) {
            
            $processed_sql = rtrim($processed_sql, ';');
            if (stripos($processed_sql, 'WHERE') !== false) {
                $processed_sql = preg_replace('/WHERE\s+/', 'WHERE ROWNUM <= 10 AND ', $processed_sql, 1);
            } else {
                $processed_sql .= ' WHERE ROWNUM <= 10';
            }
        }

        // Execute using your existing function
        $start_time = microtime(true);
        $rows = getMultipleRows($processed_sql, []);
        $execution_time = round((microtime(true) - $start_time) * 1000, 2);

        // Check for Oracle errors using your global variables
        $oracle_error = isset($GLOBALS['oracle_query_error']) ? $GLOBALS['oracle_query_error'] : null;

        error_log("Final SQL after processing: " . $processed_sql);
        error_log("Query execution time: " . $execution_time . "ms");
        error_log("Row count returned: " . count($rows));
        if ($oracle_error) {
            error_log("Oracle error: " . $oracle_error);
        }

        // Return response
        echo json_encode([
            'success' => empty($oracle_error),
            'rows' => $rows,
            'row_count' => count($rows),
            'execution_time_ms' => $execution_time,
            'processed_sql' => $processed_sql,
            'original_sql' => $raw_sql,
            'error' => $oracle_error,
            'columns' => !empty($rows) ? array_keys($rows[0]) : []
        ], JSON_PRETTY_PRINT);
        exit;
    }

    throw new Exception('Invalid action: ' . $action);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ], JSON_PRETTY_PRINT);
}

/**
 * Resolve lab code and ward code placeholders in SQL
 * Based on your working debug output
 */
function resolveCodePlaceholders($sql) {
    error_log("=== STARTING PLACEHOLDER RESOLUTION ===");
    error_log("Input SQL: " . substr($sql, 0, 300) . "...");
    
    // Validate input
    if (empty($sql) || !is_string($sql)) {
        error_log("ERROR: Invalid SQL input");
        return $sql;
    }
    
    try {
        $db = getDatabaseConnection();
        error_log("✅ Database connection successful");
    } catch (Exception $e) {
        error_log("❌ Database connection failed: " . $e->getMessage());
        return $sql;
    }
    
    // Find all [WORD_CODES] placeholders
    $codes_pattern = '/\[([A-Z_]+)_CODES\]/';
    if (preg_match_all($codes_pattern, $sql, $matches)) {
        error_log("Found " . count($matches[0]) . " placeholders: " . implode(', ', $matches[0]));
        
        for ($i = 0; $i < count($matches[0]); $i++) {
            $full_match = $matches[0][$i];       // e.g., "[SODIUM_CODES]"
            $parameter_part = $matches[1][$i];   // e.g., "SODIUM"
            
            error_log("Processing: $full_match (parameter: $parameter_part)");
            
            // Determine if this is likely a lab parameter or ward name
            $isLikelyLabParameter = isLabParameter($parameter_part);
            error_log("Parameter type: " . ($isLikelyLabParameter ? "LAB" : "WARD"));
            
            $replacement = null;
            
            if ($isLikelyLabParameter) {
                // Try lab codes first
                try {
                    $stmt = $db->prepare("SELECT codes FROM lu_cerner_codes WHERE LOWER(parameter) = LOWER(?)");
                    $stmt->execute([$parameter_part]);
                    $result = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($result && !empty($result['codes'])) {
                        $replacement = $result['codes'];
                        error_log("✅ Found lab codes for $parameter_part: $replacement");
                    } else {
                        error_log("No lab codes found for $parameter_part, trying ward codes...");
                        // Try ward codes as fallback
                        $search_pattern = '%' . $parameter_part . '%';
                        $stmt = $db->prepare("SELECT code FROM lu_ward_codes WHERE LOWER(ward) LIKE LOWER(?)");
                        $stmt->execute([$search_pattern]);
                        $ward_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        if (!empty($ward_results)) {
                            $codes = array_column($ward_results, 'code');
                            $replacement = implode(',', $codes);
                            error_log("✅ Found ward codes for $parameter_part: $replacement");
                        }
                    }
                } catch (PDOException $e) {
                    error_log("❌ Database error for lab lookup: " . $e->getMessage());
                }
            } else {
                // Try ward codes first
                try {
                    $search_pattern = '%' . $parameter_part . '%';
                    $stmt = $db->prepare("SELECT code FROM lu_ward_codes WHERE LOWER(ward) LIKE LOWER(?)");
                    $stmt->execute([$search_pattern]);
                    $ward_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    if (!empty($ward_results)) {
                        $codes = array_column($ward_results, 'code');
                        $replacement = implode(',', $codes);
                        error_log("✅ Found ward codes for $parameter_part: $replacement");
                    } else {
                        error_log("No ward codes found for $parameter_part, trying lab codes...");
                        // Try lab codes as fallback
                        $stmt = $db->prepare("SELECT codes FROM lu_cerner_codes WHERE LOWER(parameter) = LOWER(?)");
                        $stmt->execute([$parameter_part]);
                        $result = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($result && !empty($result['codes'])) {
                            $replacement = $result['codes'];
                            error_log("✅ Found lab codes for $parameter_part: $replacement");
                        }
                    }
                } catch (PDOException $e) {
                    error_log("❌ Database error for ward lookup: " . $e->getMessage());
                }
            }
            
            // Apply replacement
            if ($replacement !== null) {
                $sql = str_replace($full_match, $replacement, $sql);
                error_log("✅ Replaced $full_match with: $replacement");
            } else {
                $comment = "/* NO CODES FOUND FOR $parameter_part */";
                $sql = str_replace($full_match, $comment, $sql);
                error_log("❌ No codes found for $parameter_part");
            }
        }
    } else {
        error_log("No CODE placeholders found in SQL");
    }
    
    error_log("=== PLACEHOLDER RESOLUTION COMPLETE ===");
    error_log("Final SQL: " . substr($sql, 0, 300) . "...");
    
    return $sql;
}
?>