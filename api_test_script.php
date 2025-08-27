<?php
/**
 * API Test Script - Test dashboard API functionality
 * Access this file directly to test if the dashboard API is working
 */

header('Content-Type: text/html; charset=utf-8');

echo "<h2>Dashboard API Test</h2>\n";
echo "<p>Testing dashboard API functionality...</p>\n";

// Test 1: Check if files exist
echo "<h3>1. File Existence Check</h3>\n";
$files_to_check = [
    'dashboard_api.php',
    'sqlite_utils.php',
    'enhanced_sqlite_utils.php',
    'oracle_utils.php'
];

foreach ($files_to_check as $file) {
    $status = file_exists($file) ? "✅ EXISTS" : "❌ MISSING";
    echo "<p><strong>$file:</strong> $status</p>\n";
}

// Test 2: Check SQLite database
echo "<h3>2. SQLite Database Check</h3>\n";
$sqlite_path = __DIR__ . '/../sqlite/dashboard.db';
$sqlite_status = file_exists($sqlite_path) ? "✅ EXISTS" : "❌ MISSING";
echo "<p><strong>SQLite database ($sqlite_path):</strong> $sqlite_status</p>\n";

// Test 3: Test dashboard API call
echo "<h3>3. Dashboard API Test</h3>\n";

try {
    // Simulate the API call
    $test_data = json_encode(['action' => 'get_dashboards']);

    // Use cURL to test the API
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'http://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . '/dashboard_api.php');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $test_data);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        echo "<p>❌ <strong>cURL Error:</strong> $error</p>\n";
    } else {
        echo "<p>✅ <strong>HTTP Response Code:</strong> $http_code</p>\n";
        echo "<p><strong>Response:</strong></p>\n";
        echo "<pre style='background: #f5f5f5; padding: 10px; border-radius: 5px;'>" . htmlspecialchars($response) . "</pre>\n";

        // Try to decode JSON
        $json_data = json_decode($response, true);
        if ($json_data !== null) {
            echo "<p>✅ <strong>Valid JSON response</strong></p>\n";
            if (isset($json_data['success'])) {
                $success_status = $json_data['success'] ? "✅ SUCCESS" : "❌ FAILED";
                echo "<p><strong>API Success:</strong> $success_status</p>\n";
                if (!$json_data['success'] && isset($json_data['message'])) {
                    echo "<p><strong>Error Message:</strong> " . htmlspecialchars($json_data['message']) . "</p>\n";
                }
            }
        } else {
            echo "<p>❌ <strong>Invalid JSON response</strong></p>\n";
        }
    }

} catch (Exception $e) {
    echo "<p>❌ <strong>Test Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>\n";
}

// Test 4: Direct PHP include test
echo "<h3>4. Direct PHP Include Test</h3>\n";

try {
    if (file_exists('sqlite_utils.php')) {
        require_once 'sqlite_utils.php';
        echo "<p>✅ <strong>sqlite_utils.php loaded successfully</strong></p>\n";

        // Test database connection
        try {
            $pdo = connectToSQLite();
            echo "<p>✅ <strong>SQLite connection successful</strong></p>\n";

            // Test if dashboards table exists
            $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='dashboards'");
            $table_exists = $stmt->fetch() !== false;
            $table_status = $table_exists ? "✅ EXISTS" : "❌ MISSING";
            echo "<p><strong>Dashboards table:</strong> $table_status</p>\n";

            if ($table_exists) {
                $stmt = $pdo->query("SELECT COUNT(*) as count FROM dashboards WHERE active = 1");
                $count = $stmt->fetch()['count'];
                echo "<p><strong>Active dashboards:</strong> $count</p>\n";
            }

        } catch (Exception $e) {
            echo "<p>❌ <strong>SQLite connection failed:</strong> " . htmlspecialchars($e->getMessage()) . "</p>\n";
        }

    } else {
        echo "<p>❌ <strong>sqlite_utils.php not found</strong></p>\n";
    }
} catch (Exception $e) {
    echo "<p>❌ <strong>Include test failed:</strong> " . htmlspecialchars($e->getMessage()) . "</p>\n";
}

// Test 5: Manual dashboard API test
echo "<h3>5. Manual API Test Form</h3>\n";
echo "<form method='post' action='dashboard_api.php' target='_blank'>\n";
echo "<input type='hidden' name='test_data' value='" . htmlspecialchars(json_encode(['action' => 'get_dashboards'])) . "'>\n";
echo "<button type='submit' style='padding: 10px 20px; background: #3498db; color: white; border: none; border-radius: 5px; cursor: pointer;'>Test Dashboard API</button>\n";
echo "</form>\n";

echo "<h3>6. Recommended Next Steps</h3>\n";
echo "<ul>\n";
echo "<li>If dashboard_api.php is missing, ensure all files are uploaded to the server</li>\n";
echo "<li>If SQLite database is missing, run the database initialization script</li>\n";
echo "<li>Check web server error logs for any PHP errors</li>\n";
echo "<li>Ensure PHP has SQLite extension enabled</li>\n";
echo "<li>Verify file permissions allow web server to read/write files</li>\n";
echo "</ul>\n";

echo "<p><a href='millenium_explorer.html'>← Back to Millennium Explorer</a></p>\n";

echo "<style>
body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 40px; background: #f5f5f5; }
h2, h3 { color: #2c3e50; }
p { background: white; padding: 10px; border-radius: 5px; margin: 5px 0; }
pre { white-space: pre-wrap; }
ul { background: white; padding: 20px; border-radius: 5px; }
form { background: white; padding: 20px; border-radius: 5px; }
</style>";
?>