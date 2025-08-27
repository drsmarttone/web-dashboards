<?php
/**
 * Targeted Fix Script - Working with ../sqlite/dashboard.db structure
 * 
 * Save this as 'debug_500_errors.php' and run it in your browser
 */

// Enable detailed error reporting
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/debug_500.log');
error_reporting(E_ALL);

echo "<h1>500 Error Diagnostic Tool</h1>";
echo "<style>
.success { background: #d4edda; color: #155724; padding: 10px; margin: 5px 0; border-radius: 4px; }
.error { background: #f8d7da; color: #721c24; padding: 10px; margin: 5px 0; border-radius: 4px; }
.warning { background: #fff3cd; color: #856404; padding: 10px; margin: 5px 0; border-radius: 4px; }
.info { background: #d1ecf1; color: #0c5460; padding: 10px; margin: 5px 0; border-radius: 4px; }
pre { background: #f8f9fa; padding: 10px; border-radius: 4px; font-size: 12px; }
</style>";

echo "<h2>Step 1: File Structure Check</h2>";

// Check current directory and expected database location
$currentDir = __DIR__;
$expectedDbPath = $currentDir . '/../sqlite/dashboard.db';
$sqliteUtilsPath = $currentDir . '/sqlite_utils.php';

echo "<div class='info'>";
echo "<strong>Current directory:</strong> $currentDir<br>";
echo "<strong>Expected database path:</strong> $expectedDbPath<br>";
echo "<strong>Resolved database path:</strong> " . realpath(dirname($expectedDbPath)) . "/dashboard.db<br>";
echo "</div>";

// Check if sqlite_utils.php exists
if (file_exists($sqliteUtilsPath)) {
    echo "<div class='success'>✅ sqlite_utils.php found</div>";
} else {
    echo "<div class='error'>❌ sqlite_utils.php not found at: $sqliteUtilsPath</div>";
    exit;
}

// Check if database directory exists
$dbDir = dirname($expectedDbPath);
if (is_dir($dbDir)) {
    echo "<div class='success'>✅ Database directory exists: $dbDir</div>";
} else {
    echo "<div class='error'>❌ Database directory missing: $dbDir</div>";
    exit;
}

// Check if database file exists
if (file_exists($expectedDbPath)) {
    $size = filesize($expectedDbPath);
    echo "<div class='success'>✅ Database file exists (" . number_format($size) . " bytes)</div>";
} else {
    echo "<div class='error'>❌ Database file missing: $expectedDbPath</div>";
    exit;
}

echo "<h2>Step 2: Load sqlite_utils.php and Test Functions</h2>";

// Load sqlite_utils.php and capture any errors
ob_start();
$loadError = false;
try {
    require_once $sqliteUtilsPath;
    echo "<div class='success'>✅ sqlite_utils.php loaded successfully</div>";
} catch (Exception $e) {
    $loadError = true;
    echo "<div class='error'>❌ Error loading sqlite_utils.php: " . $e->getMessage() . "</div>";
} catch (ParseError $e) {
    $loadError = true;
    echo "<div class='error'>❌ Parse error in sqlite_utils.php: " . $e->getMessage() . "</div>";
} catch (Error $e) {
    $loadError = true;
    echo "<div class='error'>❌ Fatal error in sqlite_utils.php: " . $e->getMessage() . "</div>";
}
$loadOutput = ob_get_clean();
echo $loadOutput;

if ($loadError) {
    echo "<div class='error'>Cannot proceed due to sqlite_utils.php loading errors</div>";
    exit;
}

echo "<h2>Step 3: Test Required Functions</h2>";

$requiredFunctions = [
    'connectToSQLite' => 'Core database connection',
    'getMultipleRowsSQLite' => 'Query multiple rows',
    'getScalarValueSQLite' => 'Get single scalar value',
    'executeSQLite' => 'Execute SQL statements',
    'insertRecordSQLite' => 'Insert records',
    'updateRecordsSQLite' => 'Update records',
    'getLuCernerParametersSQLite' => 'Get lu_cerner_codes parameters',
    'addCodesToParameterSQLite' => 'Add codes to parameter',
    'createLuCernerParameterSQLite' => 'Create new parameter',
    'initializeLuCernerCodesTableSQLite' => 'Initialize lu_cerner_codes table'
];

$missingFunctions = [];
foreach ($requiredFunctions as $func => $desc) {
    if (function_exists($func)) {
        echo "<div class='success'>✅ $func - $desc</div>";
    } else {
        echo "<div class='error'>❌ $func - $desc - MISSING!</div>";
        $missingFunctions[] = $func;
    }
}

if (!empty($missingFunctions)) {
    echo "<div class='warning'>";
    echo "<strong>Missing Functions Found!</strong><br>";
    echo "These functions are missing from sqlite_utils.php and must be added:<br>";
    echo "<ul>";
    foreach ($missingFunctions as $func) {
        echo "<li>$func</li>";
    }
    echo "</ul>";
    echo "</div>";
}

echo "<h2>Step 4: Test Database Connection</h2>";

if (function_exists('connectToSQLite')) {
    try {
        $pdo = connectToSQLite();
        echo "<div class='success'>✅ Database connection successful</div>";

        // Test basic query
        $version = $pdo->query('SELECT sqlite_version()')->fetchColumn();
        echo "<div class='info'>SQLite version: $version</div>";

        // Check tables
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        echo "<div class='info'>Tables found: " . implode(', ', $tables) . "</div>";

        // Check lu_cerner_codes table specifically
        if (in_array('lu_cerner_codes', $tables)) {
            $count = $pdo->query("SELECT COUNT(*) FROM lu_cerner_codes")->fetchColumn();
            echo "<div class='success'>✅ lu_cerner_codes table has $count records</div>";
        } else {
            echo "<div class='error'>❌ lu_cerner_codes table missing</div>";
        }

    } catch (Exception $e) {
        echo "<div class='error'>❌ Database connection failed: " . $e->getMessage() . "</div>";
    }
} else {
    echo "<div class='error'>❌ connectToSQLite function missing - cannot test database</div>";
}

echo "<h2>Step 5: Direct API Testing</h2>";

// Test lu_cerner_codes_api.php by simulating request
if (function_exists('getLuCernerParametersSQLite')) {
    echo "<h3>Testing lu_cerner_codes API logic</h3>";
    try {
        $parameters = getLuCernerParametersSQLite();
        $testResult = [
            'success' => true,
            'parameters' => $parameters,
            'count' => count($parameters)
        ];
        echo "<div class='success'>✅ getLuCernerParametersSQLite works - returned " . count($parameters) . " parameters</div>";

        if (count($parameters) > 0) {
            echo "<div class='info'>Sample parameter: " . $parameters[0]['parameter'] . "</div>";
        }
    } catch (Exception $e) {
        echo "<div class='error'>❌ getLuCernerParametersSQLite failed: " . $e->getMessage() . "</div>";
    }
} else {
    echo "<div class='error'>❌ Cannot test lu_cerner_codes API - getLuCernerParametersSQLite function missing</div>";
}

// Test dashboard API logic  
if (function_exists('getMultipleRowsSQLite')) {
    echo "<h3>Testing dashboard API logic</h3>";
    try {
        $dashboards = getMultipleRowsSQLite("SELECT id, title FROM dashboards WHERE active = 1 ORDER BY title", []);
        echo "<div class='success'>✅ Dashboard query works - found " . count($dashboards) . " dashboards</div>";

        if (count($dashboards) > 0) {
            echo "<div class='info'>Sample dashboard: " . $dashboards[0]['title'] . "</div>";
        }
    } catch (Exception $e) {
        echo "<div class='error'>❌ Dashboard query failed: " . $e->getMessage() . "</div>";
    }
} else {
    echo "<div class='error'>❌ Cannot test dashboard API - getMultipleRowsSQLite function missing</div>";
}

echo "<h2>Step 6: Check PHP Error Logs</h2>";

$errorLogPath = $currentDir . '/debug_500.log';
if (file_exists($errorLogPath)) {
    $logContent = file_get_contents($errorLogPath);
    if (!empty($logContent)) {
        echo "<div class='warning'>";
        echo "<strong>Error log content:</strong><br>";
        echo "<pre>" . htmlspecialchars($logContent) . "</pre>";
        echo "</div>";
    } else {
        echo "<div class='info'>Error log file exists but is empty</div>";
    }
} else {
    echo "<div class='info'>No error log file created during this test</div>";
}

echo "<h2>Diagnosis Summary</h2>";

if (empty($missingFunctions)) {
    echo "<div class='success'>";
    echo "<strong>All required functions are present!</strong><br>";
    echo "The 500 errors are likely caused by runtime errors, not missing functions.<br>";
    echo "Check your web server error logs for specific PHP errors when the APIs are called.";
    echo "</div>";
} else {
    echo "<div class='error'>";
    echo "<strong>Missing Functions Detected!</strong><br>";
    echo "You need to add these " . count($missingFunctions) . " functions to sqlite_utils.php:<br>";
    foreach ($missingFunctions as $func) {
        echo "- $func<br>";
    }
    echo "</div>";
}

echo "<h2>Next Steps</h2>";
echo "<div class='info'>";
echo "<ol>";
echo "<li>If functions are missing: Add them from the provided artifact to sqlite_utils.php</li>";
echo "<li>Check your web server error logs (Apache error.log, nginx error.log, etc.)</li>";
echo "<li>Test APIs manually with curl commands shown below</li>";
echo "<li>If still failing, check file permissions on the sqlite directory</li>";
echo "</ol>";
echo "</div>";

$baseUrl = 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']);
echo "<h3>Manual Test Commands</h3>";
echo "<pre>";
echo "# Test lu_cerner_codes API:\n";
echo "curl -X POST $baseUrl/lu_cerner_codes_api.php \\\n";
echo "  -H 'Content-Type: application/json' \\\n";
echo "  -d '{\"action\":\"get_parameters\"}'\n\n";

echo "# Test dashboard API:\n";
echo "curl -X POST $baseUrl/dashboard_api.php \\\n";
echo "  -H 'Content-Type: application/json' \\\n";
echo "  -d '{\"action\":\"get_dashboards\"}'";
echo "</pre>";
?>